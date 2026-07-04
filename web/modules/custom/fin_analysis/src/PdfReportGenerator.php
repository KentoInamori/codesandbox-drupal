<?php

namespace Drupal\fin_analysis;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\fin_analysis\Controller\FinanceController;
use Drupal\fin_analysis\Entity\Company;
use Drupal\fin_analysis\Entity\FinStatement;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * 財務分析レポートの PDF を生成するサービス（mPDF 利用）。
 *
 * 画面と同じ指標・明細をレイアウトした HTML を組み立て、PDF バイト列を返す。
 * 日本語は mPDF 同梱の CJK フォントで自動描画する（autoScriptToLang）。
 */
class PdfReportGenerator {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The ratio calculator.
   *
   * @var \Drupal\fin_analysis\RatioCalculator
   */
  protected $calculator;

  /**
   * The file system service.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  protected $fileSystem;

  /**
   * The health score service.
   *
   * @var \Drupal\fin_analysis\HealthScore
   */
  protected $healthScore;

  /**
   * The trend data service.
   *
   * @var \Drupal\fin_analysis\TrendData
   */
  protected $trendData;

  /**
   * The SVG chart renderer.
   *
   * @var \Drupal\fin_analysis\SvgChart
   */
  protected $svgChart;

  /**
   * Constructs the generator.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, RatioCalculator $calculator, FileSystemInterface $file_system, HealthScore $health_score, TrendData $trend_data, SvgChart $svg_chart) {
    $this->entityTypeManager = $entity_type_manager;
    $this->calculator = $calculator;
    $this->fileSystem = $file_system;
    $this->healthScore = $health_score;
    $this->trendData = $trend_data;
    $this->svgChart = $svg_chart;
  }

  /**
   * 会社の年度別トレンドを SVG グラフ入りの PDF で生成する。
   *
   * @return string
   *   PDF のバイナリ文字列。
   */
  public function companyTrendPdf(Company $company): string {
    $trend = $this->trendData->forCompany($company);
    $html = '<h1>' . $this->esc($company->getName()) . ' の推移</h1>';

    if ($trend['count'] < 2) {
      $html .= '<p class="meta">推移グラフには2期以上の財務諸表が必要です。</p>';
      return $this->render($html, $company->getName() . ' 推移');
    }

    $years = $trend['years'];
    $html .= '<div>' . $this->svgChart->lineChart($trend['ratios'], $years, ['title' => '収益性・安全性の推移 (%)', 'unit' => '%']) . '</div>';
    $html .= '<div>' . $this->svgChart->barChart($trend['revenue']['values'], $years, ['title' => '売上高の推移', 'unit' => '百万円', 'color' => '#2f6fed']) . '</div>';

    return $this->render($html, $company->getName() . ' 推移');
  }

  /**
   * 1つの財務諸表の分析レポート PDF を生成する。
   *
   * @return string
   *   PDF のバイナリ文字列。
   */
  public function statementPdf(FinStatement $s): string {
    $prev = $this->findPrevious($s);
    $report = $this->calculator->calculate($s, $prev);

    $html = '<h1>' . $this->esc($s->title()) . '</h1>';
    $html .= '<p class="meta">財務分析レポート</p>';
    $html .= $this->scoreHtml($this->healthScore->evaluate($report));
    $html .= $this->ratiosHtml($report);
    $html .= $this->accountsHtml($s);

    return $this->render($html, $s->title());
  }

  /**
   * 複数の財務諸表を横並びで比較したレポート PDF を生成する。
   *
   * @param \Drupal\fin_analysis\Entity\FinStatement[] $statements
   *   比較対象（カラム順）。
   *
   * @return string
   *   PDF のバイナリ文字列。
   */
  public function comparisonPdf(array $statements): string {
    // 成長性（前期比）は同一会社の年度比較のときだけ表示する。
    $sameCompany = $this->allSameCompany($statements);

    $reports = [];
    $titles = [];
    foreach ($statements as $s) {
      $prev = $sameCompany ? $this->findPrevious($s) : NULL;
      $reports[$s->id()] = $this->calculator->calculate($s, $prev);
      $titles[$s->id()] = $s->title();
    }

    $html = '<h1>財務諸表の比較</h1>';
    $html .= '<p class="meta">' . $this->esc(implode(' / ', $titles)) . '</p>';
    $html .= $this->comparisonHtml($reports, $titles);

    return $this->render($html, '財務諸表の比較');
  }

