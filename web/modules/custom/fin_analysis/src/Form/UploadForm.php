<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\Entity\File;

/**
 * 財務諸表の取込フォーム。
 *
 * ファイル(PDF/CSV)をアップロード→「解析」で全科目を明細行として抽出→
 * 明細テーブルで1科目ずつ確認・修正・追加→「保存」する。
 * 手入力のみ（行を追加して入力）にも対応。
 * 指標計算に使う集計科目（売上高・資産合計など）は科目名から自動解決する。
 */
class UploadForm extends FormBase {

  use StatementItemsTrait;

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'fin_analysis_upload_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['#attached']['library'][] = 'fin_analysis/styles';

    $form['intro'] = [
      '#markup' => '<p class="fin-help">PDF / CSV をアップロードして「解析」を押すと、全科目を明細として読み取ります。下の表で1科目ずつ確認・修正・追加できます。手入力のみでも登録できます（「行を追加」）。売上高・資産合計などの集計科目は指標計算に自動利用されます。</p>',
    ];

    // --- 基本情報 ---
    $form['meta'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('基本情報'),
    ];
    $companies = $this->loadCompanyOptions();
    $form['meta']['company_id'] = [
      '#type' => 'select',
      '#title' => $this->t('会社'),
      '#options' => ['' => '— 新規に登録 —'] + $companies,
      '#default_value' => $form_state->getValue('company_id', ''),
    ];
    $form['meta']['new_company'] = [
      '#type' => 'textfield',
      '#title' => $this->t('新しい会社名'),
      '#states' => ['visible' => [':input[name="company_id"]' => ['value' => '']]],
    ];
    $form['meta']['code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('証券コード/識別子（任意）'),
      '#size' => 16,
      '#states' => ['visible' => [':input[name="company_id"]' => ['value' => '']]],
    ];
    $form['meta']['industry'] = [
      '#type' => 'textfield',
      '#title' => $this->t('業種（任意）'),
      '#size' => 24,
      '#states' => ['visible' => [':input[name="company_id"]' => ['value' => '']]],
    ];
    $form['meta']['fiscal_year'] = [
      '#type' => 'number',
      '#title' => $this->t('会計年度'),
      '#required' => TRUE,
      '#default_value' => $form_state->getValue('fiscal_year'),
      '#min' => 1900,
      '#max' => 2100,
    ];
    $form['meta']['period_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('期間ラベル（任意）'),
      '#placeholder' => '例: 2024年3月期',
      '#size' => 24,
    ];
    $form['meta']['unit'] = [
      '#type' => 'select',
      '#title' => $this->t('金額の単位'),
      '#options' => [1 => '円', 1000 => '千円', 1000000 => '百万円'],
      '#default_value' => $form_state->getValue('unit', 1000000),
      '#description' => $this->t('入力した数値にこの単位を掛けて円換算します。'),
    ];

    // --- ファイル ---
    $form['file_wrap'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('ファイルから取り込む'),
    ];
    $form['file_wrap']['upload'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('PDF / CSV / XBRL ファイル'),
      '#upload_location' => 'temporary://fin_analysis',
      '#upload_validators' => ['FileExtension' => ['extensions' => 'pdf csv txt xbrl xml zip']],
    ];
    $form['file_wrap']['parse'] = [
      '#type' => 'submit',
      '#value' => $this->t('ファイルを解析'),
      '#submit' => ['::parseSubmit'],
      '#limit_validation_errors' => [['upload'], ['unit']],
    ];
    $log = $form_state->get('parse_log');
    if ($log) {
      $form['file_wrap']['log'] = [
        '#type' => 'details',
        '#title' => $this->t('解析ログ'),
        '#open' => FALSE,
        'content' => ['#markup' => '<pre class="fin-log">' . htmlspecialchars(implode("\n", $log)) . '</pre>'],
      ];
    }

    // --- 明細科目テーブル ---
    $this->buildItemsTable($form, $form_state);

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('保存する'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * 「ファイルを解析」: 全科目を明細行として読み取り、表に反映する。
   */
  public function parseSubmit(array &$form, FormStateInterface $form_state) {
    $fids = $form_state->getValue('upload');
    if (empty($fids) || !($file = File::load(reset($fids)))) {
      $this->messenger()->addWarning($this->t('ファイルが選択されていません。'));
      $form_state->setRebuild();
      return;
    }
    $path = \Drupal::service('file_system')->realpath($file->getFileUri());
    /** @var \Drupal\fin_analysis\Parser\ParserManager $manager */
    $manager = \Drupal::service('fin_analysis.parser_manager');
    $result = $manager->parse($path, $file->getFilename());

    // 明細行を作業行に変換（＋空行を3行追加）。
    $rows = [];
    foreach ($result->lineItems as $li) {
      $rows[] = [
        's' => $li['s'] ?? 'bs',
        'sec' => $li['sec'] ?? '',
        'item' => $li['item'] ?? '',
        'amt' => $li['amt'],
      ];
    }
    $rows = array_merge($rows, $this->blankRows(3));
    $this->setRows($form_state, $rows);

    $form_state->set('parse_log', $result->log);
    if ($result->detectedUnit) {
      $input = $form_state->getUserInput();
      $input['unit'] = $result->detectedUnit;
      $form_state->setUserInput($input);
      $form_state->setValue('unit', $result->detectedUnit);
    }

    $n = count($result->lineItems);
    if ($n > 0) {
      $this->messenger()->addStatus($this->t('@count 件の科目を読み取りました。内容を確認してください。', ['@count' => $n]));
    }
    else {
      $this->messenger()->addWarning($this->t('科目を自動抽出できませんでした。手入力するか、別の様式のファイルをお試しください。'));
    }
    $form_state->setRebuild();
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    if ($form_state->getValue('company_id') === '' && trim((string) $form_state->getValue('new_company')) === '') {
      $form_state->setErrorByName('new_company', $this->t('会社を選択するか、新しい会社名を入力してください。'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $etm = \Drupal::entityTypeManager();

    // 会社の決定 or 新規作成。
    $company_id = $form_state->getValue('company_id');
    if ($company_id === '') {
      $company = $etm->getStorage('fin_company')->create([
        'name' => trim((string) $form_state->getValue('new_company')),
        'code' => trim((string) $form_state->getValue('code')),
        'industry' => trim((string) $form_state->getValue('industry')),
      ]);
      $company->save();
      $company_id = $company->id();
    }

    // 入力行を集約。空行を除外し、勘定科目キーを解決。
    $resolved = $this->resolveCanonicalValues($this->collectRows($form_state));

    $values = [
      'company' => $company_id,
      'fiscal_year' => (int) $form_state->getValue('fiscal_year'),
      'period_label' => trim((string) $form_state->getValue('period_label')),
      'unit' => (int) $form_state->getValue('unit'),
      'source_format' => $form_state->get('parse_log') ? 'file' : 'manual',
    ];
    foreach ($resolved['values'] as $key => $v) {
      $values[$key] = $v;
    }

    $statement = $etm->getStorage('fin_statement')->create($values);
    $statement->setLineItems($resolved['lineItems']);
    $statement->save();

    $this->messenger()->addStatus($this->t('財務諸表を保存しました（@count 科目）。分析結果を表示します。', ['@count' => count($resolved['lineItems'])]));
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
