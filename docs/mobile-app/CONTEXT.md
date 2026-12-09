# IMS Android App — Owner Brief & Context

> Started 2026-12-06. This file is the single home for this project's context.
> Every agent working on the IMS mobile app reads this file first, and adds new
> owner decisions here (with the date) instead of anywhere else.

## Documents of this project

| File | What |
|---|---|
| `ARCHITECTURE.md` | Big picture, **every page** (common / CEO-office / investor) with its ERP source and phase, code layout, why one repo |
| `PRD.md` | What and why: goals, users, requirements, open questions |
| `TRD.md` | How: stack, API endpoints, security, tests, build |
| `DESIGN.md` | Final lime design system (CEO/office side) and, in §9, the investor side's fintech look (2026-12-09) |
| `IMAGE-PROMPTS.md` | Prompts for the 3D illustrations; drop files in `illustrations/source/` |
| `NEXT-SESSION.md` | Hand-over prompt with the remaining work (2026-12-06) |

**Rule (owner, 2026-12-06): these documents come first.** No new page is coded before the owner approves the page structure in `ARCHITECTURE.md`.

## 0. Working rules for this project (owner, 2026-12-06)

- **Do not save anything to Claude memory** (the `~/.claude/.../memory/` folder). Other teammates use the same Claude account; context must stay inside this code base only.
- All context, decisions and notes live in this repository — this file and `docs/mobile-app/`.
- Work locally in this code base. Do not put this project's context in cloud sessions, shared artifacts or other outside services.
- Several agents may work on this project; each one starts by reading this file.

## 1. What we are building

An **Android app** for the ERP's **IMS (Investment Management System)**, to be published on the **Google Play Store**.

- Built with the most modern Android technology (proposal: Kotlin + Jetpack Compose, Material 3 — see §5; not decided yet).
- **Very lightweight, easy, non-tech-friendly.** The owner (called "CEO সাহেব" for now) is very busy and not technical; every screen must be understandable at a glance.

## 2. Who uses it — two sides in one app

| Side | Who | Permissions |
|---|---|---|
| **CEO / Office** | The CEO (owner) — the main side, most of the work — and office employees | Office staff have the **same position/permissions as the CEO side** (per owner). |
| **Investor Portal** | Investors who invest with us | Completely separate permissions: an investor sees only their own data. |

- **Login and registration screens are the same for everyone.** Each person signs in with their own credentials and lands on the portal that matches their account (CEO/Office or Investor).
- The investor portal already exists on the web (`/investor` panel); in the app it must look much better.

## 3. Design system — FINAL (owner, 2026-12-06; finalized end-to-end flow 2026-12-08)

**The final look is `docs/mobile-app/references/final-ceo-home-lime.webp` (CEO Home) + FINAL APPROVED Soft Minimalist Bento Grid & Subtle Liquid Glass inner pages (`docs/mobile-app/references/cohesive-flow-samples/07-soft-lime-bento-minimalist.jpg`, `08-soft-lime-top-glow-minimalist.jpg`, `DESIGN.md` §9).** The four earlier images (moved to `references/old-samples/`) were only samples; the owner said to forget them. **CRITICAL (owner final approval 2026-12-08):** NEVER design only the homepage richly while leaving inner screens (Approvals, Notifications, Profile, More, ERP modules, Investor pages) bare/empty — AND **NEVER use harsh/brutal dark black slabs**. Every single page from Home to the very last screen must share one ultra-soft, serene **Minimalist FIRST + Soft Bento Grid + Subtle Liquid Glass** flow (dreamy pastel-lime top wash, asymmetric & 3-column Bento KPI cards, soft pastel-lime highlight Bento cards with crisp white pill buttons inside, whisper-pastel circular icon badges, floating frosted liquid-glass pill bottom nav bar with soft dark pill ONLY on the active tab).

