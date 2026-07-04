<?php

/**
 * @file
 * テスト用の財務諸表PDFを生成するスクリプト（mPDF使用）。
 *
 * 実行: docker compose exec drupal php \
 *   /var/www/html/modules/custom/fin_analysis/tools/gen_pdf.php <lang> <out>
 *   <lang> = en | ja
 */

require '/opt/drupal/vendor/autoload.php';

$lang = $argv[1] ?? 'en';
$out = $argv[2] ?? '/tmp/testcase.pdf';
$fontTtf = $argv[3] ?? '';

@mkdir('/tmp/mpdf', 0777, TRUE);

$config = ['tempDir' => '/tmp/mpdf'];

// 日本語フォントを使う場合は埋め込み設定を追加。
if ($lang === 'ja' && $fontTtf !== '' && is_readable($fontTtf)) {
  $fontDir = (new \Mpdf\Config\ConfigVariables())->getDefaults()['fontDir'];
  $fontData = (new \Mpdf\Config\FontVariables())->getDefaults()['fontdata'];
  $config['fontDir'] = array_merge($fontDir, [dirname($fontTtf)]);
  $config['fontdata'] = $fontData + [
    'testjp' => ['R' => basename($fontTtf)],
  ];
  $config['default_font'] = 'testjp';
}

$mpdf = new \Mpdf\Mpdf($config);

if ($lang === 'ja') {
  $rows = [
    ['貸借対照表', [
      ['現金及び預金', '75,000'],
      ['受取手形及び売掛金', '50,000'],
      ['棚卸資産', '36,000'],
      ['流動資産合計', '173,000'],
      ['固定資産合計', '179,000'],
      ['資産合計', '352,000'],
      ['流動負債合計', '80,000'],
      ['固定負債合計', '50,000'],
      ['負債合計', '130,000'],
      ['純資産合計', '222,000'],
    ]],
    ['損益計算書', [
      ['売上高', '510,000'],
      ['売上原価', '320,000'],
      ['売上総利益', '190,000'],
      ['営業利益', '72,000'],
      ['経常利益', '72,000'],
      ['当期純利益', '47,000'],
    ]],
    ['キャッシュ・フロー計算書', [
      ['営業活動によるキャッシュ・フロー', '73,000'],
      ['投資活動によるキャッシュ・フロー', '-40,000'],
      ['財務活動によるキャッシュ・フロー', '-20,000'],
    ]],
  ];
  $title = 'テスト商事株式会社　2027年度（単位: 千円）';
}
else {
  $rows = [
    ['Balance Sheet', [
      ['Cash and deposits', '75,000'],
      ['Trade receivables', '50,000'],
      ['Inventories', '36,000'],
      ['Current assets', '173,000'],
      ['Non-current assets', '179,000'],
      ['Total assets', '352,000'],
      ['Current liabilities', '80,000'],
      ['Non-current liabilities', '50,000'],
      ['Total liabilities', '130,000'],
      ['Total equity', '222,000'],
    ]],
    ['Income Statement', [
      ['Net sales', '510,000'],
      ['Cost of sales', '320,000'],
      ['Gross profit', '190,000'],
      ['Operating income', '72,000'],
      ['Ordinary income', '72,000'],
      ['Net income', '47,000'],
    ]],
    ['Cash Flow Statement', [
      ['Operating cash flow', '73,000'],
      ['Investing cash flow', '-40,000'],
      ['Financing cash flow', '-20,000'],
    ]],
  ];
  $title = 'Test Trading Co., Ltd.  FY2027 (Unit: thousand yen)';
}

$html = '<div style="font-size:13px;"><h3>' . htmlspecialchars($title) . '</h3>';
foreach ($rows as [$heading, $items]) {
  $html .= '<h4>' . htmlspecialchars($heading) . '</h4>';
  foreach ($items as [$name, $amount]) {
    // 1科目1行。「科目名 ……… 金額」。
    $html .= '<p style="margin:2px 0;">' . htmlspecialchars($name) . ' &nbsp;&nbsp; ' . htmlspecialchars($amount) . '</p>';
  }
}
$html .= '</div>';

$mpdf->WriteHTML($html);
$mpdf->Output($out, \Mpdf\Output\Destination::FILE);
echo "wrote: $out (" . filesize($out) . " bytes)\n";
