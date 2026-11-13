# Order View Page Redesign Plan

> Status: **implemented 2026-11-13**, pending owner review. The four ledgers now
> use the approved collapsible cards; the phone bottom action bar was not touched.
> Reference page: **Admin → Sales → Orders → View order** (`/admin/sales/orders/{order}`).
> Static preview: `docs/design/order-ledger-redesign/`.
> Related list-page plan: `docs/design/list-page-redesign-plan.md`.

## 1. Scope

### In scope

- The order view page content on desktop and phone.
- The four ledger sections below the order totals:
  - Payments History
  - Associated Costs
  - Extra shipments
  - Status History
- The existing order cards above the ledgers, only where they need to match the
  approved ledger spacing and typography.
- Empty, filled, collapsed and expanded states.
- Light and dark mode.
- Bangla and English labels.

### Frozen — do not change

The phone bottom action bar is **out of scope by owner instruction
(2026-11-13)**. Do not change its HTML, CSS, spacing, icons, labels, order,
colours, height, radius or behaviour.

That includes:

- Print / Card / Edit / Action: icon above label, exactly as production.
- Change status: inline icon + label, original primary pill.
- The bar must remain pixel-identical before and after this work.

The desktop header action buttons are also **not being redesigned**. They
already exist in production with their icons; keep that design.

## 2. Approved design

### 2.1 The ledger card

Each ledger is the same collapsible card as the sections already on the order
page — `Weight, costs and profit`, `Customer risk score`, `Activity`:

- one surface, 1px line, 1rem radius;
- one summary row, approximately 52px high;
- title on the left, short summary value on the right, chevron at the end;
- no icon in the summary, so it aligns with the existing folds;
- chevron rotates when the section is open;
- one card only; no card inside a card.

### 2.2 Open and closed states

| State | Behaviour |
| --- | --- |
| Records exist | Section opens by default; summary shows a short count/total |
| No records | Section is collapsed; summary is muted, e.g. `No payments` |
| User toggles | Any section can be collapsed or expanded |
| Empty but expanded | One short line of text, never a large empty-state card |

The state is decided from the relation count at render time, not hardcoded in
Blade.

### 2.3 Summary values

| Section | Filled example | Empty example |
| --- | --- | --- |
| Payments History | `৳2.5k · 2` | `No payments` |
| Associated Costs | `৳180 · 2` | `No costs` |
| Extra shipments | `1 shipment` | `No shipments` |
| Status History | `3 changes` | `No changes` |

Full amounts stay on the rows. The summary is deliberately short so the title
and value never collide on a 390px phone.

### 2.4 Rows

Rows are flat items inside the shared card, separated by one line. Do not use
nested cards, rounded row wrappers, table borders or a second background layer.

| Section | Row content |
| --- | --- |
| Payments | Type badge, amount on the right, method · date · receiver, optional note |
| Costs | Cost head badge, amount on the right, note, updated date |
| Extra shipments | Reason badge, delivery charge on the right, items, date, tracking/proof |
| Status | Stage badge, time on the right, from → to, changed by, optional reason |

### 2.5 Mobile layout

- The four ledgers sit below the existing mobile folds.
- Use the existing order-page card spacing so the ledgers line up with the
  upper cards instead of adding a second gutter: 14px card padding and the
  page's normal card gap.
- The summary row is 48px, the same as `Weight, costs and profit`,
  `Customer risk score` and `Activity`.
- The ledger gutter must not affect the bottom action bar.

### 2.6 Desktop layout

- Keep the existing two-column order page:
  - left: Items, Totals, then the four ledgers;
  - right: Customer, Payment, Courier, Weight/costs/profit, Risk, Activity.
- The ledgers use the same card and fold pattern as the right-hand folds.
- The desktop header action row keeps the production buttons and icons:
  - Book courier — truck
  - Print — printer
  - Order summary card — share
  - Edit — pencil-square
  - Change status — arrow-path-rounded-square
  - More — ellipsis
- Production button metrics: 38px high, 13.5px text, 600 weight, 10px radius,
  16px icons, 7px gap.

### 2.7 Dark mode

All ledger surfaces, lines, badges and muted text use the existing `--ov-*`
tokens, so dark mode follows without a second stylesheet.

## 3. Implementation plan

### 3.1 Replace the current stacked relation-manager presentation

The previous attempt stacked the four relation managers but kept their table
headers and nested mobile cards. That is not the approved design.

1. Introduce one shared ledger wrapper, preferably a Blade component or a
   relation-manager render view, that outputs:

   ```html
   <details class="zz-ov-ledger" open?>
       <summary>...</summary>
       <div class="zz-ov-ledger-body">...</div>
   </details>
   ```

2. Wrap each of the four relation managers in that wrapper.
3. Keep `lazy(false)` so all four sections render without "Loading..." cards.
4. Compute the summary count/total from the same relation query used by the
   table; do not add a second query per section.
5. Keep the existing create/edit/delete actions and permissions inside the
   ledger body.

### 3.2 Replace the nested mobile cards

