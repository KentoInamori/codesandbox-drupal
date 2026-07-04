<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\fin_analysis\Entity\Company;

/**
 * 会社の追加・編集フォーム。
 *
 * ルート {fin_company} が渡された場合は編集、無ければ新規追加。
 */
class CompanyForm extends FormBase {

  /**
   * 編集対象の会社（新規追加時は NULL）。
   *
   * @var \Drupal\fin_analysis\Entity\Company|null
   */
  protected ?Company $company = NULL;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'fin_analysis_company_form';
  }

  /**
   * {@inheritdoc}
   *
   * 編集時はルートパラメータ {fin_company} が第3引数として渡される。
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Company $fin_company = NULL) {
    $this->company = $fin_company;
    $form['#attached']['library'][] = 'fin_analysis/styles';

    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('会社名'),
      '#required' => TRUE,
      '#maxlength' => 255,
      '#default_value' => $fin_company ? $fin_company->getName() : '',
    ];
    $form['code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('証券コード/識別子（任意）'),
      '#size' => 16,
      '#maxlength' => 32,
      '#default_value' => $fin_company ? $fin_company->getCode() : '',
    ];
    $form['industry'] = [
      '#type' => 'textfield',
      '#title' => $this->t('業種（任意）'),
      '#size' => 24,
      '#maxlength' => 128,
      '#default_value' => $fin_company ? $fin_company->getIndustry() : '',
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('保存する'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $storage = \Drupal::entityTypeManager()->getStorage('fin_company');
    $company = $this->company ?: $storage->create();
    $company->set('name', trim((string) $form_state->getValue('name')));
    $company->set('code', trim((string) $form_state->getValue('code')));
    $company->set('industry', trim((string) $form_state->getValue('industry')));
    $company->save();

    $this->messenger()->addStatus($this->t('会社「@name」を保存しました。', ['@name' => $company->getName()]));
    $form_state->setRedirect('fin_analysis.companies');
  }

}
