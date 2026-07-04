<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\fin_analysis\AccountMap;
use Drupal\fin_analysis\Entity\FinStatement;

/**
 * 保存済み財務諸表の編集フォーム。
 *
 * 明細テーブル（StatementItemsTrait）を取込フォームと共有し、既存の
 * line_items を前埋めして修正・保存する。保存時に勘定科目キーを再解決する。
 */
class FinStatementEditForm extends FormBase {

  use StatementItemsTrait;

  /**
   * 編集対象の財務諸表。
   *
   * @var \Drupal\fin_analysis\Entity\FinStatement|null
   */
  protected ?FinStatement $statement = NULL;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'fin_analysis_statement_edit_form';
  }

  /**
   * {@inheritdoc}
   *
   * ルートパラメータ {fin_statement} が第3引数として渡される。
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?FinStatement $fin_statement = NULL) {
    $this->statement = $fin_statement;
    $form['#attached']['library'][] = 'fin_analysis/styles';

    // 初回描画時は既存明細を作業行として読み込む。
    if ($form_state->get('rows') === NULL && $fin_statement) {
      $form_state->set('rows', $this->rowsFromLineItems($fin_statement->getLineItems()));
    }

    $form['meta'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('基本情報'),
    ];
    $form['meta']['company_id'] = [
      '#type' => 'select',
      '#title' => $this->t('会社'),
      '#options' => $this->loadCompanyOptions(),
      '#default_value' => $fin_statement && $fin_statement->getCompany() ? $fin_statement->getCompany()->id() : NULL,
      '#required' => TRUE,
    ];
    $form['meta']['fiscal_year'] = [
      '#type' => 'number',
      '#title' => $this->t('会計年度'),
      '#required' => TRUE,
      '#default_value' => $fin_statement ? $fin_statement->getFiscalYear() : NULL,
      '#min' => 1900,
      '#max' => 2100,
    ];
    $form['meta']['period_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('期間ラベル（任意）'),
      '#size' => 24,
      '#default_value' => $fin_statement ? $fin_statement->get('period_label')->value : '',
    ];
    $form['meta']['unit'] = [
      '#type' => 'select',
      '#title' => $this->t('金額の単位'),
      '#options' => [1 => '円', 1000 => '千円', 1000000 => '百万円'],
      '#default_value' => $fin_statement ? (int) ($fin_statement->get('unit')->value ?: 1) : 1,
      '#description' => $this->t('入力した数値にこの単位を掛けて円換算します。'),
    ];

    $this->buildItemsTable($form, $form_state);

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('更新する'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $statement = $this->statement;
    $resolved = $this->resolveCanonicalValues($this->collectRows($form_state));

    $statement->set('company', $form_state->getValue('company_id'));
    $statement->set('fiscal_year', (int) $form_state->getValue('fiscal_year'));
    $statement->set('period_label', trim((string) $form_state->getValue('period_label')));
    $statement->set('unit', (int) $form_state->getValue('unit'));
    $statement->setLineItems($resolved['lineItems']);

    // 勘定科目キーは全クリアしてから再解決した値を設定する
    // （編集で科目が減った場合に古い値を残さない）。
    foreach (AccountMap::keys() as $key) {
      $statement->set($key, NULL);
    }
    foreach ($resolved['values'] as $key => $v) {
      $statement->set($key, $v);
    }

    $statement->save();
    $this->messenger()->addStatus($this->t('財務諸表を更新しました（@count 科目）。', ['@count' => count($resolved['lineItems'])]));
    $form_state->setRedirect('fin_analysis.statement', ['fin_statement' => $statement->id()]);
  }

  /**
   * 既存の会社を select 用の options 配列で返す。
   */
  protected function loadCompanyOptions(): array {
    $options = [];
    foreach (\Drupal::entityTypeManager()->getStorage('fin_company')->loadMultiple() as $company) {
      $options[$company->id()] = $company->getName();
    }
    return $options;
  }

}