  /**
   * 総合スコア・グレード・コメントの HTML。
   */
  protected function scoreHtml(?array $eval): string {
    if (!$eval) {
      return '';
    }
    $html = '<table class="score"><tr>'
      . '<td class="grade grade-' . $this->esc($eval['grade']) . '">' . $this->esc($eval['grade']) . '</td>'
      . '<td class="scorenum">' . (int) $eval['score'] . ' / 100</td>'
      . '<td class="summary">' . $this->esc($eval['summary']) . '</td>'
      . '</tr></table>';
    if (!empty($eval['comments'])) {
      $html .= '<p class="meta">注意点</p><ul class="comments">';
      foreach ($eval['comments'] as $c) {
        $html .= '<li>' . $this->esc($c) . '</li>';
      }
      $html .= '</ul>';
    }
    return $html;
  }

  /**
   * 指標セクションの HTML。
   */
  protected function ratiosHtml(array $report): string {
    $html = '<h2>財務指標</h2>';
    foreach ($report as $cat) {
      if (empty($cat['metrics'])) {
        continue;
      }
      $html .= '<h3>' . $this->esc($cat['label']) . '</h3>';
      $html .= '<table class="ratio"><thead><tr><th>指標</th><th>値</th><th>評価</th><th>計算式</th></tr></thead><tbody>';
      foreach ($cat['metrics'] as $m) {
        $value = FinanceController::formatValue($m['value'], $m['unit']);
        $assess = !empty($m['assessment']) ? $m['assessment']['text'] : '';
        $level = !empty($m['assessment']) ? $m['assessment']['level'] : '';
        $html .= '<tr class="lvl-' . $this->esc($level) . '">'
          . '<td>' . $this->esc($m['label']) . '</td>'
          . '<td class="num">' . $this->esc($value) . '</td>'
          . '<td class="assess">' . $this->esc($assess) . '</td>'
          . '<td class="formula">' . $this->esc($m['formula']) . '</td>'
          . '</tr>';
      }
      $html .= '</tbody></table>';
    }
    return $html;
  }

  /**
   * 勘定科目（明細）セクションの HTML。
   */
  protected function accountsHtml(FinStatement $s): string {
    $labels = ['bs' => '貸借対照表（BS）', 'pl' => '損益計算書（PL）', 'cf' => 'キャッシュ・フロー（CF）', 'other' => 'その他'];
    $unit = (int) ($s->get('unit')->value ?: 1);
    $grouped = $s->getLineItemsGrouped();
    if (!$grouped) {
      return '';
    }

    $html = '<h2>財務諸表（全科目・円換算）</h2>';
    foreach (['bs', 'pl', 'cf', 'other'] as $stmt) {
      if (empty($grouped[$stmt])) {
        continue;
      }
      $html .= '<h3>' . $this->esc($labels[$stmt]) . '</h3>';
      $html .= '<table class="accounts"><thead><tr><th>科目</th><th>金額（円）</th></tr></thead><tbody>';
      foreach ($grouped[$stmt] as $sec => $items) {
        if ($sec !== '') {
          $html .= '<tr class="section"><td colspan="2">' . $this->esc($sec) . '</td></tr>';
        }
        foreach ($items as $li) {
          $isTotal = str_contains($li['item'], '合計');
          $html .= '<tr class="' . ($isTotal ? 'total' : '') . '">'
            . '<td>' . $this->esc($li['item']) . '</td>'
            . '<td class="num">' . number_format($li['amt'] * $unit) . '</td>'
            . '</tr>';
        }
      }
      $html .= '</tbody></table>';
    }
    return $html;
  }

