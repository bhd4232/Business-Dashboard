# Reseller Settings pilot — compact cards, header Save and phone Save bar

Production screenshots from Resellers → Reseller Settings on
`feature/erp-pages-pilot` (2026-11-21).

- `reseller-settings-phone-top.png`, `reseller-settings-phone.png` — the phone
  layout: one field per row, compact section cards, InfoTips beside each setting
  and the sticky Save changes bar above the app navigation.
- `reseller-settings-bangla-top.png`, `reseller-settings-bangla.png` — the same
  phone layout in Bangla.
- `reseller-settings-desktop-top.png`, `reseller-settings-desktop.png` — the
  desktop layout: two-column fields, section cards and Save changes in the page
  header (no duplicate bottom Save).

The section order, every field, validation, module lock, settings permission,
portal-domain uniqueness, suggestion action, subdomain test, payment-method
rules and SMS placeholders are unchanged. The only new control is the header
Save action; it calls the same `save()` method as the phone footer.
