# IMS Office portal — first portal batch

The admin rollout is complete, so the design work moved to the portals. This
first batch covers the IMS Office staff panel and audits the Investor portal;
Reseller and Trade remain for later batches.

The IMS v2 design (`IMS-V2/DESIGN.md`) already gives both panels their own
round top bar, green cards and phone tab bar. This batch fixes the places where
reused admin lists and record heads broke those rules on smaller screens. It
changes layout only: no count, filter, permission, route, money definition,
save rule or stored value changed.

## What changed

- **Phone lists are cards again, once.** Investors, groups, projects, drafts,
  channel partners, requests, settlements, payout batches and every relation
  manager reuse the admin resources' phone-card column. The admin theme hides
  the regular table cells through a `.zz-list-page` body class the office panel
  does not carry, so the phone printed the stacked columns *and* the card — the
  same record twice. The office theme now keys the rule on the phone-card cell
  itself and hides every other cell, including the first cell Filament promotes
  to a title. One record is one card.
- **No cut table between 1024px and 1400px.** At 1024px the expanded icon rail
  left too little width for the full investor table (status, KYC and the row
  actions were clipped), and at 1280px the `⋯` action fell outside the card.
  Those widths now use the same record cards in a two-column grid; the full
  table returns at 1400px, where every column and both actions fit. Below
  1024px the cards are one per row.
- **Record identity bands are compact on phones.** The investor, group and
  project view heads used the shared dossier rule that turns the media tile
  into a full-width 4:3 block. With no photo inside, that left a 250px empty
  square above the name. Icon-only record types now keep a 4rem tile beside the
  identity on phones; records with a real image keep the larger block.
- **Office home history is a card list on phones.** “Latest money in” was a
  five-line label/value stack with the “Where” label clipped by long project
  names. Each row is now a compact card: person and amount on top, project and
  date underneath, status at the end. Every figure and link is unchanged.
- **Investor portal audit.** Dashboard, investments, statement, payouts,
  documents, requests, payment accounts, agreements, profile, KYC, nominees,
  projects, notifications, feed and support were checked at 360px, 768px and
  1024px. No horizontal overflow, cut action or duplicated card was found, so
  the investor portal keeps its current IMS v2 surfaces.

## Pages covered

IMS Office home; Investors, Investor Drafts, Channel Partners, Investor Groups
and Investment Projects (list, view and relation managers); Investor Requests,
Project Settlements and Payout Batches; All Companies and IMS Settings.
Investor portal: all fifteen signed-in pages, read-only audit.

## Responsive

- 360px and 390px: one record per card, full-width action row, no sideways
  scroll.
- 768px and 1024px: one card per row / two cards per row, bottom or icon-rail
  navigation.
- 1400px and 1440px: the full table with both row actions.
- Dark mode and Bangla were checked on the home and investor list.

## Verification

- `NODE_OPTIONS=--max-old-space-size=4096 npm run build` (the sandbox needs the
  larger Node heap; a first crash reproduced without it).
- `tests/Feature/Ims` — 106 tests, 533 assertions.
- `OfficeHomeTest`, `InvestorsPilotTest`, `InvestorGroupsPilotTest`,
  `InvestmentProjectsPilotTest` — 12 tests, 91 assertions.
- `TranslationParityTest` — 2 tests, 40,218 assertions.
- Screenshots in `screenshots/`: 1440px home and table, 1280/1024/768/390 list
  card states, 390px home and group/project record heads, group members cards,
  dark home and Bangla home/list. The two `before-` files show the duplicated
  phone rows and the full-width empty record tile.

## Known limits

- A relation manager's summary row is hidden on phones by Filament; the same
  total is already in the record head (for example Active deposits in the group
  head and Invested in the project head).
- Relation tabs still scroll horizontally on a phone instead of wrapping; the
  clipped edge is the affordance and the tab row remains swipeable.
- The Investor portal had no production-code changes in this batch, only the
  responsive audit and screenshots.
