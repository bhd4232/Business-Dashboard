# CEO Quotations — Executive Command Center plan

Written: 2026-12-26 · Branch: `feature/ims-app-ceo-quotations` · Owner request 2026-12-26 (quoted in `CONTEXT.md` §6).

## 1. What the owner asked

> "executive command center-এর মধ্যে যে বিষয়গুলো থাকবে, সেটা হলো কোন কোন জায়গায় কী কী বিক্রি হয়েছে … quotation-টা কিন্তু executive command center থেকেও handle করা যাবে … যেহেতু CEO-র কাজ quotation-ই না, এটা কাজ ওই staff-এর। তবে সে ওখান থেকে দেখতে পারবে, এবং ওখান থেকে সে ইচ্ছা করলে quotation-টা বানাতে পারবে। কোথায় কোথায় কোন quotation গেছে, কত কী বিক্রি হয়েছে, কার নাম্বার কী …"

In short: the CEO **sees** every quotation at a glance (to whom, phone, reference, how much, quoted vs sold), sees **how much was sold from quotations, where**, can **open one**, and **may make one** if they want. Making quotations stays the staff's daily work (the Noor Solar staff portal, built by the session on `feature/noor-solar-staff-quotations`).

## 2. Who owns what

| Part | Owner |
|---|---|
| Quotation data model (`App\Models\Quotation`, `QuotationItem`, new columns such as reference, retail/wholesale), the quotation service, the staff/mobile **create / edit** endpoints, the staff portal screens | **Noor Solar session** (`feature/noor-solar-staff-quotations`, plan `docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md`) |
| CEO-only reads (summary, list, one quotation), the CEO home card, company switching, the CEO screens | **This branch** (`OfficeCeoQuotationsController`, `App\Ims\Quotations\CeoQuotationFigures`) |
| "Make a quotation" from the CEO screen | **One form, two looks** (owner 2026-12-26: "CEO look"). The form's fields, checks and save live once in `QuoteFormBody` (`ui/staff/StaffQuotations.kt`, saves through `POST quotations/{company}` and `QuotationService`); how it is drawn is a `QuoteFormLook` (`ui/staff/QuoteFormLook.kt`): `StaffQuoteLook` for the staff portal (unchanged), `CeoQuoteLook` for the CEO (`ui/pages/CeoQuotationForm.kt`: PageFrame, white Bento cards with pastel badges, soft chips, bottom sheets with `ImsSheetShape`, CEO icons, no help text). The CEO look shows only what most quotations need — customer (pick or name + mobile), reference, retail/wholesale, products with quantity and price — and folds the rest (customer's company, address, e-mail, how they came, model, unit, needed by, terms, valid until, discount, notes) under **More details**. Route `ceo/quotation-new/{company}`; after saving it opens the CEO's own quotation page. |

## 3. Where it sits on the CEO home

- The **2×2 3D tiles with the hub do not change** (a fifth tile would break the recess and the hub).
- Below the tiles, before "More work", a **Quotations card** (a door, like the Warehouse → Selling door): white Bento card, lime badge with a thin line icon (`CeoIcons.ReceiptLong`), title "Quotations", one line of figures: **"12 open · ৳4.5L sold this month"**, chevron. Tap → CEO Quotations page.
- When the CEO Accounts Center (`feature/ims-app-accounts`) lands, the order under the tiles is: **Accounts card → Quotations card → More work → Document Scanner**. Both cards are full-width rows, so they stack without touching the tiles.
- Shown only when the person may open quotations (`crm.view` or `quotations.access`, §5) — the server sends `quotations: null` otherwise and the card is hidden.
- **"+" (owner 2026-12-29):** a floating "+" at the bottom right of the home (above the glass bar; next to the title on a desktop) opens New quotation (this form in the CEO look, "Which company?" first when there are several) and New sale, the same two jobs as the Staff home's "+" (`ui/pages/CeoQuickSheet.kt`).

## 4. The CEO Quotations page (one company at a time)

Top to bottom, every figure tappable:

1. **Company chips** (only when more than one company): one company at a time, as the Warehouse Center. Each chip shows the company's open count.
2. **Days chips:** Today / 7 days / This month (default) / pick dates — same as Reports and Selling.
3. **Lime summary card** (`BentoSummary`, figures inside): big number = **total quoted** for the days; inside: **Quotations** (count), **Became sales** (count + amount), **Waiting** (sent/draft, count). A white pill **"+ New quotation"** only when `can.create` (opens the staff quotation form).
4. **Two tiles** (`MetricTile`): **Sold from quotations** (sum of the turned-into-order totals) and **Win rate** (became sales ÷ quotations that got an answer, %), with an ⓘ explaining both in plain words.
5. **Retail and wholesale** — quotations, amount quoted, became a sale and **sold** for retail (খুচরা) and wholesale (পাইকারি) ("how much sold where").
6. **Who is making them** — a short list of staff with count and amount (the CEO sees who works).
7. **Status chips** All / Waiting / Became sale / Lost (rejected + expired), then the **list**: one `SoftListRow` per quotation — customer name, phone, retail/wholesale, reference, number · date, amount, a status pill (Draft / Sent / Accepted / Became sale / Rejected / Expired). Phone has the call/WhatsApp actions already used elsewhere.
8. **One quotation** page: customer (name, phone with call, company, address, how they came), reference, retail/wholesale, needed by, payment and delivery terms, notes, who made it and when, valid until, status, the lines (product, qty × price = subtotal), discount, total, and, if it became a sale, the order number, status and total (tap → the order when `can.orders`).

