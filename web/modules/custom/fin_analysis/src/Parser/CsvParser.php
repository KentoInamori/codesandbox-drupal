<?php

namespace Drupal\fin_analysis\Parser;

use Drupal\fin_analysis\AccountMap;
use Drupal\fin_analysis\NumberUtil;

/**
 * CSV形式の財務諸表パーサ。
 *
 * 多様な列構成に対応する:
 *  - 「科目, 金額」の2列形式
 *  - 「statement, section, item, amount, year」のような多列形式
 * ヘッダ行があれば科目名/金額/年度の列を見出しから判定し、
 * 無ければデータ内容から推定する。年度列は金額と誤認しないよう除外する。
 */
class CsvParser {

  /**
   * 科目名カラムを示す見出しキーワード（正規化済みで部分一致）。
   */
  const LABEL_HEADERS = ['item', '科目', '勘定科目', '勘定', '項目', 'account', 'name', 'accountname'];

  /**
   * 金額カラムを示す見出しキーワード。
   */
  const AMOUNT_HEADERS = ['amount', '金額', 'value', '当期', 'balance', '残高', 'kingaku'];

  /**
   * 年度カラムを示す見出しキーワード。
   */
  const YEAR_HEADERS = ['year', '年度', '会計年度', 'fiscalyear', 'period', '年'];

  /**
   * ファイルパスを解析する。
   */
  public function parseFile(string $path): ParseResult {
    $result = new ParseResult();
    if (!is_readable($path)) {
      $result->log[] = '✗ ファイルを読み込めませんでした: ' . $path;
      return $result;
    }
    return $this->parseString(file_get_contents($path), $result);
  }

  /**
   * CSV文字列を解析する。
   */
  public function parseString(string $content, ?ParseResult $result = NULL): ParseResult {
    $result = $result ?: new ParseResult();

    // 文字コードを UTF-8 に揃える（Excel由来のSJISに対応）。
    $enc = mb_detect_encoding($content, ['UTF-8', 'SJIS-win', 'SJIS', 'EUC-JP', 'ASCII'], TRUE);
    if ($enc && $enc !== 'UTF-8') {
      $content = mb_convert_encoding($content, 'UTF-8', $enc);
    }
    // BOM除去。
    $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);

