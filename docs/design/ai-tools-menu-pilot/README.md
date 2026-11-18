# AI Tools menu pilot — compact tool cards

Production screenshots from `/admin/ai-tools/tool-menu` on
`feature/erp-pages-pilot` (2026-11-18).

- `ai-tools-menu-desktop.png` — Image Generation and Video Generation cards
  with the Content Creation "Coming soon" card; Image Governance and Video
  Governance remain in the header.
- `ai-tools-menu-phone.png` — the same cards stacked; the governance actions
  stay in the phone header menu.
- `ai-tools-menu-bangla.png` — Bangla phone state.

Cards are still permission-gated by the existing `toolCards()` logic, and the
cluster root still redirects to Tool Menu as before. No counts, providers or
configuration pages were added or moved.
