# Video Library pilot — gallery grid

Production screenshots from AI Tools → Video Library on
`feature/erp-pages-pilot` (2026-11-18), using demo videos and posters.

- `video-library-desktop.png` — search + status chips + filters, then a compact
  4-column poster grid; each card has status, duration, favourite, Play,
  Reuse and an action menu.
- `video-library-phone.png` — the same toolbar and a 2-column card grid.
- `video-library-bangla.png` — Bangla phone state.

The existing searchable table, filters, Play modal, Reuse, favourite,
Download, Google Drive and review actions are still the real implementations;
the row actions are now invoked from the cards. No provider, review, attachment,
Drive or permission rule changed.
