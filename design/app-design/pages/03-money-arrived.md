# 03 · Money arrived? — one decision

**Output:** `output/03-money-arrived.png`
**Old look to compare:** `ims-app-testing/reports/shots/2026-12-10-ceo/78-money-to-confirm.png`, `84-money-received-dialog.png`, `83-money-remove-dialog.png`
Inner page (back button, no bottom bar).

## The owner's question

"Did this money really come in? If yes, confirm it in one tap."

## Functions today (keep all, add none)

- Shows who sent money, how much, for which project, how, when, and the proof (photo / receipt)
- **"Money received"** (confirms it) and **"Remove"** (asks for a reason) — the ERP's own money-confirmation step
- After confirming, the next waiting item comes up (1 of 2)

## Layout

1. **Header:** glass back button · title "Money arrived?" · small grey "1 of 2" on the right.
2. **Scene (about 35 %):** close-up at the **Vault Bank** door: a small delivery cart with a sealed money bag (lime tag) waiting at the open vault door, the vault glowing softly. The bag has an amber dot (waiting).
   One pin card on the bag: **"৳5,00,000"** big, under it "from Karim Ahmed".
3. **Details card (glass):** four short rows with icons, label left, value right:
   - Project — "Solar panel import (P-001)"
   - Paid by — "Bank transfer · City Bank"
   - Date — "8 Dec 2026"
   - Waiting — amber pill "3 days"
4. **Proof card:** a rounded thumbnail of a bank deposit slip photo (blurred numbers) with a small "Tap to zoom" label.
5. **Two actions at the bottom, side by side, with free space above them:**
   - **Lime pill (main, wider): "Yes, money received ✓"**
   - White pill: "Remove"
   (Tapping either one shows a small sheet "Are you sure? This cannot be undone." — that is today's behaviour; it does not need to be in this image.)

## Must not have

- More than these two actions. Long text. Account numbers in full.
