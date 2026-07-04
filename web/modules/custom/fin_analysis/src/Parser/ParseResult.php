<?php

namespace Drupal\fin_analysis\Parser;

/**
 * パーサの解析結果を表す値オブジェクト。
 */
class ParseResult {

  /**
   * 内部キー => 金額(float) の連想配列。
   *
   * @var array
   */
  public array $values = [];

  /**
   * 解析の過程・警告メッセージ。
   *
   * @var string[]
   */
  public array $log = [];

  /**
   * ヘッダ等から推定した金額単位（円換算の倍率）。未検出は NULL。
   *
   * @var int|null
   */
  public ?int $detectedUnit = NULL;

  /**
   * 明細科目（全行）。各要素 ['s'=>bs|pl|cf|other,'sec'=>string,'item'=>string,'amt'=>float]。
   *
   * @var array[]
   */
  public array $lineItems = [];

  /**
   * 明細行を追加する。
   */
  public function addLineItem(string $statement, string $section, string $item, float $amount): void {
    $this->lineItems[] = [
      's' => $statement,
      'sec' => $section,
      'item' => $item,
      'amt' => $amount,
    ];
  }

  /**
   * 各科目の採用済み優先度。
   *
   * @var array<string,int>
   */
  protected array $priorities = [];

  /**
   * 抽出できた科目を記録する。
   *
   * 同じ科目に複数の行が該当した場合は、優先度の高い行を採用する
   * （完全一致・「合計」行を優先し、内訳行を退ける）。
   */
  public function set(string $key, float $value, string $sourceLabel = '', int $priority = 0): void {
    if (array_key_exists($key, $this->values) && $priority <= ($this->priorities[$key] ?? 0)) {
      return;
    }
    $replaced = array_key_exists($key, $this->values);
    $this->values[$key] = $value;
    $this->priorities[$key] = $priority;
    $this->log[] = sprintf('%s %s ← "%s" = %s', $replaced ? '↻' : '✓', $key, $sourceLabel, number_format($value));
  }

  /**
   * 抽出できた科目数。
   */
  public function count(): int {
    return count($this->values);
  }

}
