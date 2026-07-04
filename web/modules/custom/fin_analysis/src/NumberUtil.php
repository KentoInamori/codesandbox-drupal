<?php

namespace Drupal\fin_analysis;

/**
 * 財務数値の文字列を float に正規化するユーティリティ。
 */
final class NumberUtil {

  /**
   * 日本語会計表記を含む文字列を float に変換する。
   *
   * 対応:
   *  - 全角数字 → 半角
   *  - カンマ区切り (1,234,567)
   *  - 負数表記: △123 / ▲123 / (123) / -123
   *  - 通貨・単位記号 (円, ¥) の除去
   *
   * @return float|null
   *   数値に変換できなければ NULL。
   */
  public static function parse(string $raw): ?float {
    if ($raw === '') {
      return NULL;
    }
    // 全角→半角（数字・記号）。
    $s = mb_convert_kana($raw, 'n', 'UTF-8');
    $s = trim($s);

    $negative = FALSE;
    // 負数記号: 半角/全角ハイフン, 数学マイナス(−), 日本語の△▲。
    if (preg_match('/^[\-−–△▲]/u', $s) || str_contains($s, '△') || str_contains($s, '▲')) {
      $negative = TRUE;
    }
    // 括弧囲み = 負数。
    if (preg_match('/^\(.*\)$/', trim($s)) || preg_match('/^（.*）$/u', trim($s))) {
      $negative = TRUE;
    }

    // 数字・小数点・マイナス以外を除去。
    $clean = preg_replace('/[^0-9.\-]/', '', $s);
    if ($clean === '' || $clean === '-' || $clean === '.') {
      return NULL;
    }
    // 複数のマイナスや末尾マイナスを正規化。
    $clean = str_replace('-', '', $clean);
    if (!is_numeric($clean)) {
      return NULL;
    }
    $value = (float) $clean;
    return $negative ? -$value : $value;
  }

}
