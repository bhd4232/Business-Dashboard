# Payout Batches pilot — list, view, payouts and new-batch dialog

Production screenshots from Investments → Payout Batches on
`feature/erp-pages-pilot` (2026-11-20).

- `payout-batches-list-desktop.png` / `...-phone.png` — compact batch rows and
  phone cards with batch number, status, payouts, total, payout date, maker and
  approver; View is the only row action.
- `payout-batches-list-bangla.png` — Bangla phone state with translated page,
  status and batch labels.
- `payout-batches-draft-desktop.png` / `...-phone.png` — identity header,
  total/payouts/date/approver facts, Batch Details, Payment and Notes cards;
  the Payouts relation becomes phone item cards with account and status.
  Approve is pinned on a phone; the payment list and Cancel live in the menu.
- `payout-batches-approved-phone.png` — approved batch with Record as paid as
  the pinned action.
- `payout-batches-new-modal-desktop.png` / `...-phone.png` — Payouts, Batch
  Details and Left Out cards in the new-batch dialog.

This is a Tier B queue: no KPI strip, create page, edit page or Trash. Payee
selection, approval by a different user, payment-list export/hash, item
failures, recording paid, vouchers, permissions and money rules are unchanged.
