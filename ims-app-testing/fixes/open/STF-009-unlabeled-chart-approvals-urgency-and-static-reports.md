# STF-009 — Unlabeled Orders chart bars, missing Approvals urgency, static Reports, and Purchase total mismatch

| | |
|---|---|
| Side | Staff |
| Severity | P2 major |
| Type | confusing |
| Page | Home, Sales report, Purchasing, Courier, Approvals |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section A, C, D, E, F |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/02-home-scrolled.png` |
| Status | open |

## What happened

Came back (missing urgency/age on Staff Approvals) — was `CEO-017`.

1. **Orders by stage chart unreadable (`02-home-scrolled.png`):** On Home, `Confirmed` shows `1` above its bar, while `Processing`, `Shipping`, and `Done` have **no numbers** at all — `Shipping` and `Done` look the exact same height as `Confirmed (1)`.
2. **Approvals lacks urgency & reseller items (`16-approvals.png`, `16b-approvals-bottom.png`):** The `Waiting for you` heading appears twice on the same screen, no row shows how many days an item has waited (`Waiting 4 days`), there is no 1-tap finish from the list, and pending Reseller approvals/withdrawals do not appear in Approvals.
3. **Only 1 report & dead alert rows (`03a`, `03b`):** `Sales Reports` opens a single `Sales report` page (no Stock report, Customer due aging, Profit & Loss, or COD report), and its `Keep an eye on` rows (`Low stock 3`, `Purchases running 2`, `Website orders waiting 5`) are not clickable.
4. **Purchase detail total & item count mismatch (`12c-purchase-detail.png`):** `PUR-2026-0011` lists `Solar Table Fan (200 × ৳950 = ৳1,90,000)` + `Mini LED Light (300 × ৳400 = ৳1,20,000)` = `৳3,10,000` (2 items), yet the header shows `Total: ৳4,50,000` with no shipping/duty breakdown and the list says `3 items`.
5. **Courier booking has no tracking timeline (`14-courier.png`):** Tapping `ORD-2026-0102` in `Bookings` does nothing; there is no parcel timeline/hub history.

## What was expected

Every bar in `Orders by stage` should show its count, `Approvals` should show waiting age and urgency, `Sales report` alerts should open the matching lists, and `PUR-2026-0011` should explain why Total is `৳4,50,000`.

## Why it matters

I cannot glance at Home to see how many orders are shipping or done, and I cannot jump from a "Low stock: 3" alert directly to the low-stock items.

## Error log (only for crashes / errors)

```
```

## Seen again

- 2026-12-13 — `reports/2026-12-13-live-superadmin.md` (live Super Admin run: `Orders by stage` chart bars for Processing/Shipping/Done still unlabeled)

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:
