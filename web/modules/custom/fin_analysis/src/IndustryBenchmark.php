<?php

namespace Drupal\fin_analysis;

use Drupal\Core\Entity\EntityTypeManagerInterface;

/**
 * 同業種の平均財務指標を算出するサービス。
 *
 * 会社の industry フィールドを用いて同業他社を集め、各社の指標を
 * RatioCalculator で計算し、指標キーごとに平均を返す。
 */
class IndustryBenchmark {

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
   * 同業種の平均指標を返す。
   *
   * @param string $industry
   *   業種名。
   * @param int|null $fiscalYear
   *   対象年度。NULL の場合は各社の最新年度を使う。
   * @param int|null $excludeCompanyId
   *   平均から除外する会社ID（通常は表示中の自社）。
   *
   * @return array|null
   *   ['count' => 会社数, 'metrics' => [指標key => 平均値]]。
   *   対象会社が無ければ NULL。
   */
  public function averageMetrics(string $industry, ?int $fiscalYear = NULL, ?int $excludeCompanyId = NULL): ?array {
    $industry = trim($industry);
    if ($industry === '') {
      return NULL;
    }
    $companyStorage = $this->entityTypeManager->getStorage('fin_company');
    $companyIds = $companyStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('industry', $industry)
      ->execute();
    if ($excludeCompanyId !== NULL) {
      unset($companyIds[array_search($excludeCompanyId, $companyIds)]);
    }
    if (!$companyIds) {
      return NULL;
    }

    $statementStorage = $this->entityTypeManager->getStorage('fin_statement');
    $sums = [];
    $counts = [];
    $companyCount = 0;

    foreach ($companyIds as $cid) {
      $statement = $this->pickStatement($statementStorage, (int) $cid, $fiscalYear);
      if (!$statement) {
        continue;
      }
      $companyCount++;
      $report = $this->calculator->calculate($statement);
      foreach ($report as $category) {
        foreach ($category['metrics'] as $m) {
          if ($m['value'] === NULL) {
            continue;
          }
          $sums[$m['key']] = ($sums[$m['key']] ?? 0) + $m['value'];
          $counts[$m['key']] = ($counts[$m['key']] ?? 0) + 1;
        }
      }
    }

    if ($companyCount === 0) {
      return NULL;
    }
    $averages = [];
    foreach ($sums as $key => $sum) {
      $averages[$key] = $sum / $counts[$key];
    }
    return ['count' => $companyCount, 'metrics' => $averages];
  }

  /**
   * 会社の対象年度（無ければ最新年度）の財務諸表を1件返す。
   */
  protected function pickStatement($statementStorage, int $companyId, ?int $fiscalYear) {
    $query = $statementStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('company', $companyId);
    if ($fiscalYear !== NULL) {
      $query->condition('fiscal_year', $fiscalYear);
    }
    $ids = $query->sort('fiscal_year', 'DESC')->range(0, 1)->execute();
    return $ids ? $statementStorage->load(reset($ids)) : NULL;
  }

}
