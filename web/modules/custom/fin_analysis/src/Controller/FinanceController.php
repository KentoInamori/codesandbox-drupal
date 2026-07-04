<?php

namespace Drupal\fin_analysis\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\fin_analysis\AccountMap;
use Drupal\fin_analysis\Entity\FinStatement;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 財務分析の画面コントローラ。
 */
class FinanceController extends ControllerBase {

  /**
   * ダッシュボード（登録済み財務諸表の一覧）。
   */
  public function dashboard(Request $request) {
    $build = [];
    $build['#attached']['library'][] = 'fin_analysis/styles';
    $build['#cache']['max-age'] = 0;
    $canManage = $this->currentUser()->hasPermission('manage financial data');

    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-toolbar']],
      'upload' => [
        '#type' => 'link',
        '#title' => $this->t('＋ 財務諸表を取り込む'),
        '#url' => Url::fromRoute('fin_analysis.upload'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'compare' => [
        '#type' => 'link',
        '#title' => $this->t('📊 比較する'),
        '#url' => Url::fromRoute('fin_analysis.compare'),
        '#attributes' => ['class' => ['button']],
      ],
      'companies' => [
        '#type' => 'link',
        '#title' => $this->t('🏢 会社の管理'),
        '#url' => Url::fromRoute('fin_analysis.companies'),
        '#attributes' => ['class' => ['button']],
      ],
    ];

    // 絞り込みフォーム（GET）。
    $storage = $this->entityTypeManager()->getStorage('fin_statement');
    if ($storage->getQuery()->accessCheck(FALSE)->count()->execute() > 0) {
      $build['filter'] = \Drupal::formBuilder()->getForm(\Drupal\fin_analysis\Form\DashboardFilterForm::class);
    }

    // クエリ条件を組み立てる。
    $query = $storage->getQuery()->accessCheck(FALSE);
    $companyFilter = (string) $request->query->get('company', '');
    $yearFilter = (string) $request->query->get('year', '');
    $industryFilter = (string) $request->query->get('industry', '');
    $sort = (string) $request->query->get('sort', 'new');

    if ($companyFilter !== '') {
      $query->condition('company', $companyFilter);
    }
    if ($yearFilter !== '') {
      $query->condition('fiscal_year', (int) $yearFilter);
    }
    if ($industryFilter !== '') {
      // 該当業種の会社IDに限定。
      $companyIds = $this->entityTypeManager()->getStorage('fin_company')->getQuery()
        ->accessCheck(FALSE)
        ->condition('industry', $industryFilter)
        ->execute();
      // 一致会社が無ければ確実に空にする。
      $query->condition('company', $companyIds ?: [0], 'IN');
    }
    match ($sort) {
      'year_desc' => $query->sort('fiscal_year', 'DESC')->sort('id', 'DESC'),
      'year_asc' => $query->sort('fiscal_year', 'ASC')->sort('id', 'DESC'),
      default => $query->sort('id', 'DESC'),
    };
    $ids = $query->pager(20)->execute();
    $statements = $storage->loadMultiple($ids);

    if (!$statements) {
      $build['empty'] = [
        '#markup' => '<p class="fin-empty">条件に一致する財務諸表がありません。</p>',
      ];
      return $build;
    }

    $rows = [];
    foreach ($statements as $s) {
      /** @var \Drupal\fin_analysis\Entity\FinStatement $s */
      $company = $s->getCompany();
      $rows[] = [
        'data' => [
          $company ? $company->getName() : '(不明)',
          $s->get('period_label')->value ?: ($s->getFiscalYear() . '年度'),
          $s->getFiscalYear(),
          [
            'data' => [
              '#type' => 'link',
              '#title' => $this->t('分析を見る'),
              '#url' => Url::fromRoute('fin_analysis.statement', ['fin_statement' => $s->id()]),
            ],
          ],
          [
            'data' => [
              '#type' => 'link',
              '#title' => $this->t('編集'),
              '#url' => Url::fromRoute('fin_analysis.statement_edit', ['fin_statement' => $s->id()]),
              '#access' => $canManage,
            ],
          ],
          [
            'data' => [
              '#type' => 'link',
              '#title' => $this->t('削除'),
              '#url' => Url::fromRoute('fin_analysis.statement_delete', ['fin_statement' => $s->id()]),
              '#attributes' => ['class' => ['fin-danger']],
              '#access' => $canManage,
            ],
          ],
        ],
      ];
    }

    $build['table'] = [
      '#type' => 'table',
      '#header' => ['会社', '期間', '年度', '', '', ''],
      '#rows' => $rows,
      '#attributes' => ['class' => ['fin-table']],
    ];
    $build['pager'] = ['#type' => 'pager'];

    return $build;
  }

  /**
   * 1つの財務諸表の分析結果ページ。
   */
  public function statement(FinStatement $fin_statement, Request $request) {
    $build = [];
    $build['#attached']['library'][] = 'fin_analysis/styles';
    $build['#cache']['max-age'] = 0;

    // 表示単位（?u=）。既定はこの諸表の取込単位。
    $dispUnit = $this->resolveDispUnit($request, (int) ($fin_statement->get('unit')->value ?: 1));

    $build['title'] = [
      '#markup' => '<h2 class="fin-stmt-title">' . htmlspecialchars($fin_statement->title()) . '</h2>',
    ];

    // 前期データを取得して成長率計算に使う。
    $prev = $this->findPreviousStatement($fin_statement);

    /** @var \Drupal\fin_analysis\RatioCalculator $calc */
    $calc = \Drupal::service('fin_analysis.ratio_calculator');
    $report = $calc->calculate($fin_statement, $prev);

    // 総合スコア・健全性グレード・コメント。
    /** @var \Drupal\fin_analysis\HealthScore $scorer */
    $scorer = \Drupal::service('fin_analysis.health_score');
    if ($eval = $scorer->evaluate($report)) {
      $build['score'] = $this->buildScoreSection($eval);
    }

    // 表示単位の切替 UI。
    $build['unit_toggle'] = $this->buildUnitToggle('fin_analysis.statement', ['fin_statement' => $fin_statement->id()], $dispUnit);

    // 同業種の平均（あれば指標比較に併記）。同年度優先、無ければ各社最新年度。
    $benchmark = NULL;
    $company = $fin_statement->getCompany();
    if ($company && $company->getIndustry() !== '') {
      /** @var \Drupal\fin_analysis\IndustryBenchmark $bm */
      $bm = \Drupal::service('fin_analysis.industry_benchmark');
      $benchmark = $bm->averageMetrics($company->getIndustry(), $fin_statement->getFiscalYear(), (int) $company->id())
        ?: $bm->averageMetrics($company->getIndustry(), NULL, (int) $company->id());
    }

    // 指標カードを描画。
    $build['ratios'] = $this->buildRatioSection($report, $dispUnit, $benchmark);

    // 取り込んだ勘定科目の一覧。
    $build['accounts'] = $this->buildAccountsSection($fin_statement, $dispUnit);

    $build['toolbar'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-toolbar']],
      'back' => [
        '#type' => 'link',
        '#title' => $this->t('← 一覧に戻る'),
        '#url' => Url::fromRoute('fin_analysis.dashboard'),
        '#attributes' => ['class' => ['button', 'fin-back']],
      ],
      'trend' => [
        '#type' => 'link',
        '#title' => $this->t('📈 推移'),
        '#url' => Url::fromRoute('fin_analysis.company_trend', ['fin_company' => $company ? $company->id() : 0]),
        '#attributes' => ['class' => ['button']],
        '#access' => $company !== NULL,
      ],
      'edit' => [
        '#type' => 'link',
        '#title' => $this->t('✏️ 編集'),
        '#url' => Url::fromRoute('fin_analysis.statement_edit', ['fin_statement' => $fin_statement->id()]),
        '#attributes' => ['class' => ['button']],
        '#access' => $this->currentUser()->hasPermission('manage financial data'),
      ],
      'pdf' => [
        '#type' => 'link',
        '#title' => $this->t('📄 PDFで出力'),
        '#url' => Url::fromRoute('fin_analysis.statement_pdf', ['fin_statement' => $fin_statement->id()]),
        '#attributes' => ['class' => ['button']],
      ],
      'csv' => [
        '#type' => 'link',
        '#title' => $this->t('⬇ CSV'),
        '#url' => Url::fromRoute('fin_analysis.statement_csv', ['fin_statement' => $fin_statement->id()]),
        '#attributes' => ['class' => ['button']],
      ],
    ];

    return $build;
  }

  /**
   * 総合スコア・グレード・コメントのセクションを描画する。
   */
  protected function buildScoreSection(array $eval): array {
    $items = [];
    foreach ($eval['comments'] as $c) {
      $items[] = ['#markup' => htmlspecialchars($c)];
    }

    $section = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-score', 'fin-grade-' . $eval['grade']]],
    ];
    $section['header'] = [
      '#markup' => '<div class="fin-score-head">'
        . '<span class="fin-grade-badge">' . $eval['grade'] . '</span>'
        . '<span class="fin-score-num">' . $eval['score'] . '<small>/100</small></span>'
        . '<span class="fin-score-summary">' . htmlspecialchars($eval['summary']) . '</span>'
        . '</div>',
    ];
    if ($items) {
      $section['comments'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('注意点'),
        '#items' => $items,
        '#attributes' => ['class' => ['fin-score-comments']],
      ];
    }
    return $section;
  }

