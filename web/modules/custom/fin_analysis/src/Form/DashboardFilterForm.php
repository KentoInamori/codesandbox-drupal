<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * ダッシュボードの絞り込みフォーム（GET 送信）。
 *
 * 会社・年度・業種でのフィルタと並び順を指定する。値はクエリ文字列として
 * URL に反映され、FinanceController::dashboard() が読み取って一覧に適用する。
 */
class DashboardFilterForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'fin_analysis_dashboard_filter';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $query = $this->getRequest()->query;

    $form['#method'] = 'get';
    $form['#attributes']['class'][] = 'fin-filter';

    $form['company'] = [
      '#type' => 'select',
      '#title' => $this->t('会社'),
      '#options' => ['' => $this->t('— すべて —')] + $this->companyOptions(),
      '#default_value' => $query->get('company', ''),
    ];
    $form['year'] = [
      '#type' => 'select',
      '#title' => $this->t('年度'),
      '#options' => ['' => $this->t('— すべて —')] + $this->yearOptions(),
      '#default_value' => $query->get('year', ''),
    ];
    $form['industry'] = [
      '#type' => 'select',
      '#title' => $this->t('業種'),
      '#options' => ['' => $this->t('— すべて —')] + $this->industryOptions(),
      '#default_value' => $query->get('industry', ''),
    ];
    $form['sort'] = [
      '#type' => 'select',
      '#title' => $this->t('並び順'),
      '#options' => [
        'new' => $this->t('登録が新しい順'),
        'year_desc' => $this->t('年度が新しい順'),
        'year_asc' => $this->t('年度が古い順'),
      ],
      '#default_value' => $query->get('sort', 'new'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('絞り込む'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // GET フォームのため送信ハンドラは不要（値はクエリ文字列に載る）。
  }

  /**
   * 会社の選択肢。
   */
  protected function companyOptions(): array {
    $options = [];
    foreach (\Drupal::entityTypeManager()->getStorage('fin_company')->loadMultiple() as $company) {
      $options[$company->id()] = $company->getName();
    }
    return $options;
  }

  /**
   * 登録済みの年度一覧（降順）。
   */
  protected function yearOptions(): array {
    $years = [];
    foreach (\Drupal::entityTypeManager()->getStorage('fin_statement')->loadMultiple() as $s) {
      $y = $s->getFiscalYear();
      $years[$y] = $y . '年度';
    }
    krsort($years);
    return $years;
  }

  /**
   * 登録済みの業種一覧。
   */
  protected function industryOptions(): array {
    $options = [];
    foreach (\Drupal::entityTypeManager()->getStorage('fin_company')->loadMultiple() as $company) {
      $ind = $company->getIndustry();
      if ($ind !== '') {
        $options[$ind] = $ind;
      }
    }
    asort($options);
    return $options;
  }

}
