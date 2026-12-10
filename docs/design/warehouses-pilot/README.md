# Inventory Warehouses pilot

Production screenshots from Inventory → Warehouses on
`feature/erp-pages-pilot` (2026-11-21).

- `warehouses-list-phone-top.png`, `warehouses-list-phone.png` — the phone list:
  pinned **Add warehouse**, search and the Default/Active filters, one compact
  card per warehouse with building media, code, address, contact/phone, Default
  chip and Active status. Edit is primary; Delete stays under `⋯` only for a
  warehouse that may be deleted.
- `warehouses-bangla-list-phone.png` — the same list in Bangla.
- `warehouses-list-desktop.png` — compact desktop rows with a building icon,
  name/address, code, contact/phone, Default and Status; the default warehouse
  has no Delete menu.
- `warehouses-edit-phone.png`, `warehouses-create-phone.png` — the Warehouse
  details card. Save keeps the existing dirty-only header/floating save flow;
  the visible footer is the existing Cancel.
- `warehouses-trash-phone.png`, `warehouses-bangla-trash-phone.png` — Restore
  primary, permanent delete under `⋯`, and the moved-to-trash time.
- `warehouses-list-320.png` — the 320px check.

The default-warehouse delete guard, warehouse history guard, one-default rule,
code uniqueness/format, Active/Default filters, stock/purchase/order links,
Delete → Trash, Restore/permanent delete, company scope and permissions are
unchanged. No view page or new KPI strip was added.
