# List pages — design preview

This folder is a **static design preview** of the non-Orders list pages, built to
show how the approved Orders list language will be applied to the rest of the
Business Dashboard. The Orders page itself is deliberately not shown.

## What to open

| File | What it shows |
| --- | --- |
| `list-pages-design-board.png` | One board with all three pilot pages, desktop + phone |
| `customers.html` | Customers list, desktop and responsive |
| `products.html` | Products list, desktop and responsive |
| `vouchers.html` | Vouchers list, desktop and responsive |
| `customers-desktop.png`, `products-desktop.png`, `vouchers-desktop.png` | Desktop screenshots (1440 px) |
| `customers-mobile.png`, `products-mobile.png`, `vouchers-mobile.png` | Full phone screenshots (390 px) |
| `customers-mobile-top.png`, `products-mobile-top.png`, `vouchers-mobile-top.png` | Phone viewport screenshots (390 × 844) |

To view the HTML pages locally:

```bash
cd docs/design/list-pages-preview
python3 -m http.server 8765
# open http://127.0.0.1:8765/customers.html
```

## Verified in the real admin panel

`verification/` holds screenshots from a disposable copy of the demo database:

- `customers-header-desktop.png` — the new global header (same scale as Orders)
  with one company-coloured primary action and gray secondary actions.
- `customers-header-mobile.png` — the compact phone header.
- `company-color-settings.png` — **Company Settings → Dashboard Color**, with
  the **Button text color** option (Auto / White / Dark).
- `company-color-white.png` — company colour `#FFFFFF`, Auto → white button,
  dark text, visible outline.
- `company-color-blue.png` — company colour `#1E3A8A`, Auto → white text.

## The design contract

Every in-scope list page gets the same anatomy as Orders:

1. **Page header** — short title, one plain subtitle, secondary actions and one
   primary action (`New customer`, `New product`, `New voucher`).
2. **KPI strip** — up to four cards: label, value, note, tone
   (`ok`, `warn`, `bad`, `info`, `plain`).
3. **Status tabs** — `All` plus the page's real statuses, each with a live
   count. Only pages with a real status/workflow get tabs.
4. **Toolbar** — search, two to four quick filters that reuse the existing
   Filament filters, `More filters`, and the column picker.
5. **Two-line rows** — primary value plus the context that would otherwise
   need another column:
   - Customer + phone/address
   - Product + SKU
   - Balance + due
   - Status + delivery
   - Voucher + date
6. **One next-step action** — `Open`, `Edit`, `Review`, `Restock`, etc., plus
   `⋯` for everything else. Destructive actions keep their existing
   confirmation/type-to-confirm behaviour.
7. **Phone card list** — below 768 px every row becomes a card: identity and
   status first, then contact/body, then money, then the action row. Call and
   WhatsApp are available on the phone card where the page has a phone number.
8. **Pager inside the card** — the table, tabs and pager read as one surface.

The visual tokens are the Orders tokens: warm greys, white cards, the company's
default colour for primary buttons, 1 rem card radius, 0.625 rem controls,
768 px phone breakpoint, dark-mode variants.

The prototype uses `--company-color` and `--company-foreground` for every filled
primary button. In the real admin panel these come from
`companies.dashboard_color` and the new `companies.dashboard_color_foreground`
setting (`auto`, `white`, `dark`), so a white company colour gets dark text and a
deep colour gets white text; the owner can force either one.

## How this becomes production code

The preview is intentionally static. The production version should not copy
these pages one by one. It should use:

- a shared page class/concern that adds `zz-list-page` to
  `getPageClasses()`;
- a shared `resources/views/filament/lists/summary.blade.php` fed by each
  page's `...ListData::cards()`;
- a shared `ListTablePreset` for the toolbar, action column and pager;
- one CSS layer (`resources/css/filament/admin/list-pages.css`) generalised
  from the existing `.zz-ol-*` Orders block;
- `extraCellAttributes(['data-list-area' => '...'])` for the phone card grid,
  so each page only maps areas instead of writing its own card CSS.

No production files have been changed for this preview.
