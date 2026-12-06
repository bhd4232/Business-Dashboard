# Inventory Stock by Warehouse pilot

Production screenshots from Inventory → Stock by warehouse on
`feature/erp-pages-pilot` (2026-11-21).

- `warehouse-stock-phone-top.png`, `warehouse-stock-phone.png` — the phone report:
  selected-warehouse filter chip, search/filter controls and one compact
  product card with SKU/category, status, the selected warehouse's stock, total
  stock, reorder level and a Low stock chip.
- `warehouse-stock-bangla-phone.png` — the same report in Bangla.
- `warehouse-stock-desktop.png` — compact two-line product rows with warehouse
  stock, total stock and status.
- `warehouse-stock-320.png` — the 320px check.

The report remains read-only: no create, edit, view or Trash page. Warehouse
filtering, low-stock SQL, simple/variant/shared-pool stock calculations,
company scope and `inventory.view` permission are unchanged.
