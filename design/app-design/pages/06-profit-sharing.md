# 06 · Profit sharing — steps as a flow

**Output:** `output/06-profit-sharing.png`
**Old look to compare:** `ims-app-testing/reports/shots/2026-12-10-ceo/50-profit-distribution.png`, `15-profit-proposals.png`, `16-settlements.png`, `18-payout-batches.png`
Inner page (back button). Template for any "steps in order" page.

## The owner's question

"Where is the profit right now, and which step needs me?"

## Functions today (keep all, add none)

- Pick a group (All / G1 / G2 / G4)
- What is still waiting, per project
- The steps in the ERP's order: **1. Profit proposals → 2. Settlements → 3. Payout batches**, plus **Capital returns** and **Money to confirm**; each opens its own page

## Layout

1. **Header:** glass back button · "Profit sharing".
2. **Group chips** (frosted glass pills, one row): **All** (selected, soft lime fill) · G1 · G2 · G4.
3. **Scene (about 35 %):** a short isometric road from the Vault Bank to a small row of investor mailboxes, with **3 stations** on the road, like little toll booths: station 1 "Approve", station 2 "Final share", station 3 "Send". Coin carts sit on the road: **2 carts at station 1** (amber glow, waiting for the owner), **1 cart at station 3** (lime, ready to send).
   Pin cards on the stations: "**2** to approve" (amber) · "**1** ready to send" (lime).
4. **"Needs you" card:** "**2 profits** are waiting for your OK" · lime pill "Approve now" →
5. **Steps list (glass cards with big step numbers in pastel circles, joined by a thin vertical line):**
   - **1 · Profit to approve** — "2 waiting" amber pill
   - **2 · Final profit share** — "1 done, 1 draft"
   - **3 · Send profit** — "4 investors · ৳8 L" lime pill
   - Below the line, two smaller rows: "Capital to return · 30 days" and "Money arrived? · 2"
   Each card has a chevron. No explanation sentences under the titles.

## Must not have

- "Accept the profit of a finished trade, or enter it by hand" style sentences. The words Settlement / Payout batch.
