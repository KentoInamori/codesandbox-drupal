<?php

namespace Drupal\Tests\fin_analysis\Unit;

use Drupal\fin_analysis\AccountMap;
use Drupal\Tests\UnitTestCase;

/**
 * AccountMap の科目解決テスト。
 *
 * @coversDefaultClass \Drupal\fin_analysis\AccountMap
 * @group fin_analysis
 */
class AccountMapTest extends UnitTestCase {

  /**
   * @covers ::normalize
   */
  public function testNormalize(): void {
    $this->assertSame('売上高', AccountMap::normalize('売上 高'));
    $this->assertSame('売上高', AccountMap::normalize('　売上　高　'));
    $this->assertSame('netsales', AccountMap::normalize('Net Sales'));
    $this->assertSame('現金預金', AccountMap::normalize('現金・預金'));
  }

  /**
   * @covers ::resolve
   * @covers ::resolveDetailed
   * @dataProvider resolveProvider
   */
  public function testResolve(string $label, ?string $expectedKey): void {
    $this->assertSame($expectedKey, AccountMap::resolve($label));
  }

  /**
   * データプロバイダ。
   */
  public static function resolveProvider(): array {
    return [
      '売上高' => ['売上高', 'revenue'],
      '資産合計' => ['資産合計', 'total_assets'],
      '別名: 総資産' => ['総資産', 'total_assets'],
      '長い正式名称' => ['親会社株主に帰属する当期純利益', 'net_income'],
      '自己資本' => ['自己資本', 'equity'],
      '英語' => ['Operating Income', 'operating_income'],
      '未知の科目' => ['存在しない科目xyz', NULL],
      '短すぎる語は暴発しない' => ['円', NULL],
    ];
  }

  /**
   * @covers ::resolveDetailed
   */
  public function testResolveDetailedExactness(): void {
    $exact = AccountMap::resolveDetailed('売上高');
    $this->assertSame('revenue', $exact['key']);
    $this->assertTrue($exact['exact']);
  }

  /**
   * @covers ::matchPriority
   */
  public function testMatchPriority(): void {
    // 完全一致 + 「合計」で高優先度。
    $this->assertSame(15, AccountMap::matchPriority('資産合計', TRUE));
    // 部分一致のみ。
    $this->assertSame(0, AccountMap::matchPriority('資産の部', FALSE));
    // 内訳・派生行は減点。
    $this->assertSame(-5, AccountMap::matchPriority('その他資産', FALSE));
  }

  /**
   * @covers ::classifyStatement
   */
  public function testClassifyStatement(): void {
    // ヒント優先。
    $this->assertSame('bs', AccountMap::classifyStatement('BS', NULL, 'なんとか'));
    $this->assertSame('pl', AccountMap::classifyStatement('損益計算書', NULL, 'なんとか'));
    // 正規キーから判定。
    $this->assertSame('pl', AccountMap::classifyStatement('', 'revenue', '売上高'));
    // 科目名キーワードから推定。
    $this->assertSame('cf', AccountMap::classifyStatement('', NULL, '営業活動によるキャッシュ・フロー'));
    $this->assertSame('bs', AccountMap::classifyStatement('', NULL, '長期借入金'));
    $this->assertSame('other', AccountMap::classifyStatement('', NULL, '不明な行'));
  }

  /**
   * @covers ::isNoiseLabel
   */
  public function testIsNoiseLabel(): void {
    $this->assertTrue(AccountMap::isNoiseLabel('単位：百万円'));
    $this->assertTrue(AccountMap::isNoiseLabel('第2四半期'));
    $this->assertTrue(AccountMap::isNoiseLabel(''));
    // 本物の科目はノイズ扱いしない。
    $this->assertFalse(AccountMap::isNoiseLabel('売上高'));
    $this->assertFalse(AccountMap::isNoiseLabel('株主資本合計'));
  }

  /**
   * @covers ::byStatement
   */
  public function testByStatement(): void {
    $groups = AccountMap::byStatement();
    $this->assertArrayHasKey('bs', $groups);
    $this->assertArrayHasKey('pl', $groups);
    $this->assertArrayHasKey('cf', $groups);
    $this->assertArrayHasKey('revenue', $groups['pl']);
    $this->assertArrayHasKey('total_assets', $groups['bs']);
    $this->assertArrayHasKey('operating_cf', $groups['cf']);
  }

}
