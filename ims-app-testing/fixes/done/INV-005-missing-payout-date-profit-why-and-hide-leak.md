# INV-005 — Missing next payout date and profit breakdown; Hide amounts leaves Transactions visible

| | |
|---|---|
| Side | Investor |
| Severity | P2 major |
| Type | missing |
| Page | Home / Projects → P-001 / Profit History |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections B, C, E |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/05b-home-card2.png`, `reports/shots/2026-12-10-investor/06b-home-hidden-amounts.png`, `reports/shots/2026-12-10-investor/14-project-detail-p001.png`, `reports/shots/2026-12-10-investor/18-project-profit-btn.png` |
| Status | done |

## What happened

1. On **Home**, the initial card (`05-home-top.png`) only shows invested capital (`৳25,00,000`); an investor has to swipe to Card 2 (`05b-home-card2.png`) to see profit (`Profit received: ৳2,40,000`, `Profit due to you: ৳80,000`, `Paid out to you: ৳2,40,000` — repeating `৳2,40,000` twice). Neither card shows **when the next payout is due**.
2. Tapping the **Hide amounts** eye icon on Home (`06b-home-hidden-amounts.png`) masks the summary card numbers (`৳......`), **but leaves all transaction amounts below (`+৳5,00,000`, `+৳60,000`, `-৳2,00,000`, `+৳1,80,000`, `+৳2,00,000`) completely visible**.
3. On **Profit History** (`18-project-profit-btn.png`), the `Not paid yet` row (`+৳80,000 To be paid`) shows no expected payout date, and tapping a profit row shows no calculation breakdown explaining *why* the profit amount is `৳80,000`, `৳60,000`, or `৳1,80,000`. Similarly, **P-001 detail** (`14-project-detail-p001.png`) shows `Net profit: ৳3,00,000` and `My share: ৳40,000` without showing the investor's share percentage or calculation.

## What was expected

1. Home should clearly show the **next payout date** (or expected settlement window) within 5 seconds, without duplicating `Profit received` and `Paid out to you`.
2. Tapping **Hide amounts** should mask all money figures on the Home screen, including the Transactions sheet below.
3. Profit History and Project Detail should show the expected payout date for unpaid profits and a plain-words explanation of how the investor's profit share was calculated.

## Why it matters

My first two questions when I open the app are "When do I get my next profit?" and "How did they calculate my share?" — right now neither screen answers them, and hiding my balance in public still leaves `+৳5,00,000` showing on screen.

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

2026-12-10 (c) (Claude): Home now has a strip: "৳45,000 profit approved, being sent to you" and "Next profit is worked out after P-001 ends (31 Dec 2026)". The second card shows "Next profit after" instead of a second paid figure. Hide amounts now hides the transaction amounts too. Profit history rows open a receipt with the reference, your money, profit and capital paid back. The project page explains the share in plain words: profit × investors' part = pool; your money is N% of the project; your share. Server: `next_settlement` on home, `investor_pool` and `my_capital_percent` on project figures.
