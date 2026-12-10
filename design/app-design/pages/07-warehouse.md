# 07 · Warehouse — the Harbour district

**Output:** `output/07-warehouse.png`
**Old look to compare:** `ims-app-testing/reports/shots/2026-12-10-ceo/53-warehouse-top.png`, `54-warehouse-bottom.png`, `56-warehouse-modules-bot.png`
Inner page (back button). Template for Imports, Shipments, Stock, Suppliers, LC files.
The owner's sample (`references/isometric-sample-01.webp`) is a logistics scene — this page should feel closest to it.

## The owner's question

"Where are my imports, is any of them late, and how much money is sitting in them?"

## Functions today (keep all, add none)

- Company row: All · Tasnim Net Industry · Noor Solar · ZamZam International (each with "running" count; tap filters)
- In transit (opens Imports) · At port · Open LC · In stock
- Active import journeys (each opens its journey, page 08)
- "+" new purchase
- Sections: Imports · LC files · Shipments & containers · Total cost in BD (landed cost) · Stock · Suppliers

## Layout

1. **Header:** glass back button · "Warehouse" · round glass **"+"** on the right (new purchase).
2. **Company chips** (one row of frosted pills): **All · 4** (selected) · Noor Solar · 2 · Tasnim · 1 · ZamZam Intl · 1.
3. **Scene (about 40 %):** the **Harbour & Warehouse district**: a dashed lime sea route comes in from the top edge ("from China") to the port; one container ship at sea on the route, one ship at the quay under the cranes, containers stacked, a road with 2 trucks driving to the warehouse sheds (lime cargo), and **one truck parked far back at a factory gate at the edge with a small red dot** (the late one).
   Three pin cards:
   - On the route: **"4 on the way"** · "৳1.18 Cr in imports"
   - On the quay ship: "At the port · **1**" · amber pill "Free days 3/4"
   - On the red truck: red pill **"1 late"** · "Gift items from Yiwu"
4. **"Needs you" card:** "**Gift items from Yiwu** is 5 days late" · red pill "Late" · lime pill "Open" →
5. **Mini KPI row (3 glass tiles):** **2** Bank LC open · **142** Products in stock · **1** At the port
6. **List: "On the way" (3 visible rows)**, each: pastel ship/truck icon · plain title (code small grey under it) · status pill · thin progress bar "Step x of 8" · amount:
   - Machines from Ningbo · PO-2026-041 · amber "At the port" · 4/8 · ৳45.2 L
   - Solar parts from Shenzhen · PO-2026-042 · lime "On time" · 3/8 · ৳21.8 L
   - Textile parts from Guangzhou · PO-2026-043 · lime "On time" · 6/8 · ৳33 L
   Under the list: a row of 6 small glass pills for the sections (Imports · LC files · Shipments · Total cost · Stock · Suppliers).

## Must not have

- ALL-CAPS route text ("NINGBO, CHINA → CHATTOGRAM SEAP…"), cut-off text, codes as titles.
