/**
 * @file
 * 会社トレンドページのグラフ描画（Chart.js）。
 *
 * drupalSettings.finAnalysis.trend の系列を読み、収益性/安全性の折れ線と
 * 売上高の棒グラフを描画する。
 */
(function (Drupal, drupalSettings) {
  'use strict';

  Drupal.behaviors.finAnalysisCharts = {
    attach: function (context) {
      var trend = drupalSettings.finAnalysis && drupalSettings.finAnalysis.trend;
      if (!trend || typeof Chart === 'undefined') {
        return;
      }

      var ratiosEl = document.getElementById('fin-chart-ratios');
      if (ratiosEl && !ratiosEl.dataset.finDone) {
        ratiosEl.dataset.finDone = '1';
        new Chart(ratiosEl, {
          type: 'line',
          data: {
            labels: trend.years,
            datasets: trend.ratios.map(function (s) {
              return {
                label: s.label,
                data: s.values,
                borderColor: s.color,
                backgroundColor: s.color,
                spanGaps: true,
                tension: 0.2
              };
            })
          },
          options: {
            responsive: true,
            plugins: { title: { display: true, text: '収益性・安全性の推移 (%)' } },
            scales: { y: { ticks: { callback: function (v) { return v + '%'; } } } }
          }
        });
      }

      var revEl = document.getElementById('fin-chart-revenue');
      if (revEl && !revEl.dataset.finDone) {
        revEl.dataset.finDone = '1';
        new Chart(revEl, {
          type: 'bar',
          data: {
            labels: trend.years,
            datasets: [{
              label: trend.revenue.label,
              data: trend.revenue.values,
              backgroundColor: '#2f6fed'
            }]
          },
          options: {
            responsive: true,
            plugins: { title: { display: true, text: '売上高の推移 (円)' } }
          }
        });
      }
    }
  };
})(Drupal, drupalSettings);
