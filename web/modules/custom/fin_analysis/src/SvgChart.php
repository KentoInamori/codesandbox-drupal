<?php

namespace Drupal\fin_analysis;

/**
 * 依存ライブラリ無しでインライン SVG のグラフを生成する。
 *
 * PDF（mPDF）に埋め込むための折れ線・棒グラフを描画する。
 * 画面側は Chart.js を用いるため、こちらは静的出力に特化する。
 */
class SvgChart {

  const W = 680;
  const H = 320;
  const PAD_L = 60;
  const PAD_R = 20;
  const PAD_T = 44;
  const PAD_B = 42;

  /**
   * 複数系列の折れ線グラフ（NULL は欠損として線を切る）。
   *
   * @param array $series
   *   [['label','color','values'=>?float[]], ...]。
   * @param array $xLabels
   *   X 軸ラベル（各データ点に対応）。
   * @param array $opts
   *   ['title'=>string, 'unit'=>'%'|'']。
   */
  public function lineChart(array $series, array $xLabels, array $opts = []): string {
    $unit = $opts['unit'] ?? '';
    [$min, $max] = $this->range($this->collectValues($series));
    $plotW = self::W - self::PAD_L - self::PAD_R;
    $plotH = self::H - self::PAD_T - self::PAD_B;
    $n = count($xLabels);

    $svg = $this->open($opts['title'] ?? '');
    $svg .= $this->grid($min, $max, $unit);
    $svg .= $this->xAxisLabels($xLabels, $n, $plotW);

    foreach ($series as $s) {
      $color = $s['color'] ?? '#2f6fed';
      $pts = [];
      foreach ($s['values'] as $i => $v) {
        if ($v === NULL) {
          continue;
        }
        $x = $this->xPos($i, $n, $plotW);
        $y = $this->yPos($v, $min, $max, $plotH);
        $pts[] = [$x, $y];
      }
      if (count($pts) > 1) {
        $d = implode(' ', array_map(fn($p) => $p[0] . ',' . $p[1], $pts));
        $svg .= '<polyline fill="none" stroke="' . $color . '" stroke-width="2" points="' . $d . '" />';
      }
      foreach ($pts as $p) {
        $svg .= '<circle cx="' . $p[0] . '" cy="' . $p[1] . '" r="3" fill="' . $color . '" />';
      }
    }

    $svg .= $this->legend($series);
    $svg .= '</svg>';
    return $svg;
  }

  /**
   * 単系列の棒グラフ。
   *
   * @param float[] $values
   *   各バーの値（NULL 可）。
   * @param array $xLabels
   *   X 軸ラベル。
   * @param array $opts
   *   ['title'=>string, 'unit'=>string, 'color'=>string]。
   */
  public function barChart(array $values, array $xLabels, array $opts = []): string {
    $unit = $opts['unit'] ?? '';
    $color = $opts['color'] ?? '#2f6fed';
    [$min, $max] = $this->range($values, TRUE);
    $plotW = self::W - self::PAD_L - self::PAD_R;
    $plotH = self::H - self::PAD_T - self::PAD_B;
    $n = count($xLabels);

    $svg = $this->open($opts['title'] ?? '');
    $svg .= $this->grid($min, $max, $unit);
    $svg .= $this->xAxisLabels($xLabels, $n, $plotW);

    $slot = $n > 0 ? $plotW / $n : $plotW;
    $barW = $slot * 0.5;
    $base = $this->yPos(max($min, 0), $min, $max, $plotH);
    foreach ($values as $i => $v) {
      if ($v === NULL) {
        continue;
      }
      $cx = self::PAD_L + $slot * ($i + 0.5);
      $y = $this->yPos($v, $min, $max, $plotH);
      $top = min($y, $base);
      $h = abs($base - $y);
      $svg .= '<rect x="' . ($cx - $barW / 2) . '" y="' . $top . '" width="' . $barW . '" height="' . $h . '" fill="' . $color . '" />';
    }

    $svg .= '</svg>';
    return $svg;
  }

