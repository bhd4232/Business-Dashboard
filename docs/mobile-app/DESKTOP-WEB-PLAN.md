# ZamZam One on a desktop browser — one address, a desktop layout on wide screens

> Owner decision 2026-12-27. Status: **all areas done 2026-12-27** on branch `feature/zamzam-one-desktop`; waiting for the owner's approval to go to `main`.

## বাংলা সারসংক্ষেপ

একই ঠিকানা (`/zamzam-one/`) সবার জন্য। ব্রাউজারের জানালা চওড়া হলে (ডেস্কটপ / ল্যাপটপ) অ্যাপ নিজে থেকেই ডেস্কটপ লেআউট দেখায়: নিচের বারের বদলে বাঁ পাশে সাইড মেনু, পেজগুলো কলামে সাজানো, কার্ডগুলো গ্রিডে। আইফোন বা অন্য ফোনে একই ঠিকানা খুললে ফোনের অ্যাপ হুবহু আগের মতো। Android অ্যাপ কখনো বদলায় না (সবসময় ফোন লেআউট)। নতুন অ্যাপ লেখা হচ্ছে না: একই Kotlin + Compose কোড, শুধু জানালার মাপ দেখে লেআউট বদলায়। ডিজাইন একই (CEO-র lime/ink, Staff-এর নরম lime, Investor-এর আকাশ-glass) — শুধু চওড়া জায়গার জন্য সাজানো।

## 1. Owner requirements (2026-12-27)

1. **One address.** The same URL opens the desktop layout on a desktop / laptop browser and the phone app on an iPhone or Android phone.
2. **A real desktop look**, not the phone app stretched across the screen: side menu, multi-column pages, comfortable widths.
3. **Fast.** Work is split across parallel agents (§6).
4. The phone app (Android APK and the web app on a phone) stays exactly as it is.

## 2. How the layout is chosen

`ui/desktop/Desktop.kt`:

| Window (web only) | `WindowClass` | Layout |
|---|---|---|
| height < 520 dp (a phone held sideways) | Compact | phone app |
| width < 760 dp | Compact | phone app |
| 760–1099 dp | Medium | narrow icon rail on the left, pages in 1–2 columns |
| ≥ 1100 dp | Expanded | full side menu (264 dp), pages in 2–3 columns |

The Android app is always `Compact` (`isWeb` is false). Resizing a desktop window switches layout live.

## 3. The building blocks (use these; do not invent another way)

All in `com.zamzamint.ims.ui.desktop`:

- `isDesktop()` — true for Medium and Expanded. **Every desktop change is behind this check**, so the phone layout is the untouched `else` branch.
- `isWideDesktop()` — Expanded only.
- `LocalContentWidth` — the width the page gets (window minus side menu).
- `desktopColumns(minCell = 340.dp, max = 3)` — how many grid columns fit (1 on the phone).
- `DesktopBody(maxWidth = DesktopMaxWidth) { … }` — centres a page body, max 1320 dp. `PageFrame`, `StaffLookFrame` and `FinFrame` already use it, so every page built on them is centred on a desktop.
- `Modifier.handCursor()` — hand cursor on hover for clickable things.
- `DesktopSideNav`, `SideItem`, `SideSection`, `SideLook`, `SideProfile` — the side menu (wired in `ImsApp.kt`, `DesktopMenu`).

Already done in the shell (`ImsApp.kt`): on a desktop the bottom bars (`CeoNavBar`, `StaffPillNav`, `GlassBottomBar`, `FinBottomBar`) are hidden, `LocalBarSpace` is 0, and the side menu shows the same pages in that side's look. `CardList` (`ui/pages/Pages.kt`) lays its cards in a grid on a desktop.

## 4. Desktop design rules

1. **Same design language, wider.** CEO / Staff: white page, soft Bento cards, lime accents, no black slabs (`DESIGN.md` §9). Investor: sky + glass (`DESIGN.md` §10). Sign-in: navy (`DESIGN.md` §11). Nothing new in colour or font.
2. **Use the width:** list pages → grid of cards (2–3 columns) or a two-pane list + detail where it helps; summary Bento rows → one row of 3–4 tiles; forms → max ~720 dp wide, two columns of fields where fields are short; detail pages → main column + a side column (status, actions, totals).
3. **Nothing stretched:** no field, button or card wider than it reads well. Big single buttons max ~420 dp. Hero illustrations keep their phone size or a little bigger, never full-width.
4. **Desktop manners:** hand cursor on clickables (`handCursor()`), hover tint where cheap, no "pull to refresh"-only actions (keep a refresh button), dialogs centred (they already are).
5. **Phone untouched:** every change sits behind `isDesktop()`. Never change a phone dimension, colour or behaviour.
6. **Both languages:** Bangla text is longer — check desktop screens in English and বাংলা.
7. **No new business rules, no app-side money maths** (unchanged rule, `NEXT-SESSION.md`).

## 4a. Shared desktop helpers added by the lead

- `Modifier.desktopReading(max)` (ui/desktop/Desktop.kt): a list of text rows at a reading width on a desktop, lined up with the title.
- `PageFrame` on a desktop: back button, title on the left, sample tag beside it, the page's action on the right edge.
- `Modifier.pressable` shows the hand cursor on the web; nothing changes on a phone.

## 5. Build and check

