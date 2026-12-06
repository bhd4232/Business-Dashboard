# Product view and list media pilot

Production screenshots from Inventory → Products on `feature/erp-pages-pilot`
(2026-11-22). Demo images are local fixtures only; the pages read the product's
own `image` field.

## Product view

- `product-view-desktop.png` — the existing compact identity card keeps an
  88×88 thumbnail, now with the actual product photo and a clean fallback.
- `product-view-phone.png` — the photo becomes a full-width 4:3 image above the
  product identity; facts, details, wholesale and folds are unchanged.
- `product-view-bangla-phone.png`, `product-view-bangla-desktop.png` — Bangla.
- `product-view-dark-phone.png` — dark-mode check.

## Product list

- `product-list-desktop.png` — compact rows with a 40×40 product thumbnail in
  the existing Image column; rows no longer grow because of the phone card.
- `product-list-phone.png` — card-only layout with a 44×44 product photo, name,
  SKU/category, status, stock, reorder level and price.
- `product-list-bangla-phone.png`, `product-list-bangla-desktop.png` — Bangla.
- `product-list-320.png` — 320px check with no overflow.
- `product-list-dark-phone.png` — dark-mode check.

Products without a usable image show a neutral initial tile (for example CP for
Classic Panjabi); a file that fails to load falls back to the same tile instead
of the browser's broken-image icon. Search, filters, tabs, KPIs, row/card
actions, Quick Edit, Delete → Trash and all product/stock rules are unchanged.
