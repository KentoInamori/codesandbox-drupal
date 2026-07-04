<?php

namespace Drupal\fin_analysis\Parser;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\fin_analysis\AccountMap;
use Drupal\fin_analysis\NumberUtil;
use Smalot\PdfParser\Parser as SmalotParser;

/**
 * PDF形式の財務諸表パーサ（smalot/pdfparser 利用）。
 *
 * PDFからテキストを抽出し、各行で「科目名 + 数値」を探す。
 * 多くの決算書は「前期 / 当期」の2列構成のため、行の最後（右側）の
 * 数値を当期値として採用する。様式により精度は変動するため、
 * 取込後の確認画面で人手修正できることを前提とする。
 */
class PdfParser {

  /**
   * The logger factory.
   *
   * @var \Drupal\Core\Logger\LoggerChannelFactoryInterface
   */
  protected $loggerFactory;

  /**
   * Constructs the PDF parser.
   */
  public function __construct(LoggerChannelFactoryInterface $logger_factory) {
    $this->loggerFactory = $logger_factory;
  }

  /**
   * ファイルパスを解析する。
   */
  public function parseFile(string $path): ParseResult {
    $result = new ParseResult();
    if (!is_readable($path)) {
      $result->log[] = '✗ PDFを読み込めませんでした: ' . $path;
      return $result;
    }

    try {
      $parser = new SmalotParser();
      $pdf = $parser->parseFile($path);
      $text = $pdf->getText();
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('fin_analysis')->error('PDF parse error: @msg', ['@msg' => $e->getMessage()]);
      $result->log[] = '✗ PDF解析エラー: ' . $e->getMessage();
      return $result;
    }

    return $this->parseText($text, $result);
  }

  /**
   * 抽出済みテキストを行単位で解析する。
   */
  public function parseText(string $text, ?ParseResult $result = NULL): ParseResult {
    $result = $result ?: new ParseResult();
    $lines = preg_split('/\r\n|\r|\n/', $text);

    foreach ($lines as $line) {
      $line = trim($line);
      if ($line === '') {
        continue;
      }
      // 行から数値トークンを全て抽出（カンマ区切り・△▲・括弧負数に対応）。
      preg_match_all('/[（(]?[△▲−-]?[0-9０-９][0-9０-９,，.]*[)）]?/u', $line, $m);
      $numbers = $m[0] ?? [];
      if (empty($numbers)) {
        continue;
      }
      // ラベル部 = 行頭から最初の数値が現れる前まで。
      $firstNum = $numbers[0];
      $pos = mb_strpos($line, $firstNum);
      $label = $pos !== FALSE ? mb_substr($line, 0, $pos) : $line;
      $label = trim($label);
      if ($label === '') {
        continue;
      }

      // 当期値 = 行の最後（右端）の数値を採用。
      $value = NumberUtil::parse((string) end($numbers));
      if ($value === NULL) {
        continue;
      }
      $match = AccountMap::resolveDetailed($label);
      // 勘定科目に解決しない行は、ノイズ（タイトル・年度・単位注記等）なら除外。
      if ($match === NULL) {
        if (AccountMap::isNoiseLabel($label)) {
          continue;
        }
        // 西暦らしき値で、ラベルに年/期/FYを含む場合は年度行として除外。
        if ($value >= 1900 && $value <= 2100 && floor($value) == $value
          && preg_match('/(年|期|fy|令和|平成|昭和)/iu', $label)) {
          continue;
        }
      }
      if ($match !== NULL) {
        $priority = AccountMap::matchPriority($label, $match['exact']);
        $result->set($match['key'], $value, $label, $priority);
      }
      // 明細行として保持（諸表区分は科目名から推定）。
      $stmt = AccountMap::classifyStatement('', $match['key'] ?? NULL, $label);
      $result->addLineItem($stmt, '', $label, $value);
    }

    $result->log[] = sprintf('PDF解析完了: 指標用 %d 科目 / 明細 %d 行を取得', $result->count(), count($result->lineItems));
    return $result;
  }

}
