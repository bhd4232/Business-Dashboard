# Quotations — design preview

Owner review draft, 2026-11-15. **No production page has been changed.** The board covers every admin Quotations page: list, new form, edit form and Trash.

## Direction

Quotations keeps the approved Orders-style list language and the open-card
form language:

- four proposed KPI cards: Open quotations, Expiring this week, Converted this
  month, Total value;
- status tabs for the real quotation statuses (All, Draft, Sent, Accepted,
  Rejected, Expired);
- compact two-line desktop rows with one primary **Edit** action and a `⋯`
  menu for Mark Sent / Accepted / Rejected / Convert to Order / Public link /
  WhatsApp;
- phone cards with quotation number/status, customer/date/items, valid-until,
  total and the same actions;
- form: Quotation and Totals beside Items on desktop, stacked open cards on a
  phone; no new fields or rules.

Quotations has no view route, so the primary action is **Edit**, not Open. Trash uses **Restore** as its primary action. The customer-facing public quotation link is outside this admin-page board.

## Files

- `index.html`
- `quotations-design-board.png`
- `quotations-list-desktop.png`
- `quotations-list-phone.png`
- `quotations-form-desktop.png`
- `quotations-form-phone.png`
- `quotations-edit-desktop.png`
- `quotations-trash-desktop.png`
- `quotations-trash-phone.png`

## Needs owner approval

- The four KPI numbers/definitions above.
- Whether the status tabs should stay as the real statuses or group Draft + Sent
  into **Open**.
- The primary action choice (Edit vs the next workflow step: Mark Sent / Mark
  Accepted / Convert to Order).