```
cd ims-app
./gradlew :shared:webAppDevelopment          # quick web build → shared/build/webApp/development
./gradlew :app:assembleDebug :shared:testAndroidHostTest   # the Android app must still build and pass
```

Open the web build with `?agent=sample` and use the sample sign-in buttons ("Open as CEO / Staff / Investor / Manager") to see each side with sample data. Check each page at **1440 × 900** (Expanded), **900 × 1000** (Medium) and **390 × 844** (phone, must look exactly as before).

## 6. Work split (parallel agents, 2026-12-27)

Each area is one agent on its own branch `feature/zamzam-one-desktop-<area>`, merged into `feature/zamzam-one-desktop`. An agent edits **only its own files** below. Shared files (`ImsApp.kt`, `ui/desktop/*`, `ui/pages/Pages.kt`, `ui/components/*`, `ui/theme/*`, `ui/staff/StaffKit.kt`, `ui/staff/StaffLook.kt`, `ui/investor/FinComponents.kt`, `ui/investor/FinLook.kt`, string files) belong to the lead; an area that needs a shared helper adds it to its own new file `ui/desktop/<Area>Desktop.kt`.

| Area | Files |
|---|---|
| **ceo** — CEO home + Investment | `ui/home/HomeScreens.kt`, `ui/pages/InvestmentManageScreens.kt`, `InvestmentFormScreens.kt`, `GroupScreens.kt`, `SettleScreens.kt`, `SettleConfirmScreen.kt`, `MoneyOutScreens.kt`, `ReviewScreens.kt`, `ProjectUpdateScreens.kt`, `BusinessHealth.kt`, `PlaceMoneyForm.kt` |
| **warehouse** — Warehouse, stock, products | `ui/pages/WarehouseScreens.kt`, `InventoryScreens.kt`, `ProductsScreens.kt`, `WebsiteProductScreen.kt` |
| **staff** — Staff side + office modules | `ui/home/StaffHomeScreen.kt`, `ui/staff/StaffModules.kt`, `StaffPages.kt`, `StaffAccount.kt`, `ui/pages/OrdersScreens.kt`, `OperationsScreens.kt`, `EmailInboxScreens.kt`, `OutreachScreens.kt` |
| **manager** — Manager portal | `ui/manager/*` |
| **investor** — Investor side | `ui/investor/InvestorScreens.kt`, `FinCharts.kt`, `ui/pages/InvestorFeedScreens.kt`, `InvestorKycScreens.kt`, `InvestorRequestScreens.kt`, `InvestorAccountScreens.kt` |
| **website** — Website tools, feed, account | `ui/pages/WebsiteWorkScreens.kt`, `WebsiteScreens.kt`, `FeedComposer.kt`, `FeedPostScreen.kt`, `AccountScreens.kt` |
| **lead** — shell, shared pieces, sign-in, polish | everything shared (above), `ui/auth/*`, `Pages.kt` pages, notifications, approvals, More, merge + final checks |

## 7. Status

| Area | Status |
|---|---|
| Shell: window classes, side menu, bars hidden, centred frames, grid `CardList` | ✅ 2026-12-27 |
| ceo | ✅ 2026-12-27 — CEO home (tiles + figures column), Investment Center, groups, investors, projects, profit, settle, forms, health, updates (`feature/zamzam-one-desktop-ceo`) |
| warehouse | ✅ 2026-12-27 — grids, two-column detail pages (Purchasing, import journey, LC file, purchase, product), centred forms (branch `feature/zamzam-one-desktop-warehouse`) |
| staff | ✅ 2026-12-27 — Staff Home dashboard, centred Staff pages, list grids, Orders (stage Bento row, grid, optional `orderPane`), Order/Customer detail main + side, New order form width, Reports, Approvals, Notifications, More, Profile, three-pane e-mail inbox (optional `threadPane`), Staff Email & SMS, Executive Reports/Courier/Resellers grids (branch `feature/zamzam-one-desktop-staff`) |
| manager | ✅ 2026-12-27 — every Manager page (branch `feature/zamzam-one-desktop-manager`; helpers in `ui/desktop/ManagerDesktop.kt`) |
| investor | ✅ 2026-12-27 (branch `feature/zamzam-one-desktop-investor`): every investor page laid out for desktop; phone pixel-identical |
| website | ✅ 2026-12-27 — Website page, more tools, leads + lead, forms/comments/sheets (grid), stock desk, blog grid, content editor (side column), settings form, Feed post + composer, Profile, More |
| lead: sign-in, shared components, polish | ✅ 2026-12-27: split sign-in page (Enter logs in), side-menu modules per role, desktop page header (title left), two-column Approvals, reading-width Notifications, hand cursor on the web, Z mark on the narrow rail |
| owner test branch (`feature/ims-app-owner-test`) | ✅ 2026-12-27 — the new areas on the web: desktop CEO home shows the Accounts and Quotations cards (side column, same order as the phone); side menu has Accounts (people with `accounts.view` or `finance.dashboard`) and, on the Staff side, Quotations first (`canOpenQuotations`; on the CEO side the CEO Quotations stay a home card because only the server knows which companies have the quotation portal); Accounts Center in two columns (money, needs a look, accounts, in and out, costs │ actions, has-and-owes, reports), one account at reading width; Selling pages centred at 1080 dp with rows two to a line. Staff and CEO quotation pages, import money and vouchers: helper branches `feature/ims-app-owner-test-*` |
