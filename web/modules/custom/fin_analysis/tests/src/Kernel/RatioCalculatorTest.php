<?php

namespace Drupal\Tests\fin_analysis\Kernel;

use Drupal\fin_analysis\Entity\Company;
use Drupal\fin_analysis\Entity\FinStatement;
use Drupal\KernelTests\KernelTestBase;

/**
 * RatioCalculator の指標計算テスト（実エンティティを使用）。
 *
 * @coversDefaultClass \Drupal\fin_analysis\RatioCalculator
 * @group fin_analysis
 */
class RatioCalculatorTest extends KernelTestBase {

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
   * 収益性・安全性の指標を正しく計算する。
   */
  public function testProfitabilityAndSafety(): void {
    $company = Company::create(['name' => 'テスト商事']);
    $company->save();
    $s = FinStatement::create([
      'company' => $company->id(),
      'fiscal_year' => 2024,
      'unit' => 1,
      'revenue' => 1000,
      'gross_profit' => 400,
      'operating_income' => 150,
      'net_income' => 100,
      'total_assets' => 2000,
      'equity' => 800,
      'current_assets' => 600,
      'current_liabilities' => 300,
      'total_liabilities' => 1200,
    ]);
    $s->save();

    $calc = $this->container->get('fin_analysis.ratio_calculator');
    $report = $calc->calculate($s);

    $prof = $this->indexByKey($report['profitability']['metrics']);
    $this->assertEqualsWithDelta(5.0, $prof['roa']['value'], 0.001);
    $this->assertEqualsWithDelta(12.5, $prof['roe']['value'], 0.001);
    $this->assertEqualsWithDelta(15.0, $prof['operating_margin']['value'], 0.001);
    $this->assertEqualsWithDelta(40.0, $prof['gross_margin']['value'], 0.001);

    $safety = $this->indexByKey($report['safety']['metrics']);
    $this->assertEqualsWithDelta(200.0, $safety['current_ratio']['value'], 0.001);
    $this->assertEqualsWithDelta(40.0, $safety['equity_ratio']['value'], 0.001);
    // 流動比率200%は良好判定。
    $this->assertSame('good', $safety['current_ratio']['assessment']['level']);
  }

  /**
   * 前期がある場合のみ成長率を計算する。
   */
  public function testGrowth(): void {
    $company = Company::create(['name' => 'テスト商事']);
    $company->save();
    $prev = FinStatement::create([
      'company' => $company->id(),
      'fiscal_year' => 2023,
      'unit' => 1,
      'revenue' => 800,
    ]);
    $prev->save();
    $cur = FinStatement::create([
      'company' => $company->id(),
      'fiscal_year' => 2024,
      'unit' => 1,
      'revenue' => 1000,
    ]);
    $cur->save();

    $calc = $this->container->get('fin_analysis.ratio_calculator');

    // 前期なし → 成長性は空。
    $this->assertSame([], $calc->calculate($cur)['growth']['metrics']);

    // 前期あり → 売上成長率 25%。
    $growth = $this->indexByKey($calc->calculate($cur, $prev)['growth']['metrics']);
    $this->assertEqualsWithDelta(25.0, $growth['revenue_growth']['value'], 0.001);
  }

  /**
   * 金額単位（百万円など）が円換算されて計算に反映される。
   */
  public function testUnitConversion(): void {
    $company = Company::create(['name' => 'X']);
    $company->save();
    $s = FinStatement::create([
      'company' => $company->id(),
      'fiscal_year' => 2024,
      'unit' => 1000000,
      'revenue' => 1,
      'net_income' => 1,
      'total_assets' => 2,
    ]);
    $s->save();

    // amount() は円換算する。
    $this->assertSame(1000000.0, $s->amount('revenue'));

    // 単位は比率計算では相殺される（ROA = 1/2 = 50%）。
    $calc = $this->container->get('fin_analysis.ratio_calculator');
    $prof = $this->indexByKey($calc->calculate($s)['profitability']['metrics']);
    $this->assertEqualsWithDelta(50.0, $prof['roa']['value'], 0.001);
  }

  /**
   * 指標配列を key で引けるようにする。
   */
  protected function indexByKey(array $metrics): array {
    $out = [];
    foreach ($metrics as $m) {
      $out[$m['key']] = $m;
    }
    return $out;
  }

}