- **Colours:** bright lime accent on a soft near-white background, with black/charcoal as the strong colour. Lime is used as a *fill* (pills, glow, avatar) with black text on it, and lime text only on black (the "Go to Dashboard" button). Never lime text on white (unreadable).
- **Elements:** big octagon-shaped white tiles with soft shadows, a 3D-style illustration in each, a status pill under it; a round "Business Command" hub in the centre with a lime glow ring and crown; a bottom card with "Business Health" and a black pill button with lime text.
- **CEO home tiles (final):** Investment, Warehouse, Website, Office (pending count).
- **Feel:** very modern, attractive, "you want to touch it", yet very easy for a non-technical owner.
- Code: `ims-app/app/src/main/java/com/zamzamint/ims/ui/theme/` holds the tokens; components in `ui/components/`.
- 3D illustrations: the app draws icon placeholders until real illustration files (PNG/WebP, transparent) are supplied; they go in `ims-app/app/src/main/res/drawable-nodpi/`.

### Old sample images (superseded)

Stored in `docs/mobile-app/references/old-samples/`:

| File | Screen |
|---|---|
| `01-ceo-executive-command-center.webp` | CEO home: "Executive Command Center" — four big tiles (Investment, Supply Chain, Website Control, Approvals with "3 Pending") around a "Business Command" hub; "Business Health: Active" + "Go to Dashboard". |
| `02-ceo-investment-center.webp` | CEO Investment Center: Total Capital, Active Investors, Monthly Payout; tiles Investor List / Profit Distribution / Documents & Agreements; Recent Investors; "Manage Investments". |
| `03-operations-command.webp` | Operations Command (ERP): company tabs (Tasneem Knit, Noor Solar, Commerce); tiles Inventory, Orders, Import Shipment, Payments; Today Status (Sales, Collections, Deliveries). |
| `04-investor-portal-home.webp` | Investor Portal home: Invested Amount, Current Return, Status; tiles My Projects / Profit History / Documents; Upcoming Payout; "View Full Statement". |

Look: soft light background, 3D-style illustrated tiles, navy primary button, teal/green accents, coloured status pills, ৳ (BDT) amounts. Numbers in the images are **examples only** — the app shows real data from the ERP.

## 4. What already exists in the code base (checked 2026-12-06)

- **IMS v2** is built into this Laravel/Filament ERP: `/office` panel (staff back office) and `/investor` panel (investor portal). Map: `docs/codebase-map/investments-ims.md`; plans in `IMS-V2/`.
- Key services the app must reuse (never re-implement money rules): `app/Ims/Capital/CapitalCalculator.php`, `app/Ims/Office/OfficeFigures.php`, `app/Ims/Office/AllCompaniesFigures.php`, `app/Services/InvestorPortfolio.php`, `app/Ims/Reports/StatementService.php`, `app/Services/Investment/SettlementService.php`.
- Office access: `ims.office.access` + `ImsOfficeCompanies` (which companies a staff member may open). Investor auth: `InvestorPortalAccount`; one phone = one person across companies (`InvestorBusinessSwitchService`).
- **No mobile API for IMS yet.** `routes/api.php` has storefront / purchase-import APIs only; the old IMS sync API was retired 2026-10-19.
- `android/` holds an existing **Capacitor WebView shell** (`com.zamzamint.erp`, flavours `erp` and `mail`) that wraps the web ERP — not a native app.

## 5. Open questions for the owner

1. Technology: native **Kotlin + Jetpack Compose** (recommended: fastest, lightest, most modern) vs Flutter vs extending the existing Capacitor shell.
2. Scope of the CEO side: only IMS (image 2), or also the wider ERP tiles from images 1 and 3 (Supply Chain, Website Control, Operations)?
3. ~~Registration~~ — settled by the IMS rules, not a question (see the 2026-12-06 log entry).
4. Which company's Play Store account publishes it. (Name and package: see the log.)
5. Language: Bangla + English toggle like the web panels?

## 7. The app code (`ims-app/`)

