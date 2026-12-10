# CEO-027 — Idea: Total "Money stuck in imports" card and plain-English "?" tooltips on trade terms

| | |
|---|---|
| Side | CEO |
| Severity | P4 idea |
| Type | idea |
| Page | Warehouse Center, LC Files, Profit Distribution |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B, C, H |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/53-warehouse-top.png` |
| Status | done |

## What happened

In `Warehouse Center` (`53-warehouse-top.png`), each active import shows its individual ৳ amount, and import/finance pages use terms like `LC`, `Landed Cost`, `PI/CI/PL`, `AIT/ATV/RD`, `Margin %`, and `Draft settlement`.

## What was expected

1. Add a top metric in `Warehouse Center` answering **"Total money stuck in imports right now: ৳89.3L"** (broken down by company) plus a **"Late shipments"** badge.
2. Add small tappable `(i)` help icons next to `LC`, `Landed Cost`, `KYC`, and `Settlement` explaining them in one plain sentence.

## Why it matters

Instead of adding up 4 shipment cards in my head or guessing what "AIT / ATV / RD" means, I get the total cash tied up and plain-English clarity in one tap.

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

2026-12-10 (Claude): Waiting for the owner: Idea — owner decides.

2026-12-10 (b) (Claude): Warehouse Center shows "Money in imports now" (the total of every open import, per currency) with late and stuck-at-port counts and an ⓘ explaining the rules. The term explanations are covered by CEO-010.
