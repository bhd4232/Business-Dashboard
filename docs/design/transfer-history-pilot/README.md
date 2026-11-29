# Inventory Transfer history pilot

Production screenshots from Inventory → Transfer history on
`feature/erp-pages-pilot` (2026-11-22).

- `transfer-history-phone-top.png`, `transfer-history-phone.png` — the phone
  report: compact cards with product/SKU or variation, date, the From → To
  warehouse flow, quantity and note.
- `transfer-history-bangla-phone.png` — the same report in Bangla.
- `transfer-history-desktop.png` — compact rows with date, product/SKU, from
  and to warehouse, quantity and note.
- `transfer-history-320.png` — the 320px check.

The page remains read-only: no create, edit, view or Trash page. The existing
from-warehouse/product filters, search, pagination, paired transfer-leg query,
company scope and `inventory.view` permission are unchanged.
