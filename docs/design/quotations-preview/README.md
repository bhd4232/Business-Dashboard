# Quotations — design preview

Approved by the owner on 2026-11-16 and implemented on `feature/erp-pages-pilot`. This folder is the design record; production screenshots are in `docs/design/quotations-pilot/`. The board covers every admin Quotations page: list, new form, edit form and Trash.

## Direction

Quotations keeps the approved Orders-style list language and the open-card
form language:

- four approved KPI cards: Open quotations, Expiring this week, Converted this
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

## Approved decisions

- The four KPI cards above.
- Tabs stay as the real statuses (Draft and Sent are not merged).
- Primary action is **Edit**; workflow actions stay under `⋯`.
