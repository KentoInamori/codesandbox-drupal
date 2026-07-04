<?php

namespace Drupal\fin_analysis;

use Drupal\fin_analysis\Entity\FinStatement;

/**
 * 財務指標の計算サービス。
 *
 * 1つの財務諸表（必要に応じて前期の財務諸表）を受け取り、
 * 収益性・安全性・効率性・成長性・キャッシュフローの各指標を計算する。
 */
class RatioCalculator {

  /**
   * 法人実効税率の概算（ROIC計算で使用）。
   */
  const TAX_RATE = 0.30;

  /**
   * 全カテゴリの指標を計算して返す。
   *
   * @param \Drupal\fin_analysis\Entity\FinStatement $s
   *   当期の財務諸表。
   * @param \Drupal\fin_analysis\Entity\FinStatement|null $prev
   *   前期の財務諸表（成長率の計算に使用。無ければ NULL）。
   *
   * @return array
   *   カテゴリ => ['label' => ..., 'metrics' => [...]] の配列。
   */
  public function calculate(FinStatement $s, ?FinStatement $prev = NULL): array {
    return [
      'profitability' => [
        'label' => '収益性',
        'metrics' => $this->profitability($s),
      ],
      'safety' => [
        'label' => '安全性',
        'metrics' => $this->safety($s),
      ],
      'efficiency' => [
        'label' => '効率性',
        'metrics' => $this->efficiency($s),
      ],
      'growth' => [
        'label' => '成長性' . ($prev ? '' : '（前期データなし）'),
        'metrics' => $prev ? $this->growth($s, $prev) : [],
      ],
      'cashflow' => [
        'label' => 'キャッシュフロー',
        'metrics' => $this->cashflow($s),
      ],
    ];
  }

  /**
   * 収益性指標。
   */
  protected function profitability(FinStatement $s): array {
    $revenue = $s->amount('revenue');
    $equity = $s->amount('equity') ?? $s->amount('net_assets');
    $assets = $s->amount('total_assets');
    $opinc = $s->amount('operating_income');

    $metrics = [];
    $metrics[] = $this->metric('roa', 'ROA（総資産利益率）',
      $this->pct($s->amount('net_income'), $assets), '%',
      '当期純利益 ÷ 総資産', $this->band($this->pct($s->amount('net_income'), $assets), 5, 2));
    $metrics[] = $this->metric('roe', 'ROE（自己資本利益率）',
      $this->pct($s->amount('net_income'), $equity), '%',
      '当期純利益 ÷ 自己資本', $this->band($this->pct($s->amount('net_income'), $equity), 10, 5));
    $metrics[] = $this->metric('gross_margin', '売上総利益率',
      $this->pct($s->amount('gross_profit'), $revenue), '%', '売上総利益 ÷ 売上高');
    $metrics[] = $this->metric('operating_margin', '営業利益率',
      $this->pct($opinc, $revenue), '%', '営業利益 ÷ 売上高',
      $this->band($this->pct($opinc, $revenue), 10, 3));
    $metrics[] = $this->metric('ordinary_margin', '経常利益率',
      $this->pct($s->amount('ordinary_income'), $revenue), '%', '経常利益 ÷ 売上高');
    $metrics[] = $this->metric('net_margin', '当期純利益率',
      $this->pct($s->amount('net_income'), $revenue), '%', '当期純利益 ÷ 売上高');

    // ROIC（概算）: NOPAT ÷ 投下資本。
    $nopat = $opinc !== NULL ? $opinc * (1 - self::TAX_RATE) : NULL;
    $debt = $s->amount('interest_bearing_debt') ?? $s->amount('fixed_liabilities');
    $invested = ($equity !== NULL) ? $equity + ($debt ?? 0) : NULL;
    $metrics[] = $this->metric('roic', 'ROIC（投下資本利益率・概算）',
      $this->pct($nopat, $invested), '%',
      'NOPAT(営業利益×(1−税率30%)) ÷ 投下資本(自己資本＋有利子負債)');

    return $metrics;
  }

  /**
   * 安全性指標。
   */
  protected function safety(FinStatement $s): array {
    $ca = $s->amount('current_assets');
    $cl = $s->amount('current_liabilities');
    $inv = $s->amount('inventory');
    $equity = $s->amount('equity') ?? $s->amount('net_assets');
    $assets = $s->amount('total_assets');

    $metrics = [];
    $metrics[] = $this->metric('current_ratio', '流動比率',
      $this->pct($ca, $cl), '%', '流動資産 ÷ 流動負債',
      $this->band($this->pct($ca, $cl), 200, 100));
    $quick = ($ca !== NULL && $inv !== NULL) ? $ca - $inv : $ca;
    $metrics[] = $this->metric('quick_ratio', '当座比率',
      $this->pct($quick, $cl), '%', '(流動資産 − 棚卸資産) ÷ 流動負債',
      $this->band($this->pct($quick, $cl), 100, 70));
    $metrics[] = $this->metric('equity_ratio', '自己資本比率',
      $this->pct($equity, $assets), '%', '自己資本 ÷ 総資産',
      $this->band($this->pct($equity, $assets), 40, 20));
    $metrics[] = $this->metric('debt_ratio', '負債比率',
      $this->pct($s->amount('total_liabilities'), $equity), '%', '負債合計 ÷ 自己資本',
      $this->band($this->pct($s->amount('total_liabilities'), $equity), 100, 200, TRUE));
    $metrics[] = $this->metric('fixed_ratio', '固定比率',
      $this->pct($s->amount('fixed_assets'), $equity), '%', '固定資産 ÷ 自己資本',
      $this->band($this->pct($s->amount('fixed_assets'), $equity), 100, 150, TRUE));

    return $metrics;
  }

  /**
   * 効率性指標。
   */
  protected function efficiency(FinStatement $s): array {
    $revenue = $s->amount('revenue');
    $assets = $s->amount('total_assets');
    $inv = $s->amount('inventory');
    $recv = $s->amount('receivables');
    $cogs = $s->amount('cogs') ?? $revenue;

    $asset_turn = $this->ratio($revenue, $assets);
    $inv_turn = $this->ratio($cogs, $inv);
    $recv_turn = $this->ratio($revenue, $recv);

    $metrics = [];
    $metrics[] = $this->metric('asset_turnover', '総資産回転率',
      $asset_turn, '回', '売上高 ÷ 総資産');
    $metrics[] = $this->metric('inventory_turnover', '棚卸資産回転率',
      $inv_turn, '回', '売上原価 ÷ 棚卸資産');
    $metrics[] = $this->metric('inventory_days', '棚卸資産回転日数',
      $inv_turn ? 365 / $inv_turn : NULL, '日', '365 ÷ 棚卸資産回転率');
    $metrics[] = $this->metric('receivables_turnover', '売上債権回転率',
      $recv_turn, '回', '売上高 ÷ 売上債権');
    $metrics[] = $this->metric('receivables_days', '売上債権回転日数',
      $recv_turn ? 365 / $recv_turn : NULL, '日', '365 ÷ 売上債権回転率');

    return $metrics;
  }

  /**
   * 成長性指標（前期比）。
   */
  protected function growth(FinStatement $s, FinStatement $prev): array {
    $metrics = [];
    $metrics[] = $this->metric('revenue_growth', '売上高成長率',
      $this->growthRate($s->amount('revenue'), $prev->amount('revenue')), '%', '(当期売上 − 前期売上) ÷ 前期売上');
    $metrics[] = $this->metric('operating_growth', '営業利益成長率',
      $this->growthRate($s->amount('operating_income'), $prev->amount('operating_income')), '%', '(当期営業利益 − 前期) ÷ 前期');
    $metrics[] = $this->metric('net_income_growth', '純利益成長率',
      $this->growthRate($s->amount('net_income'), $prev->amount('net_income')), '%', '(当期純利益 − 前期) ÷ 前期');
    $metrics[] = $this->metric('asset_growth', '総資産成長率',
      $this->growthRate($s->amount('total_assets'), $prev->amount('total_assets')), '%', '(当期総資産 − 前期) ÷ 前期');
    return $metrics;
  }

  /**
   * キャッシュフロー指標。
   */
  protected function cashflow(FinStatement $s): array {
    $ocf = $s->amount('operating_cf');
    $icf = $s->amount('investing_cf');
    $revenue = $s->amount('revenue');

    $fcf = ($ocf !== NULL && $icf !== NULL) ? $ocf + $icf : NULL;

    $metrics = [];
    $metrics[] = $this->metric('operating_cf_margin', '営業CFマージン',
      $this->pct($ocf, $revenue), '%', '営業CF ÷ 売上高');
    $metrics[] = $this->metric('free_cf', 'フリーキャッシュフロー',
      $fcf, '円', '営業CF ＋ 投資CF', $fcf !== NULL ? ($fcf >= 0 ? ['level' => 'good', 'text' => '黒字'] : ['level' => 'bad', 'text' => 'マイナス']) : NULL);
    $metrics[] = $this->metric('ocf_to_cl', '営業CF対流動負債比率',
      $this->pct($ocf, $s->amount('current_liabilities')), '%', '営業CF ÷ 流動負債');
    return $metrics;
  }

  // ---- ヘルパー ----

  /**
   * 指標の1項目を組み立てる。
   */
  protected function metric(string $key, string $label, ?float $value, string $unit, string $formula, ?array $assessment = NULL): array {
    return [
      'key' => $key,
      'label' => $label,
      'value' => $value,
      'unit' => $unit,
      'formula' => $formula,
      'assessment' => $assessment,
    ];
  }

  /**
   * パーセント値（a/b × 100）。0除算・NULLは NULL。
   */
  protected function pct(?float $a, ?float $b): ?float {
    if ($a === NULL || $b === NULL || $b == 0.0) {
      return NULL;
    }
    return $a / $b * 100;
  }

  /**
   * 単純な比率（a/b、倍/回）。
   */
  protected function ratio(?float $a, ?float $b): ?float {
    if ($a === NULL || $b === NULL || $b == 0.0) {
      return NULL;
    }
    return $a / $b;
  }

  /**
   * 成長率（%）。前期が0以下の場合は計算しない。
   */
  protected function growthRate(?float $cur, ?float $prev): ?float {
    if ($cur === NULL || $prev === NULL || $prev == 0.0) {
      return NULL;
    }
    return ($cur - $prev) / abs($prev) * 100;
  }

  /**
   * 値を閾値で good/warn/bad に評価する。
   *
   * @param float|null $value
   *   評価対象。
   * @param float $good
   *   これ以上で good（reverse=TRUE なら以下で good）。
   * @param float $warn
   *   これ以上で warn、未満は bad（reverse 時は逆）。
   * @param bool $reverse
   *   小さいほど良い指標（負債比率など）の場合 TRUE。
   */
  protected function band(?float $value, float $good, float $warn, bool $reverse = FALSE): ?array {
    if ($value === NULL) {
      return NULL;
    }
    if (!$reverse) {
      if ($value >= $good) {
        return ['level' => 'good', 'text' => '良好'];
      }
      if ($value >= $warn) {
        return ['level' => 'warn', 'text' => '普通'];
      }
      return ['level' => 'bad', 'text' => '注意'];
    }
    if ($value <= $good) {
      return ['level' => 'good', 'text' => '良好'];
    }
    if ($value <= $warn) {
      return ['level' => 'warn', 'text' => '普通'];
    }
    return ['level' => 'bad', 'text' => '注意'];
  }

}
