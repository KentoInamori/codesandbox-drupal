<?php

namespace Drupal\fin_analysis\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\fin_analysis\AccountMap;
use Drupal\fin_analysis\Parser\ParseResult;

/**
 * 明細科目テーブル（1行＝1科目）を扱うフォーム共通ロジック。
 *
 * 取込フォーム（UploadForm）と編集フォーム（FinStatementEditForm）で共有する。
 * 行の生成・収集・再描画反映と、明細→勘定科目キー解決をまとめる。
 */
trait StatementItemsTrait {

  /**
   * 諸表区分の選択肢。
   */
  protected function itemStatementOptions(): array {
    return [
      'bs' => 'BS（貸借対照表）',
      'pl' => 'PL（損益計算書）',
      'cf' => 'CF（キャッシュフロー）',
      'other' => 'その他',
    ];
  }

  /**
   * 明細科目テーブル（fieldset＋table＋行追加ボタン）を $form に構築する。
   */
  protected function buildItemsTable(array &$form, FormStateInterface $form_state): void {
    $rows = $form_state->get('rows');
    if ($rows === NULL) {
      $rows = $this->blankRows(8);
      $form_state->set('rows', $rows);
    }

    $form['items_wrap'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('勘定科目（1行＝1科目）'),
      '#description' => $this->t('科目名と金額を入力してください。空行は無視されます。「合計」を含む集計科目は指標計算に使われます。'),
    ];
    $form['items_wrap']['items'] = [
      '#type' => 'table',
      '#header' => [$this->t('諸表'), $this->t('セクション'), $this->t('科目名'), $this->t('金額')],
      '#tree' => TRUE,
      '#attributes' => ['class' => ['fin-items-table']],
    ];
    foreach ($rows as $i => $r) {
      $form['items_wrap']['items'][$i]['s'] = [
        '#type' => 'select',
        '#options' => $this->itemStatementOptions(),
        '#default_value' => $r['s'] ?: 'bs',
      ];
      $form['items_wrap']['items'][$i]['sec'] = [
        '#type' => 'textfield',
        '#default_value' => $r['sec'],
        '#size' => 8,
        '#maxlength' => 64,
      ];
      $form['items_wrap']['items'][$i]['item'] = [
        '#type' => 'textfield',
        '#default_value' => $r['item'],
        '#size' => 12,
        '#maxlength' => 128,
      ];
      $form['items_wrap']['items'][$i]['amt'] = [
        '#type' => 'number',
        '#step' => 'any',
        '#default_value' => $r['amt'],
      ];
    }
    $form['items_wrap']['add_row'] = [
      '#type' => 'submit',
      '#value' => $this->t('＋ 行を追加'),
      '#submit' => ['::addRow'],
      '#limit_validation_errors' => [['items']],
    ];
  }

  /**
   * 「行を追加」: 既存入力を保持しつつ空行を5行追加する。
   */
  public function addRow(array &$form, FormStateInterface $form_state) {
    $rows = $this->collectRows($form_state);
    $rows = array_merge($rows, $this->blankRows(5));
    $this->setRows($form_state, $rows);
    $form_state->setRebuild();
  }

  /**
   * 作業行を form_state とユーザー入力の両方に反映する（再描画対策）。
   */
  protected function setRows(FormStateInterface $form_state, array $rows): void {
    $rows = array_values($rows);
    $form_state->set('rows', $rows);
    $input = $form_state->getUserInput();
    $input['items'] = [];
    foreach ($rows as $i => $r) {
      $input['items'][$i] = [
        's' => $r['s'] ?: 'bs',
        'sec' => (string) $r['sec'],
        'item' => (string) $r['item'],
        'amt' => $r['amt'] === NULL ? '' : (string) $r['amt'],
      ];
    }
    $form_state->setUserInput($input);
  }

  /**
   * 送信された明細行を取得する（無ければ form_state の作業行）。
   */
  protected function collectRows(FormStateInterface $form_state): array {
    $submitted = $form_state->getValue('items');
    if (is_array($submitted)) {
      $rows = [];
      foreach ($submitted as $r) {
        $rows[] = [
          's' => $r['s'] ?? 'bs',
          'sec' => $r['sec'] ?? '',
          'item' => $r['item'] ?? '',
          'amt' => $r['amt'] ?? '',
        ];
      }
      return $rows;
    }
    return $form_state->get('rows') ?? [];
  }

  /**
   * 空行を生成する。
   */
  protected function blankRows(int $n): array {
    return array_fill(0, $n, ['s' => 'bs', 'sec' => '', 'item' => '', 'amt' => '']);
  }

  /**
   * 保存済み明細（line_items）を編集用の作業行に変換する。
   */
  protected function rowsFromLineItems(array $lineItems): array {
    $rows = [];
    foreach ($lineItems as $li) {
      $rows[] = [
        's' => $li['s'] ?? 'bs',
        'sec' => $li['sec'] ?? '',
        'item' => $li['item'] ?? '',
        'amt' => $li['amt'] ?? '',
      ];
    }
    return $rows;
  }

  /**
   * 作業行から、保存用の明細配列と指標計算用の勘定科目値を解決する。
   *
   * @param array $rows
   *   明細行（s / sec / item / amt）。
   *
   * @return array{lineItems: array[], values: array<string,float>}
   *   空行を除外した明細と、AccountMap 解決済みの内部キー→金額。
   */
  protected function resolveCanonicalValues(array $rows): array {
    $lineItems = [];
    $resolver = new ParseResult();
    foreach ($rows as $r) {
      $item = trim((string) $r['item']);
      if ($item === '' || $r['amt'] === '' || $r['amt'] === NULL) {
        continue;
      }
      $amt = (float) $r['amt'];
      $lineItems[] = ['s' => $r['s'] ?: 'other', 'sec' => trim((string) $r['sec']), 'item' => $item, 'amt' => $amt];
      $match = AccountMap::resolveDetailed($item);
      if ($match !== NULL) {
        $resolver->set($match['key'], $amt, $item, AccountMap::matchPriority($item, $match['exact']));
      }
    }
    return ['lineItems' => $lineItems, 'values' => $resolver->values];
  }

}