  /**
   * 比較表の HTML。
   */
  protected function comparisonHtml(array $reports, array $titles): string {
    // 各カテゴリの雛形は「最も指標数が多いレポート」から取得。
    $first = reset($reports);
    $html = '';
    foreach ($first as $catKey => $cat) {
      $bestMetrics = [];
      $bestLabel = $cat['label'];
      foreach ($reports as $report) {
        if (count($report[$catKey]['metrics']) > count($bestMetrics)) {
          $bestMetrics = $report[$catKey]['metrics'];
          $bestLabel = $report[$catKey]['label'];
        }
      }
      if (empty($bestMetrics)) {
        continue;
      }
      $html .= '<h3>' . $this->esc($bestLabel) . '</h3>';
      $html .= '<table class="ratio"><thead><tr><th>指標</th>';
      foreach ($titles as $title) {
        $html .= '<th>' . $this->esc($title) . '</th>';
      }
      $html .= '</tr></thead><tbody>';
      foreach ($bestMetrics as $i => $m) {
        $html .= '<tr><td>' . $this->esc($m['label']) . '</td>';
        foreach ($reports as $report) {
          $metric = $report[$catKey]['metrics'][$i] ?? NULL;
          $val = $metric ? FinanceController::formatValue($metric['value'], $metric['unit']) : '—';
          $html .= '<td class="num">' . $this->esc($val) . '</td>';
        }
        $html .= '</tr>';
      }
      $html .= '</tbody></table>';
    }
    return $html;
  }

  /**
   * HTML を PDF バイト列に変換する。
   *
   * システムに日本語フォントがあれば埋め込む。無い/失敗した場合は
   * mPDF 既定の CJK フォント設定にフォールバックして必ず PDF を返す。
   */
  protected function render(string $bodyHtml, string $title): string {
    // リクエストごとに書き込み可能な一意の一時ディレクトリを使う。
    // 共有パス（例 /tmp/mpdf）を他ユーザー（CLI=root 等）が先に作ると
    // Web サーバー（www-data）が書けず mPDF が失敗するため、衝突を避ける。
    $tempDir = $this->fileSystem->getTempDirectory() . '/mpdf_' . getmypid() . '_' . uniqid('', TRUE);
    $this->fileSystem->prepareDirectory($tempDir, FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS);

    try {
      $baseConfig = [
        'mode' => 'utf-8',
        'format' => 'A4',
        'tempDir' => $tempDir,
        'margin_top' => 14,
        'margin_bottom' => 14,
        // 埋め込みフォントが無い場合の日本語フォールバック。
        'autoScriptToLang' => TRUE,
        'autoLangToFont' => TRUE,
      ];

      // 1) システムの日本語フォントを埋め込んで生成を試みる。
      $jpConfig = $this->withJapaneseFont($baseConfig);
      if ($jpConfig !== NULL) {
        try {
          return $this->write($jpConfig, $bodyHtml, $title);
        }
        catch (\Throwable $e) {
          // フォント埋め込みに失敗 → 既定設定でやり直す。
        }
      }

      // 2) フォールバック（mPDF 同梱の CJK 設定）。
      return $this->write($baseConfig, $bodyHtml, $title);
    }
    finally {
      // 生成後に一時ディレクトリを掃除する。
      $this->fileSystem->deleteRecursive($tempDir);
    }
  }

  /**
   * 指定 config で mPDF を生成し PDF バイト列を返す。
   */
  protected function write(array $config, string $bodyHtml, string $title): string {
    $mpdf = new Mpdf($config);
    $mpdf->SetTitle($title);
    $mpdf->WriteHTML($this->css(), \Mpdf\HTMLParserMode::HEADER_CSS);
    $mpdf->WriteHTML($bodyHtml, \Mpdf\HTMLParserMode::HTML_BODY);
    return (string) $mpdf->Output('', Destination::STRING_RETURN);
  }

