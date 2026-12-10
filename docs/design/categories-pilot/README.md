# Inventory Categories pilot

Production screenshots from Inventory → Categories on
`feature/erp-pages-pilot` (2026-11-21).

- `categories-list-phone-top.png`, `categories-list-phone.png` — the phone list:
  pinned **New category**, search and active filter, one compact card per
  category with image/icon/initial media, slug/tagline, product count, status,
  description and View … Edit menu.
- `categories-bangla-list-phone.png` — the same list in Bangla.
- `categories-list-desktop.png` — compact desktop rows with image, product
  category/slug/tagline, product count, icon fallback, status and actions.
- `categories-view-phone.png`, `categories-view-desktop.png` — compact identity
  card, status/products/icon/updated facts, category details and description.
- `categories-create-phone.png`, `categories-edit-phone.png` — the shared
  Product category / Description / Category media cards. The Save flow stays the
  existing dirty-only header/floating save; the phone footer is only the
  existing Cancel.
- `categories-trash-phone.png` and the Bangla captures — Restore primary,
  permanent delete under `⋯`, and the moved-to-trash time on each card.
- `categories-list-320.png`, `categories-view-320.png` — 320px checks.

The category image/icon/tagline/description fields, storefront fallback
(image → icon → initial), slug uniqueness against Trash, product links,
Delete → Trash, Restore/permanent delete, company scope and permissions are
unchanged. Search, the new Active filter, product counts and default name order
only make the existing category data easier to scan.
