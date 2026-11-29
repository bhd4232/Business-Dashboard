# Ads landing page pilot — module launcher

Production screenshots from `/admin/ads` on `feature/erp-pages-pilot`
(2026-11-18). The cluster root now renders a real landing page instead of
redirecting straight to the Meta Ads Dashboard.

- `ads-landing-desktop.png` — one featured Meta Ads Dashboard card plus Ad
  Accounts, AI Assistant, Events Manager and New Campaign cards in the compact
  two-column card grid.
- `ads-landing-phone.png` — the same cards stacked, no blank cluster submenu.
- `ads-landing-bangla.png` — Bangla phone state.

The page is a launcher only: no invented counts, KPIs or sync calls. Cards are
shown from the same permission checks as the destination pages; the New
Campaign card additionally requires `marketing.create`. Each destination keeps
its existing URL, behaviour and permissions.
