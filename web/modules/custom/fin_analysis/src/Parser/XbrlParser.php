<?php

namespace Drupal\fin_analysis\Parser;

use Drupal\fin_analysis\AccountMap;
use Drupal\fin_analysis\NumberUtil;

/**
 * XBRL（EDINET 提出書類）形式の財務諸表パーサ。
 *
 * XBRL インスタンス（.xbrl / .xml）または提出 ZIP を受け取り、当期コンテキスト
 * の jppfs_cor 系ファクトを抽出して内部キーへマッピングする。
 * EDINET 日本基準（jppfs）のコア要素を対象とした MVP。取れない科目は取込後の
 * 確認画面で手修正する前提。
 */
class XbrlParser {

  /**
   * XBRL 要素の localName → 内部キー の対応表。
   */
  const ELEMENT_MAP = [
    'NetSales' => 'revenue',
    'OperatingRevenue1' => 'revenue',
    'CostOfSales' => 'cogs',
    'GrossProfit' => 'gross_profit',
    'OperatingIncome' => 'operating_income',
    'OrdinaryIncome' => 'ordinary_income',
    'ProfitLossAttributableToOwnersOfParent' => 'net_income',
    'ProfitLoss' => 'net_income',
    'Assets' => 'total_assets',
    'CurrentAssets' => 'current_assets',
    'NoncurrentAssets' => 'fixed_assets',
    'CashAndDeposits' => 'cash',
    'NotesAndAccountsReceivableTrade' => 'receivables',
    'Inventories' => 'inventory',
    'Liabilities' => 'total_liabilities',
    'CurrentLiabilities' => 'current_liabilities',
    'NoncurrentLiabilities' => 'fixed_liabilities',
    'NetAssets' => 'net_assets',
    'ShareholdersEquity' => 'equity',
    'NetCashProvidedByUsedInOperatingActivities' => 'operating_cf',
    'NetCashProvidedByUsedInInvestingActivities' => 'investing_cf',
    'NetCashProvidedByUsedInFinancingActivities' => 'financing_cf',
    'InterestExpenses' => 'interest_expense',
  ];

  /**
   * 同一キーに複数要素が該当する場合の、要素固有の優先度加点。
   */
  const ELEMENT_BONUS = [
    'ProfitLossAttributableToOwnersOfParent' => 5,
    'NetSales' => 5,
  ];

  /**
   * ファイルパスを解析する（ZIP はマジックバイトで判定）。
   */
  public function parseFile(string $path): ParseResult {
    $result = new ParseResult();
    if (!is_readable($path)) {
      $result->log[] = '✗ ファイルを読み込めませんでした: ' . $path;
      return $result;
    }
    $raw = file_get_contents($path);
    if (substr($raw, 0, 2) === 'PK') {
      $content = $this->extractInstanceFromZip($path, $result);
      if ($content === NULL) {
        return $result;
      }
    }
    else {
      $content = $raw;
    }
    return $this->parseString($content, $result);
  }

  /**
   * XBRL インスタンス文字列を解析する。
   */
  public function parseString(string $content, ?ParseResult $result = NULL): ParseResult {
    $result = $result ?: new ParseResult();
    // XBRL は円単位の実数（取込側の単位換算は不要）。
    $result->detectedUnit = 1;

    $dom = new \DOMDocument();
    $prev = libxml_use_internal_errors(TRUE);
    $ok = $dom->loadXML($content);
    libxml_use_internal_errors($prev);
    if (!$ok) {
      $result->log[] = '✗ XBRL（XML）を解析できませんでした。';
      return $result;
    }

    foreach ($dom->getElementsByTagName('*') as $node) {
      $local = $node->localName;
      if (!isset(self::ELEMENT_MAP[$local])) {
        continue;
      }
      $ctx = $node->getAttribute('contextRef');
      $rank = $this->contextRank($ctx);
      if ($rank === 0) {
        // 当期コンテキスト以外（前期・注記セグメント等）は無視。
        continue;
      }
      $value = NumberUtil::parse($node->textContent);
      if ($value === NULL) {
        continue;
      }
      $key = self::ELEMENT_MAP[$local];
      $priority = $rank + (self::ELEMENT_BONUS[$local] ?? 0);
      $result->set($key, $value, $local, $priority);
    }

    // 採用された値から明細行を生成（表示名は AccountMap のラベル）。
    foreach ($result->values as $key => $amt) {
      $label = AccountMap::label($key);
      $stmt = AccountMap::classifyStatement('', $key, $label);
      $result->addLineItem($stmt, '', $label, $amt);
    }

    $result->log[] = sprintf('XBRL解析完了: 指標用 %d 科目 / 明細 %d 行を取得', $result->count(), count($result->lineItems));
    return $result;
  }

  /**
   * コンテキスト参照の当期らしさ（0=対象外, 大きいほど優先）。
   */
  protected function contextRank(string $contextRef): int {
    // 当期のみ対象（前期 Prior1Year 等は除外）。
    if (!str_contains($contextRef, 'CurrentYear')) {
      return 0;
    }
    // 素の当期（連結の主要財務諸表）を最優先、メンバー修飾は次点。
    if ($contextRef === 'CurrentYearDuration' || $contextRef === 'CurrentYearInstant') {
      return 100;
    }
    if (str_starts_with($contextRef, 'CurrentYearDuration') || str_starts_with($contextRef, 'CurrentYearInstant')) {
      return 50;
    }
    return 40;
  }

  /**
   * 提出 ZIP から XBRL インスタンス本文を取り出す。
   */
  protected function extractInstanceFromZip(string $path, ParseResult $result): ?string {
    if (!class_exists('ZipArchive')) {
      $result->log[] = '✗ ZIP を展開できません（ZipArchive 拡張が無効）。';
      return NULL;
    }
    $zip = new \ZipArchive();
    if ($zip->open($path) !== TRUE) {
      $result->log[] = '✗ ZIP を開けませんでした。';
      return NULL;
    }

    $candidates = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $name = $zip->getNameIndex($i);
      if (str_ends_with(strtolower($name), '.xbrl')) {
        // PublicDoc 配下の本表インスタンスを優先。
        $score = str_contains($name, 'PublicDoc') ? 2 : 1;
        // ラベル・マニフェスト等は除外。
        if (preg_match('/(manifest|_lab|_pre|_def|_cal|audit)/i', $name)) {
          $score = 0;
        }
        if ($score > 0) {
          $candidates[$name] = $score;
        }
      }
    }
    if (!$candidates) {
      $zip->close();
      $result->log[] = '✗ ZIP 内に XBRL インスタンス（.xbrl）が見つかりませんでした。';
      return NULL;
    }
    arsort($candidates);
    $target = array_key_first($candidates);
    $content = $zip->getFromName($target);
    $zip->close();

    if ($content === FALSE) {
      $result->log[] = '✗ ZIP 内の ' . $target . ' を読み込めませんでした。';
      return NULL;
    }
    $result->log[] = 'ZIP から抽出: ' . $target;
    return $content;
  }

}
