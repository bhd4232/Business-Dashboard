# Reports pilot — report filters, KPIs, report tabs and table

Production screenshots from the Reports page on `feature/erp-pages-pilot`
(2026-11-17), using the Low Stock Report so the table has rows.

- `reports-list-desktop.png` — the existing native Filament filter/KPI/report
  tabs and full report table.
- `reports-list-phone.png` — six KPIs in a compact two-column grid; the dense
  report table keeps all its columns and scrolls horizontally instead of
  clipping; report tabs remain horizontally scrollable.
- `reports-list-bangla.png` — Bangla page state.

The Reports Blade view still contains no page-local CSS or `zz-` classes; the
page class and styles live in the shared theme. Report definitions, filters,
date presets, totals, exports and permissions are unchanged.
