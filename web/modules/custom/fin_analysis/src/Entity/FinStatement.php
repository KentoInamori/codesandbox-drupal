<?php

namespace Drupal\fin_analysis\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\fin_analysis\AccountMap;

/**
 * 財務諸表エンティティ（1社・1会計期間ぶんのデータ）。
 *
 * @ContentEntityType(
 *   id = "fin_statement",
 *   label = @Translation("財務諸表"),
 *   base_table = "fin_statement",
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "label" = "id",
 *   },
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *   },
 * )
 */
class FinStatement extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['company'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('会社'))
      ->setSetting('target_type', 'fin_company')
      ->setRequired(TRUE);

    $fields['fiscal_year'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('会計年度'))
      ->setRequired(TRUE);

    $fields['period_label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('期間ラベル'))
      ->setSetting('max_length', 64);

    $fields['unit'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('金額単位（円換算の倍率）'))
      ->setDefaultValue(1);

    $fields['source_format'] = BaseFieldDefinition::create('string')
      ->setLabel(t('取込元フォーマット'))
      ->setSetting('max_length', 16);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('登録日時'));

    // 明細科目（全科目）を JSON で保持する。
    // 各要素: {s: 'bs'|'pl'|'cf', sec: セクション名, item: 科目名, amt: 金額}
    $fields['line_items'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('明細科目（JSON）'));

    // AccountMap の全勘定科目を decimal の基底フィールドとして自動生成。
    foreach (AccountMap::definitions() as $key => $def) {
      $fields[$key] = BaseFieldDefinition::create('decimal')
        ->setLabel($def['label'])
        ->setSetting('precision', 24)
        ->setSetting('scale', 2);
    }

    return $fields;
  }

  /**
   * 勘定科目の金額を float で返す（未設定は NULL）。
   *
   * 単位（千円・百万円）を掛けて円ベースで返す。
   */
  public function amount(string $key): ?float {
    if (!$this->hasField($key) || $this->get($key)->isEmpty()) {
      return NULL;
    }
    $value = $this->get($key)->value;
    if ($value === NULL || $value === '') {
      return NULL;
    }
    $unit = (int) ($this->get('unit')->value ?: 1);
    return (float) $value * $unit;
  }

  /**
   * 明細科目の配列を返す。
   *
   * @return array[]
   *   各要素 ['s' => bs|pl|cf, 'sec' => string, 'item' => string, 'amt' => float]。
   */
  public function getLineItems(): array {
    $raw = $this->get('line_items')->value;
    if (!$raw) {
      return [];
    }
    $data = json_decode($raw, TRUE);
    return is_array($data) ? $data : [];
  }

  /**
   * 明細科目の配列をセットする。
   */
  public function setLineItems(array $items): void {
    $this->set('line_items', json_encode(array_values($items), JSON_UNESCAPED_UNICODE));
  }

  /**
   * 明細を諸表区分(bs/pl/cf) → セクション → 行 にグループ化して返す。
   */
  public function getLineItemsGrouped(): array {
    $groups = [];
    foreach ($this->getLineItems() as $li) {
      $s = $li['s'] ?? 'other';
      $sec = $li['sec'] ?? '';
      $groups[$s][$sec][] = $li;
    }
    return $groups;
  }

  /**
   * 会社エンティティを返す。
   */
  public function getCompany() {
    return $this->get('company')->entity;
  }

  /**
   * 会計年度を返す。
   */
  public function getFiscalYear(): int {
    return (int) $this->get('fiscal_year')->value;
  }

  /**
   * 表示用タイトル（会社名 + 年度）。
   */
  public function title(): string {
    $company = $this->getCompany();
    $name = $company ? $company->getName() : '(不明な会社)';
    $period = $this->get('period_label')->value ?: ($this->getFiscalYear() . '年度');
    return $name . ' / ' . $period;
  }

}
