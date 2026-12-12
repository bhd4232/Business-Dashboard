# Settings and System batch

The last admin block: 25 Settings/System pages brought onto the same quiet
surface, one identity band and the shared list language. This batch adds no
KPI and changes no setting, permission, route, save rule or stored value.

## What changed

- **One Settings layer.** `HasSettingsPageDesign` adds `zz-set-page` to every
  Settings/System page. Sections become warm cards with a hairline header,
  labels are small and tracked, fields keep their widths, and the page title
  moves into a hero band (`x-settings.hero`): icon, eyebrow, title, one-line
  description and live status chips. Pages with their own hero hide the
  duplicate Filament heading; log/list pages keep their normal title row.
- **Forms.** The provider, scan, prompt, order-card, login, deployment, push
  and cloud-storage pages keep their existing forms and validation. Pages with
  a bottom action bar get the sticky save bar; pages that already have a header
  Save action keep it, so a phone user always has exactly one save control.
- **Logs and system tables.** Logs, Email Log, SMS Log, Audit Log, Deployment
  Errors, Mobile Crash Reports and Documentation Articles keep their
  filter-first toolbar and read-only rows, now on a compact warm surface with
  hover/focus, a brand edge and no decorative KPI. On a phone each record is a
  card instead of a sideways-scrolling table; low-priority columns hide and
  the primary column carries the second line as a description.
- **People and roles.** Users and User Roles keep their permissions and trash
  flow; name carries the email/slug, the email/slug column hides on a phone,
  and Active is a translated badge instead of an unlabelled tick.
- **Backups.** Backups gets an identity band above its unchanged content.
  R2 Backups replaces its status strip with hero chips (connected, auto upload,
  encryption, last upload), keeps the bucket path and the existing header
  actions, and keeps every figure, forecast and table unchanged.
- **SMS dashboard.** The period filter sits in the hero, the balance, sent,
  cost, refused and skipped cards are unchanged, and the by-kind/day tables
  stay read-only. No new count or KPI was invented.
- **Release notes / App versions / Logs.** Version, update-available and
  rollback-target information moves into chips; the changelog, rollback list
  and log tabs keep their exact content and actions.
- **Integrations.** The existing per-company form keeps its tabs and fields;
  the multi-provider status widget and AI provider links sit below it as compact
  linked cards with hover/focus and chevrons. No connection is added or removed.
- **English and Bangla.** 80 new interface strings were added to `lang/en.json`
  and `lang/bn.json`; dates continue through `localFormat()`.

## Pages

Settings cluster: Integrations, Image Providers, Video Providers, Smart Scan,
Prompt Enhancer, Product Setup, Push Notifications, Order WhatsApp Card,
Backups, R2 Backups, Cloud Storage, Deployment Settings, App Versions, Release
Notes, SMS Dashboard, Logs, Login Security.

Resources: Users (and trash), User Roles, Audit Logs, Email Logs, SMS Logs,
Deployment Errors, Mobile Crash Reports, Documentation Articles.

## Verification

- `npm run build`.
- Targeted suites: `CloudStorageSettingsTest` (10), `CoolifyDeploymentSettingsTest` (3),
  `ImageProviderSettingsPageTest` (3), `VideoProviderSettingsPageTest` (4),
  `PromptEnhancerSettingsPageTest` (3), `PushNotificationSettingsTest` (4),
  `IntegrationsPageTest` (37 of 38; one pre-existing sandbox crash reproduced on
  the untouched tree), `LogsPageTest` (8), `EmailLogTest` (23), `SmsLogTest` (18),
  `R2BackupTest` (28), `BackupSystemTest` (12), `ReleaseNotesTest` (6),
  `UserTrashTest` (7), `UserRoleTrashTest` (4), `DocumentationModuleTest` (10),
  `MobileCrashReportTest` (7), `AdminSettingsPagesInfoTipTest` (18) and
  `AdminSettingsPagesBanglaTest` (2).
- Screenshots at 1440px, 390px, dark and Bangla in `screenshots/`.

## Follow-up: desktop log lists (2026-12-12)

The first pass compacted the phone cards but left the eight desktop tabs on the
old airy Filament grid. All tabs now share one dense, read-only ledger:

- 38px rows for a single-line record and 55–56px when the identity carries a
  description; headers, separators and the empty state are shorter too.
- A 1.75rem identity tile with the record icon, followed by the fact that names
  the row: time + result (SMS/Email), date + action (Audit), event
  (Meta/Courier), or the message (Deploy errors/Mobile crashes).
- Dotted status chips, `d M, H:i` dates, and one-line reasons/errors clipped at
  the column edge with the full text in the tooltip.
- Mobile cards, every filter, search, sort, permission, action and stored value
  stay as they were; this is a desktop density and hierarchy change only.

New screenshots: `1440-logs-email.png`, `1440-logs-audit.png`,
`1440-logs-meta-events.png`, `1440-logs-deploy-errors.png`,
`1440-logs-dark.png`, `1440-logs-bn.png`; `1440-logs.png` and `390-logs.png`
were regenerated. `1024-logs.png`, `1024-logs-audit.png` and
`1024-logs-meta-events.png` show the one-record summary row used between the
phone cards and a full 1280px table.

## Known limits

- Integrations remains one long form on a phone; tabs were left as they are so
  the existing field groups and save payload do not change.
- Users list uses one card per record below 768px rather than a bespoke record
  view; its phone card has no record icon tile.
- The release-notes screenshot shows the top of the page only, because the full
  changelog is thousands of pixels tall and adds no design information.
