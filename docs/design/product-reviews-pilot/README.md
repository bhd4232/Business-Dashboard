# Product reviews pilot

Production screenshots from Site → Product Reviews on `feature/erp-pages-pilot`
(2026-11-22). Review names and comments are local demo data only.

- `product-reviews-list-phone.png` — card-only phone list with a rating tile,
  product/customer/order, status, quoted comment, submitted time and the
  Approve primary action with Reject under `⋯`.
- `product-reviews-list-phone.png` / `-bangla-phone.png` — English and Bangla.
- `product-reviews-list-desktop.png` / `-bangla-desktop.png` — compact desktop
  rows with product, customer/order, stars, comment, status and submitted time.
- `product-reviews-trash-phone.png`, `product-reviews-bangla-trash-phone.png`,
  `product-reviews-trash-desktop.png` — Restore-first Trash with permanent delete
  under `⋯` and the moved-to-trash time.
- `product-reviews-list-320.png` — 320px check.
- `product-reviews-list-dark-phone.png` — dark-mode check.

Approve/Reject remain moderation-only actions; bulk Approve/Reject and Delete
are unchanged. There is no create, edit or view page. The status filter, search,
company scope and `canManageSettings` access stay as they were. No KPI strip was
added.
