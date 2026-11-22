# Chat Channels pilot

Production screenshots from CRM → Chat Channels on `feature/erp-pages-pilot`
(2026-11-22). Channel IDs, credentials and errors are local demo data only.

- `chat-channels-list-phone.png` / `-bangla-phone.png` — card-only phone list
  with a signal tile, channel/provider/company, external ID, active state,
  connection diagnostic, conversation count, last webhook and Edit/`⋯`.
- `chat-channels-list-desktop.png` / `-bangla-desktop.png` — compact rows with
  channel/company/provider, external ID, connection diagnostic, active state and
  conversations; Test & Subscribe sits under `⋯`.
- `chat-channels-edit-phone.png` / `-edit-desktop.png` — Chat Channel and
  Credentials & Webhook Setup cards; secrets stay blank until replaced, with the
  existing conditional validation and InfoTips.
- `chat-channels-edit-bangla-phone.png` / `-edit-bangla-desktop.png` — Bangla.
- `chat-channels-trash-phone.png`, `-trash-desktop.png`,
  `chat-channels-trash-bangla-phone.png` — Restore-first Trash with permanent
  delete under `⋯` and the moved-to-trash time.
- `chat-channels-create-phone.png` — New chat channel form.
- `chat-channels-list-320.png` — 320px check.
- `chat-channels-list-dark-phone.png` — dark-mode check.

Meta credential handling, Test & Subscribe, provider/external-ID uniqueness,
the superadmin-only access rule, Trash/webhook behavior, company scope and
permissions are unchanged. No KPI strip was added.
