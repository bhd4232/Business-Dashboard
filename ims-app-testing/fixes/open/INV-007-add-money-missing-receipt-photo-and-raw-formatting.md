# INV-007 — Add money / New request form lacks receipt photo upload, date picker, and shows raw "45000.00"

| | |
|---|---|
| Side | Investor |
| Severity | P2 major |
| Type | missing |
| Page | Home → "+" (New request) |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections D, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/21-new-request.png`, `reports/shots/2026-12-10-investor/21b-new-request-bot.png`, `reports/shots/2026-12-10-investor/21c-req-withdraw.png`, `reports/shots/2026-12-10-investor/21d-req-payout.png` |
| Status | open |

## What happened

1. Opened **New request** from `+` on Home (`21-new-request.png`, `21b-new-request-bot.png`).
2. Under **Add money (top-up)**:
   - There is **no field to upload or attach a bank/bKash receipt photo** (only a text `Transaction / slip reference` field).
   - `Sent on (year-month-day)` is a plain text box hardcoded to `2026-12-08` (not today's date `2026-12-10`, and no calendar date picker).
   - `Group` shows `"Group A — open"` instead of a project name, and its radio circle starts unselected so `Send request` remains disabled unless tapped.
   - `Amount` has no `৳` prefix or example placeholder.
3. Under **Payout choice (withdraw or reinvest)** (`21d-req-payout.png`), the payout option displays raw `"P-001 — Solar fan import — 45000.00"` with no `৳` symbol or commas.
4. There is no request option to request a nominee update (only `Add money`, `Withdrawal notice`, and `Payout choice`), even though `My details` says `"To change any of these, please contact the company office."`

## What was expected

`Add money (top-up)` should include a receipt photo upload button, a tap-to-pick calendar date defaulting to today, `৳` formatting on amounts (like `৳45,000`), and plain project labels instead of `"Group A"`.

## Why it matters

When I send money by bank or bKash, I always take a photo of the deposit slip so the office believes I paid — without a photo upload I worry my payment could be delayed or disputed.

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

2026-12-10 (c) (Claude): Done: "Sent on" is a calendar picker that starts at today. The amount has a ৳ in front and an example. When there is only one choice it is already picked, so Send is not greyed out. The payout choice reads "৳ 45,000" (server label formatted). "Group A" was sample text; real choices are the company's own project and group names. Still open (needs the owner): a receipt photo on Add money and a "change my nominee" request. Both are new features that touch the web form and the office review too.
