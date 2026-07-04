<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\fin_analysis\Entity\Company;

/**
 * 会社の削除確認フォーム。
 *
 * 財務諸表が紐づく会社は削除できない（先に諸表を削除する必要がある）。
 */
class CompanyDeleteForm extends ConfirmFormBase {

  /**
   * 削除対象の会社。
   *
   * @var \Drupal\fin_analysis\Entity\Company|null
   */
  protected ?Company $company = NULL;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'fin_analysis_company_delete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?Company $fin_company = NULL) {
    $this->company = $fin_company;
    $form = parent::buildForm($form, $form_state);

    $count = $this->statementCount();
    if ($count > 0) {
      // 紐づく諸表があるため削除させない。確認ボタンを無効化して案内する。
      $form['description']['#markup'] = $this->t('この会社には @count 件の財務諸表が登録されているため削除できません。先に該当する財務諸表を削除してください。', ['@count' => $count]);
      unset($form['actions']['submit']);
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('会社「@name」を削除しますか？', ['@name' => $this->company ? $this->company->getName() : '']);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('この操作は取り消せません。');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('削除する');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelText() {
    return $this->t('やめる');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('fin_analysis.companies');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // 二重送信対策: 送信時にも件数を再確認する。
    if ($this->statementCount() > 0) {
      $this->messenger()->addError($this->t('財務諸表が紐づいているため削除できませんでした。'));
      $form_state->setRedirect('fin_analysis.companies');
      return;
    }
    $name = $this->company->getName();
    $this->company->delete();
    $this->messenger()->addStatus($this->t('会社「@name」を削除しました。', ['@name' => $name]));
    $form_state->setRedirect('fin_analysis.companies');
  }

  /**
   * この会社に紐づく財務諸表の件数。
   */
  protected function statementCount(): int {
    if (!$this->company) {
      return 0;
    }
    return (int) \Drupal::entityTypeManager()->getStorage('fin_statement')->getQuery()
      ->accessCheck(FALSE)
      ->condition('company', $this->company->id())
      ->count()
      ->execute();
  }

}
