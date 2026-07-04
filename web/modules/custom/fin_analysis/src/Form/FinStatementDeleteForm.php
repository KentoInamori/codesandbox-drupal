<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\fin_analysis\Entity\FinStatement;

/**
 * 財務諸表の削除確認フォーム。
 *
 * ルート {fin_statement} で受け取ったエンティティを削除する。
 * フォームAPIの組込みCSRFトークンで保護されるため、削除リンク側で
 * トークンを付与する必要がない（従来の直接削除リンクは403になり得た）。
 */
class FinStatementDeleteForm extends ConfirmFormBase {

  /**
   * 削除対象の財務諸表。
   *
   * @var \Drupal\fin_analysis\Entity\FinStatement|null
   */
  protected ?FinStatement $statement = NULL;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'fin_analysis_statement_delete_form';
  }

  /**
   * {@inheritdoc}
   *
   * ルートパラメータ {fin_statement} が第3引数として渡される。
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?FinStatement $fin_statement = NULL) {
    $this->statement = $fin_statement;
    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    return $this->t('「@t」を削除しますか？', ['@t' => $this->statement ? $this->statement->title() : '']);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('この財務諸表と分析結果が完全に削除されます。この操作は取り消せません。');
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
    return Url::fromRoute('fin_analysis.dashboard');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $title = $this->statement->title();
    $this->statement->delete();
    $this->messenger()->addStatus($this->t('「@t」を削除しました。', ['@t' => $title]));
    $form_state->setRedirect('fin_analysis.dashboard');
  }

}
