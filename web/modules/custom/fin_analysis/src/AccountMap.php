<?php

namespace Drupal\fin_analysis;

/**
 * 勘定科目の正規データ。
 *
 * 内部キー(canonical key)と、その日本語/英語の別名(エイリアス)、
 * 表示ラベル、所属する財務諸表(BS/PL/CF)を一元管理する。
 * パーサとエンティティの両方がこの定義を参照する。
 */
final class AccountMap {

  /**
   * 勘定科目の定義。
   *
   * key => [label, statement(bs|pl|cf), aliases[]]
   */
  public static function definitions(): array {
    return [
      // ----- 貸借対照表 (BS) -----
      'total_assets' => [
        'label' => '資産合計（総資産）',
        'statement' => 'bs',
        'aliases' => ['資産合計', '総資産', '資産の部合計', '資産の部 合計', 'total assets'],
      ],
      'current_assets' => [
        'label' => '流動資産合計',
        'statement' => 'bs',
        'aliases' => ['流動資産合計', '流動資産', 'current assets'],
      ],
      'fixed_assets' => [
        'label' => '固定資産合計',
        'statement' => 'bs',
        'aliases' => ['固定資産合計', '固定資産', '非流動資産', 'non-current assets', 'fixed assets'],
      ],
      'cash' => [
        'label' => '現金及び預金',
        'statement' => 'bs',
        'aliases' => ['現金及び預金', '現金預金', '現金及び現金同等物', 'cash and deposits', 'cash'],
      ],
      'receivables' => [
        'label' => '売上債権',
        'statement' => 'bs',
        'aliases' => ['売上債権', '受取手形及び売掛金', '受取手形・売掛金', '売掛金及び受取手形', '売掛金', '受取手形', 'trade receivables', 'accounts receivable'],
      ],
      'inventory' => [
        'label' => '棚卸資産',
        'statement' => 'bs',
        'aliases' => ['棚卸資産', 'たな卸資産', '商品及び製品', '商品', '製品', 'inventories', 'inventory'],
      ],
      'total_liabilities' => [
        'label' => '負債合計',
        'statement' => 'bs',
        'aliases' => ['負債合計', '負債の部合計', '負債の部 合計', 'total liabilities'],
      ],
      'current_liabilities' => [
        'label' => '流動負債合計',
        'statement' => 'bs',
        'aliases' => ['流動負債合計', '流動負債', 'current liabilities'],
      ],
      'fixed_liabilities' => [
        'label' => '固定負債合計',
        'statement' => 'bs',
        'aliases' => ['固定負債合計', '固定負債', '非流動負債', 'non-current liabilities'],
      ],
      'interest_bearing_debt' => [
        'label' => '有利子負債',
        'statement' => 'bs',
        'aliases' => ['有利子負債', '短期借入金', '長期借入金', '社債', 'interest-bearing debt'],
      ],
      'net_assets' => [
        'label' => '純資産合計',
        'statement' => 'bs',
        'aliases' => ['純資産合計', '純資産', '純資産の部合計', '純資産の部 合計', 'net assets', 'total equity'],
      ],
      'equity' => [
        'label' => '自己資本（株主資本）',
        'statement' => 'bs',
        'aliases' => ['自己資本', '株主資本合計', '株主資本', "shareholders' equity", 'equity'],
      ],

      // ----- 損益計算書 (PL) -----
      'revenue' => [
        'label' => '売上高',
        'statement' => 'pl',
        'aliases' => ['売上高', '営業収益', '売上収益', '経常収益', 'net sales', 'revenue', 'sales'],
      ],
      'cogs' => [
        'label' => '売上原価',
        'statement' => 'pl',
        'aliases' => ['売上原価', 'cost of sales', 'cost of goods sold'],
      ],
      'gross_profit' => [
        'label' => '売上総利益',
        'statement' => 'pl',
        'aliases' => ['売上総利益', '売上総利益（損失）', 'gross profit'],
      ],
      'operating_income' => [
        'label' => '営業利益',
        'statement' => 'pl',
        'aliases' => ['営業利益', '営業利益（損失）', '営業損益', 'operating income', 'operating profit'],
      ],
      'ordinary_income' => [
        'label' => '経常利益',
        'statement' => 'pl',
        'aliases' => ['経常利益', '経常利益（損失）', 'ordinary income', 'ordinary profit'],
      ],
      'net_income' => [
        'label' => '当期純利益',
        'statement' => 'pl',
        'aliases' => ['当期純利益', '親会社株主に帰属する当期純利益', '当期純利益（損失）', '当期利益', 'net income', 'profit attributable to owners'],
      ],
      'interest_expense' => [
        'label' => '支払利息',
        'statement' => 'pl',
        'aliases' => ['支払利息', 'interest expense'],
      ],

      // ----- キャッシュ・フロー計算書 (CF) -----
      'operating_cf' => [
        'label' => '営業活動によるCF',
        'statement' => 'cf',
        'aliases' => ['営業活動によるキャッシュ・フロー', '営業活動によるキャッシュフロー', '営業活動によるCF', '営業キャッシュ・フロー', '営業ＣＦ', '営業CF', 'operating cash flow', 'cash flow from operating activities'],
      ],
      'investing_cf' => [
        'label' => '投資活動によるCF',
        'statement' => 'cf',
        'aliases' => ['投資活動によるキャッシュ・フロー', '投資活動によるキャッシュフロー', '投資活動によるCF', '投資キャッシュ・フロー', '投資ＣＦ', '投資CF', 'investing cash flow', 'cash flow from investing activities'],
      ],
      'financing_cf' => [
        'label' => '財務活動によるCF',
        'statement' => 'cf',
        'aliases' => ['財務活動によるキャッシュ・フロー', '財務活動によるキャッシュフロー', '財務活動によるCF', '財務キャッシュ・フロー', '財務ＣＦ', '財務CF', 'financing cash flow', 'cash flow from financing activities'],
      ],
    ];
  }

  /**
   * 全ての内部キー一覧を返す。
   */
  public static function keys(): array {
    return array_keys(self::definitions());
  }

  /**
   * 指定キーの表示ラベルを返す。
   */
  public static function label(string $key): string {
    return self::definitions()[$key]['label'] ?? $key;
  }

  /**
   * 諸表(bs/pl/cf)ごとにグループ化した定義を返す。
   */
  public static function byStatement(): array {
    $groups = ['bs' => [], 'pl' => [], 'cf' => []];
    foreach (self::definitions() as $key => $def) {
      $groups[$def['statement']][$key] = $def;
    }
    return $groups;
  }

  /**
   * 明細行が属する諸表区分(bs/pl/cf/other)を推定する。
   *
   * @param string $statementHint
   *   CSVの諸表区分列の値など（あれば最優先）。
   * @param string|null $canonicalKey
   *   解決済みの内部キー（あれば定義から判定）。
   * @param string $item
   *   科目名（キーワードで推定）。
   */
  public static function classifyStatement(string $statementHint, ?string $canonicalKey, string $item): string {
    $hint = mb_strtolower(trim($statementHint));
    if ($hint !== '') {
      if (str_contains($hint, 'bs') || str_contains($hint, '貸借') || str_contains($hint, 'b/s') || str_contains($hint, '資産')) {
        return 'bs';
      }
      if (str_contains($hint, 'pl') || str_contains($hint, '損益') || str_contains($hint, 'p/l')) {
        return 'pl';
      }
      if (str_contains($hint, 'cf') || str_contains($hint, 'キャッシュ') || str_contains($hint, 'c/f') || str_contains($hint, 'cash')) {
        return 'cf';
      }
    }
    if ($canonicalKey !== NULL) {
      return self::definitions()[$canonicalKey]['statement'] ?? 'other';
    }
    // 科目名のキーワードから推定。
    if (preg_match('/(キャッシュ|フロー|現金同等|営業活動|投資活動|財務活動)/u', $item)) {
      return 'cf';
    }
    if (preg_match('/(売上|利益|損失|費用|原価|収益|販売費|営業外|特別|法人税)/u', $item)) {
      return 'pl';
    }
    if (preg_match('/(資産|負債|純資産|資本|預金|債権|債務|借入|社債|剰余金|引当金|株式)/u', $item)) {
      return 'bs';
    }
    return 'other';
  }

