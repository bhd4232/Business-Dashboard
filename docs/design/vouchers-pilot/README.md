# Vouchers pilot — list and form

Screenshots from the Vouchers pilot (2026-11-14).

- `vouchers-list-desktop.png` — four KPI cards, tabs and shared list table.
- `vouchers-list-phone.png` — 2×2 KPIs, tabs and phone voucher cards with actions.
- `vouchers-form-desktop.png` — Voucher card and Notes & Attachments fold.
- `vouchers-form-phone.png` — the same form on a phone.

## Fund Transfers fold

Owner approved this design on 2026-11-14 and it is implemented in production.

- `fund-transfers/fold-desktop.png` — the fold open under the list.
- `fund-transfers/fold-desktop-closed.png` — the closed summary state.
- `fund-transfers/fold-phone-open.png` — phone card rows (95% review crop).
- `fund-transfers/fold-phone-closed.png` — phone closed state (95% review crop).
- `fund-transfers/fold-phone-320.png` — 320px at 90% review crop.
- `fund-transfers/fold-phone-bangla.png` — Bangla phone state (95% review crop).

The section is one folded ledger, not another table: a live pending/month summary
when closed, compact transfer rows when opened, one **Approve** action with
**Reject** under `⋯`, and the same card on a phone. `?ftStatus=pending|approved|
rejected` opens the fold filtered for the drilldown links.

KPI values are live company-scoped counts. Voucher workflow, permissions, fields and saving rules are unchanged.
