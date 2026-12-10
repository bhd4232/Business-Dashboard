# INV-001 — Projects tab always opens P-001 regardless of which project is selected

| | |
|---|---|
| Side | Investor |
| Severity | P1 blocker |
| Type | broken |
| Page | Projects → (selected project) → Open project / Details / Ask about this project |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, section C |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/15b-project-detail-p002.png`, `reports/shots/2026-12-10-investor/16b-project-detail-settled.png`, `reports/shots/2026-12-10-investor/20-project-ask-btn.png` |
| Status | done |

## What happened

1. Opened the **Projects** tab (`13-projects.png`), which shows a stacked deck of 3 cards: `P-001 — Sample project` (`Running`), `P-002 — Second sample` (`Open`), and `P-000 — Earlier project` (`Settled`).
2. Tapped `P-002` (`Open`) to bring it to the front (`15-projects-card2.png`), then tapped **Open project**. It opened **`P-001 — Sample project`** (`15b-project-detail-p002.png`) instead of `P-002`.
3. Went back, tapped `P-000` (`Settled`) to bring it to the front (`16-projects-card-settled.png`), and tapped **Open project**. It still opened **`P-001 — Sample project`** (`16b-project-detail-settled.png`).
4. On `P-000`, also tapped **Details** (`17-project-details-btn.png`) and **Ask about this project** (`20-project-ask-btn.png`): **Details** opened `P-001` again, and **Ask about this project** opened `New question` with `About a project (optional): P-001 — Sample project` (and no way to switch to `P-000` or `P-002`).

## What was expected

Tapping **Open project**, **Details**, or **Ask about this project** should open the details or question form for whichever project card is currently selected at the front of the stack (`P-000`, `P-001`, or `P-002`), and `New question` should let the investor choose any of their projects.

## Why it matters

I put money in more than one project, and when I tried to check my settled project or the new open project, the app kept showing me `P-001` every time — I cannot see what happened to my other investments.

## Error log (only for crashes / errors)

N/A

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:

2026-12-10 (c) (Claude): The app sent the right project, but Sample mode answered every project with P-001's page. Each sample project now opens its own page. "Ask" on a card opens the question form with that project already chosen. The duplicate "Details" button was replaced by "Ask", and the black button names the project ("Open P-000"). Checked on the phone: P-000 opens P-000.