- **Stack (owner said "start building", 2026-12-06):** native Kotlin + Jetpack Compose + Material 3. AGP 9.0.1, Kotlin 2.3.0, Gradle 9.3.0, Compose BOM 2026.01.00, Retrofit 3 + kotlinx.serialization, DataStore. compileSdk 36, targetSdk 35, minSdk 26. Separate from the old Capacitor shell in `android/`.
- **Build:** `cd ims-app; .\gradlew.bat assembleDebug` → `app/build/outputs/apk/debug/app-debug.apk`. Server address: `imsApiBaseUrl=https://…/` in `ims-app/local.properties` (not in git).
- **Layout:** `data/` (API contract `Api.kt`, `Repository.kt`, `Money.kt`), `ui/theme/` (tokens), `ui/components/` (octagon tile, hub, pills, buttons), `ui/auth/` (one login + register for everyone), `ui/home/` (CEO home, Investor home), `MainActivity.kt` (navigation: role `office` → CEO side, `investor` → Investor side).
- **Sample mode:** debug builds only show "Open as CEO / Open as Investor" on the login screen to view the screens with example numbers and a "SAMPLE DATA" badge. Release builds never have it.
- **API the app expects (to build next in Laravel, `routes/api.php`):** `POST api/v1/app/auth/login` {login, password, device_name} → {token, user{id,name,role}}; `POST api/v1/app/auth/register` (investor); `POST api/v1/app/auth/logout`; `GET api/v1/app/office/home` (investment_pool, warehouse_in_stock, warehouse_in_transit, website_online, office_pending, business_active); `GET api/v1/app/investor/home` (invested_amount, current_return, active, active_projects, upcoming_payout). Money as decimal strings. Figures must come from the existing services (`OfficeFigures`, `InvestorPortfolio`, …). Office side requires `ims.office.access`; investors authenticate as `InvestorPortalAccount`.
- **Before Play Store:** ~~encrypt the stored token (Android Keystore)~~ done 2026-12-07; release signing; final app name/package; real 3D illustrations; privacy policy.

## 6. Owner decisions log

- 2026-12-09 — Owner (Bangla), **final:** the Investor side keeps its own "Clean Minimal Fintech" look (black project-ring card and black pills included). The 2026-12-08 Soft Bento rule ("no harsh black slabs", every page incl. investor screens) now applies to the CEO and Staff sides only. Reason: the owner's investor-look request came later (2026-12-09) and is only for the investor portal. Written in `CLAUDE.md` (IMS Android app section) and `DESIGN.md` §10 so other agents do not restyle investor pages back.
- 2026-12-09 — Owner (Bangla): make sure the **whole** investor portal has the new look, not two or three pages, and that it does not clash with the other agents' work. Done: `feature/ims-app-staff-design` (the newest app code) merged into `claude/lucid-mendel-4vrp10` by a normal merge; the investor pages from that branch (Feed, Requests, Agreements, KYC, Support, My businesses, My details, payment account) draw the Fin look through `LocalFinLook` (`ui/investor/FinLook.kt`), the same one-guard-line pattern as `LocalStaffLook`. Rule for new shared pieces: add the Fin guard next to the Staff guard. Home has a Services card for these pages.
- 2026-12-09 — Owner: the app's **investor side gets its own look**, a "Clean Minimal Fintech" (Soft UI) design copied from two reference images (`references/investor-fintech-1.png`, `references/investor-fintech-2.webp`). The colours are the same as in the images (`#5ED21C` green, `#111411` near-black, `#FFFFFF` white). The bottom bar follows image 2, with a round green button in the middle (Statement / Transactions). Notifications, the dashboard and all figures use this style. The CEO/office side (Executive Command Center), the web `/investor` panel and the web `/office` panel must not be touched. Asked which "investor portal" was meant: the owner chose "the Android app's investor part". Built the same day: `ui/theme/FinTheme.kt`, `ui/investor/` (every investor page: Home, My projects, Project detail, Profit history, Transactions, Documents, Notifications, More, Profile). Design notes: `DESIGN.md` §9. Same data and API as before; the app still adds nothing up.
- 2026-12-08 — Owner (Bangla): the **Staff side gets its own new look**, from four sample images (`references/staff-samples/`): modern, a little avant-garde, minimal, professional line icons, the pill navbar of sample 2, the analytics cards and charts of sample 1. Plan and approved sample: `staff-design/STAFF-DESIGN-PLAN.md`, `staff-design/staff-mockup.png` (owner: "পছন্দ হয়েছে"). Owner answers: (1) the Staff pill navbar may be switched in `MainActivity.kt` (Staff only; CEO and Investor bars unchanged); (2) the new look of Orders / Reports / other ERP pages is for **Staff only** — when the CEO opens them they keep the old look; (3) new `staff_*` strings may be added (EN + BN). The CEO 3D home and the Investor side stay exactly as they are. Work branch: `feature/ims-app-staff-design`. Another agent works on the CEO side and Warehouse — do not touch those.
- 2026-12-08 — Owner (Bangla): **Warehouse** = the import chain (buy from China → LC → papers → shipment → warehouse). ERP has all of it (Purchase 8-step flow, Trade Portal LC file + papers + landed cost, Shipments, Containers). The owner wants it in the app "very simply", built by a **helper agent, not the main agent**: task file `WAREHOUSE-AGENT-TASK.md` (branch `feature/ims-app-warehouse`, worktree `..d-warehouse`). The main agent merges it later and checks it on the phone.
- 2026-12-08 — Owner: the app needs a **built-in e-mail inbox** as the **first tile of "More work"** on the CEO home; the owner will connect the business mailboxes himself. Main agent does this **after** the company investor / nominee / new project work.
- 2026-12-08 — Owner (Bangla): the Investment area must be whole for the executive, not spread over tabs. Done:
  - Investors has a "+": either send an invite, or the office adds the person itself (the web's New investor form, `investments.manage`; NID front/back scanned with Google's scanner, saved as "investor_nid" papers).
  - The investor page shows everything in one place (details, masked ID, KYC with a link to the KYC review, nominees, papers, investments).
  - Projects open their investors and papers and can write an update.
  - "Profit distribution" opens the steps in the web's order (proposals → settlements → batches, capital returns, money to confirm).
  - "Documents" lists every investment paper.
  - The office tools moved from the Approvals tab to the CEO home, between "Today's work" and "Go to Dashboard".
  - Sample mode now has 10 investors and 5 projects.
  - Left on the web: a company investor, nominees, new projects.
