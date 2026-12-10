# Media Hub pilot

Production screenshots from Settings → Media Hub on `feature/erp-pages-pilot`
(2026-11-22). The images are local demo media rows only.

- `media-hub-list-desktop.png` / `-bangla-desktop.png` — responsive gallery
  cards with square thumbnails, filename, size/uploaded time and company
  context when viewing all companies. There is no per-card Delete action.
- `media-hub-list-phone.png` / `-bangla-phone.png` — two compact cards per row
  on phones; Upload Images stays pinned in the page header.
- `media-hub-bulk-actions-desktop.png`, `-phone.png`,
  `-bangla-phone.png` — after selecting images, the header shows the selected
  count, Select all / Deselect all and the Bulk actions button. Opening Bulk
  actions reveals Delete selected; deletion keeps its existing confirmation and
  permanently removes the files. The same bulk menu is used on phones.
- `media-hub-list-320.png` — 320px check.
- `media-hub-list-dark-phone.png` — dark-mode check.

Upload Images, Media Hub picker reuse, per-company scoping, bulk selection/delete,
permanent file deletion, upload validation and access rules are unchanged. This
page has no create/edit page or Trash because deleting media permanently removes
the image file, as before; no KPI strip was added.
