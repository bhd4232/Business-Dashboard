# 08 · Import journey — one import, step by step

**Output:** `output/08-import-journey.png`
**Old look to compare:** `ims-app-testing/reports/shots/2026-12-10-ceo/58-po-detail-top.png`, `59-po-lc-docs.png`, `60-po-landed-cost.png`, `61-po-advance-step.png`
**Approved idea to grow from:** `docs/mobile-app/references/warehouse-journey-approved.jpg`
Inner page (back button). Template for any step-by-step process.

## The owner's question

"Where is this shipment now, who handled each step, and what is the next step?"

## Functions today (keep all, add none)

- 3 tabs: **Journey** · **LC & papers** · **Total cost in BD**
- The 8 steps in the ERP's order, each with who and when: 1 Bought in China · 2 Factory pickup · 3 Left China port · 4 Arrived Chattogram · 5 Unloaded at port · 6 On the way to warehouse · 7 Unloaded at warehouse · 8 Received
- Move to the next step (asks "are you sure?" first)
- Edit, and the papers (PDF)

## Layout

1. **Header:** glass back button · title **"Machines from Ningbo"** with small grey "PO-2026-041 · Noor Solar" under it · round glass papers icon on the right.
2. **Scene (about 40 %):** an isometric strip map from **a Chinese factory** (top left) → **China port** → a sea route with the dashed line → **Chattogram port** (the ship is here now, under the cranes, glowing lime) → road → **warehouse** (bottom right, pale, not reached yet). The part of the route already travelled is solid lime; the rest is pale dashed.
   Two pin cards:
   - On the ship: **"Step 4 of 8"** · "At Chattogram port"
   - On the quay: amber pill **"Free days 3 of 4 used"**
3. **Tabs** (frosted pills): **Journey** (selected) · LC & papers · Total cost.
4. **Timeline card (glass):** a vertical line with 8 small circles. Steps 1–3 compact with a lime check, name, and tiny grey "Rafiq · 28 Nov". **Step 4 large and highlighted** (lime ring): "Arrived Chattogram" · "Tariq · 8 Dec" · "Ship: MV Bay Express". Steps 5–8 pale grey, only their names.
5. **Floating action pill at the bottom (with space above it):** lime pill **"Next: Unloaded at port →"**.

## Must not have

- The heavy green gradient banner with "50%" (old look). The floating bar covering the details. Huge step numbers.
