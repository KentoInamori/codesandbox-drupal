<?php

namespace Drupal\Tests\fin_analysis\Unit;

use Drupal\fin_analysis\Parser\CsvParser;
use Drupal\Tests\UnitTestCase;

/**
 * CsvParser の CSV 解析テスト（parseString は純粋ロジック）。
 *
 * @coversDefaultClass \Drupal\fin_analysis\Parser\CsvParser
 * @group fin_analysis
 */
class CsvParserTest extends UnitTestCase {

  /**
   * 「科目, 金額」2列形式を解析できる。
   *
   * @covers ::parseString
   */
  public function testTwoColumn(): void {
    $csv = "科目,金額\n売上高,510000\n売上原価,320000\n資産合計,352000\n";
    $result = (new CsvParser())->parseString($csv);

    $this->assertSame(510000.0, $result->values['revenue']);
    $this->assertSame(320000.0, $result->values['cogs']);
    $this->assertSame(352000.0, $result->values['total_assets']);
    $this->assertCount(3, $result->lineItems);
    // 諸表区分が科目から推定される。
    $this->assertSame('pl', $result->lineItems[0]['s']);
    $this->assertSame('bs', $result->lineItems[2]['s']);
    // 単位注記がないので未検出。
    $this->assertNull($result->detectedUnit);
  }

  /**
   * 金額見出しの単位注記から単位を推定する。
   *
   * @covers ::parseString
   * @covers ::detectUnit
   */
  public function testUnitDetection(): void {
    $csv = "科目,金額(百万円)\n売上高,510\n";
    $result = (new CsvParser())->parseString($csv);

    $this->assertSame(1000000, $result->detectedUnit);
    // パーサは生値を保持し、単位換算はエンティティ側で行う。
    $this->assertSame(510.0, $result->values['revenue']);
  }

  /**
   * ヘッダ付き多列形式（諸表区分・年度あり）を解析できる。
   *
   * @covers ::parseString
   */
  public function testMultiColumnWithYear(): void {
    $csv = "statement,item,amount,year\n"
      . "BS,資産合計,352000,2024\n"
      . "PL,売上高,510000,2024\n";
    $result = (new CsvParser())->parseString($csv);

    // 年度列(2024)は金額と誤認しない。
    $this->assertSame(510000.0, $result->values['revenue']);
    $this->assertSame(352000.0, $result->values['total_assets']);
    $this->assertCount(2, $result->lineItems);
  }

  /**
   * 数値が全くない CSV は科目を認識しない。
   *
   * @covers ::parseString
   */
  public function testEmptyData(): void {
    $result = (new CsvParser())->parseString("見出しだけ\n");
    $this->assertSame(0, $result->count());
  }

}
