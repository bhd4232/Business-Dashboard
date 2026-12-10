# Task D (other agent, same repo): clean CEO home, sharper Approvals, simpler Notifications

> Owner request 2026-12-10 (Bangla, by voice). This is **design finalisation, not a redesign**: remove clutter, keep the current Soft Bento look, make what stays sharper.
> Work only on the **CEO (Executive Command Center) side**. Do not touch the Staff look (`ui/staff/`, `LocalStaffLook`) or the Investor look (`ui/investor/`, `LocalFinLook`). Another session works on the Warehouse (`WarehouseScreens.kt`) and another agent (Gemini) on Bangla strings at the same time: do not edit `WarehouseScreens.kt`, and in `strings.xml` only **add** your own keys (do not rewrite other keys' text).

**Branch:** `feature/ims-app-ceo-clean`. Start: `git fetch origin`, then `git worktree add ../bd-ceo-clean -b feature/ims-app-ceo-clean origin/feature/ims-mobile-app` and work in `D:\Projects\code\bd-ceo-clean`. First read `docs/mobile-app/agent-prompts/_COMMON.md` (every rule there applies), `docs/mobile-app/CONTEXT.md`, `docs/mobile-app/DESIGN.md` §9.

## 1. CEO home — `ims-app/.../ui/home/HomeScreens.kt` (`CeoHomeScreen`, `CeoBody`, `OfficeToolGrid`)

**Remove from the top (header):**
- The title "Executive Command Center" and the subtitle "All business overview" (`R.string.ceo_title`, `ceo_subtitle` passed to `PageColumn`).
- The profile icon and the settings icon in the header. Profile and Settings stay reachable from the **More** tab (check that they are; nothing may become unreachable).
- The top of the home must be clean. If `PageColumn` needs a title, give it a variant without the header row for this screen only; do not change other pages.

**Remove below the four tiles:**
- The **Business Health** card (`HealthCard`).
- The **"Today's work"** card (the `SoftCard` with `HealthBars` + "Today's work" + "Review next").
- The **"Go to Dashboard"** button (`InkButton(R.string.go_to_dashboard)`) — the owner: "there is no 'go to dashboard', so don't keep it".
- The **"To do today"** list (`home.todo` block, `R.string.to_do_title`).
- The Business Health page itself and the hub's tap target may stay in the code (the hub still opens it), but nothing of it is printed on the home.

**"More work" stays, in the same place, but small:**
- Keep the section title "More work" where it is now.
- Keep **only three items**, each as a **beautiful icon tile** (one row of 3 Bento tiles, big clear icon, short label):
  1. **E-mail** (opens the inbox, `CeoArea.Inbox`) — an e-mail icon, not the current long list row.
  2. **Add new investor** (opens the add-investor form the Investors page already has — the "+" there, `investments.manage`; `AddInvestorScreen` in `ui/pages/InvestmentFormScreens.kt`; reuse that same screen/route, do not build a new form).
  3. **Feed** (`CeoArea.Feed`).
- Remove the other tools from the home grid (Drafts, Proposals, Settlements, Capital, Batches, Support, Updates, Invites). They are still reachable from the Approvals page's list and from Investment Center — check each one is still reachable somewhere before removing it from the home; if one would become unreachable, list it in your report instead of removing it.
- Respect permissions: a tile whose page the person may not open is not shown.

**The four main sections (Investment, Warehouse, Website, Office):**
- The owner will give an **image** for these four tiles. Save it as `docs/mobile-app/references/ceo-four-tiles-final.<ext>` when you get it.
- Until the image arrives, do **not** guess a new look for the tiles: finish the clean-up above first and stop there for this point.
- When the image arrives: keep the current design language (Soft Bento, lime, the hub in the middle), then make the four tiles **exactly like the image** (shape, art, text position, pills, spacing). Compare a phone screenshot with the image before reporting (`CONTEXT.md` rule of 2026-12-07).

## 2. Approvals tab — `ims-app/.../ui/pages/Pages.kt` (the approvals page around line 330–420)

**Remove the small tiles at the top:** the Bento `MetricTile` rows for Money, KYC, Proposals, Support, Requests, Payouts, **Capital back**. No grid of small tiles at all.

**Everything as the "Waiting for you" list:** every kind of approval is shown as a row in the style of the current "Waiting for you" list (`SoftListRow` with icon, label, waited-for line, count bubble). Make that list **sharper**: clearer type, stronger count bubble, clean dividers or card edges, overdue (> 2 days, `approval_sla_days`) clearly red. Keep the hero card at the top only if it still makes sense with the list (owner's wish is a clean page; a single "N waiting" line above the list is fine).

**Company tabs that appear by themselves:**
- A tab row at the top: **"All"** is always there and shows everything.
- One extra tab **per company that has something waiting**, named after the company (e.g. "Noor Solar"). A company with nothing waiting has **no tab**. When a request arrives from a new company, its tab appears automatically next to the others; its rows show in that tab **and** in "All".
- With only one company waiting (or none), only "All" is shown — the page looks clean.
- Server: today `OfficeController::todo()` / `todoList()` **adds the same keys of every company together**, so the app cannot split by company. Add a per-company breakdown to the response (e.g. each row gets `company_id` + `company_name`, or a `by_company` list) using the same counting code, the same permissions and `openCompanies()`. Keep the old summed fields so nothing else breaks. Feature test: 403 without permission, no data from a company the person may not open, happy path with two companies → two tabs' worth of rows.
- App: `TodoItem` in `data/Api.kt` gets the new optional fields; sample mode gets rows for two companies so the tabs can be seen.
- Tapping a row still opens the same page as now; when that page has a company filter, open it on that company.

## 3. Notifications — `Pages.kt` `NotificationsScreen`

- Remove the two cards at the top: the lime card "New messages" (`notif_unread_label`) and the "Total" tile (`notif_total_label`).
- Keep only two tabs/chips: **"All (N)"** and **"New (N)"** — the count is written in the tab itself (e.g. "All · 4", "New · 1"). Use new string keys with a `%1$d` placeholder in both `values/` and `values-bn/`.
- The list below stays as it is.

## Done means
- The CEO home shows: the four tiles + hub, then "More work" with three icon tiles. Nothing else.
- Approvals: company tabs (All + one per waiting company), one sharp list, no small tile grid.
- Notifications: All (N) / New (N) tabs, then the list.
- Server change + its feature test pass (`php artisan test --filter=...`), `--filter=ImsAppStringsParity`, `--filter=TranslationParity`, `--filter=InfoTip` pass; `cd ims-app; .\gradlew.bat assembleDebug` builds.
- If a phone is connected: screenshots in sample mode of the three pages.
- `CHANGELOG.md`, `UPDATE_NOTES.md`, `docs/mobile-app/CONTEXT.md` (one dated line), `TRD.md` (endpoint change) updated; commit and push to `feature/ims-app-ceo-clean`. Never to `main`.
- Report to the owner in short, simple Bangla: what changed, what is waiting for the four-tiles image, anything that could not be removed and why.
