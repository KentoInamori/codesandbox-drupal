<?php

namespace Drupal\Tests\fin_analysis\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\fin_analysis\Entity\Company;
use Drupal\fin_analysis\Entity\FinStatement;
use Drupal\fin_analysis\Form\FinStatementEditForm;
use Drupal\KernelTests\KernelTestBase;

/**
 * 財務諸表編集フォームのテスト。
 *
 * @coversDefaultClass \Drupal\fin_analysis\Form\FinStatementEditForm
 * @group fin_analysis
 */
class FinStatementEditTest extends KernelTestBase {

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
   * 編集で金額変更・科目削除が保存され、勘定科目キーが再解決される。
   *
   * @covers ::submitForm
   */
  public function testEditResolvesAndClears(): void {
    $company = Company::create(['name' => 'テスト商事']);
    $company->save();
    $s = FinStatement::create([
      'company' => $company->id(),
      'fiscal_year' => 2025,
      'unit' => 1,
      'revenue' => 1000,
      'net_income' => 100,
    ]);
    $s->setLineItems([
      ['s' => 'pl', 'sec' => '', 'item' => '売上高', 'amt' => 1000],
      ['s' => 'pl', 'sec' => '', 'item' => '当期純利益', 'amt' => 100],
    ]);
    $s->save();

    // 編集: 売上高を 2000 に変更、資産合計を追加、純利益の行は削除。
    $editForm = FinStatementEditForm::create($this->container);
    $ref = new \ReflectionProperty(FinStatementEditForm::class, 'statement');
    $ref->setAccessible(TRUE);
    $ref->setValue($editForm, $s);

    $formState = new FormState();
    $formState->setValue('company_id', $company->id());
    $formState->setValue('fiscal_year', 2025);
    $formState->setValue('period_label', '2025年3月期');
    $formState->setValue('unit', 1);
    $formState->setValue('items', [
      ['s' => 'pl', 'sec' => '', 'item' => '売上高', 'amt' => '2000'],
      ['s' => 'bs', 'sec' => '', 'item' => '資産合計', 'amt' => '5000'],
    ]);
    $form = [];
    $editForm->submitForm($form, $formState);

    $updated = FinStatement::load($s->id());
    // 変更・追加が反映される。
    $this->assertSame(2000.0, $updated->amount('revenue'));
    $this->assertSame(5000.0, $updated->amount('total_assets'));
    // 削除された科目のキーはクリアされる。
    $this->assertNull($updated->amount('net_income'));
    // 明細も更新。
    $this->assertCount(2, $updated->getLineItems());
    $this->assertSame('2025年3月期', $updated->get('period_label')->value);
  }

}