- Rewrite `resources/views/filament/orders/relation-cards/*.blade.php` as flat
  rows using the existing colour tokens.
- Remove `rounded-xl border ... bg-white p-3 dark:...` wrappers from the row
  partials; the outer ledger card is the only card.
- Keep the same data per row, including badges, amounts, dates, receiver,
  tracking and proof counts.
- Avoid `md:fi-visible` columns leaking into the phone layout; the row partial
  is the single source of truth for phone rows.

### 3.3 Desktop table body

- Keep the useful table columns, but remove the table chrome inside the ledger:
  no outer table card, no separate header bar, no heavy borders.
- The summary row replaces the relation manager's own heading.
- If pagination is needed, style it as a quiet footer inside the ledger; do not
  show a second header or an oversized empty state.
- Keep relation-manager actions accessible.

### 3.4 CSS

- Add `.zz-ov-ledger` and `.zz-ov-ledger-body` near the existing `.zz-ov`
  tokens in `resources/css/filament/admin/theme.css`.
- Reuse `--ov-surface`, `--ov-line`, `--ov-fg`, `--ov-muted`, `--ov-primary-soft`
  and the other existing tokens.
- Replace the old `.zz-ov-relations` uppercase header styling and
  `.zz-rm-card` nested-card styling.
- Scope the compact mobile gutters to the order page; do not add a global
  padding change.
- **Do not edit `.zz-ov-dock`, `.zz-ov-go` or `.zz-ov-dk`.**

### 3.5 Desktop header actions

- No implementation change is needed in production; the existing header
  actions already have their icons and production styling.
- Only the static preview needed icons restored. Keep production as the source
  of truth.

## 4. Tests and verification

### Automated

- `OrderMobileViewTest`:
  - four ledger sections are rendered;
  - filled sections are `open`;
  - empty sections are closed;
  - summary values and empty labels are correct;
  - the bottom dock markup and labels are unchanged.
- Add a focused ledger test if the relation-manager wrapper gets its own class.
- `TranslationParityTest` for any new visible strings.
- Existing order action/permission tests must remain green.

### Browser

Capture and review:

| View | State |
| --- | --- |
| 390px phone | filled, no bottom bar in the design capture |
| 390px phone | empty, all four collapsed |
| 390px phone | dark mode |
| 1440px desktop | filled |
| 1440px desktop | empty |
| 1440px desktop | action-button close-up with production icons |

### Regression guard

The phone bottom bar must not appear in the diff. Check:

```bash
git diff -- resources/views/filament/orders/mobile-view.blade.php \
  resources/css/filament/admin/theme.css
```

The only allowed `theme.css` changes are the ledger styles. Any change to
`.zz-ov-dock`, `.zz-ov-dk` or `.zz-ov-go` is a failure.

## 5. Acceptance criteria

- [x] Payments History, Associated Costs, Extra shipments and Status History
      use the approved collapsible card.
- [x] Filled sections open by default; empty sections are collapsed.
- [x] Summary values show count/total; empty summaries are muted.
- [x] Rows are flat, separated by a single line, with no nested cards.
- [x] Mobile gutters use the existing order-page card spacing and the 48px
      summary row matches the upper folds.
- [x] Desktop keeps the two-column layout and production action buttons.
- [x] The phone bottom bar is pixel-identical and untouched.
- [x] Light and dark mode both match.
- [x] Bangla and English labels are complete.
- [x] Relation-manager actions, permissions and company scope are unchanged.
- [x] Tests and screenshots pass.

## 6. Risks

| Risk | Mitigation |
| --- | --- |
| Relation managers keep their own header/empty state | Use one shared wrapper and hide/remove the inner header |
| Duplicate queries for count and table | Reuse the relation query/aggregate |
| Many rows make a ledger very long | Quiet pagination or a sensible row limit with a link |
| Bottom bar accidentally changes | Frozen scope plus diff check |
| Filament DOM changes | Visual screenshots and a pinned Filament version |
| Mobile compact spacing breaks other pages | Scope the gutter rules to the order page |

## 7. Verification

- `OrderLedgerRelationManager` + `ledger-relation-manager.blade.php` wrap the
  four relation managers.
- `relation-cards/{payment,cost,extra-shipment,status}.blade.php` render flat
  rows for both phone and desktop.
- `OrderMobileViewTest` covers open/closed states, summary values, flat rows and
  the bottom-bar actions.
- `OrderExtraShipmentTest`, `OrderLedgersTest`, `OrderManagementFeaturesTest`
  and `TranslationParityTest` are green (54 tests in the targeted run).
- Browser checks: 390px filled/dark/empty, 1440px filled/empty; screenshots in
  `docs/design/order-ledger-redesign/verification/`.
- `git diff` shows no changes in `mobile-view.blade.php` or `.zz-ov-dock`,
  `.zz-ov-dk`, `.zz-ov-go`.
- `npm run build` succeeds.

## 8. Next actions

1. Owner reviews the real order page at 390px and 1440px.
2. Commit the order-view ledger work on a feature branch, then request approval
   before any push to `main`.
