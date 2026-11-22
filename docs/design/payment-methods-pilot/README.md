# Payment Methods pilot

Production screenshots from Site → Payment Methods on `feature/erp-pages-pilot`
(2026-11-22). Account numbers and instructions are local demo data only.

- `payment-methods-list-phone.png` / `-bangla-phone.png` — card-only phone list
  with a type icon, method/account, active status, type/company chunks, sort
  order, instruction excerpt, updated time and Edit primary.
- `payment-methods-list-desktop.png` / `-bangla-desktop.png` — compact rows with
  method/account, type, company, active state and sort order; the existing
  drag/reorder control stays in the toolbar.
- `payment-methods-edit-phone.png` / `-edit-desktop.png` — Payment Method and
  Manual transfer details cards; the existing conditional manual fields,
  InfoTips, type/name uniqueness and dirty-only save flow are preserved.
- `payment-methods-edit-bangla-phone.png` / `-edit-bangla-desktop.png` — Bangla.
- `payment-methods-trash-phone.png`, `-trash-desktop.png`,
  `payment-methods-trash-bangla-phone.png` — Restore-first Trash with permanent
  delete under `⋯` and the moved-to-trash time.
- `payment-methods-create-phone.png` — New payment method form.
- `payment-methods-list-320.png` — 320px check.
- `payment-methods-list-dark-phone.png` — dark-mode check.

Cash on Delivery / online-gateway uniqueness (including Trash), reseller-only
filtering, checkout visibility, account/instruction fields, type/name
validation, company scope, Delete → Trash, restore and permissions are
unchanged. No KPI strip was added.
