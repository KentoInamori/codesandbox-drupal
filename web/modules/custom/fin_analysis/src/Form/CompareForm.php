<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\fin_analysis\AccountMap;
use Drupal\fin_analysis\Controller\FinanceController;

/**
 * 他社比較・年度比較フォーム。
 *
 * 登録済みの財務諸表を複数選択し、財務指標を横並びで比較する。
 */
class CompareForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'fin_analysis_compare_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['#attached']['library'][] = 'fin_analysis/styles';

    $options = $this->statementOptions();
    if (!$options) {
      $form['empty'] = [
        '#markup' => '<p class="fin-empty">比較できる財務諸表がありません。先に取り込んでください。</p>',
      ];
      return $form;
    }

    $form['statements'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('比較する財務諸表を選択（2つ以上）'),
      '#options' => $options,
      '#default_value' => $form_state->getValue('statements', []),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('比較する'),
      '#button_type' => 'primary',
    ];

    // 選択済みなら比較表を描画。
    $selected = array_filter((array) $form_state->getValue('statements'));
    if (count($selected) >= 1) {
      $idsCsv = implode(',', array_values($selected));
      $form['exports'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['fin-toolbar']],
        'pdf' => [
          '#type' => 'link',
          '#title' => $this->t('📄 この比較をPDFで出力'),
          '#url' => Url::fromRoute('fin_analysis.compare_pdf', [], ['query' => ['ids' => $idsCsv]]),
          '#attributes' => ['class' => ['button'], 'target' => '_blank'],
        ],
        'csv' => [
          '#type' => 'link',
          '#title' => $this->t('⬇ CSV'),
          '#url' => Url::fromRoute('fin_analysis.compare_csv', [], ['query' => ['ids' => $idsCsv]]),
          '#attributes' => ['class' => ['button']],
        ],
      ];
      $form['result'] = $this->buildComparison($selected);
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // 同一フォーム内に結果を表示するため再描画。
    $form_state->setRebuild();
  }

  /**
   * 比較表を構築する。
   */
  protected function buildComparison(array $ids): array {
    $storage = \Drupal::entityTypeManager()->getStorage('fin_statement');
    $statements = $storage->loadMultiple($ids);
    /** @var \Drupal\fin_analysis\RatioCalculator $calc */
    $calc = \Drupal::service('fin_analysis.ratio_calculator');
    $controller_class = FinanceController::class;

    // 成長性（前期比）は同一会社の年度比較のときだけ意味を持つ。
    // 別会社を並べた比較では各社の前期比が混在して誤読を招くため出さない。
    $sameCompany = $this->allSameCompany($statements);

    // 各諸表のレポートと見出しを用意。
    $columns = [];
    $reports = [];
    foreach ($statements as $s) {
      /** @var \Drupal\fin_analysis\Entity\FinStatement $s */
      $prev = $sameCompany ? $this->findPrev($s) : NULL;
      $reports[$s->id()] = $calc->calculate($s, $prev);
      $columns[$s->id()] = $s->title();
    }

    $header = ['指標'];
    foreach ($columns as $title) {
      $header[] = $title;
    }

    // 各カテゴリの雛形は「最も指標数が多いレポート」から取得する。
    // （前期データ無しの諸表は成長性が空になるため、それを雛形にしない）
    $template = [];
    foreach (reset($reports) as $catKey => $cat) {
      $best = [];
      $bestLabel = $cat['label'];
      foreach ($reports as $report) {
        if (count($report[$catKey]['metrics']) > count($best)) {
          $best = $report[$catKey]['metrics'];
          $bestLabel = $report[$catKey]['label'];
        }
      }
      $template[$catKey] = ['label' => $bestLabel, 'metrics' => $best];
    }

    $build = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-compare-result']],
    ];

    // --- 財務指標の比較 ---
    $build['ratio_heading'] = ['#markup' => '<h3>📊 財務指標の比較</h3>'];

    foreach ($template as $catKey => $cat) {
      if (empty($cat['metrics'])) {
        continue;
      }
      $rows = [];
      foreach ($cat['metrics'] as $i => $m) {
        $row = [['data' => $m['label'], 'class' => ['fin-metric-label']]];
        foreach ($reports as $sid => $report) {
          $metric = $report[$catKey]['metrics'][$i] ?? NULL;
          $val = $metric ? $controller_class::formatValue($metric['value'], $metric['unit']) : '—';
          $row[] = ['data' => $val, 'class' => ['fin-num']];
        }
        $rows[] = $row;
      }
      $build[$catKey] = [
        '#type' => 'details',
        '#title' => $cat['label'],
        '#open' => TRUE,
        'table' => [
          '#type' => 'table',
          '#header' => $header,
          '#rows' => $rows,
          '#attributes' => ['class' => ['fin-table', 'fin-compare-table']],
        ],
      ];
    }

    // --- 財務諸表（勘定科目の金額）の比較 ---
    $build['accounts'] = $this->buildAccountComparison($statements, $header);

    return $build;
  }

  /**
   * 財務諸表（勘定科目の金額）を横並びで比較する表を構築する。
   *
   * @param \Drupal\fin_analysis\Entity\FinStatement[] $statements
   *   比較対象の財務諸表（カラム順）。
   * @param array $header
   *   ['指標' or '科目', 各諸表タイトル...] のヘッダ。
   */
  protected function buildAccountComparison(array $statements, array $header): array {
    $labels = [
      'bs' => '貸借対照表（BS）',
      'pl' => '損益計算書（PL）',
      'cf' => 'キャッシュ・フロー（CF）',
      'other' => 'その他',
    ];
    // 先頭ヘッダだけ「科目」に差し替える。
    $accHeader = $header;
    $accHeader[0] = '科目';

    $section = [
      '#type' => 'container',
      'heading' => ['#markup' => '<h3>📄 財務諸表の比較（金額・円換算）</h3>'],
    ];

    // 明細行を持つ諸表があれば全科目で比較。
    $hasLineItems = FALSE;
    foreach ($statements as $s) {
      if ($s->getLineItems()) {
        $hasLineItems = TRUE;
        break;
      }
    }

    if ($hasLineItems) {
      // 諸表区分ごとに、全科目の和集合（初出順）を作る。
      $order = ['bs' => [], 'pl' => [], 'cf' => [], 'other' => []];
      $labelByKey = [];
      $amounts = [];
      foreach ($statements as $s) {
        $unit = (int) ($s->get('unit')->value ?: 1);
        foreach ($s->getLineItems() as $li) {
          $type = $li['s'] ?? 'other';
          $norm = AccountMap::normalize($li['item']);
          if ($norm === '') {
            continue;
          }
          if (!isset($labelByKey[$type][$norm])) {
            $labelByKey[$type][$norm] = $li['item'];
            $order[$type][] = $norm;
          }
          $amounts[$s->id()][$type][$norm] = $li['amt'] * $unit;
        }
      }
      foreach (['bs', 'pl', 'cf', 'other'] as $type) {
        if (empty($order[$type])) {
          continue;
        }
        $rows = [];
        foreach ($order[$type] as $norm) {
          $isTotal = str_contains($labelByKey[$type][$norm], '合計');
          $cells = [['data' => $labelByKey[$type][$norm], 'class' => ['fin-metric-label']]];
          foreach ($statements as $s) {
            $amt = $amounts[$s->id()][$type][$norm] ?? NULL;
            $cells[] = ['data' => $amt === NULL ? '—' : number_format($amt), 'class' => ['fin-num']];
          }
          $rows[] = ['class' => $isTotal ? ['fin-total-row'] : [], 'data' => $cells];
        }
        $section[$type] = [
          '#type' => 'details',
          '#title' => $labels[$type],
          '#open' => TRUE,
          'table' => [
            '#type' => 'table',
            '#header' => $accHeader,
            '#rows' => $rows,
            '#attributes' => ['class' => ['fin-table', 'fin-compare-table']],
          ],
        ];
      }
      return $section;
    }

    // フォールバック: 正規科目のみで比較（旧データ）。
    foreach (AccountMap::byStatement() as $stmt => $defs) {
      $rows = [];
      foreach ($defs as $key => $def) {
        $hasValue = FALSE;
        $cells = [['data' => $def['label'], 'class' => ['fin-metric-label']]];
        foreach ($statements as $s) {
          $amount = $s->amount($key);
          if ($amount !== NULL) {
            $hasValue = TRUE;
            $cells[] = ['data' => number_format($amount), 'class' => ['fin-num']];
          }
          else {
            $cells[] = ['data' => '—', 'class' => ['fin-num']];
          }
        }
        if ($hasValue) {
          $rows[] = $cells;
        }
      }
      if (!$rows) {
        continue;
      }
      $section[$stmt] = [
        '#type' => 'details',
        '#title' => $labels[$stmt],
        '#open' => TRUE,
        'table' => [
          '#type' => 'table',
          '#header' => $accHeader,
          '#rows' => $rows,
          '#attributes' => ['class' => ['fin-table', 'fin-compare-table']],
        ],
      ];
    }

    return $section;
  }

  /**
   * 選択された諸表がすべて同一会社に属するか。
   *
   * @param \Drupal\fin_analysis\Entity\FinStatement[] $statements
   *   判定対象の財務諸表。
   */
  protected function allSameCompany(array $statements): bool {
    $companyIds = [];
    foreach ($statements as $s) {
      $company = $s->getCompany();
      $companyIds[$company ? $company->id() : 0] = TRUE;
    }
    return count($companyIds) === 1;
  }

  /**
   * 同一会社の前期諸表を探す。
   */
  protected function findPrev($s) {
    $company = $s->getCompany();
    if (!$company) {
      return NULL;
    }
    $storage = \Drupal::entityTypeManager()->getStorage('fin_statement');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('company', $company->id())
      ->condition('fiscal_year', $s->getFiscalYear(), '<')
      ->sort('fiscal_year', 'DESC')
      ->range(0, 1)
      ->execute();
    return $ids ? $storage->load(reset($ids)) : NULL;
  }

  /**
   * 財務諸表の選択肢。
   */
  protected function statementOptions(): array {
    $options = [];
    $storage = \Drupal::entityTypeManager()->getStorage('fin_statement');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('id', 'DESC')->execute();
    foreach ($storage->loadMultiple($ids) as $s) {
      $options[$s->id()] = $s->title();
    }
    return $options;
  }

}
