<?php

namespace Drupal\Tests\fin_analysis\Kernel;

use Drupal\fin_analysis\Entity\Company;
use Drupal\fin_analysis\Entity\FinStatement;
use Drupal\KernelTests\KernelTestBase;

/**
 * IndustryBenchmark の同業種平均テスト。
 *
 * @coversDefaultClass \Drupal\fin_analysis\IndustryBenchmark
 * @group fin_analysis
 */
class IndustryBenchmarkTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'file', 'fin_analysis'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('fin_company');
    $this->installEntitySchema('fin_statement');
  }

  /**
   * 同業種2社の平均を算出し、自社除外・別業種除外も効く。
   *
   * @covers ::averageMetrics
   */
  public function testAverage(): void {
    $a = $this->makeCompanyWithStatement('A社', '小売', 2025, 1000, 100, 2000);
    $b = $this->makeCompanyWithStatement('B社', '小売', 2025, 2000, 400, 4000);
    // 別業種はノイズ。
    $this->makeCompanyWithStatement('C社', '製造', 2025, 500, 5, 1000);

    /** @var \Drupal\fin_analysis\IndustryBenchmark $bm */
    $bm = $this->container->get('fin_analysis.industry_benchmark');

    // 小売2社の平均: ROA=(5+10)/2=7.5、当期純利益率=(10+20)/2=15。
    $avg = $bm->averageMetrics('小売', 2025);
    $this->assertSame(2, $avg['count']);
    $this->assertEqualsWithDelta(7.5, $avg['metrics']['roa'], 0.001);
    $this->assertEqualsWithDelta(15.0, $avg['metrics']['net_margin'], 0.001);

    // 自社(A)を除外すると B のみ → ROA=10。
    $avgExcl = $bm->averageMetrics('小売', 2025, (int) $a->id());
    $this->assertSame(1, $avgExcl['count']);
    $this->assertEqualsWithDelta(10.0, $avgExcl['metrics']['roa'], 0.001);

    // 該当業種が無ければ NULL。
    $this->assertNull($bm->averageMetrics('存在しない業種', 2025));
  }

  /**
   * industry を持つ会社＋1年度の財務諸表を作る。
   */
  protected function makeCompanyWithStatement(string $name, string $industry, int $year, float $revenue, float $netIncome, float $assets): Company {
    $c = Company::create(['name' => $name, 'industry' => $industry]);
    $c->save();
    FinStatement::create([
      'company' => $c->id(),
      'fiscal_year' => $year,
      'unit' => 1,
      'revenue' => $revenue,
      'net_income' => $netIncome,
      'total_assets' => $assets,
    ])->save();
    return $c;
  }

}
