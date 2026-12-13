# CEO-033 — Hidden Staff switcher on More, FAB overlaps Imports badge, Import Detail overlap & hardware Back

| | |
|---|---|
| Side | CEO |
| Severity | P3 minor |
| Type | design |
| Page | More, Purchasing, Import Detail, Investors, Approvals |
| Found | 2026-12-13, report `reports/2026-12-13-live-superadmin.md`, section B, C, E, G |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-13-live-superadmin/15-more.png`, `reports/shots/2026-12-13-live-superadmin/09c-purchasing.png`, `reports/shots/2026-12-13-live-superadmin/09e-import-detail.png` |
| Status | open |

## What happened

Came back — similar to `CEO-021`, `CEO-022`, `CEO-024`.

1. **More tab (`15-more.png`, `15c-more-scroll.png`):** `Switch to Staff view` sits below `Sign out` and is completely covered by the floating bottom navigation bar until the user scrolls down.
2. **Purchasing (`09c-purchasing.png`):** The green `+` (`New purchase`) FAB overlaps the `1` count badge on the `Imports` card at the bottom.
3. **Import Detail (`09e-import-detail.png`):** The floating `Advance to Factory Pickup` button overlaps the `Proforma Invoice` text underneath; also Android hardware Back (`keyevent 4`) did not navigate back from Import Detail (only the top-left Back icon worked).
4. **Truncations:**
   - `Investors` (`06-investors.png`): 3rd card truncates `No KYC or not ...`.
   - `Approvals` (`11-approvals.png`): `Waiting 41 days · past the 2-da...`.
   - `Investment Overview` (`26-staff-investment.png`): `Closed · 0` chip clips as `Clos` on the right edge.
   - `LC Detail` (`09g-lc-detail.png`): `Awaiting docs` wraps tightly in the Status mini-card.

## What was expected

Add bottom padding on `More` and `Purchasing` so neither the Staff switcher nor module badges collide with floating bars/FABs; give `Import Detail` bottom clearance and support system Back; let tight labels wrap or fit cleanly.

## Why it matters

Covered controls make the Staff view switcher hard to discover, and overlapping FABs/buttons look unpolished on a standard phone screen.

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
