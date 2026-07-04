<?php

namespace Drupal\fin_analysis;

/**
 * 財務指標の評価を集約し、総合スコア・健全性グレード・コメントを生成する。
 *
 * RatioCalculator が各指標に付与する assessment（good/warn/bad）を集計し、
 * 0〜100 のスコアと A〜E のグレード、注意点・良好点のコメントを返す。
 */
class HealthScore {

  /**
   * bad 判定の指標に対する具体的な注意コメント（key => 文言）。
   *
   * マップに無い場合は指標ラベルと評価テキストから汎用生成する。
   */
  const CAUTIONS = [
    'roa' => '総資産利益率（ROA）が低く、資産の収益効率に改善余地があります。',
    'roe' => '自己資本利益率（ROE）が低く、株主資本の収益性に課題があります。',
    'operating_margin' => '営業利益率が低く、本業の収益力に注意が必要です。',
    'current_ratio' => '流動比率が低く、短期的な支払能力に懸念があります。',
    'quick_ratio' => '当座比率が低く、即時の支払能力に注意が必要です。',
    'equity_ratio' => '自己資本比率が低く、財務の安定性に注意が必要です。',
    'debt_ratio' => '負債比率が高く、負債への依存度が大きい状態です。',
    'fixed_ratio' => '固定比率が高く、固定資産が自己資本を上回っています。',
    'free_cf' => 'フリーキャッシュフローがマイナスで、資金創出力に注意が必要です。',
  ];

  /**
   * グレードごとの総評文。
   */
  const GRADE_SUMMARY = [
    'A' => '総合的に非常に良好な財務状態です。',
    'B' => '概ね良好な財務状態です。',
    'C' => '標準的な財務状態です。一部に改善余地があります。',
    'D' => 'いくつかの指標に注意が必要な財務状態です。',
    'E' => '複数の指標で課題が見られ、注意が必要な財務状態です。',
  ];

  /**
   * レポートを評価して総合スコア等を返す。
   *
   * @param array $report
   *   RatioCalculator::calculate() が返すカテゴリ配列。
   *
   * @return array|null
   *   ['score','grade','summary','comments','positives','counts'] の配列。
   *   評価対象の指標が1つも無い場合は NULL。
   */
  public function evaluate(array $report): ?array {
    $points = 0;
    $counts = ['good' => 0, 'warn' => 0, 'bad' => 0];
    $comments = [];
    $warns = [];
    $positives = [];

    foreach ($report as $category) {
      foreach ($category['metrics'] ?? [] as $m) {
        if (empty($m['assessment']['level'])) {
          continue;
        }
        $level = $m['assessment']['level'];
        $text = $m['assessment']['text'] ?? '';
        if (!isset($counts[$level])) {
          continue;
        }
        $counts[$level]++;
        $points += match ($level) {
          'good' => 2,
          'warn' => 1,
          default => 0,
        };
        if ($level === 'bad') {
          $comments[] = self::CAUTIONS[$m['key']] ?? sprintf('%sが%s判定です。', $m['label'], $text);
        }
        elseif ($level === 'warn') {
          $warns[] = sprintf('%sは%s水準です。', $m['label'], $text);
        }
        else {
          $positives[] = $m['label'];
        }
      }
    }

    $total = $counts['good'] + $counts['warn'] + $counts['bad'];
    if ($total === 0) {
      return NULL;
    }

    $score = (int) round($points / ($total * 2) * 100);
    $grade = $this->grade($score);

    return [
      'score' => $score,
      'grade' => $grade,
      'summary' => self::GRADE_SUMMARY[$grade],
      // 注意点は bad を先に、warn を後に並べる。
      'comments' => array_merge($comments, $warns),
      'positives' => $positives,
      'counts' => $counts,
    ];
  }

  /**
   * スコアからグレード（A〜E）を求める。
   */
  protected function grade(int $score): string {
    return match (TRUE) {
      $score >= 80 => 'A',
      $score >= 65 => 'B',
      $score >= 50 => 'C',
      $score >= 35 => 'D',
      default => 'E',
    };
  }

}
