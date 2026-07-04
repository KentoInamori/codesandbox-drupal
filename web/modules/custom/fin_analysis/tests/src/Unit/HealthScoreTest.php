<?php

namespace Drupal\Tests\fin_analysis\Unit;

use Drupal\fin_analysis\HealthScore;
use Drupal\Tests\UnitTestCase;

/**
 * HealthScore の総合評価テスト。
 *
 * @coversDefaultClass \Drupal\fin_analysis\HealthScore
 * @group fin_analysis
 */
class HealthScoreTest extends UnitTestCase {

  /**
   * 合成レポートから score/grade/コメントを算出する。
   *
   * @covers ::evaluate
   */
  public function testEvaluate(): void {
    $report = [
      'profitability' => [
        'label' => '収益性',
        'metrics' => [
          $this->metric('roa', 'ROA', 'good', '良好'),
          $this->metric('roe', 'ROE', 'bad', '注意'),
          // assessment なしは集計対象外。
          ['key' => 'gross_margin', 'label' => '売上総利益率', 'value' => 30, 'unit' => '%', 'formula' => '', 'assessment' => NULL],
        ],
      ],
      'safety' => [
        'label' => '安全性',
        'metrics' => [
          $this->metric('current_ratio', '流動比率', 'warn', '普通'),
        ],
      ],
    ];

    $eval = (new HealthScore())->evaluate($report);

    // good=2, warn=1, bad=0 → 3点 / (3件×2) = 50点。
    $this->assertSame(50, $eval['score']);
    $this->assertSame('C', $eval['grade']);
    $this->assertSame(['good' => 1, 'warn' => 1, 'bad' => 1], $eval['counts']);

    // コメントは bad が先頭、warn が後。bad は具体文言。
    $this->assertCount(2, $eval['comments']);
    $this->assertStringContainsString('ROE', $eval['comments'][0]);
    $this->assertStringContainsString('流動比率', $eval['comments'][1]);

    // 良好点に ROA。
    $this->assertContains('ROA', $eval['positives']);
  }

  /**
   * 評価対象が無いレポートは NULL。
   *
   * @covers ::evaluate
   */
  public function testNoAssessments(): void {
    $report = [
      'x' => ['label' => 'X', 'metrics' => [
        ['key' => 'a', 'label' => 'A', 'value' => 1, 'unit' => '%', 'formula' => '', 'assessment' => NULL],
      ]],
    ];
    $this->assertNull((new HealthScore())->evaluate($report));
  }

  /**
   * 全指標が good なら満点で A。
   *
   * @covers ::evaluate
   */
  public function testAllGood(): void {
    $report = ['p' => ['label' => 'P', 'metrics' => [
      $this->metric('roa', 'ROA', 'good', '良好'),
      $this->metric('roe', 'ROE', 'good', '良好'),
    ]]];
    $eval = (new HealthScore())->evaluate($report);
    $this->assertSame(100, $eval['score']);
    $this->assertSame('A', $eval['grade']);
    $this->assertSame([], $eval['comments']);
  }

  /**
   * テスト用の指標エントリを作る。
   */
  protected function metric(string $key, string $label, string $level, string $text): array {
    return [
      'key' => $key,
      'label' => $label,
      'value' => 1,
      'unit' => '%',
      'formula' => '',
      'assessment' => ['level' => $level, 'text' => $text],
    ];
  }

}
