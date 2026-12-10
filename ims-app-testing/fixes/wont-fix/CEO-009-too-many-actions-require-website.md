# CEO-009 — Core CEO actions push the user back to the website

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | missing |
| Page | Approvals, Investor detail, Profit Distribution, New project, LC Info, Website |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B, C, D, E |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/11-office-tile.png` |
| Status | wont-fix |

## What happened

Multiple daily CEO tasks in the app tell the user to go to the website instead:
1. `Investor requests` (`11-office-tile.png`): Karima Begum's top-up says `"This one needs the money details. Approve it on the website."` with no Approve button.
2. `New applications` (`14-new-applications.png`): missing-name entry says `"Fix it on the website, then confirm it here."`
3. `Profit proposals` (`15-profit-proposals.png`): says `"Review and confirm it on the website before anyone is told."` (which also contradicts `Settlements` saying `"Here you confirm a draft"`).
4. `Settlements` (`16-settlements.png`) & `Payout batches` (`18-payout-batches.png`): settling a project and creating/downloading batches require the website.
5. `Feed` (`21-feed.png`): pinning, closing comments, and deleting posts require the website.
6. `Add by the office` (`44-add-by-office-top.png`) / `New project` (`51-new-project-form.png`) / `LC Info` (`65-lc-info.png`): fund sources, investment window, linked purchase, company share, and extra LC fields require the website.
7. `Website` (`74-website-top.png`): turning a storefront online/offline requires opening ERP on the website.

## What was expected

At minimum, approving a top-up request, fixing a missing application name, editing an investor/nominee/payout, and toggling store status should be doable directly in the CEO app.

## Why it matters

I open the phone app between meetings to finish things quickly. Having screen after screen tell me "do this on the website" means I still have to call office staff or open a laptop.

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

2026-12-10 (Claude): Waiting for the owner: These money forms were kept on the website on purpose; the owner picks which ones move into the app.

2026-12-10 (b) (Claude): Kept on purpose, following ERP practice. The phone app is for approving and watching. Forms that write money into the books (fund sources, settlements, payout batch files, top-ups that need money details) stay on the website, where there is room to check them, and where a second person can check them. The owner can pick any single action to move into the app.
