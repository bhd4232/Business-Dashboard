# Inventory Shared Stock Pools pilot

Production screenshots from Inventory → Shared Stock Pools on
`feature/erp-pages-pilot` (2026-11-21).

- `stock-pools-list-phone-top.png`, `stock-pools-list-phone.png` — the phone
  list: pinned **Link products**, search, and one compact pool card with source
  product/SKU, source company, the linked companies, linked product count and
  live shared stock. Edit is primary; Delete is under `⋯`.
- `stock-pools-bangla-list-phone.png` — the same list in Bangla.
- `stock-pools-list-desktop.png` — compact desktop rows with source product,
  source company, linked companies, linked count and live shared stock.
- `stock-pools-edit-phone.png`, `stock-pools-create-phone.png` — the Shared
  Stock card with the existing source/member selects and InfoTips. Save keeps
  the existing dirty-only header/floating save flow.
- `stock-pools-trash-phone.png` — Restore primary, permanent delete under `⋯`,
  and the moved-to-trash time.
- `stock-pools-bulk-phone.png`, `stock-pools-bulk-desktop.png` — the existing
  Bulk link products matching tool: companies card, source product cards with
  stock/current-pool state, and one match select per card/row. `Save links`
  stays pinned on a phone; `Suggest matches` stays in the page menu.
- `stock-pools-bulk-bangla-phone.png` — the bulk tool in Bangla.
- `stock-pools-list-320.png`, `stock-pools-bulk-320.png` — 320px checks.

The pool mechanics are unchanged: source product owns the real ledger, members
are pass-through, linked stock stays in sync, delete moves the pool to Trash and
releases members, Restore relinks the remembered members, superadmin-only access,
and Bulk link's existing matching/save path are all preserved.
