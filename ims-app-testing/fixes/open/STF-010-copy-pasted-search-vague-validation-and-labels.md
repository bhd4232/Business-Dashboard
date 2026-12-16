# STF-010 — Copy-pasted "Search by name or phone", vague validation errors, and mixed status/currency labels

| | |
|---|---|
| Side | Staff |
| Severity | P2 major |
| Type | confusing |
| Page | Orders & sales, New order, New product, Purchases, Email & SMS, Projects |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section B, C, D, F |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/12-purchases.png` |
| Status | open |

## What happened

Came back on Staff Purchases & Email/SMS — was `CEO-015`.

1. **Copy-pasted search placeholders:** `Purchases` (`12-purchases.png`) and `Email & SMS` (`15-email-sms.png`) both show **`Search by name or phone`** instead of searching PO number / supplier or subject / email / sender.
2. **Vague form errors:** Submitting `New order` (`06c-new-order-empty-validation.png`) or `New product` (`10b-new-product-empty.png`) with missing required fields shows a generic `"Please fill in every field."` without marking which fields are required vs optional (`Shipping`, `Discount`).
3. **Orders status vs filter mismatch (`04-orders-list.png`):** Filter pill & summary card say `Done`, while `ORD-2026-0103` says `Completed`; also the `Shipping 1 / Open list` and `Done 1 / Open list` bento cards duplicate the filter pills right above them while omitting `Confirmed`.
4. **Mixed currency formats & unclear labels in Projects (`19-projects.png`, `19b-project-detail.png`):** `Projects` shows `৳19,00,000 / ৳19L` on the same line, `P-002` shows `2027-01-01` with no label (Start or End?), and `P-001` detail shows `G1 — Gadget import / Project 3`.

## What was expected

Every search bar should describe what it searches, required fields should be clearly marked and highlighted on validation, order stage names should match across filters and badges, and project amounts should use one consistent format.

## Why it matters

Seeing "Search by name or phone" on Purchases and Emails, or "Please fill in every field" when Shipping/Discount look optional, wastes time guessing what the form wants.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:
