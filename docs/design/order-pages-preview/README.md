# Order pages — design preview

Static HTML design for the **order view** and **new order** pages. Both use the
same card system as the approved order view: 1px cards, 1rem radius, muted
section labels, 48px fold rows, compact phone gutters and a company-coloured
primary action.

The order view is implemented. The new-order page now uses the same card
language in production; the phone bottom action bar on the order view is frozen
and untouched.

Implementation verification:

| File | What it shows |
| --- | --- |
| `verification/create-order-desktop.png` | New-order page on desktop, filled |
| `verification/create-order-mobile.png` | New-order page on a phone, filled |

Production files:

- `app/Filament/Resources/Orders/Schemas/OrderForm.php`
- `resources/views/filament/orders/form-customer-address.blade.php`
- `resources/css/filament/admin/theme.css` (`.zz-pf-*`, scoped order form header)

## What to open

| File | What it shows |
| --- | --- |
| `order-pages-design-board.png` | Both pages together, desktop + phone |
| `order-view-desktop.png` / `order-view-mobile.png` | Order view reference captures |
| `create-desktop.png` | New order on desktop |
| `create-mobile.png` / `create-mobile-top.png` | New order on a phone with the Create / Save and create another bar |
| `create-mobile-full.png` | Full phone form without the fixed bar |
| `create-mobile-bottom.png` | Phone form lower sections |

Source:

- `order-view-desktop.html`, `order-view-mobile.html`
- `create-desktop.html`, `create-mobile.html`
- `styles.css`, `create.css`, `icons.js`

Run locally:

```bash
cd docs/design/order-pages-preview
python3 -m http.server 8771
# open http://127.0.0.1:8771/create-desktop.html
```

## Shared design decisions

- Uppercase card headings for always-open sections (Customer, Items, Totals,
  Payment).
- Muted title + value + chevron for folds (Invoice details, Note, Activity and
  the order-view ledgers).
- Rows are flat inside one card; no nested cards.
- The phone save bar is the form's existing behaviour: **Create order** plus
  the non-highlighted **Save and create another**. It is not the order view's
  bottom dock.
- The order view's phone bottom dock is unchanged and is shown as-is.
