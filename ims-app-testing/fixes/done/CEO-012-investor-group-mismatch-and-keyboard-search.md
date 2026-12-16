# CEO-012 — Investors list and Group table disagree on member groups; keyboard covers search results

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | broken |
| Page | Home → Investment Center → Investors / Groups → G1 |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/41b-investor-verify-tap.png` |
| Status | done |

## What happened

1. In `Groups → G1` (`33b-group-detail-bottom.png`), the Members table lists `Karima Begum`, `Nusrat Jahan`, and `Sajid Hasan` all as `G1` (`Karima Begum` status `Leaves after P3`).
2. In `Investors` (`38-investors-list.png`), `Karima Begum` shows Group `—` and Status `Money awaited`, `Nusrat Jahan` shows Group `G2`, and `Sajid Hasan` shows Group `—`.
3. Typed `Rahim` into `Search by name or phone` (`41b-investor-verify-tap.png`): the on-screen keyboard completely covers the search results (`Rahim Uddin` row), leaving only the table header visible until the user manually dismisses the keyboard.
4. Also in `Investors` (`38-investors-list.png`), the summary cards show `5 KYC done + 2 KYC to check + 3 No KYC = 10`, grouping Sajid Hasan's `Rejected` (`✗`) status under `No KYC` instead of showing Rejected separately.

## What was expected

Investor groups and statuses should match between `Groups` and `Investors`, and searching should scroll the result list above the keyboard (or auto-hide keyboard on Search/Enter) so the matching person can be tapped immediately.

## Why it matters

Searching for an investor and seeing an empty-looking area behind the keyboard feels broken, and conflicting group memberships cause confusion about who belongs to which cycle.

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

2026-12-10 (Claude): Sample investors now belong to the same groups everywhere (Abdul Hakim G1, Tania G1, Sajid G2). On Investors the search box is at the top, the keyboard has a Search key that runs the search and closes the keyboard, and the summary hides while results show.