- 2026-12-08 — Antigravity's branch `feature/ims-app-investor-feed` (Feed I8 + Bento investor home) merged; the investor home's KYC and Agreements tiles now open their pages. The small helper's tasks খ–ঙ have no branch yet (not done).
- 2026-12-08 — Owner: the second agent's Feed work is not finished, so the main agent built the CEO Website tile (O21). "Online" uses only the web's own checks (store: company active + domain; Next.js: "Enable Next.js site API"). The page is read only, and only people with `settings.manage` can open it. Switching a site from the app is an owner question (`WEBSITE-TILE-PLAN.md`).
- 2026-12-08 — Owner (Bangla) gave the final inner-pages image (saved as `references/final-inner-pages-soft-bento.webp`) and the order of work: step 1 shared Soft Bento pieces + floating liquid-glass bottom bar, then Approvals, Notifications, Profile, More (done, checked on the Nokia G10); step 2 the 8 Staff ERP pages; step 3 Investor Portal phase 2 (I6–I12), the CEO Website tile, and Firebase push after the owner's decision. Notifications' All / New chips filter on the phone only (there is no mark-read API yet; none was invented).
- 2026-12-09 — Owner: redesign every Staff page without being asked page by page, fast, and never overlap with the agent redesigning the Investor portal. Owner chose a small Staff switch in the shared pieces (`LocalStaffLook`, drawn by `ui/staff/StaffLook.kt`) over ~40 separate Staff copies; off for CEO and Investor. Rule for new shared pieces: add the one-line Staff guard too.
- 2026-12-09 — Owner tested: Notifications, Approvals and More pages still had the executive look on the Staff side. Rule confirmed: every page a Staff user reaches gets the Staff look, not only Home. Navbar pages + Profile done (`ui/staff/StaffAccount.kt`); remaining list in `staff-design/STAFF-DESIGN-PLAN.md` §7.
- 2026-12-08 — Owner: "baki thaka kaj gulo kro, phone pore connect korbo". All remaining Staff ERP list pages (Products, Courier, Email & SMS, Resellers, Stock, Purchases, Suppliers) got Staff-only versions in `ui/staff/StaffModules.kt`, routed only in Staff mode; CEO pages and `InventoryScreens.kt` untouched. Phone screenshots pending.
- 2026-12-08 — Step 2 of the soft redesign done: the 8 Staff ERP pages use the Soft Bento pieces, each list opens with a `BentoSummary` counted only from API data (no new rule; money per company, never summed); checked on the Nokia G10.
- 2026-12-08 — Owner: the helper agent is a small model; simple paste-ready tasks live in `HELPER-NEXT.md`. Step 3 started: I12 My businesses and I7 Requests (same rules as the web `MyBusinesses` / `Requests` pages, via `InvestorRequestsController`).
- 2026-12-08 — Step 3 part 2: I9 Support and I10 My details on the phone. Nominees are view-only in the app (changing them stays on the website); the investor ID is shown masked. Support is offered only in companies where IMS is live (a group with one IMS company makes the others live too — `Company::imsHost()`).
- 2026-12-08 — Owner: push only when the owner says so (commit is fine). Step 3 part 3: I11 KYC uses Google's ML Kit Document Scanner (on device, via Google Play services; camera fallback) and I6 agreement acceptance; both open from My details until the investor home is redone. Work is shared with a second, stronger agent (Antigravity) through `STRONG-AGENT-FEED.md` (Feed I8 + investor home Bento). The app's code lives only in `D:\Projects\code\Business-Dashboard-main`; `D:\Projects\code\Zamzaminv` holds other projects (old IMS site, websites), not this app.
- 2026-12-08 — **FINAL APPROVED END-TO-END DESIGN STYLE — Soft Minimalist + Bento Grid + Subtle Liquid Glass (owner, Bangla):** Owner tested the visual concept in ChatGPT and **confirmed & approved** the Soft Minimalist + Bento Grid + Subtle Liquid Glass direction (rejecting heavy/brutal dark blocks). Priority order: (1) **Minimalist first** (calm, airy, feather-light, zero harsh black slabs), (2) **Soft Bento Grid** (asymmetric 2-col summary cards, 3-col mini KPI tiles, soft pastel-lime highlight Bento cards with crisp white pill buttons inside, whisper-pastel icon badges), (3) **Subtle Liquid Glass** (dreamy soft pastel-lime top header wash, frosted translucent chips, floating frosted liquid-glass pill bottom bar with soft charcoal pill ONLY on the active tab), keeping 100% soft cohesion with `final-ceo-home-lime.webp` from Home to the very last page. Saved reference images `07-soft-lime-bento-minimalist.jpg` and `08-soft-lime-top-glow-minimalist.jpg` alongside `01`–`06` in `docs/mobile-app/references/cohesive-flow-samples/` and locked into `CLAUDE.md` (referenced by `AGENTS.md` for all platforms — Cursor, Claude Code, Codex, cloud agents), `DESIGN.md` §9, `APP-VISION.md` §5, `NEXT-SESSION.md`, and `AGENT-TASKS.md`.
- 2026-12-08 — Owner (Bangla): Super Admin / Executive Command Center and office staff who control the app can switch between the 3D Executive view and the Staff ERP view via a quiet, unhighlighted button tucked in a corner of More/Settings (can be highlighted later if needed); follow standard ERP patterns for the remaining role-split questions. Built: `MobileAppStaffAccess`, `EnsureMobileImsOfficeAccess`, `AuthController`/`ProfileController` role+permission payload, `StaffHomeScreen.kt` (flat permission-gated ERP workspace), quiet corner switch in `MoreScreen`, and debug "Open as Staff" sample button. Merged helper tasks 17–19 (`ORDERS-API-PLAN.md`, `PRODUCTS-API-PLAN.md`, `STOCK-API-PLAN.md`) and added tasks 20–22.
- 2026-12-08 — Owner: "do the remaining work". Built O17 project updates and feed posts (photos from the phone's camera or gallery, shrunk to 1600 px JPEG like the web's resize), O18 investor invites (the server's join link, shared by the phone's share sheet) and O19 all companies, from `ProjectUpdateService`, `FeedService`, `InviteService`, `AllCompaniesFigures`; no new rule. Phase 2 is done. Helper tasks 5, 9, 10–15 merged; tasks 16–19 given.
- 2026-12-08 — Staff portal's new design is being made on another PC, branch `feature/ims-app-staff-design` (task: `STAFF-DESIGN-TASK.md`). From this PC, do not touch `StaffHomeScreen.kt` or `ui/staff/` until that branch is merged.
- 2026-12-08 — Owner approved the Investment flow (`mockups/investment-flow.html`: Groups → group → project with a 3D ring; Investors by group as a 5-column table; Profit distribution by group) and said "start". Not answered, so the main agent chose: documents & agreements become a small icon at the top of the Investment Center (owner: "Document agreement-এর এখানেও তুমি একটা ই করে দিও … অতটা দরকারই না"); a pin is each person's own and stays on their phone. Change either if the owner says otherwise. Group notes stay staff-only (as on the web).
- 2026-12-08 — Owner: "O11–O13 next". Built O11 settlements, O12 capital returns, O13 payout batches (API + app) from the web's services; no new rule. Mid-work the owner described the whole app: one app, three sides by login (investor → portal, owner → 3D command center with overview + control, office staff → normal ERP work), all IMS v2 portal work plus ERP modules (email, products, sales, reports, inventory, purchasing, courier), Firebase push set up by the VPS agent. Written in `APP-VISION.md`; this replaces the 2026-12-06 "CEO and staff on the same side". The owner also asked that the helper agent get regular work through a checklist file (`AGENT-TASKS.md`), checked by the main agent.
- 2026-12-08 — Owner: "O10 আর O16 শুরু করো". Built O10 profit proposals and O16 support messages (API + app) from `ProfitProposalResource` / `ProposalService` and `SupportThreadResource` / `SupportService`; no new rule. Accepting a proposal only makes a draft settlement — confirming it stays on the website until O11. The three helper branches (Money tests, CI, app icon) were checked and merged into `feature/ims-mobile-app`.

- 2026-12-08 — Owner: "ফেজ ২ আগে" (phase 2 before the live-server check). Built O9 KYC review, O14 investor requests, O15 new applications (API + app), each from the web's own Resource and service. Kept on the website on purpose (not owner questions — the web needs a money form or a full edit form there): approving a top-up or an emergency withdrawal, and editing a draft. The app says so on the card.

- 2026-12-08 — Owner: small, plain tasks go to other (smaller) agents in the same code base; the main agent writes their prompts and the owner hands them over. Prompts: `AGENT-TASKS.md`. Each helper works in its own worktree and branch `feature/ims-app-<topic>`; the main agent merges them normally. Same day the work moved to a new PC (user `USER`): PHP 8.4, Composer, JDK 21 and Android command-line tools were installed under `C:\Users\USER\tools` and `%LOCALAPPDATA%\Android\Sdk` with the owner's approval.

- 2026-12-08 — Owner: "দুইটা আলাদা folder দরকার নাই" — one folder only. `Business-Dashboard-main` now holds the Git repository (history copied from `Business-Dashboard-git`, branch `feature/ims-mobile-app`); every file there was brought to the latest commit (its 39 differing files were only older versions; backup in `Business-Dashboard-main-backup-2026-12-08`). Work only in `Business-Dashboard-main` from now on.

- 2026-12-07 — Owner compared the reference image with the phone: "yours is not 3D / real". Owner approved a rebuild of the look and downloading a free font. Done: raised 3D plates for every tile/card, glossy dome hub, big illustrations, Plus Jakarta Sans font (OFL). Rule from this: **after every design change, put the phone screenshot next to `final-ceo-home-lime.webp` and compare before reporting.**

- 2026-12-07 — Owner: continue NEXT-SESSION.md §3 in order. Done §3 ক: Warehouse pills no longer under the hub on 360 dp, `ill_approvals` + `ill_statement` in use, every list/detail page has the lime/black header with its illustration. Checked on the Nokia G10 in sample mode.

- 2026-12-07 — Owner gave the live addresses: `https://zamzaminv.app/investor/login` (investor portal), `https://zamzaminv.app/office/login` (IMS office), `https://app.zamzamint.com/admin` (main ERP admin). The app uses **`https://zamzaminv.app/`** (set in `ims-app/local.properties`, not in git). Checked the same day: `/api/v1/app/*` answers **404 on both servers** — the app API (built 2026-12-06/07 in this folder) is not deployed yet, so the app can only run in sample mode until this work is put in git, merged and deployed (owner approval needed for `main`).

- 2026-12-07 — Owner: "all proceed" — allowed downloading Google's libwebp (cwebp) to make the WebP illustrations. Done: 14 × 512 px WebP, 328 KB in total, in `ims-app/app/src/main/res/drawable-nodpi/`; release APK 2.40 MB. The tool stays outside the repo.