  /**
   * 表示単位の切替リンク（円 / 千円 / 百万円）を描画する。
   */
  protected function buildUnitToggle(string $route, array $params, int $current): array {
    $toggle = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-unit-toggle']],
      'label' => ['#markup' => '<span class="fin-unit-label">表示単位:</span>'],
    ];
    foreach ([1 => '円', 1000 => '千円', 1000000 => '百万円'] as $u => $label) {
      $toggle[$u] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => Url::fromRoute($route, $params, ['query' => ['u' => $u]]),
        '#attributes' => ['class' => $u === $current ? ['fin-unit-active'] : []],
      ];
    }
    return $toggle;
  }

  /**
   * 1つの財務諸表の分析レポートを PDF で返す。
   */
  public function statementPdf(FinStatement $fin_statement): Response {
    /** @var \Drupal\fin_analysis\PdfReportGenerator $generator */
    $generator = \Drupal::service('fin_analysis.pdf_report_generator');
    $pdf = $generator->statementPdf($fin_statement);
    return $this->pdfResponse($pdf, 'finance-' . $fin_statement->id() . '.pdf');
  }

  /**
   * 選択された複数の財務諸表の比較レポートを PDF で返す。
   *
   * クエリ ?ids=1,2,3 で対象を指定する。
   */
  public function comparePdf(Request $request): Response {
    $raw = (string) $request->query->get('ids', '');
    $ids = array_filter(array_map('trim', explode(',', $raw)), 'strlen');
    if (!$ids) {
      throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
    }
    $statements = $this->entityTypeManager()->getStorage('fin_statement')->loadMultiple($ids);
    if (!$statements) {
      throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
    }
    /** @var \Drupal\fin_analysis\PdfReportGenerator $generator */
    $generator = \Drupal::service('fin_analysis.pdf_report_generator');
    $pdf = $generator->comparisonPdf($statements);
    return $this->pdfResponse($pdf, 'finance-compare.pdf');
  }

  /**
   * PDF バイト列をダウンロードレスポンスにまとめる。
   */
  protected function pdfResponse(string $pdf, string $filename): Response {
    return new Response($pdf, 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => 'inline; filename="' . $filename . '"',
      'Content-Length' => (string) strlen($pdf),
    ]);
  }

  /**
   * 指標セクションの描画。
   *
   * @param array $report
   *   RatioCalculator のレポート。
   * @param int $dispUnit
   *   金額系指標の表示単位（円換算の倍率）。
   * @param array|null $benchmark
   *   同業種平均 ['count'=>int,'metrics'=>[key=>value]]。あれば列を追加。
   */
  protected function buildRatioSection(array $report, int $dispUnit = 1, ?array $benchmark = NULL): array {
    $section = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-ratios']],
    ];
    $hasBench = $benchmark && !empty($benchmark['metrics']);
    if ($hasBench) {
      $section['bench_note'] = [
        '#markup' => '<p class="fin-bench-note">同業種の平均（' . (int) $benchmark['count'] . '社）を併記しています。▲=平均より高い / ▼=低い。</p>',
      ];
    }
    $header = $hasBench ? ['指標', '値', '業界平均', '評価', '計算式'] : ['指標', '値', '評価', '計算式'];

    foreach ($report as $cat) {
      if (empty($cat['metrics'])) {
        continue;
      }
      $rows = [];
      foreach ($cat['metrics'] as $m) {
        $value = $this->formatValue($m['value'], $m['unit'], $dispUnit);
        $assess = '';
        $row_class = '';
        if (!empty($m['assessment'])) {
          $assess = $m['assessment']['text'];
          $row_class = 'fin-' . $m['assessment']['level'];
        }
        $cells = [
          ['data' => $m['label'], 'class' => ['fin-metric-label']],
          ['data' => $value, 'class' => ['fin-metric-value']],
        ];
        if ($hasBench) {
          $cells[] = ['data' => $this->benchmarkCell($m, $benchmark['metrics'], $dispUnit), 'class' => ['fin-num', 'fin-bench']];
        }
        $cells[] = ['data' => $assess, 'class' => ['fin-metric-assess']];
        $cells[] = ['data' => $m['formula'], 'class' => ['fin-metric-formula']];
        $rows[] = ['class' => [$row_class], 'data' => $cells];
      }
      $section[$cat['label']] = [
        '#type' => 'details',
        '#title' => $cat['label'],
        '#open' => TRUE,
        'table' => [
          '#type' => 'table',
          '#header' => $header,
          '#rows' => $rows,
          '#attributes' => ['class' => ['fin-table', 'fin-ratio-table']],
        ],
      ];
    }
    return $section;
  }

  /**
   * 業界平均セルの文字列（平均値＋自社との高低マーク）を返す。
   */
  protected function benchmarkCell(array $metric, array $averages, int $dispUnit): string {
    if (!array_key_exists($metric['key'], $averages)) {
      return '—';
    }
    $avg = $averages[$metric['key']];
    $text = self::formatValue($avg, $metric['unit'], $dispUnit);
    if ($metric['value'] !== NULL) {
      $mark = $metric['value'] > $avg ? ' ▲' : ($metric['value'] < $avg ? ' ▼' : '');
      $text .= $mark;
    }
    return $text;
  }

  /**
   * 勘定科目セクションの描画。明細行があれば全科目を表示する。
   *
   * @param \Drupal\fin_analysis\Entity\FinStatement $s
   *   財務諸表。
   * @param int $dispUnit
   *   金額の表示単位（円換算の倍率）。
   */
  protected function buildAccountsSection(FinStatement $s, int $dispUnit = 1): array {
    $labels = ['bs' => '貸借対照表（BS）', 'pl' => '損益計算書（PL）', 'cf' => 'キャッシュ・フロー（CF）', 'other' => 'その他'];
    $unit = (int) ($s->get('unit')->value ?: 1);
    $amountHeader = '金額（' . self::unitLabel($dispUnit) . '）';

    $section = [
      '#type' => 'details',
      '#title' => $this->t('財務諸表（全科目）'),
      '#open' => TRUE,
    ];

    $grouped = $s->getLineItemsGrouped();
    if ($grouped) {
      foreach (['bs', 'pl', 'cf', 'other'] as $stmt) {
        if (empty($grouped[$stmt])) {
          continue;
        }
        $rows = [];
        foreach ($grouped[$stmt] as $sec => $items) {
          if ($sec !== '') {
            $rows[] = [
              'class' => ['fin-section-row'],
              'data' => [['data' => $sec, 'colspan' => 2, 'class' => ['fin-section-label']]],
            ];
          }
          foreach ($items as $li) {
            $isTotal = str_contains($li['item'], '合計');
            $rows[] = [
              'class' => $isTotal ? ['fin-total-row'] : [],
              'data' => [
                $li['item'],
                ['data' => self::formatMoney($li['amt'] * $unit, $dispUnit), 'class' => ['fin-num']],
              ],
            ];
          }
        }
        $section[$stmt] = [
          '#type' => 'table',
          '#caption' => $labels[$stmt],
          '#header' => ['科目', $amountHeader],
          '#rows' => $rows,
          '#attributes' => ['class' => ['fin-table', 'fin-statement-table']],
        ];
      }
      return $section;
    }

    // フォールバック: 明細が無い旧データは正規科目を表示。
    foreach (AccountMap::byStatement() as $stmt => $defs) {
      $rows = [];
      foreach ($defs as $key => $def) {
        $amount = $s->amount($key);
        if ($amount === NULL) {
          continue;
        }
        $rows[] = [$def['label'], ['data' => self::formatMoney($amount, $dispUnit), 'class' => ['fin-num']]];
      }
      if (!$rows) {
        continue;
      }
      $section[$stmt] = [
        '#type' => 'table',
        '#caption' => $labels[$stmt],
        '#header' => ['科目', $amountHeader],
        '#rows' => $rows,
        '#attributes' => ['class' => ['fin-table']],
      ];
    }
    return $section;
  }

  /**
   * 同じ会社で1期前の財務諸表を探す。
   */
  protected function findPreviousStatement(FinStatement $s): ?FinStatement {
    $company = $s->getCompany();
    if (!$company) {
      return NULL;
    }
    $storage = $this->entityTypeManager()->getStorage('fin_statement');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('company', $company->id())
      ->condition('fiscal_year', $s->getFiscalYear(), '<')
      ->sort('fiscal_year', 'DESC')
      ->range(0, 1)
      ->execute();
    if (!$ids) {
      return NULL;
    }
    return $storage->load(reset($ids));
  }

  /**
   * 指標値を単位付きで整形する。
   *
   * @param float|null $value
   *   指標値（円単位の指標は円ベース）。
   * @param string $unit
   *   単位記号（%, 回, 日, 円 など）。
   * @param int $dispUnit
   *   金額系（円）指標の表示単位（円換算の倍率）。
   */
  public static function formatValue(?float $value, string $unit, int $dispUnit = 1): string {
    if ($value === NULL) {
      return '—';
    }
    if ($unit === '円') {
      return self::formatMoney($value, $dispUnit) . ' ' . self::unitLabel($dispUnit);
    }
    if ($unit === '%') {
      return number_format($value, 1) . ' %';
    }
    if ($unit === '回' || $unit === '日') {
      return number_format($value, 2) . ' ' . $unit;
    }
    return number_format($value, 2) . $unit;
  }

  /**
   * 円ベースの金額を表示単位で割って整形する（数値のみ）。
   */
  public static function formatMoney(float $yen, int $dispUnit): string {
    $dispUnit = $dispUnit > 0 ? $dispUnit : 1;
    $v = $yen / $dispUnit;
    // 円/千円は整数、百万円など端数が出るものは1桁だけ小数を出す。
    $decimals = ($dispUnit > 1 && fmod($v, 1.0) !== 0.0) ? 1 : 0;
    return number_format($v, $decimals);
  }

  /**
   * 表示単位ラベル。
   */
  public static function unitLabel(int $dispUnit): string {
    return [1 => '円', 1000 => '千円', 1000000 => '百万円'][$dispUnit] ?? '円';
  }

  /**
   * リクエストの ?u= から表示単位を決める（不正値は既定へフォールバック）。
   */
  protected function resolveDispUnit(Request $request, int $default = 1): int {
    $u = (int) $request->query->get('u', 0);
    return in_array($u, [1, 1000, 1000000], TRUE) ? $u : $default;
  }

  /**
   * 1つの財務諸表の分析結果を CSV で返す。
   */
  public function statementCsv(FinStatement $fin_statement): Response {
    $prev = $this->findPreviousStatement($fin_statement);
    /** @var \Drupal\fin_analysis\RatioCalculator $calc */
    $calc = \Drupal::service('fin_analysis.ratio_calculator');
    $report = $calc->calculate($fin_statement, $prev);

    $rows = [];
    $rows[] = [$fin_statement->title()];
    $rows[] = [];
    $rows[] = ['■ 財務指標'];
    $rows[] = ['カテゴリ', '指標', '値', '単位', '評価', '計算式'];
    foreach ($report as $cat) {
      foreach ($cat['metrics'] as $m) {
        $rows[] = [
          $cat['label'],
          $m['label'],
          $m['value'] === NULL ? '' : $m['value'],
          $m['unit'],
          $m['assessment']['text'] ?? '',
          $m['formula'],
        ];
      }
    }
    $rows[] = [];
    $rows[] = ['■ 勘定科目（円換算）'];
    $rows[] = ['諸表', 'セクション', '科目', '金額（円）'];
    $unit = (int) ($fin_statement->get('unit')->value ?: 1);
    foreach ($fin_statement->getLineItems() as $li) {
      $rows[] = [$li['s'] ?? '', $li['sec'] ?? '', $li['item'] ?? '', ($li['amt'] ?? 0) * $unit];
    }

    return $this->csvResponse($rows, 'finance-' . $fin_statement->id() . '.csv');
  }

  /**
   * 複数の財務諸表の指標比較を CSV で返す（?ids=1,2,3）。
   */
  public function compareCsv(Request $request): Response {
    $raw = (string) $request->query->get('ids', '');
    $ids = array_filter(array_map('trim', explode(',', $raw)), 'strlen');
    if (!$ids) {
      throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
    }
    $statements = $this->entityTypeManager()->getStorage('fin_statement')->loadMultiple($ids);
    if (!$statements) {
      throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
    }
    /** @var \Drupal\fin_analysis\RatioCalculator $calc */
    $calc = \Drupal::service('fin_analysis.ratio_calculator');

    $reports = [];
    $titles = [];
    foreach ($statements as $s) {
      $reports[$s->id()] = $calc->calculate($s, $this->findPreviousStatement($s));
      $titles[$s->id()] = $s->title();
    }

    $rows = [];
    $rows[] = array_merge(['カテゴリ', '指標'], array_values($titles));
    $first = reset($reports);
    foreach ($first as $catKey => $cat) {
      foreach ($cat['metrics'] as $i => $m) {
        $line = [$cat['label'], $m['label']];
        foreach ($reports as $report) {
          $metric = $report[$catKey]['metrics'][$i] ?? NULL;
          $line[] = $metric && $metric['value'] !== NULL ? $metric['value'] : '';
        }
        $rows[] = $line;
      }
    }

    return $this->csvResponse($rows, 'finance-compare.csv');
  }

  /**
   * 行配列を CSV ダウンロードレスポンスにする（Excel 用に UTF-8 BOM 付与）。
   */
  protected function csvResponse(array $rows, string $filename): Response {
    $fh = fopen('php://temp', 'r+');
    foreach ($rows as $row) {
      fputcsv($fh, $row, ',', '"', '\\');
    }
    rewind($fh);
    $csv = "\xEF\xBB\xBF" . stream_get_contents($fh);
    fclose($fh);

    return new Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => 'attachment; filename="' . $filename . '"',
      'Content-Length' => (string) strlen($csv),
    ]);
  }

}
