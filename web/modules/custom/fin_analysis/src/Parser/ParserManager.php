<?php

namespace Drupal\fin_analysis\Parser;

/**
 * 拡張子に応じて適切なパーサに振り分けるマネージャ。
 */
class ParserManager {

  /**
   * The CSV parser.
   *
   * @var \Drupal\fin_analysis\Parser\CsvParser
   */
  protected $csvParser;

  /**
   * The PDF parser.
   *
   * @var \Drupal\fin_analysis\Parser\PdfParser
   */
  protected $pdfParser;

  /**
   * The XBRL parser.
   *
   * @var \Drupal\fin_analysis\Parser\XbrlParser
   */
  protected $xbrlParser;

  /**
   * Constructs the manager.
   */
  public function __construct(CsvParser $csv_parser, PdfParser $pdf_parser, XbrlParser $xbrl_parser) {
    $this->csvParser = $csv_parser;
    $this->pdfParser = $pdf_parser;
    $this->xbrlParser = $xbrl_parser;
  }

  /**
   * ファイルを解析する。拡張子で CSV/PDF/XBRL を判定。
   */
  public function parse(string $path, string $filename): ParseResult {
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    return match ($ext) {
      'pdf' => $this->pdfParser->parseFile($path),
      'csv', 'txt' => $this->csvParser->parseFile($path),
      'xbrl', 'xml', 'zip' => $this->xbrlParser->parseFile($path),
      default => $this->fallback($path, $filename),
    };
  }

  /**
   * 拡張子不明時のフォールバック（CSVとして試行）。
   */
  protected function fallback(string $path, string $filename): ParseResult {
    $result = $this->csvParser->parseFile($path);
    $result->log[] = '※ 未知の拡張子のためCSVとして解析しました: ' . $filename;
    return $result;
  }

}
