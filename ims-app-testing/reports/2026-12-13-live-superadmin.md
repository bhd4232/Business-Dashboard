# Test report — live-superadmin (CEO + Staff views) — 2026-12-13

| | |
|---|---|
| Tester | Gemini |
| Test file | `ims-app-testing/01-CEO-COMMAND-CENTER.md`, `ims-app-testing/03-STAFF-PORTAL.md` |
| Sign-in mode | Real account (Super Admin on live server `https://zamzaminv.app/`, no personal info saved; signed out at end) |
| Phone | Nokia G10, Android 13, 720×1600 (280 dpi, ~411dp wide) |
| App build | Debug (`0.1.0`, built from `main` on 2026-12-13) |
| Time spent | ~35 minutes |
| Screenshots | `reports/shots/2026-12-13-live-superadmin/` (real names, phones, emails, and amounts blurred) |

## Summary (read this if you read nothing else)

- Overall: Huge progress since the last sample runs — live data loads across CEO and Staff screens, Business Health works, Staff warehouse filter works, Staff Email `Sent`/`SMS` tabs work, and Bangla translations are mostly natural — **but** two P1 blockers remain (`Profit Distribution → 1. Profit proposals` opens `Payout batches` instead, and Investment Overview's `G5 · P2` timeline card shows `৳0` while Project/Group show `৳20L`), plus dead notification taps, a few confusing warehouse/website counts, and Bangla digit/clipping gaps.
- Problems found: 7 new CEO/shared fix files (P1: 2, P2: 4, P3: 1, P4: 0) + 5 open Staff fix files re-verified (`STF-006`, `STF-008`, `STF-009`, `STF-011`, `STF-012`). Zero crashes observed.
- **Top 5 to fix first:** 1. `CEO-028` (Step 1 `Profit proposals` opens `Payout batches`) 2. `CEO-029` (Investment Overview card shows `৳0` instead of `৳20L`) 3. `CEO-034` (Bangla sign-in date card clipping `"ডিসেম্ব"`, English digits `9`/`5`/`0`/`4`, Staff switch session drop) 4. `CEO-030` (Notifications dead on tap + raw `backup:health:*` deploy logs + missing bottom-bar badge) 5. `CEO-031` (Warehouse `6 running` vs `1` import & `33` in stock vs `124` low stock).
- **Out of scope (not checked):** Investor portal and Manager portal (require their own separate accounts).

---

## Walk-through, section by section (CEO / Executive Command Center)

### A. Sign-in & CEO Home (Command Center)

- **5-second test:** Very clean! In 5 seconds you see Investment (`৳1.9Cr Pool`), Warehouse (`In-Stock`, `In-Transit`), Website (`ONLINE`), Office (`9 Pending`), `BUSINESS COMMAND` hub, and `More work` (`E-mail`, `Add new investor`, `Feed`). No company chips clutter Home.
- **Jobs tried:**
  - Sign-in (`01-signin.png`) & date-card Bangla pill (`01b-signin-bn.png`) — worked on Android 13, but `ডিসেম্বর` clips as `ডিসেম্ব` and year/day stay English digits (`2026`, `রবিবার 13`) — fix: `CEO-034`.
  - Tap `BUSINESS COMMAND` hub — opens `Business health` (`Needs action now`, `Imports: All good`, `Stock: All good`, `Approvals: 9 waiting >2 days, oldest 41 days`, `Capital back: All good`, plus plain-language `(i)` tooltip) — worked (1 tap; ~2s API load). Note: `"1 orders"` grammar in Sales today summary.
  - Pending count (`9 Pending` on Office tile = `9` badge on Approvals tab = `9 waiting` inside Approvals) — matched!
  - Switch language বাংলা ↔ English — CEO Home translates cleanly (`৳১.৯ কোটি তহবিল`, `৯টি অপেক্ষায়`), except `9` on the bottom Approvals badge stays English and tile says `নতুন ইনভেস্টর যোগ` instead of `বিনিয়োগকারী` — fix: `CEO-034`.
- **What a CEO would miss here:** Unread indicator on Notifications tab (0 badge despite 92 new alerts).
- **Screenshots:** `01-signin.png`, `01b-signin-bn.png`, `02-ceo-home.png`, `29-ceo-home-bn.png`

### B. Investment Center ("Money")

- **5-second test:** Overview opens on the Group timeline (`G5`..`G1`), followed by the single Money card (`Capital at work`, `Total invested`, `Received this month`, `Profit paid this month`, `Payouts due`) — much clearer than the old 4-total layout. However, the first project card (`G5 · P2`) below the timeline showed `৳0` and `Investors ৳0`, which immediately contradicted `৳1.9Cr Pool` and `Project detail`.
- **Jobs tried:**
  - `Groups` (`05-groups.png`) & `Group-5` detail (`05b-group-detail.png`) — worked (1–2 taps; ~3s load). Shows running/open/closed counts, profit split, projects, and members.
  - `Project detail` (`05c-project-detail.png`) — worked; shows `৳20L`, `4 Investors`, dates, investor list, and `Write a project update` (opened form only; stopped before saving — safety rule). Note: `Write an update` dialog lists all projects as tall radio buttons pushing Title/Body down.
  - `Investors` (`06-investors.png`) & `Investor detail` (`06b-investor-detail.png`) — worked (47 investors, G1–G5 filters, search, Call/WhatsApp pills, masked ID, nominees + Edit nominees, investments list, documents). Missing `Profit due` on investor detail; `"No KYC or not ..."` truncates on summary card — fix: `CEO-033`.
  - `Add an investor` (`06c-add-investor.png`, `06d-add-investor-office.png`) — both `Send an invite` (shows which companies disabled invites) and `Add by the office` (supports `Person` AND `Company` investor types, NID front/back Scan, nominees) work (opened forms only; stopped before saving — safety rule).
  - `All projects` (`08-all-projects.png`) & `New project` — worked (`15` projects; `+ New project` form opens; stopped before saving — safety rule).
  - `Profit Distribution` (`07-profit-distribution.png`):
    - `Finished projects to settle` (`07b-finished-to-settle.png`) — worked (11 projects whose period is over, clear 1-2-3 guide; look only — safety rule).
    - `1. Profit proposals` — **BROKEN**: tapped twice and both times opened `Payout batches` (`07c-profit-proposals.png`) instead of Profit proposals — fix: `CEO-028`.
    - `2. Settlements` — worked (1 draft settlement, 19 payouts to send; look only).
    - `3. Payout batches` & `Money to confirm` — worked (both empty `Nothing here yet`).
  - `Overview` timeline `G5 · P2` card (`26-staff-investment.png`) — **WRONG DATA**: shows `৳0` and `Investors ৳0` despite `Project detail` showing `৳20L` — fix: `CEO-029`.
- **Screenshots:** `04b-investment-scroll.png`, `04c-investment-bottom.png`, `05-groups.png`, `05b-group-detail.png`, `05c-project-detail.png`, `06-investors.png`, `06b-investor-detail.png`, `06c-add-investor.png`, `06d-add-investor-office.png`, `07-profit-distribution.png`, `07b-finished-to-settle.png`, `07c-profit-proposals.png`, `08-all-projects.png`

### C. Warehouse Center (Stock & Purchasing)

- **5-second test:** Two big doors (`Stock` and `Purchasing`) make navigation effortless. Yet seeing `All 6` at the top vs `1 on the way` under Purchasing and `33 items in stock` vs `124 running low` under Stock raises immediate count questions.
- **Jobs tried:**
  - `Stock` (`09b-warehouse-stock.png`) — worked (33 items in stock, 124 low stock, `Main Warehouse` filter cleanly narrowed `33 -> 4` and `124 -> 43`!). Zero-stock items with `Reorder <= 0` are grouped into `Low stock` — fix: `CEO-031`.
  - `Purchasing` (`09c-purchasing.png`, `09d-purchasing-modules.png`) — worked (1 active journey, 3 open LCs, 0 shipments). Green `+` FAB overlaps the `1` badge on `Imports` — fix: `CEO-033`.
  - `Import Detail` (`09e-import-detail.png`) — Journey (8 stages), `LC & Docs` (PI/CI/PL download, upload paper), `Landed Cost` all work (do not advance step — safety rule). Floating `Advance to Factory Pickup` overlaps `Proforma Invoice` text underneath, and Android hardware Back did not exit Import Detail — fix: `CEO-033`.
  - `LC Files` (`09f-lc-files.png`), `LC Detail` (`09g-lc-detail.png`), `Landed Cost` — worked (3 open LCs, 1 discrepancy; Landed Cost math matched `$29,900` = `৳36,47,800` across 8 machines = `৳4,55,975`/item).
  - `Shipments` & `Suppliers` — worked (0 shipments; 7 suppliers with payables & Call icons).
  - `+ New purchase` (`09h-new-purchase.png`) — full form with Company, `+ New supplier`, Warehouse, date, Initial status, By sea/air, Items (opened form only; stopped before saving — safety rule).
- **Screenshots:** `09-warehouse.png`, `09b-warehouse-stock.png`, `09c-purchasing.png`, `09d-purchasing-modules.png`, `09e-import-detail.png`, `09f-lc-files.png`, `09g-lc-detail.png`, `09h-new-purchase.png`

### D. Website

- **5-second test:** Clear `ONLINE — 6 of 6 websites open` hero, `0 Orders today`, `0 Pending`, and `Website work` links (`Products`, `Blog posts`, `Leads`, `Gallery (projects)`, `More website tools`).
- **Jobs tried:**
  - `Blog posts`, `Leads` (`80` leads), `Gallery (projects)` (titled `Projects`) — all opened with live data (read-only look).
  - `More website tools` — **BROKEN**: tapping did nothing — fix: `CEO-032`.
  - Count clarity: `Orders today: 0` on Website vs `1 orders` on Business Health (because the day's 1 order is offline/non-website) — fix: `CEO-031`.
- **Screenshots:** `10-website.png`

### E. Office / Approvals Tab

- **5-second test:** Crystal clear: `9 waiting` -> `Profit proposals to approve` (`Waiting 41 days · past the 2-day target`, red `9` badge).
- **Jobs tried:**
  - Opened `Profit proposals to approve` (`11b-profit-proposals.png`) — opens all 9 proposals with `Accept the figures` / `Enter the profit by hand` / `Dismiss` (did not approve or dismiss — safety rule). Note: `"This makes a draft settlement. Review and confirm it on the website..."` still says website even though Settlements is in the app.
  - Truncation on Approvals banner (`"past the 2-da..."`) — fix: `CEO-033`.
- **Screenshots:** `11-approvals.png`, `11b-profit-proposals.png`

### F. Mailbox (E-mail) & Feed

- **5-second test:** Familiar Gmail-style layout: Search bar, hamburger drawer, company filter chips, `76 unread`, mailbox pills (`CFO`, `CEO`, `Admin`, `Hello`, `Info`), and `Compose` button.
- **Jobs tried:**
  - Side drawer (`12b-email-drawer.png`) — `Inbox`, `Sent`, `Archived`, `Spam`, `Trash`, and per-company mailboxes (`admin@`, `carrier@`, etc.) all work.
  - Open thread (`12c-email-thread.png`) — readable with multi-message collapse/expand and Reply button.
  - `Compose` (`12d-email-compose.png`) — `Send from` chips, `To`, `Subject`, rich-text toolbar (`Bold`, `Italic`, `Underline`, `List`, `Add link`), `Attach file` (stopped before Send — safety rule).
  - `Feed` (`13-feed.png`) — loads live Bangla & English company posts with view/like/comment counts.
- **Screenshots:** `12-email.png`, `12b-email-drawer.png`, `12c-email-thread.png`, `12d-email-compose.png`, `13-feed.png`

### G. Notifications, More, Profile

- **Jobs tried:**
  - `Notifications` (`14-notifications.png`) — **BROKEN**: shows 100 alerts (92 new), mostly technical `Deploy error: backup:health:*` logs; cards are `clickable=false` (nothing happens on tap) and bottom-bar tab has no unread badge — fix: `CEO-030`.
  - `More` (`15-more.png`, `15c-more-scroll.png`) — clean grouped cards (`Account`, `Preferences`, `Other`), `4` Companies, `App version 0.1.0`. `Switch to Staff view` is hidden behind the bottom bar until scrolled — fix: `CEO-033`.
  - `Manage profile` (`15b-profile.png`) — shows name, role, email, Take/Gallery photo, Username, password fields (changed nothing — safety rule).
  - `Companies` (`16-companies.png`) — shows all 4 companies cleanly in BDT.

---

## Staff View Check (`03-STAFF-PORTAL.md`)

Switched via `More → Switch to Staff view` (`17-staff-home.png`, `17b-staff-home-bottom.png`), then switched back to Executive view and signed out at the end.

- **5-second test:** Very crisp Staff look (`Good evening, Tarek`, `Your work today`, `Today / 7 Days / This Month`, company chips, `Sales today`, `Collected today`, `Customer due`, and `9 open to you` module tiles + `Orders by stage` chart + `Investment Office`).
- **Modules checked:**
  - `Orders & sales` (`20-staff-orders.png`): `1403` All, `62` Confirmed, `12` Processing, `16` Shipping, `1123` Done; Order detail shows items, bill summary, Steadfast courier (`booking_pending` raw snake_case), `Change stage`, `Add payment`; `+ New order` (`20b-staff-new-order.png`) loads full customer + product search form (stopped before saving — safety rule); `Customers` icon (`80` customers, `22` with due, `"1 orders"` grammar). Note: `Orders by stage` chart bars on Home still lack counts on Processing/Shipping/Done (`STF-009`).
  - `Courier & returns` (`19-staff-courier.png`): `Bookings` (7 active Steadfast parcels), `Fraud Check` (`Phone` lookup), `Returns` (`0 Waiting`).
  - `Products & prices` (`22-staff-products.png`): `80` products, `61` low stock, `+ New product` form works (photo, English/Bangla name, SKU, category, prices, stock, status; stopped before saving).
  - `Inventory & Stock`: warehouse filter works (`Main Warehouse` narrowed `33 -> 4`, `124 -> 43` — fixed since `STF-002`!).
  - `Sales report` (`24-staff-reports.png`): `Today` / `7 Days` / `This Month` (`৳1,59,270 · 2 orders` + Top products) + Spent today + Account balance + Customer/Supplier due + Keep an eye on alerts.
  - `Email & SMS` (`18-staff-email-sms.png`): `Inbox` (74 unread), `Sent` (53 sent conversations — fixed since `STF-005`!), `SMS` (`5` sent today, `0` failed, recent logs).
  - `Resellers & payouts` (`25-staff-resellers.png`): `23` resellers, `Withdrawals` tab, still exposes 1-tap `Reject` on approved cards without a detail screen (`STF-008`).
  - `Website` (`23-staff-website.png`) & `Projects` (`21-staff-projects.png`): wear the Staff look cleanly; `Investment Center` (`26-staff-investment.png`) also adopts Staff pills/typography.
  - `More & settings` (`27-staff-more.png`): switching `English → বাংলা` translated the page (`28-staff-more-bn.png`), **but** tapping `Home` right after dropped to the Sign-in screen (re-login needed) and `কোম্পানি: 4` left an English digit — fix: `CEO-034`, `STF-012`.

---

## Bangla Language Check

- **What improved:** Most headings, buttons, profit workflow cards, Approvals (`৪১ দিন ধরে অপেক্ষায় · ২ দিনের সময় পার হয়েছে`), and `৳১.৯ কোটি তহবিল` / `৳১,৯২,৫০,০০০` render in natural, hand-written Bangla with Bangla digits and `কোটি`.
- **Remaining Bangla gaps (`CEO-034`, `STF-012`):**
  1. Sign-in date card (`01b-signin-bn.png`) clips `ডিসেম্বর` to `ডিসেম্ব` and shows `2026` / `রবিবার 13`.
  2. Badges & timelines use English digits: `9` on `অনুমতি` badge, `সব · 5`, `চলছে · 5`, `0`, `সেপ্টেম্বর 2026 – ফেব 2027`, `1 নভেম্বর 2026 → 1 জানু 2027`, `কোম্পানি: 4`, `0.1.0`.
  3. Glossary / wording: `নতুন ইনভেস্টর যোগ` (vs `বিনিয়োগকারী`), `পছন্দ` (`Preferences`), `অ্যাপ ছাড়ুন` (`Leave app`).
  4. Switching to বাংলা in Staff More caused session drop on next navigation (`task-298`).

---

## Whole-app feeling

As a busy CEO checking the live business on a phone between meetings, I can finally trust the app to show real live numbers — `Business health` tells me immediately that 9 profit proposals are 41 days overdue, `Approvals` matches (`9`), `Mailbox` shows real client/bank threads, and `Staff` mode lets me inspect live orders, courier bookings, and monthly sales (`৳1,59,270`) in seconds. What still blocks me from relying on it 100% is hitting `Payout batches` when I tap `1. Profit proposals` in Profit Distribution, seeing `৳0` on `G5 · P2` in Investment Overview, and getting non-clickable server `backup:health` notifications instead of actionable business alerts.

---

## All fix files from this run

### New fix files (`CEO-028` – `CEO-034`)

| ID | Severity | Type | Title |
|---|---|---|---|
| `CEO-028` | P1 | broken | Profit Distribution step "1. Profit proposals" opens "Payout batches" instead |
| `CEO-029` | P1 | wrong-data | Investment Overview timeline card shows ৳0 / Investors ৳0 while Project & Group show ৳20L |
| `CEO-030` | P2 | broken | Notifications do nothing on tap, lack bottom-bar unread badge, and show deploy logs |
| `CEO-031` | P2 | confusing | Warehouse/Purchasing running counts disagree with Imports (6 vs 1) and Stock shows 33 in stock vs 124 low |
| `CEO-032` | P2 | broken | Website "More website tools" row does nothing and "Gallery (projects)" is titled "Projects" |
| `CEO-033` | P3 | design | Hidden Staff switcher on More, FAB overlaps Imports badge, Import Detail overlap & hardware Back |
| `CEO-034` | P2 | language | Bangla mode clips "ডিসেম্ব" on sign-in card, leaves English digits, and Staff switch drops session |

### Existing open Staff fix files re-verified (`Seen again`)

- `STF-006` (Notifications dead tap & deploy/IMS-only alerts)
- `STF-008` (Customers off Home, Resellers 1-tap `Reject` without detail)
- `STF-009` (`Orders by stage` chart bars unlabeled)
- `STF-011` (`KYC, money, proposals & batc...` truncation)
- `STF-012` (Bangla mixed English digits on Staff `More`)
