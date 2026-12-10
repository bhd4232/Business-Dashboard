# CEO-006 — Central "BUSINESS COMMAND" hub and "Go to Dashboard" both open Investment Center

| | |
|---|---|
| Side | CEO |
| Severity | P1 blocker |
| Type | broken |
| Page | Home (Command Center) |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/08-business-command-hub.png` |
| Status | done |

## What happened

1. On Home (`02-home-top.png`), tapped the round central `BUSINESS COMMAND` hub in the middle of the 4 tiles.
2. It opened `Investment Center` (`08-business-command-hub.png`) instead of a cross-business command summary.
3. Scrolled down Home (`03-home-mid.png`) and tapped the big `Go to Dashboard` button: it also opened `Investment Center`.

## What was expected

Either `BUSINESS COMMAND` / `Go to Dashboard` should open an all-company Executive Dashboard (showing money, sales, imports, and alerts across all companies), or the button should clearly say `Go to Investment Center` instead of misleading the CEO.

## Why it matters

When I am already on the "Executive Command Center" and tap "Business Command" or "Go to Dashboard", ending up inside Investment Center makes me think the rest of the company (warehouse, sales, websites) is missing.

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

2026-12-10 (Claude): Waiting for the owner: Owner decides what the all-company dashboard should show, or whether to rename the button.

2026-12-10 (b) (Claude): The hub and "Go to Dashboard" now open a new Business health page for all companies: today's sales, one traffic light each for Imports, Stock, Approvals and Capital back, and every alert. Each row opens its area.
