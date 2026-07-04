<?php

namespace Drupal\fin_analysis\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\fin_analysis\Entity\Company;
use Symfony\Component\HttpFoundation\Response;

/**
 * 会社の一覧・管理コントローラ。
 */
class CompanyController extends ControllerBase {

  /**
   * 登録済みの会社一覧。
   */
  public function list() {
    $build = [];
    $build['#attached']['library'][] = 'fin_analysis/styles';
    $build['#cache']['max-age'] = 0;

    $canManage = $this->currentUser()->hasPermission('manage financial data');

    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-toolbar']],
      'back' => [
        '#type' => 'link',
        '#title' => $this->t('← 財務分析トップ'),
        '#url' => Url::fromRoute('fin_analysis.dashboard'),
        '#attributes' => ['class' => ['button']],
      ],
    ];
    if ($canManage) {
      $build['actions']['add'] = [
        '#type' => 'link',
        '#title' => $this->t('＋ 会社を追加'),
        '#url' => Url::fromRoute('fin_analysis.company_add'),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ];
    }

    $companyStorage = $this->entityTypeManager()->getStorage('fin_company');
    $statementStorage = $this->entityTypeManager()->getStorage('fin_statement');
    $companies = $companyStorage->loadMultiple($companyStorage->getQuery()->accessCheck(FALSE)->sort('name')->execute());

    if (!$companies) {
      $build['empty'] = [
        '#markup' => '<p class="fin-empty">会社がまだ登録されていません。財務諸表を取り込むか「会社を追加」から登録してください。</p>',
      ];
      return $build;
    }

    // 会社ごとの諸表件数をまとめて取得。
    $counts = [];
    foreach ($statementStorage->loadMultiple() as $s) {
      $company = $s->getCompany();
      if ($company) {
        $counts[$company->id()] = ($counts[$company->id()] ?? 0) + 1;
      }
    }

    $rows = [];
    foreach ($companies as $company) {
      /** @var \Drupal\fin_analysis\Entity\Company $company */
      $ops = [];
      // 推移は2期以上あるときだけ導線を出す。
      if (($counts[$company->id()] ?? 0) >= 2) {
        $ops[] = [
          '#type' => 'link',
          '#title' => $this->t('📈 推移'),
          '#url' => Url::fromRoute('fin_analysis.company_trend', ['fin_company' => $company->id()]),
        ];
      }
      if ($canManage) {
        $ops[] = [
          '#type' => 'link',
          '#title' => $this->t('編集'),
          '#url' => Url::fromRoute('fin_analysis.company_edit', ['fin_company' => $company->id()]),
        ];
        $ops[] = [
          '#type' => 'link',
          '#title' => $this->t('削除'),
          '#url' => Url::fromRoute('fin_analysis.company_delete', ['fin_company' => $company->id()]),
          '#attributes' => ['class' => ['fin-danger']],
        ];
      }
      $rows[] = [
        $company->getName(),
        $company->getCode() ?: '—',
        $company->getIndustry() ?: '—',
        ['data' => $counts[$company->id()] ?? 0, 'class' => ['fin-num']],
        [
          'data' => [
            '#type' => 'container',
            '#attributes' => ['class' => ['fin-ops']],
            'links' => $ops,
          ],
        ],
      ];
    }

    $build['table'] = [
      '#type' => 'table',
      '#header' => ['会社名', 'コード/識別子', '業種', '諸表数', '操作'],
      '#rows' => $rows,
      '#attributes' => ['class' => ['fin-table']],
    ];

    return $build;
  }

  /**
   * 会社の年度別トレンドグラフ（Chart.js）ページ。
   */
  public function trend(Company $fin_company) {
    $build = [];
    $build['#attached']['library'][] = 'fin_analysis/styles';
    $build['#cache']['max-age'] = 0;

    $build['title'] = [
      '#markup' => '<h2 class="fin-stmt-title">' . htmlspecialchars($fin_company->getName()) . ' の推移</h2>',
    ];

    /** @var \Drupal\fin_analysis\TrendData $trendData */
    $trendData = \Drupal::service('fin_analysis.trend_data');
    $trend = $trendData->forCompany($fin_company);

    $build['toolbar'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-toolbar']],
      'back' => [
        '#type' => 'link',
        '#title' => $this->t('← 会社の管理'),
        '#url' => Url::fromRoute('fin_analysis.companies'),
        '#attributes' => ['class' => ['button']],
      ],
    ];
    if ($trend['count'] >= 2) {
      $build['toolbar']['pdf'] = [
        '#type' => 'link',
        '#title' => $this->t('📄 PDFで出力'),
        '#url' => Url::fromRoute('fin_analysis.company_trend_pdf', ['fin_company' => $fin_company->id()]),
        '#attributes' => ['class' => ['button']],
      ];
    }

    if ($trend['count'] < 2) {
      $build['note'] = [
        '#markup' => '<p class="fin-empty">推移グラフには2期以上の財務諸表が必要です（現在 ' . (int) $trend['count'] . ' 期）。</p>',
      ];
      return $build;
    }

    $build['#attached']['library'][] = 'fin_analysis/charts';
    $build['#attached']['drupalSettings']['finAnalysis']['trend'] = [
      'years' => $trend['years'],
      'ratios' => array_map(fn($r) => ['label' => $r['label'], 'color' => $r['color'], 'values' => $r['values']], $trend['ratios']),
      'revenue' => $trend['revenue'],
    ];
    $build['charts'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['fin-charts']],
      'ratios' => ['#type' => 'html_tag', '#tag' => 'canvas', '#attributes' => ['id' => 'fin-chart-ratios', 'height' => '140']],
      'revenue' => ['#type' => 'html_tag', '#tag' => 'canvas', '#attributes' => ['id' => 'fin-chart-revenue', 'height' => '140']],
    ];

    return $build;
  }

  /**
   * 会社トレンドを PDF（サーバーサイド SVG）で返す。
   */
  public function trendPdf(Company $fin_company): Response {
    /** @var \Drupal\fin_analysis\PdfReportGenerator $generator */
    $generator = \Drupal::service('fin_analysis.pdf_report_generator');
    $pdf = $generator->companyTrendPdf($fin_company);
    return new Response($pdf, 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => 'inline; filename="finance-trend-' . $fin_company->id() . '.pdf"',
      'Content-Length' => (string) strlen($pdf),
    ]);
  }

}
