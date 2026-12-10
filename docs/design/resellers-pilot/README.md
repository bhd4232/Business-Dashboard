# Resellers pilot — list, view, edit and Trash

Production screenshots from the Resellers admin resource on
`feature/erp-pages-pilot` (2026-11-16). This page has no Create route: resellers
arrive from the storefront application form, and staff approve/reject them.

## Pages

- `resellers-list-desktop.png` / `resellers-list-phone.png` — four KPIs,
  real-status tabs, compact two-line rows and phone cards.
- `resellers-list-bangla.png` — Bangla phone state.
- `resellers-view-desktop.png` / `resellers-view-phone.png` — identity header,
  four facts, Applicant/Store cards, application note and Store Orders/Products.
- `resellers-edit-desktop.png` / `resellers-edit-phone.png` — Applicant and
  Reseller open cards; read-only store orders/products stay on the view page.
- `resellers-trash-desktop.png` / `resellers-trash-phone.png` — same list layer
  with Restore and permanent delete under `⋯`.

## Proposed decisions for owner review

- KPIs: Active resellers, Pending withdrawals, Commission due, Reseller sales
  this month.
- Tabs: All, Pending, Approved, Rejected (the real reseller statuses; `none` is
  excluded because those records stay in Customers).
- Row action: **Approve** is the primary action while an application is pending;
  **Open** is primary for approved/rejected records. Reject is a compact danger
  icon; Edit, portal access and password actions stay under `⋯`.
- Trash: **Restore** is explicit; permanent delete stays under `⋯`.

The KPI definitions and conditional primary action need owner approval before
this reaches `main`. No fields, validation, permissions, status rules or money
logic changed.