    // 行→セルへ。空行は除外。
    $rows = [];
    foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
      if (trim($line) === '') {
        continue;
      }
      // PHP 8.4+ では $escape を明示しないと非推奨警告になるため既定挙動を明示。
      $rows[] = array_map('trim', str_getcsv($line, ',', '"', '\\'));
    }
    if (!$rows) {
      $result->log[] = 'CSVにデータがありません。';
      return $result;
    }

    // 科目名列・金額列・年度列・データ開始行を判定。
    [$labelCol, $amountCol, $yearCol, $dataStart] = $this->detectColumns($rows);

    if ($labelCol === NULL || $amountCol === NULL) {
      $result->log[] = sprintf('✗ 列を判定できませんでした（科目列=%s, 金額列=%s）。「科目, 金額」形式や、ヘッダ行(item/amount等)付きのCSVをお試しください。',
        $labelCol === NULL ? '不明' : $labelCol, $amountCol === NULL ? '不明' : $amountCol);
      return $result;
    }

    $result->log[] = sprintf('列判定: 科目名=第%d列, 金額=第%d列%s, データ開始=%d行目',
      $labelCol + 1, $amountCol + 1,
      $yearCol !== NULL ? sprintf('（年度列=第%d列は除外）', $yearCol + 1) : '',
      $dataStart + 1);

    // ヘッダから単位を推定。
    if ($dataStart > 0) {
      $result->detectedUnit = $this->detectUnit($rows[0][$amountCol] ?? '');
      if ($result->detectedUnit) {
        $result->log[] = sprintf('単位推定: 見出し "%s" → %s', $rows[0][$amountCol], $this->unitLabel($result->detectedUnit));
      }
    }

    // 諸表区分列・セクション列を判定（明細の分類に使用）。
    $statementCol = $this->inferStatementColumn(array_slice($rows, $dataStart), [$labelCol, $amountCol, $yearCol]);
    $sectionCol = $dataStart > 0 ? $this->detectSectionColumn($rows[0], [$labelCol, $amountCol, $yearCol, $statementCol]) : NULL;

    // データ行を走査。
    for ($i = $dataStart; $i < count($rows); $i++) {
      $row = $rows[$i];
      $label = $row[$labelCol] ?? '';
      if (trim($label) === '') {
        continue;
      }
      $num = NumberUtil::parse((string) ($row[$amountCol] ?? ''));
      if ($num === NULL) {
        continue;
      }
      // 指標計算用に正規キーへ解決（合計行等を優先）。
      $match = AccountMap::resolveDetailed($label);
      // 勘定科目に解決せず、タイトル・単位注記等のノイズなら取り込まない。
      if ($match === NULL && AccountMap::isNoiseLabel($label)) {
        continue;
      }
      if ($match !== NULL) {
        $priority = AccountMap::matchPriority($label, $match['exact']);
        $result->set($match['key'], $num, $label, $priority);
      }
      // 明細行として全科目を保持。
      $stmtHint = $statementCol !== NULL ? (string) ($row[$statementCol] ?? '') : '';
      $section = $sectionCol !== NULL ? (string) ($row[$sectionCol] ?? '') : '';
      $stmt = AccountMap::classifyStatement($stmtHint, $match['key'] ?? NULL, $label);
      $result->addLineItem($stmt, trim($section), trim($label), $num);
    }

    $result->log[] = sprintf('CSV解析完了: 指標用 %d 科目を認識 / 明細 %d 行を取得', $result->count(), count($result->lineItems));
    return $result;
  }

  /**
   * 科目名列・金額列・年度列・データ開始行を判定する。
   *
   * @return array{0:?int,1:?int,2:?int,3:int}
   *   [labelCol, amountCol, yearCol, dataStart]
   */
  protected function detectColumns(array $rows): array {
    $header = $rows[0];
    $labelCol = $amountCol = $yearCol = NULL;

    // 1) ヘッダ見出しから判定。
    foreach ($header as $idx => $cell) {
      $n = AccountMap::normalize((string) $cell);
      if ($n === '') {
        continue;
      }
      if ($labelCol === NULL && $this->matchesAny($n, self::LABEL_HEADERS)) {
        $labelCol = $idx;
      }
      if ($yearCol === NULL && $this->matchesAny($n, self::YEAR_HEADERS)) {
        $yearCol = $idx;
      }
      if ($amountCol === NULL && $this->matchesAny($n, self::AMOUNT_HEADERS)) {
        $amountCol = $idx;
      }
    }
    $hasHeader = ($labelCol !== NULL || $amountCol !== NULL || $yearCol !== NULL);
    $dataStart = $hasHeader ? 1 : 0;
    $dataRows = array_slice($rows, $dataStart);

    // 2) 年度列をデータからも推定（見出しで取れなかった場合）。
    if ($yearCol === NULL) {
      $yearCol = $this->inferYearColumn($dataRows);
    }

    // 3) 科目名列をデータから推定（最も多く勘定科目に一致する列）。
    if ($labelCol === NULL) {
      $labelCol = $this->inferLabelColumn($dataRows);
    }

    // 4) 金額列をデータから推定（数値が多い列。科目列・年度列は除外）。
    if ($amountCol === NULL) {
      $amountCol = $this->inferAmountColumn($dataRows, $labelCol, $yearCol);
    }

    return [$labelCol, $amountCol, $yearCol, $dataStart];
  }

  /**
   * 各列のうち、勘定科目に最も多く一致する列のインデックスを返す。
   */
  protected function inferLabelColumn(array $dataRows): ?int {
    $counts = [];
    foreach ($dataRows as $row) {
      foreach ($row as $idx => $cell) {
        if (AccountMap::resolve((string) $cell) !== NULL) {
          $counts[$idx] = ($counts[$idx] ?? 0) + 1;
        }
      }
    }
    if (!$counts) {
      return NULL;
    }
    arsort($counts);
    return array_key_first($counts);
  }

  /**
   * 数値が最も多い列を金額列として返す（科目列・年度列は除外）。
   */
  protected function inferAmountColumn(array $dataRows, ?int $labelCol, ?int $yearCol): ?int {
    $counts = [];
    foreach ($dataRows as $row) {
      foreach ($row as $idx => $cell) {
        if ($idx === $labelCol || $idx === $yearCol) {
          continue;
        }
        if (NumberUtil::parse((string) $cell) !== NULL) {
          $counts[$idx] = ($counts[$idx] ?? 0) + 1;
        }
      }
    }
    if (!$counts) {
      return NULL;
    }
    // 数値件数が最多、同数なら右側の列を優先。
    $max = max($counts);
    $candidates = array_keys($counts, $max);
    return max($candidates);
  }

  /**
   * 値が全て西暦(1900〜2100の整数)の列を年度列として推定する。
   */
  protected function inferYearColumn(array $dataRows): ?int {
    $total = [];
    $yearish = [];
    foreach ($dataRows as $row) {
      foreach ($row as $idx => $cell) {
        $v = NumberUtil::parse((string) $cell);
        if ($v === NULL) {
          continue;
        }
        $total[$idx] = ($total[$idx] ?? 0) + 1;
        if ($v >= 1900 && $v <= 2100 && floor($v) == $v) {
          $yearish[$idx] = ($yearish[$idx] ?? 0) + 1;
        }
      }
    }
    foreach ($total as $idx => $count) {
      // その列の数値がほぼ全て西暦の範囲なら年度列とみなす。
      if ($count >= 2 && ($yearish[$idx] ?? 0) === $count) {
        return $idx;
      }
    }
    return NULL;
  }

  /**
   * 値が概ね BS/PL/CF の列を諸表区分列として推定する。
   */
  protected function inferStatementColumn(array $dataRows, array $exclude): ?int {
    $hits = [];
    $total = [];
    foreach ($dataRows as $row) {
      foreach ($row as $idx => $cell) {
        if (in_array($idx, $exclude, TRUE)) {
          continue;
        }
        $c = mb_strtolower(trim((string) $cell));
        if ($c === '') {
          continue;
        }
        $total[$idx] = ($total[$idx] ?? 0) + 1;
        if (preg_match('/^(bs|pl|cf|b\/s|p\/l|c\/f)$/', $c) || preg_match('/(貸借|損益|キャッシュ)/u', $c)) {
          $hits[$idx] = ($hits[$idx] ?? 0) + 1;
        }
      }
    }
    foreach ($hits as $idx => $count) {
      if ($count >= 2 && $count >= ($total[$idx] ?? 0) * 0.5) {
        return $idx;
      }
    }
    return NULL;
  }

  /**
   * ヘッダからセクション列を判定する。
   */
  protected function detectSectionColumn(array $header, array $exclude): ?int {
    foreach ($header as $idx => $cell) {
      if (in_array($idx, $exclude, TRUE)) {
        continue;
      }
      $n = AccountMap::normalize((string) $cell);
      if ($this->matchesAny($n, ['section', 'セクション', '分類', '中分類', '区分', 'category', 'group'])) {
        return $idx;
      }
    }
    return NULL;
  }

  /**
   * 金額見出しから単位（円換算倍率）を推定する。
   */
  protected function detectUnit(string $header): ?int {
    $h = mb_strtolower($header);
    if (str_contains($h, '百万') || str_contains($h, 'million') || str_contains($h, 'mn')) {
      return 1000000;
    }
    if (str_contains($h, '千円') || str_contains($h, 'thousand') || str_contains($h, 'thousands')) {
      return 1000;
    }
    if (str_contains($h, '円') || str_contains($h, 'yen')) {
      return 1;
    }
    return NULL;
  }

  /**
   * 単位ラベル。
   */
  protected function unitLabel(int $unit): string {
    return [1 => '円', 1000 => '千円', 1000000 => '百万円'][$unit] ?? (string) $unit;
  }

  /**
   * 正規化済み文字列がキーワードのいずれかを含むか。
   */
  protected function matchesAny(string $needleHaystack, array $keywords): bool {
    foreach ($keywords as $kw) {
      $kw = AccountMap::normalize($kw);
      if ($kw !== '' && str_contains($needleHaystack, $kw)) {
        return TRUE;
      }
    }
    return FALSE;
  }

}
