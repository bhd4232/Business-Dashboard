# Dashboard chart in Bangla

The Dashboard density pass translated the dashboard's stat and widget labels,
but the six-month "Sales vs Purchases" chart still printed its month names in
English on a Bangla dashboard: "Jul 2026" … "Dec 2026".

## What changed

- `ReportService::monthlySalesAndPurchases()` now prints each month label
  through `localFormat('M Y')` instead of `format('M Y')`. The English chart
  is unchanged ("Jul 2026" … "Dec 2026"); the Bangla chart reads
  "জুলাই ২০২৬" … "ডিসেম্বর ২০২৬" with Bangla digits and full month names, the
  same way dates are printed elsewhere in Bangla.
- Only the printed label changes. The `Y-m` period key that joins the sales and
  purchase sums stays machine-readable, so every figure, series, order and
  total is the same.
- The reseller portal's profit chart already used `localFormat('M Y')`, so
  both dashboards now follow the admin language for month names.
- No new strings were added, so the translation files are untouched.

## Verification

- `tests/Feature/DashboardChartLanguageTest.php`: 2 tests, 6 assertions —
  English and Bangla labels for six months, amounts unchanged, and the
  dashboard widget hands the Bangla labels to the chart.
- Screenshots in `screenshots/`:
  - `before-1440-bangla-dashboard.png` — the Bangla dashboard before this
    change, with English month labels on the chart (from the density pass).
  - `1440-bangla-chart.png` — the chart at 1440px with Bangla months.
  - `390-bangla-chart.png` — the chart at 390px with Bangla months.
  - `1440-english-chart.png` — the English chart, unchanged.

## Known limit

The chart canvas's y-axis tick figures remain Latin digits; this change covers
the month labels only.
