<?php

namespace Drupal\fin_analysis;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\fin_analysis\Entity\Company;

/**
 * 会社の年度別トレンド系列を組み立てるサービス。
 *
 * 画面（Chart.js）と PDF（SvgChart）の双方が同じ系列を利用する。
 */
class TrendData {

  /**
   * トレンドに載せる収益性・安全性の比率指標（すべて % 単位）。
   */
  const RATIO_METRICS = [
    'roe' => ['label' => 'ROE', 'color' => '#2f6fed'],
    'roa' => ['label' => 'ROA', 'color' => '#15803d'],
    'operating_margin' => ['label' => '営業利益率', 'color' => '#b45309'],
    'net_margin' => ['label' => '純利益率', 'color' => '#7c3aed'],
    'equity_ratio' => ['label' => '自己資本比率', 'color' => '#0891b2'],
  ];

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The ratio calculator.
   *
   * @var \Drupal\fin_analysis\RatioCalculator
   */
  protected $calculator;

  /**
   * Constructs the service.
   */
  public function __construct(EntityTypeManagerInterface $entity_type_manager, RatioCalculator $calculator) {
    $this->entityTypeManager = $entity_type_manager;
    $this->calculator = $calculator;
  }

  /**
   * 会社の年度別トレンド系列を返す。
   *
   * @return array
   *   [
   *     'years'    => int[],                       // 年度（昇順）
   *     'ratios'   => [['label','color','values'=>?float[]], ...], // % 指標
   *     'revenue'  => ['label'=>'売上高','values'=>?float[]],       // 円
   *     'count'    => int,                          // 年度数
   *   ]
   */
  public function forCompany(Company $company): array {
    $storage = $this->entityTypeManager->getStorage('fin_statement');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('company', $company->id())
      ->sort('fiscal_year', 'ASC')
      ->execute();
    $statements = $storage->loadMultiple($ids);

    $years = [];
    // 各指標キー => 値配列 を用意。
    $ratioValues = array_fill_keys(array_keys(self::RATIO_METRICS), []);
    $revenue = [];

    foreach ($statements as $s) {
      /** @var \Drupal\fin_analysis\Entity\FinStatement $s */
      $years[] = $s->getFiscalYear();
      $report = $this->calculator->calculate($s);
      $flat = $this->flattenMetrics($report);
      foreach (self::RATIO_METRICS as $key => $def) {
        $ratioValues[$key][] = $flat[$key] ?? NULL;
      }
      $revenue[] = $s->amount('revenue');
    }

    $ratios = [];
    foreach (self::RATIO_METRICS as $key => $def) {
      $ratios[] = [
        'key' => $key,
        'label' => $def['label'],
        'color' => $def['color'],
        'values' => $ratioValues[$key],
      ];
    }

    return [
      'years' => $years,
      'ratios' => $ratios,
      'revenue' => ['label' => '売上高', 'values' => $revenue],
      'count' => count($years),
    ];
  }

  /**
   * レポートを 指標key => 値 の平坦な配列にする。
   */
  protected function flattenMetrics(array $report): array {
    $flat = [];
    foreach ($report as $category) {
      foreach ($category['metrics'] as $m) {
        $flat[$m['key']] = $m['value'];
      }
    }
    return $flat;
  }

}
