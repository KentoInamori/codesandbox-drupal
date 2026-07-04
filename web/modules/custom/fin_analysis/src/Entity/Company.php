<?php

namespace Drupal\fin_analysis\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * 会社エンティティ。
 *
 * @ContentEntityType(
 *   id = "fin_company",
 *   label = @Translation("会社"),
 *   base_table = "fin_company",
 *   entity_keys = {
 *     "id" = "id",
 *     "uuid" = "uuid",
 *     "label" = "name",
 *   },
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "views_data" = "Drupal\views\EntityViewsData",
 *   },
 * )
 */
class Company extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('会社名'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255);

    $fields['code'] = BaseFieldDefinition::create('string')
      ->setLabel(t('証券コード/識別子'))
      ->setSetting('max_length', 32);

    $fields['industry'] = BaseFieldDefinition::create('string')
      ->setLabel(t('業種'))
      ->setSetting('max_length', 128);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('登録日時'));

    return $fields;
  }

  /**
   * 会社名を返す。
   */
  public function getName(): string {
    return (string) $this->get('name')->value;
  }

  /**
   * 証券コード/識別子を返す。
   */
  public function getCode(): string {
    return (string) $this->get('code')->value;
  }

  /**
   * 業種を返す。
   */
  public function getIndustry(): string {
    return (string) $this->get('industry')->value;
  }

}
