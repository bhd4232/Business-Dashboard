# Sales automation pilot

Production screenshots from CRM → Sales automation on `feature/erp-pages-pilot`
(2026-11-23). Runs and figures are local demo data only.

- `sales-automation-phone.png` — KPI cards two per row, search and card-only
  AI runs with status/reason/model/cost/tokens/duration.
- `sales-automation-desktop.png` — KPI cards five per row, run rows, Review
  suggestion primary and icon Open inbox/Dismiss.
- `sales-automation-320.png` — two cards per row at the narrowest phone width.
- `sales-automation-768.png` — three cards per row on the tablet breakpoint.
- Bangla and dark-mode captures.

The 14 existing CrmSalesMetrics values and formulas, AI run query, status
filter, Review suggestion/Open inbox/Dismiss actions and crm.view access are
unchanged. KPI labels/descriptions are bilingual; descriptions stay visible
on desktop and hide on phones/tablets to keep the 2/3-column cards compact.
Status labels now render "Handed off" instead of "Handed_off".
