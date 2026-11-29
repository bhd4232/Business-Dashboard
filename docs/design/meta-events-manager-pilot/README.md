# Meta Events Manager pilot — Pixel Health + audience cards

Production screenshots from Ads → Events Manager on `feature/erp-pages-pilot`
(2026-11-18), with demo audiences. The demo account has no Pixel connected, so
Pixel Health shows its real empty state; the populated Pixel Health facts and
two source panels use the same card when a Pixel/Dataset is configured.

- `meta-events-desktop.png` — compact filters, Pixel Health empty state, and the
  Audiences table with Type, Approx. Size, Delivery, Origin, Last Synced and
  delete under `⋯`.
- `meta-events-phone.png` — Ad Account + Stats Window side by side; each
  audience as a card with type badge, size, last sync, origin and delivery;
  delete stays under `⋯`.
- `meta-events-bangla.png` — Bangla phone state.

Pixel Health always shows Meta identity/events and the local send log as two
separate sources (never merged). No Pixel configured is an empty state, not a
blocker for Audiences. Sync, New Audience, deletion, permissions and all
Meta-first write rules are unchanged.
