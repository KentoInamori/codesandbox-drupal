<?php

namespace Drupal\Tests\fin_analysis\Unit;

use Drupal\fin_analysis\SvgChart;
use Drupal\Tests\UnitTestCase;

/**
 * SvgChart のインライン SVG 生成テスト。
 *
 * @coversDefaultClass \Drupal\fin_analysis\SvgChart
 * @group fin_analysis
 */
class SvgChartTest extends UnitTestCase {

  /**
   * 折れ線グラフが SVG 要素・凡例・X軸ラベルを含む。
   *
   * @covers ::lineChart
   */
  public function testLineChart(): void {
    $series = [
      ['label' => 'ROE', 'color' => '#2f6fed', 'values' => [10.0, 12.0, NULL, 15.0]],
      ['label' => 'ROA', 'color' => '#15803d', 'values' => [5.0, 6.0, 7.0, 8.0]],
    ];
    $svg = (new SvgChart())->lineChart($series, [2023, 2024, 2025, 2026], ['title' => '推移', 'unit' => '%']);

    $this->assertStringContainsString('<svg', $svg);
    $this->assertStringContainsString('</svg>', $svg);
    // 2系列ぶんの折れ線。
    $this->assertSame(2, substr_count($svg, '<polyline'));
    // 凡例ラベル・タイトル・X軸ラベル。
    $this->assertStringContainsString('ROE', $svg);
    $this->assertStringContainsString('推移', $svg);
    $this->assertStringContainsString('2026', $svg);
    // % 軸ラベル。
    $this->assertStringContainsString('%', $svg);
  }

  /**
   * 棒グラフが矩形を含む。
   *
   * @covers ::barChart
   */
  public function testBarChart(): void {
    $svg = (new SvgChart())->barChart([100.0, 200.0, 150.0], [2024, 2025, 2026], ['title' => '売上高', 'unit' => '百万円']);
    $this->assertStringContainsString('<svg', $svg);
    // 3本のバー（バー色で数える。背景の白 rect は別色）。
    $this->assertSame(3, substr_count($svg, 'fill="#2f6fed"'));
  }

  /**
   * 全て NULL でも例外なく SVG を返す。
   *
   * @covers ::lineChart
   */
  public function testAllNull(): void {
    $svg = (new SvgChart())->lineChart([['label' => 'X', 'color' => '#000', 'values' => [NULL, NULL]]], [2024, 2025], []);
    $this->assertStringContainsString('<svg', $svg);
    // 描画点が無いので polyline は出ない。
    $this->assertStringNotContainsString('<polyline', $svg);
  }

}
