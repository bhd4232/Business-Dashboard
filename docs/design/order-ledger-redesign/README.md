# Order view — ledger sections

The approved ledger design is **implemented**. The static HTML files in this
folder remain the design reference; the real page uses
`OrderLedgerRelationManager` and the relation-manager tables.

Plan: `../order-view-redesign-plan.md`.

## Implementation verification

Screenshots from the real page are in `verification/`:

| File | What it shows |
| --- | --- |
| `verification/order-ledgers-mobile-filled.png` | Phone, filled ledgers |
| `verification/order-ledgers-mobile-empty.png` | Phone, every ledger collapsed |
| `verification/order-ledgers-mobile-dark.png` | Phone, dark mode |
| `verification/order-ledgers-empty-expanded.png` | Phone, an empty ledger opened |
| `verification/order-ledgers-desktop-filled.png` | Desktop, filled ledgers |
| `verification/order-ledgers-desktop-empty.png` | Desktop, empty ledgers |

Code:

- `app/Filament/Resources/Orders/RelationManagers/OrderLedgerRelationManager.php`
- `resources/views/filament/orders/ledger-relation-manager.blade.php`
- `resources/views/filament/orders/relation-cards/{payment,cost,extra-shipment,status}.blade.php`
- `resources/css/filament/admin/theme.css` (`.zz-ov-ledger*`)
- `tests/Feature/OrderMobileViewTest.php`

## Static design previews

| File | What it shows |
| --- | --- |
| `preview-mobile-ledgers-no-bottom-v2.png` | Approved phone ledger design, bottom bar excluded |
| `preview-mobile-page-no-bottom.png` | Full phone page, no bottom bar |
| `preview-mobile-empty-ledgers.png` | Phone empty state, all four collapsed |
| `preview-mobile-filled-dark.png` | Phone dark mode |
| `preview-desktop-page-v5.png` | Desktop page with production action-button icons |
| `preview-desktop-actions-v5.png` | Desktop action-button close-up |
| `preview-desktop-page-empty-v5.png` | Desktop empty state |

Interactive previews:

| File | What it shows |
| --- | --- |
| `mobile-filled.html` | Phone: four ledgers open with records |
| `mobile-empty.html` | Phone: four ledgers empty and collapsed |
| `desktop-filled.html` | Desktop: two-column page with ledgers open |
| `desktop-empty.html` | Desktop: four ledgers empty and collapsed |

Run locally:

```bash
cd docs/design/order-ledger-redesign
python3 -m http.server 8770
# open http://127.0.0.1:8770/mobile-filled.html
```

## The design rule

The four ledger sections follow the **same collapsible card** as the sections
already on the order page (`Weight, costs and profit`, `Customer risk score`,
`Activity`):

- same surface, 1px line, 1rem radius;
- same 48px summary row: muted title on the left, short summary value on the
  right, chevron;
- no icon in the summary, so the title aligns with the existing folds;
- one card, no second card inside;
- rows separated by a single line;
- empty = collapsed (`No payments`, `No costs`, `No shipments`, `No changes`);
- has records = open by default with the count/total in the summary;
- user can collapse/expand any section;
- dark mode follows the same pattern.

Desktop keeps the existing two-column layout and production action buttons.

## Summary values

- Payments History: `৳2.5k · 1 payment`
- Associated Costs: `৳180 · 1 cost`
- Extra shipments: `1 shipment`
- Status History: `1 change`
- Empty: `No payments`, `No costs`, `No shipments`, `No changes`

The full amount of each row stays inside the section. The summary is deliberately
short so the title and value never collide on a 390px phone.

## Frozen bottom bar

The phone bottom action bar is **out of scope** by owner instruction
(2026-11-13). Do not change its HTML, CSS, icons, labels, spacing, height or
behaviour. The implementation did not modify `mobile-view.blade.php` or the
`.zz-ov-dock` / `.zz-ov-dk` / `.zz-ov-go` CSS.
