# Reseller Deposits pilot — compact ledger and adjustments

Production screenshots from Resellers → Deposits on
`feature/erp-pages-pilot` (2026-11-21).

- `reseller-deposits-list-desktop.png` / `...-phone.png` — compact deposit
  entries and phone cards with reseller/phone, signed amount, type, order,
  note, date and who made the entry. Add is pinned on a phone; Deduct remains
  in the page menu.
- `reseller-deposits-list-bangla.png` — Bangla phone state with translated
  title, types, amounts and automatic/staff attribution.
- `reseller-deposits-add-desktop.png` / `...-phone.png` — Add to deposit
  dialog with Reseller, Amount and Reason in one Adjustment card.

The page is a read-only ledger; Add and Deduct create new entries, never edit
or delete old ones. There is no Trash. Deposit balance, adjustment validation,
audit logging, approved-reseller rules, filters, search and module access are
unchanged.
