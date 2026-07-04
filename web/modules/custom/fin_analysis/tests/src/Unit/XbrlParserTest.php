<?php

namespace Drupal\Tests\fin_analysis\Unit;

use Drupal\fin_analysis\Parser\XbrlParser;
use Drupal\Tests\UnitTestCase;

/**
 * XbrlParser の XBRL 解析テスト。
 *
 * @coversDefaultClass \Drupal\fin_analysis\Parser\XbrlParser
 * @group fin_analysis
 */
class XbrlParserTest extends UnitTestCase {

  /**
   * 当期コンテキストの jppfs_cor 要素を内部キーへ抽出する。
   *
   * @covers ::parseString
   */
  public function testParseString(): void {
    $xbrl = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<xbrli:xbrl xmlns:xbrli="http://www.xbrl.org/2003/instance"
            xmlns:jppfs_cor="http://disclosure.edinet-fsa.go.jp/taxonomy/jppfs/2023-12-01/jppfs_cor">
  <jppfs_cor:NetSales contextRef="CurrentYearDuration" unitRef="JPY" decimals="-6">510000000000</jppfs_cor:NetSales>
  <jppfs_cor:NetSales contextRef="Prior1YearDuration" unitRef="JPY" decimals="-6">480000000000</jppfs_cor:NetSales>
  <jppfs_cor:OperatingIncome contextRef="CurrentYearDuration" unitRef="JPY" decimals="-6">72000000000</jppfs_cor:OperatingIncome>
  <jppfs_cor:ProfitLossAttributableToOwnersOfParent contextRef="CurrentYearDuration" unitRef="JPY" decimals="-6">47000000000</jppfs_cor:ProfitLossAttributableToOwnersOfParent>
  <jppfs_cor:Assets contextRef="CurrentYearInstant" unitRef="JPY" decimals="-6">352000000000</jppfs_cor:Assets>
</xbrli:xbrl>
XML;

    $result = (new XbrlParser())->parseString($xbrl);

    // 当期の値を採用（前期 480,000,000,000 ではなく当期 510,000,000,000）。
    $this->assertSame(510000000000.0, $result->values['revenue']);
    $this->assertSame(72000000000.0, $result->values['operating_income']);
    $this->assertSame(47000000000.0, $result->values['net_income']);
    $this->assertSame(352000000000.0, $result->values['total_assets']);

    // XBRL は円単位。
    $this->assertSame(1, $result->detectedUnit);
    // 採用4科目ぶんの明細。
    $this->assertCount(4, $result->lineItems);
  }

  /**
   * 不正な XML は空の結果を返す（例外を投げない）。
   *
   * @covers ::parseString
   */
  public function testInvalidXml(): void {
    $result = (new XbrlParser())->parseString('これはXMLではありません');
    $this->assertSame(0, $result->count());
  }

}
