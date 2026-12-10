# CEO-003 — Group G1 and Project P-001 show conflicting amounts, dates, and member counts

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | wrong-data |
| Page | Home → Investment Center → Groups → G1 → P-001 |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/33-group-detail.png` |
| Status | done |

## What happened

1. Opened `Groups → G1` (`33-group-detail.png`): the header shows `৳40L`, `6 Members`, `Company gave ৳20L`, `52 Days left`.
2. In G1's Projects list, `P-001` says `2026-12-01 – 2027-01-31` and `৳40L + company ৳20L`.
3. In G1's Members table (`33b-group-detail-bottom.png`), the 6 members' amounts (`৳5L + ৳2.5L + ৳12L + ৳3.5L + ৳1.5L + ৳8L`) add up to **`৳32.5L`**, not `৳40L`.
4. Tapped `P-001` (`34-project-detail.png`): the project page shows `৳15L Target`, `4 Investors`, `৳20L` (`Investors ৳15L + Company ৳5L`), `21 days left`, and dates `2026-09-01 – 2026-12-31`.

## What was expected

A project (`P-001`) should show the exact same dates, investor count, and amounts whether viewed from its Group page or its Project page, and group member amounts should sum to the group total.

## Why it matters

I cannot tell if P-001 has ৳40L or ৳15L invested, or whether it ends in 21 days or 52 days. Wrong project figures make it impossible to trust profit or payout decisions.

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

2026-12-10 (Claude): Sample groups and projects now share one member list: G1 has 3 members and ৳19,00,000, G2 has 2 and G3 has 1. Project people come from the group members, project names are real ("P-001 — Solar fan import" and so on) and dates follow the group cycle.