  /**
   * SVG 開始タグ＋タイトル。
   */
  protected function open(string $title): string {
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . self::W . ' ' . self::H . '" width="100%">';
    $svg .= '<rect x="0" y="0" width="' . self::W . '" height="' . self::H . '" fill="#ffffff" />';
    if ($title !== '') {
      $svg .= '<text x="' . self::PAD_L . '" y="20" font-size="14" font-weight="bold" fill="#1f2937">' . $this->esc($title) . '</text>';
    }
    return $svg;
  }

  /**
   * 横グリッド線と Y 軸ラベル。
   */
  protected function grid(float $min, float $max, string $unit): string {
    $plotH = self::H - self::PAD_T - self::PAD_B;
    $right = self::W - self::PAD_R;
    $svg = '';
    $steps = 4;
    for ($i = 0; $i <= $steps; $i++) {
      $v = $min + ($max - $min) * $i / $steps;
      $y = $this->yPos($v, $min, $max, $plotH);
      $svg .= '<line x1="' . self::PAD_L . '" y1="' . $y . '" x2="' . $right . '" y2="' . $y . '" stroke="#e2e8f0" stroke-width="1" />';
      $svg .= '<text x="' . (self::PAD_L - 6) . '" y="' . ($y + 4) . '" font-size="10" text-anchor="end" fill="#6b7280">' . $this->esc($this->fmt($v, $unit)) . '</text>';
    }
    return $svg;
  }

  /**
   * X 軸ラベル。
   */
  protected function xAxisLabels(array $xLabels, int $n, float $plotW): string {
    $svg = '';
    $y = self::H - self::PAD_B + 16;
    foreach (array_values($xLabels) as $i => $label) {
      $x = $this->xPos($i, $n, $plotW);
      $svg .= '<text x="' . $x . '" y="' . $y . '" font-size="10" text-anchor="middle" fill="#6b7280">' . $this->esc((string) $label) . '</text>';
    }
    return $svg;
  }

  /**
   * 凡例（上部）。
   */
  protected function legend(array $series): string {
    $svg = '';
    $x = self::PAD_L + 120;
    foreach ($series as $s) {
      $color = $s['color'] ?? '#2f6fed';
      $svg .= '<rect x="' . $x . '" y="12" width="10" height="10" fill="' . $color . '" />';
      $svg .= '<text x="' . ($x + 14) . '" y="21" font-size="10" fill="#25324d">' . $this->esc($s['label'] ?? '') . '</text>';
      $x += 24 + mb_strlen($s['label'] ?? '') * 9 + 14;
    }
    return $svg;
  }

  /**
   * 値配列から [min, max] を求める（余白付き）。
   */
  protected function range(array $values, bool $zeroBase = FALSE): array {
    $nums = array_values(array_filter($values, fn($v) => $v !== NULL));
    if (!$nums) {
      return [0.0, 1.0];
    }
    $min = min($nums);
    $max = max($nums);
    if ($zeroBase && $min > 0) {
      $min = 0.0;
    }
    if ($min === $max) {
      $max = $min + 1;
      $min = $min - 1;
    }
    // 上下に 8% の余白。
    $pad = ($max - $min) * 0.08;
    return [$min - $pad, $max + $pad];
  }

  /**
   * 全系列の値をまとめる。
   */
  protected function collectValues(array $series): array {
    $all = [];
    foreach ($series as $s) {
      foreach ($s['values'] as $v) {
        $all[] = $v;
      }
    }
    return $all;
  }

  /**
   * X 座標。
   */
  protected function xPos(int $i, int $n, float $plotW): float {
    if ($n <= 1) {
      return self::PAD_L + $plotW / 2;
    }
    return self::PAD_L + $plotW * $i / ($n - 1);
  }

  /**
   * Y 座標。
   */
  protected function yPos(float $v, float $min, float $max, float $plotH): float {
    if ($max === $min) {
      return self::PAD_T + $plotH / 2;
    }
    return self::PAD_T + ($max - $v) / ($max - $min) * $plotH;
  }

  /**
   * 軸ラベルの数値整形。
   */
  protected function fmt(float $v, string $unit): string {
    if ($unit === '%') {
      return number_format($v, 1) . '%';
    }
    if ($unit === '百万円') {
      return number_format($v / 1000000) . '百万';
    }
    return number_format($v);
  }

  /**
   * SVG テキスト用エスケープ。
   */
  protected function esc(string $text): string {
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
  }

}