  /**
   * 勘定科目ではない「ノイズ行」（タイトル・年度・単位注記など）かを判定する。
   *
   * 会社名・諸表タイトル・単位表記・年度・ページ番号などを除外する。
   * 本物の勘定科目に含まれない語のみをキーワードにしているため、
   * 「株主資本合計」「期末現金残高」等の実科目は除外しない。
   */
  public static function isNoiseLabel(string $rawLabel): bool {
    $norm = self::normalize($rawLabel);
    if ($norm === '') {
      return TRUE;
    }
    $noise = [
      '会社', '御中', '単位', '年度', '会計期間', '決算', '注記', 'ページ', 'page',
      '計算書', '貸借対照表', '損益計算書', '変動計算書', '代表者', '所在地', '設立',
      '上場', '証券コード', '百万円', '千円', '千株', '株式数', '発行済', '四半期',
    ];
    foreach ($noise as $kw) {
      if (str_contains($norm, self::normalize($kw))) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * 文字列を正規化（空白・記号除去、英字小文字化）。
   */
  public static function normalize(string $text): string {
    // 全角空白・半角空白・各種区切りを除去。
    $text = preg_replace('/[\s\x{3000}]+/u', '', $text);
    $text = str_replace(['・', '･', ':', '：', '　'], '', $text);
    return mb_strtolower($text);
  }

  /**
   * 正規化済みラベル → 内部キー の逆引きテーブルを返す。
   *
   * 長い別名から先にマッチさせたいので、別名長の降順で返す。
   */
  public static function aliasLookup(): array {
    $lookup = [];
    foreach (self::definitions() as $key => $def) {
      foreach ($def['aliases'] as $alias) {
        $lookup[self::normalize($alias)] = $key;
      }
    }
    // 長いキー（具体的な科目名）を優先。
    uksort($lookup, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
    return $lookup;
  }

  /**
   * 任意のラベル文字列から内部キーを推定する。完全一致 → 前方/部分一致の順。
   */
  public static function resolve(string $rawLabel): ?string {
    $detail = self::resolveDetailed($rawLabel);
    return $detail['key'] ?? NULL;
  }

  /**
   * ラベルを解決し、一致の強さ（完全一致か部分一致か）も返す。
   *
   * @return array{key:string,exact:bool}|null
   *   一致しなければ NULL。
   */
  public static function resolveDetailed(string $rawLabel): ?array {
    $norm = self::normalize($rawLabel);
    if ($norm === '') {
      return NULL;
    }
    $lookup = self::aliasLookup();
    // 完全一致。
    if (isset($lookup[$norm])) {
      return ['key' => $lookup[$norm], 'exact' => TRUE];
    }
    // 部分一致（ラベルが別名を含む / 別名がラベルを含む）。
    // 2文字以上のときのみ（「円」等の暴発を防ぐ）。
    if (mb_strlen($norm) >= 2) {
      foreach ($lookup as $alias => $key) {
        if (mb_strlen($alias) >= 2 && (str_contains($norm, $alias) || str_contains($alias, $norm))) {
          return ['key' => $key, 'exact' => FALSE];
        }
      }
    }
    return NULL;
  }

  /**
   * ラベルからマッチ優先度を算出する。値が競合したとき、より確からしい行を採用する。
   */
  public static function matchPriority(string $rawLabel, bool $exact): int {
    $priority = $exact ? 10 : 0;
    $norm = self::normalize($rawLabel);
    // 「合計」「total」を含む行は採用優先。
    if (str_contains($norm, '合計') || str_contains(mb_strtolower($rawLabel), 'total')) {
      $priority += 5;
    }
    // 「その他」「うち」「税引前」などの内訳・派生行は優先度を下げる。
    foreach (['その他', 'うち', '税引前', '控除', '増減'] as $weak) {
      if (str_contains($rawLabel, $weak)) {
        $priority -= 5;
        break;
      }
    }
    return $priority;
  }

}
