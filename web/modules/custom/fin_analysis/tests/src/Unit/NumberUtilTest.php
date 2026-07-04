<?php

namespace Drupal\Tests\fin_analysis\Unit;

use Drupal\fin_analysis\NumberUtil;
use Drupal\Tests\UnitTestCase;

/**
 * NumberUtil の数値正規化テスト。
 *
 * @coversDefaultClass \Drupal\fin_analysis\NumberUtil
 * @group fin_analysis
 */
class NumberUtilTest extends UnitTestCase {

  /**
   * @covers ::parse
   * @dataProvider parseProvider
   */
  public function testParse(string $input, ?float $expected): void {
    $this->assertSame($expected, NumberUtil::parse($input));
  }

  /**
   * データプロバイダ。
   */
  public static function parseProvider(): array {
    return [
      'カンマ区切り' => ['1,234,567', 1234567.0],
      '全角カンマ' => ['1，000', 1000.0],
      '三角マイナス' => ['△123', -123.0],
      '黒三角マイナス' => ['▲1,000', -1000.0],
      '半角括弧は負数' => ['(500)', -500.0],
      '全角括弧は負数' => ['（500）', -500.0],
      '全角数字' => ['１２３', 123.0],
      'ハイフン負数' => ['-45', -45.0],
      '通貨記号除去' => ['1,234円', 1234.0],
      '小数' => ['123.45', 123.45],
      'ゼロ' => ['0', 0.0],
      '空文字はNULL' => ['', NULL],
      '非数値はNULL' => ['abc', NULL],
      'ハイフンのみはNULL' => ['-', NULL],
      'ドットのみはNULL' => ['.', NULL],
    ];
  }

}
