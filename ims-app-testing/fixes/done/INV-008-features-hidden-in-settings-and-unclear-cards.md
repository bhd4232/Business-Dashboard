# INV-008 — Core investor sections are hidden inside "Settings", and Projects/Businesses/Analytics cards are unclear

| | |
|---|---|
| Side | Investor |
| Severity | P2 major |
| Type | confusing |
| Page | Home / Analytics / Projects / Settings / My businesses |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections B, C, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/07-home-more-menu.png`, `reports/shots/2026-12-10-investor/12-analytics.png`, `reports/shots/2026-12-10-investor/13-projects.png`, `reports/shots/2026-12-10-investor/25-my-details.png` |
| Status | done |

## What happened

1. **Settings tab hides core features (`07-home-more-menu.png`, `23b-settings-bot.png`):**
   - `Profit History`, `Transactions`, `Documents`, `Notifications`, `Feed`, `Requests`, `Agreements`, `KYC`, `Support`, `My businesses`, and `My details` are all placed inside the **Settings** tab (gear icon). Tapping the `⋮` ("More") button on Home also just jumps to the `Settings` tab.
2. **Projects cards hide money figures (`13-projects.png`, `15-projects-card2.png`, `16-projects-card-settled.png`):**
   - Stacked project cards show only company name, status pill (`Running` / `Open` / `Settled`), date, project name, and code — **not how much the investor invested or earned in each project**.
   - The `Details` circle button uses an exclamation `!` warning icon and opens the exact same page as `Open project`.
3. **My businesses (`25-my-details.png` screenshot):**
   - Shows `"This one"` badge on `Sample Company` even though the investor portal has no company switching, and lists both `"Invested Amount"` (`৳5,00,000`) and `"Total invested"` (`৳5,60,000`) without explaining how they differ.
4. **Analytics (`12-analytics.png`):**
   - The `Money invested` chart draws a black curve rising to `৳5,00,000` and a grey curve falling across `Mar`, `Jun`, `Aug`, `Sep` with **no legend** and **no Y-axis labels**, so an investor cannot tell what the two lines represent.

## What was expected

1. Rename the 5th tab from `Settings` to `More` (or `Menu`) or surface key items like `Agreements`, `KYC`, `Documents`, and `Support` clearly so investors do not have to look under a gear icon.
2. Show each project's invested amount and profit right on its `Projects` card, and replace the `!` icon on `Details` with an info/open icon (or remove the duplicate button).
3. Remove the `"This one"` badge on `My businesses` and explain `"Invested Amount"` vs `"Total invested"`, and add a clear legend to the `Analytics` line chart.

## Why it matters

When I want to check my legal agreement, ID check, or message support, I would never think to tap a gear icon called "Settings", and looking at my projects without seeing my Taka amounts makes me tap extra screens just to check my money.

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

2026-12-10 (c) (Claude): The 5th tab is called "More". Each project card shows "Your money" and the profit (server: `my_capital`, `my_profit` per project). The ⓘ icon was drawn like "!" and is now an "i". The duplicate Details button became "Ask". My businesses: no "This one" badge, and the first figure is called "Capital at work", as on Home. Analytics has a legend for the three lines. There are no Y-axis numbers by design: each line has its own scale, and the tooltip shows the amount.