- 2026-12-07 — Scheduled run of NEXT-SESSION.md (owner asked 2026-12-06: "NEXT-SESSION.md পড়ে implement শুরু করো"). Built: C10 Profile + password change (API `GET profile`, `POST profile/password`, both sides, the web's own rules; this phone gets a new token, others are signed out), the "More" tab (Profile, language, sign out), the bottom bar (office: Home · Approvals with count · Notifications · More; investor: Home · Projects · Notifications · More), the token encrypted with the Android Keystore, and the 3D illustrations wired by name (each shows as soon as its `ill_*.webp` is in `res/drawable-nodpi/`). **Not done:** the PNG → 512 px WebP conversion — this machine has no WebP encoder (no cwebp / ImageMagick / Python), and starting a local Node + browser converter was declined in the unattended run; the owner must allow either downloading Google's `libwebp` (`cwebp.exe`, ~5 MB, from developers.google.com/speed/webp) or the browser-based conversion. Language: Android 13+ per-app language (no new library); older phones follow the phone's language. Failing test files checked one by one: all machine-caused (see UPDATE_NOTES 2026-12-07).

- 2026-12-06 — Owner: "OTP আর forgot password পেজ বানাও". Built C4 + C5 for investors, copying the web portal's rules (no new rules): sign in with an SMS code (link shown only when SMS works) and forgot password by SMS or e-mail, then signed in. The app finds the account in every company whose portal is on, lowest id first. Staff forgot-password stays on the website. Still to do in phase 1: C10 Profile / password change.

- 2026-12-06 — Owner: "বাকি phase 1-এর পেজগুলো বানানো শুরু করো". Built (API + app): office Investors (search, detail), Projects (list, detail with its investors), Office work (to-do), **Money to confirm** ("Money received" / "Remove" with a reason — the web's own `MoneyConfirmationService` and permission `ims.investments.confirm`), Notifications (both sides); investor My projects + project detail (only what `InvestorProjectSummary` shows), Profit history, Statement, Documents (download into the app's private cache, deleted on sign-out). Investment Center now has 4 tiles (Investors, Projects, Profit distribution, Documents). Notifications open from Settings until the bottom bar comes. Still to do in phase 1: OTP, forgot password, Profile (C4, C5, C10). Phase 2 work (KYC, proposals, …) on the "Office work" list shows "do it on the website for now". Investor detail leaves out NID and bank details on purpose (phone screen); add only if the owner asks.

- 2026-12-06 — **Sign-up follows the IMS rules, never an owner question** (owner: "এটা তো IMS-এর নিয়মের মধ্যেই আছে"). The rule today: no open sign-up. An investor joins only by (a) an office invite + one-time code (`invite_registration_enabled` in IMS Settings, off by default) or (b) a partner's invite link, which makes an application (`STATUS_PENDING`) that staff review before the account opens. The app follows whatever the ERP allows; do not ask the owner about rules the ERP already has — read the code first.
- 2026-12-06 — Owner asked for a name recommendation; provisional name **"ZamZam Invest" / "জমজম ইনভেস্ট"**, Play Store package (`applicationId`) **`com.zamzamint.invest`** (the Kotlin code package stays `com.zamzamint.ims`). The package can never change after the first Play Store upload — confirm before that upload.

- 2026-12-06 — Owner approved the page structure (ARCHITECTURE.md) and said start phase 1. Built: API `/api/v1/app` (sign-in, office home/investment/todo, investor home/projects) + app sign-in with staff two-factor, CEO home on real figures, Investment Center, investor home. Found: the web allows investor sign-up **only by invite link**, so the app's Register screen explains that; open sign-up needs the owner's decision. Backend tests written but not run (no PHP on this machine, no `vendor/`).
- 2026-12-06 — Final design = lime/black image (§3); earlier images were samples only. Build started in native Kotlin + Compose (§7).
- 2026-12-06 — Tooling: Context7 MCP added for this project only (`.mcp.json`, hosted `https://mcp.context7.com/mcp`, no API key yet) to get current library docs (Compose, Kotlin, Laravel, Filament). Owner accepted that library names and doc questions go to Context7's server; never put business data, customer/investor data or code in a Context7 query. Reviewed and **not** installed: Gravitas, Graphify, TokenEconomizer, Agent Reach, agent-desktop, ai-design-skills, mailflare, kimi-k3-in-c. Possible later: Cloudflare security-audit-skill (before big releases), Google modern-web-guidance (telemetry off).
- 2026-12-06 — Project started; rules in §0; two sides (CEO/Office same permissions, Investor separate); shared login/registration UI; Play Store target; lightweight and non-tech-friendly.

- 2026-12-09 — Owner: start with C11 from the profile/business group. Built the office-side company picker (chips on the CEO home and Investment Center, `?company=` on the API). Left for later: C7 side picker, C6 invite link (needs a server verification file), C10 profile photo (needs a new database field — a new decision), investor-side picker.
- 2026-12-09 — C7 checked, not built: `AuthController::login` already picks the side from what is typed (e-mail = office, phone = investor), and the web has no link between a staff user and an investor account. A one-tap switch inside the app would need that link (a new rule), so it waits for the owner. No code changed.
- 2026-12-09 — Owner (Bangla): the sign-in is one page; everyone uses their own credentials; add e-mail, phone and a username. Built: the field takes any of the three; the username is optional, set in Profile, unique across staff and investors. Staff have no phone in the ERP, so staff use e-mail or username. This also answers C7 (the person types what belongs to the side they want).
- 2026-12-09 — Owner: "C6 join link". Built the in-app join (same three steps and services as the web). Not decided / left: the Digital Asset Links file on each IMS host (needs the release signing key), more than one nominee at join.
- 2026-12-09 — Owner: "C10 profile picture". Built: a private picture per staff or investor account (new `avatar_path` column), set from the camera or gallery in Profile. It shows only in Profile for now; headers and the website do not show it.
- 2026-12-09 — Owner (Bangla): for investors there is no company switching. The investor side is ONE portal; projects of many kinds and investment groups live inside it, and no company wall may show up for the investor. So the investor-side company picker (C11) is dropped, not postponed. The office-side picker stays.
- 2026-12-09 — Owner: Play Store preparation (icon, splash, privacy policy, final package name) comes later, not now. Firebase push uses the old ERP Firebase project; it waits for `google-services.json`.
- 2026-12-09 — Owner (Bangla), **finalized & applied**:
  - Universal app name: **"ZamZam International"** / **"জমজম ইন্টারন্যাশনাল"** (replacing provisional "ZamZam Invest").
  - Final Android package (`applicationId`): **`com.zamzamint.app`** (replacing `com.zamzamint.invest`; Kotlin code namespace remains `com.zamzamint.ims`; server default in `config/ims.php` updated to `com.zamzamint.app`).
  - **Authorized-only Single Login Page:** removed the in-app Register screen, "Create account" button, and `/investor/join/*` AndroidManifest deep-link filter so the app opens directly to a single login screen with a clear "Authorized staff & partners only" notice (no public sign-up, no demo page in release builds). New accounts are issued by the office (or via web invite when enabled in ERP settings).
  - **Play Store positioning:** Business category on Personal developer account (with optional free D-U-N-S / Organization conversion later if requested by Google). Complete Play Store submission checklist & copy saved in `docs/mobile-app/PLAY-STORE-PREP.md`.
