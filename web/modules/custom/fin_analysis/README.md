# Financial Statement Analysis (fin_analysis)

財務諸表（PDF / CSV）を取り込み、財務指標を自動計算し、他社比較・年度比較を行う Drupal 11 カスタムモジュール。

## 機能
- **取込**: PDF / CSV / XBRL（EDINET提出ZIPも可）をアップロードして勘定科目を自動抽出（取込後に確認・手修正可）。手入力にも対応。
- **編集**: 保存済み財務諸表の数値・科目を後から修正（保存時に勘定科目キーを再解決）。
- **一覧の絞り込み**: ダッシュボードを会社・年度・業種で絞り込み、並び替え・ページング。
- **自動計算**: 収益性 / 安全性 / 効率性 / 成長性 / キャッシュフローの各指標を計算。
  - 収益性: ROA, ROE, 売上総利益率, 営業利益率, 経常利益率, 当期純利益率, ROIC(概算)
  - 安全性: 流動比率, 当座比率, 自己資本比率, 負債比率, 固定比率
  - 効率性: 総資産回転率, 棚卸資産回転率/日数, 売上債権回転率/日数
  - 成長性: 売上高/営業利益/純利益/総資産 成長率（前期比）
  - CF: 営業CFマージン, フリーCF, 営業CF対流動負債比率
- **整形表示**: 指標を評価（良好/普通/注意）付きで色分け表示。
- **総合スコア**: 各指標の評価を集約し、健全性グレード（A〜E）・スコア・注意点コメントを分析画面/PDF冒頭に自動表示。
- **業界平均**: 同業種（会社の業種）の平均指標を分析画面に併記し、自社の高低（▲/▼）を表示。
- **トレンドグラフ**: 会社の年度別推移を可視化（画面は Chart.js、PDF はサーバーサイド SVG）。ROE/ROA/利益率/自己資本比率と売上高の推移。
- **表示単位切替**: 分析画面で 円 / 千円 / 百万円 を切り替えて閲覧（`?u=` パラメータ）。
- **保存と比較**: データベースに保存し、複数の財務諸表を横並びで比較（他社比較・年度比較）。
- **エクスポート**: 分析結果・比較表を PDF（mPDF・日本語対応）／CSV（Excel向けUTF-8 BOM付き）で出力。
- **会社管理**: 会社の一覧・追加・編集・削除。財務諸表が紐づく会社は削除不可。

## 画面
- `/finance` … ダッシュボード（一覧）
- `/finance/upload` … 取込フォーム
- `/finance/compare` … 比較（`📄 PDFで出力` から比較PDF）
- `/finance/statement/{id}` … 分析結果（総合スコア・単位切替・PDF/CSV出力）
- `/finance/statement/{id}/edit` … 編集
- `/finance/statement/{id}/delete` … 削除確認
- `/finance/companies` … 会社の管理
- `/finance/company/{id}/trend` … 年度別トレンドグラフ（PDF出力あり）

## 依存・テスト
- `smalot/pdfparser`（PDFテキスト抽出）, `mpdf/mpdf`（PDF出力）, `js/vendor/chart.umd.min.js`（同梱・画面グラフ）
- テスト: `tests/src/Unit`（NumberUtil / AccountMap / CsvParser / HealthScore / SvgChart / XbrlParser）, `tests/src/Kernel`（RatioCalculator / FinStatementEdit / IndustryBenchmark）
  - 実行例: `vendor/bin/phpunit -c web/core --group fin_analysis`

## XBRL 取込について
- EDINET 日本基準（jppfs_cor）のコア要素を対象とした MVP。当期コンテキストの主要科目を抽出します。
- 様式差により取れない科目は取込後の確認画面で手修正してください。ライブ EDINET API 連携は将来対応。

## データモデル
- `fin_company` … 会社
- `fin_statement` … 財務諸表（1社・1会計期間。勘定科目を基底フィールドとして保持）

## サンプル
`sample/sample_2023.csv`, `sample/sample_2024.csv` … 単位「百万円」で取り込んでください。

## 補足
- 金額は取込時に単位（円/千円/百万円）を選択して円換算します。
- PDFは様式が多様なため抽出精度は変動します。確認画面で修正してから保存してください。
