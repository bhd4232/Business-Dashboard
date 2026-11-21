# Inventory Stock Movements pilot

Production screenshots from Inventory → Stock Movement on
`feature/erp-pages-pilot` (2026-11-21).

- `stock-movements-list-phone-top.png`, `stock-movements-list-phone.png` — the
  phone ledger: pinned **Add movement**, search/filters, and one compact card per
  movement with product/variation, type badge, warehouse/date, signed stock
  impact, entered quantity and reason. View is primary; Edit is under `⋯`.
- `stock-movements-bangla-list-phone.png` — the same ledger in Bangla.
- `stock-movements-list-desktop.png` — compact desktop rows with product/SKU or
  variation, warehouse, type, signed impact, reason and created time.
- `stock-movements-view-phone.png`, `stock-movements-view-desktop.png` — the
  identity card, stock/warehouse/type/date facts and Movement details.
- `stock-movements-create-phone.png`, `stock-movements-edit-phone.png` — the
  shared Movement details card. Save keeps the existing dirty-only header/floating
  save flow; the visible footer is the existing Cancel.
- `stock-movements-transfer-phone.png` — the existing Transfer stock action in
  its card-styled dialog.
- `stock-movements-list-320.png` — the 320px check.

The ledger stays immutable: there is no bulk delete and no Delete action on a
movement; it is corrected by another movement. Stock validation, damage source,
warehouse transfers, type rules, permissions and company scope are unchanged.
No new KPI strip or Trash page was added.