  /**
   * 日本語フォントが見つかれば埋め込み設定を足した config を返す（無ければ NULL）。
   */
  protected function withJapaneseFont(array $config): ?array {
    $font = $this->findJapaneseFont();
    if ($font === NULL) {
      return NULL;
    }
    $defaults = (new \Mpdf\Config\ConfigVariables())->getDefaults();
    $fontData = (new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'];

    $entry = ['R' => basename($font)];
    // TrueType Collection (.ttc) は先頭フォントを指定する。
    if (strtolower(pathinfo($font, PATHINFO_EXTENSION)) === 'ttc') {
      $entry['TTCfontID'] = ['R' => 1];
    }

    $config['fontDir'] = array_merge($defaults['fontDir'], [dirname($font)]);
    $config['fontdata'] = $fontData + ['finjp' => $entry];
    $config['default_font'] = 'finjp';
    return $config;
  }

  /**
   * システム上の日本語対応フォント（.ttf / .ttc）を探す。
   */
  protected function findJapaneseFont(): ?string {
    $candidates = [
      '/usr/share/fonts/truetype/fonts-japanese-gothic.ttf',
      '/usr/share/fonts/truetype/ipafont-gothic/ipag.ttf',
      '/usr/share/fonts/opentype/ipafont-gothic/ipag.ttf',
      '/usr/share/fonts/truetype/ipaexfont-gothic/ipaexg.ttf',
      '/usr/share/fonts/truetype/noto/NotoSansCJK-Regular.ttc',
      '/usr/share/fonts/opentype/noto/NotoSansCJK-Regular.ttc',
      '/usr/share/fonts/opentype/noto/NotoSansCJKjp-Regular.ttc',
    ];
    foreach ($candidates as $path) {
      if (is_readable($path)) {
        return $path;
      }
    }
    return NULL;
  }

  /**
   * PDF 用のスタイル。
   */
  protected function css(): string {
    return <<<CSS
      h1 { font-size: 16pt; border-bottom: 2px solid #2f6fed; padding-bottom: 4px; }
      h2 { font-size: 13pt; margin-top: 16px; color: #1f2937; }
      h3 { font-size: 11pt; margin: 10px 0 4px; color: #25324d; }
      .meta { color: #6b7280; font-size: 9pt; margin: 2px 0 8px; }
      table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 9pt; }
      th, td { border: 1px solid #cbd5e1; padding: 3px 6px; text-align: left; }
      thead th { background: #1f2937; color: #fff; }
      .num { text-align: right; }
      .formula { color: #6b7280; font-size: 8pt; }
      .assess { text-align: center; font-weight: bold; }
      tr.lvl-good { background: #f0fdf4; }
      tr.lvl-warn { background: #fffbeb; }
      tr.lvl-bad  { background: #fef2f2; }
      tr.section td { background: #e8eef7; font-weight: bold; }
      tr.total td { font-weight: bold; background: #f1f5f9; }
      table.score { width: 100%; border-collapse: collapse; margin: 6px 0 10px; }
      table.score td { border: none; padding: 4px 8px; vertical-align: middle; }
      table.score .grade { width: 40px; font-size: 20pt; font-weight: bold; text-align: center; color: #fff; border-radius: 4px; }
      .grade-A, .grade-B { background: #15803d; }
      .grade-C { background: #b45309; }
      .grade-D, .grade-E { background: #b91c1c; }
      table.score .scorenum { font-size: 12pt; font-weight: bold; white-space: nowrap; }
      table.score .summary { color: #25324d; }
      ul.comments { margin: 2px 0 8px; font-size: 9pt; color: #b91c1c; }
    CSS;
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
   * 同一会社の1期前の財務諸表を探す。
   */
  protected function findPrevious(FinStatement $s): ?FinStatement {
    $company = $s->getCompany();
    if (!$company) {
      return NULL;
    }
    $storage = $this->entityTypeManager->getStorage('fin_statement');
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
   * HTML エスケープ。
   */
  protected function esc(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }

}