## 5. API (CEO-only, this branch)

All under `/api/v1/app/office/` (AuthenticateMobileApp), controller `OfficeCeoQuotationsController`.

| Endpoint | Method | Permission | Purpose |
|---|---|---|---|
| `ceo-quotations` | GET | `crm.view` or `quotations.access` | Summary + list for one company. Query: `company_id` (default: first company), `period` = `today\|week\|month\|range` (+ `from`, `to` as `Y-m-d`), `status` = `all\|waiting\|accepted\|won\|lost`, `q` (name / phone / number / reference). Payload adds `by_price_type` (retail / wholesale) and per company `can_create`. |
| `ceo-quotations/{company}/{quotation}` | GET | same | One quotation with lines, the staff portal's fields (reference, price type, terms, notes) and its order. |
| CEO home payload (`office/home`) | GET | — | New key `quotations`: `{open_count, month_count, month_won_count, month_won_amount, currency}` or `null` when the person may not open quotations. |

**Which permission, and why (2026-12-26, after merging the staff portal):**

- The CEO page is an overview of **every** quotation of a company, including the ones made on the web (CRM → Quotations), which the ERP opens with `crm.view` (`Gate::before`). So `crm.view` opens it, for every company of `MobileAppStaffAccess::companiesFor()`.
- Staff of the Noor Solar portal who have only `quotations.access` may open it too, but only for the companies of `QuotationPortalCompanies::for()` (their own companies since 2026-12-28; the switch is gone), exactly as their own portal.
- **New quotation** (`can.create`) needs `quotations.manage` or `crm.manage` **and** one of the person's companies (no switch since 2026-12-28), because the quotation is made through the staff endpoints and `QuotationService`, which refuse anything else. A Super Admin has both.

Rules: another company's id → **404**; no permission → **403**; every read runs inside `CompanyContext::within()`. The payload carries `can: {view, create, orders (sales.view)}`. Money is sent as decimal strings; the app does no money maths beyond display.

Figures (no invented rules — the ERP's own fields):

- **Quotations in the days** = quotations created in the days (`created_at`, app timezone).
- **Waiting** = status `draft` or `sent`; **Became sale** = `converted_order_id` set (the ERP's "Convert to order"); **Accepted** but not yet converted is shown as Accepted; **Lost** = `rejected` or `expired`.
- **Sold from quotations** = sum of the linked orders' `total_amount` (orders not cancelled).
- **Win rate** = became sale ÷ (became sale + lost) — shown only when there is at least one answered quotation.

- Name and phone come from `Quotation::recipientName()` / `recipientPhone()` (the name typed on the quotation, else the customer or lead). **Retail / wholesale** = `price_type`; **reference** = `referred_by`.

## 6. App

- `ui/pages/CeoQuotationsScreens.kt`: `CeoQuotationsScreen`, `CeoQuotationScreen`; the home card `CeoQuotationsCard` in `HomeScreens.kt` `CeoBody`.
- Data classes in `data/Api.kt` (`CeoQuotations`, `CeoQuotationRow`, `CeoQuotationDetail` …), repository calls in `data/Repository.kt`, `SampleData` for "Sample preview → Open as CEO".
- CEO design parts only (BentoSummary, MetricTile, SoftListRow, StatusPill, InfoTipButton, rememberDateRangePicker), `CeoIcons` only, EN + BN strings.
- JSON tests in `androidHostTest` with payloads from the server tests.

### 6a. Desktop / wide web window (2026-12-27)

Behind `isDesktop()` only (DESKTOP-WEB-PLAN.md): `CeoQuotationsDesktop.kt` — list page = summary in one row, quotations in a 2-column grid, side column with retail / wholesale and makers (`DeskSplit`, `DeskGrid`); one quotation = customer + products left, total + order right; the form (`CeoQuotationForm.kt`) centred at 720 dp with short fields paired. The Quotations card on the desktop CEO home is added by the lead.

## 7. Open questions for the owner

1. **Card place:** Quotations card under the four tiles (after the Accounts card) — OK? Or inside the Office tile instead?
2. **Which companies:** quotations of every company the CEO opens, or only Noor Solar? (The staff portal is Noor Solar-only.)
3. **"Sold"** = a quotation that the staff turned into an order (the ERP's "Convert to order"). Is that right, or should "Accepted" also count as sold?
4. **Win rate** — useful to show, or leave it out?
5. ~~Making a quotation from the CEO screen: Staff look or CEO look?~~ **Answered 2026-12-26: CEO look**, one shared form (§2).
6. **Notification:** should the CEO get a push when a big quotation becomes a sale? (Not built until the owner says.)
