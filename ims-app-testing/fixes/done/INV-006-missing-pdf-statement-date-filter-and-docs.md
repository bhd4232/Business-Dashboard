# INV-006 — Activity and Documents lack PDF statement download, date filter, and full project papers

| | |
|---|---|
| Side | Investor |
| Severity | P2 major |
| Type | missing |
| Page | Activity tab / Settings → Documents |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections D, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/11b-tx-tap.png`, `reports/shots/2026-12-10-investor/19-project-docs-btn.png`, `reports/shots/2026-12-10-investor/19b-docs-download.png` |
| Status | done |

## What happened

1. Opened the **Activity** tab (`11b-tx-tap.png`):
   - There is **no button to download or share a PDF statement**.
   - Filtering only offers `All / Money in / Money out` and a text search (`"Search by name or project"` — `"name"` is confusing here); there is **no date range or project filter**.
2. Opened **Documents** (`19-project-docs-btn.png`):
   - Only 2 files appear (`Agreement` and `Investment certificate` for `P-001`), with **no search or filter**, no documents for `P-000` or `P-002`, and no payout/investment receipts.
   - Tapping **Download** in sample mode (`19b-docs-download.png`) shows `"The app is not connected to the server yet."` with a `"Back"` button instead of `"OK"` (no sample preview PDF).

## What was expected

Investors should be able to filter transactions by date range and project, export/share a PDF statement from Activity, and quickly find agreements, certificates, and receipts for all projects in Documents.

## Why it matters

If I need a printed statement for my bank, tax, or family, or want to check last year's receipts for my older project, I cannot export a PDF or find any papers outside `P-001`.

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

2026-12-10 (c) (Claude): Activity has a date range (All time, Last 3 months, This year, Last year), a project filter, and a "PDF statement" button. The PDF holds exactly the rows on screen, with the summary figures and the filter written on top, and opens the share sheet. Checked: the PDF was made on the phone. Documents has search, and in Sample mode a download says "this is sample data" with OK. Documents for P-000 and P-002 are in the sample. Real documents come from the server as before.
