# Reseller Withdrawal Requests pilot — compact queue and payment dialog

Production screenshots from Resellers → Withdrawal Requests on
`feature/erp-pages-pilot` (2026-11-21).

- `reseller-payout-requests-list-desktop.png` / `...-phone.png` — compact
  request rows and phone cards with reseller/phone, amount, method, account
  details, status and requested time. Requested rows get Approve primary and
  Mark paid; approved rows get Mark paid; Reject sits under `⋯`.
- `reseller-payout-requests-list-bangla.png` — Bangla phone state with
  translated title, statuses, methods and action labels.
- `reseller-payout-requests-mark-paid-desktop.png` / `...-phone.png` — Mark
  paid dialog with Payment reference, Fund source, Expense category and Note in
  a Payment card.

The page is a compact queue with no KPI strip, create, view, edit or Trash.
Requested → approved → paid / rejected, the balance hold/release rules, the
pending Finance debit voucher, SMS notification, filters, search and module
access are unchanged.
