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
| "Make a quotation" from the CEO screen | This branch draws the button; it opens the Noor Solar session's create screen and calls **its** endpoint once merged. No second create path. |

## 3. Where it sits on the CEO home

- The **2×2 3D tiles with the hub do not change** (a fifth tile would break the recess and the hub).
- Below the tiles, before "More work", a **Quotations card** (a door, like the Warehouse → Selling door): white Bento card, lime badge with a thin line icon (`CeoIcons.ReceiptLong`), title "Quotations", one line of figures: **"12 open · ৳4.5L sold this month"**, chevron. Tap → CEO Quotations page.
- When the CEO Accounts Center (`feature/ims-app-accounts`) lands, the order under the tiles is: **Accounts card → Quotations card → More work → Document Scanner**. Both cards are full-width rows, so they stack without touching the tiles.
- Shown only when the person has `crm.view` (the ERP's quotation permission) — the server sends `quotations: null` otherwise and the card is hidden.

## 4. The CEO Quotations page (one company at a time)

Top to bottom, every figure tappable:

1. **Company chips** (only when more than one company): one company at a time, as the Warehouse Center. Each chip shows the company's open count.
2. **Days chips:** Today / 7 days / This month (default) / pick dates — same as Reports and Selling.
3. **Lime summary card** (`BentoSummary`, figures inside): big number = **total quoted** for the days; inside: **Quotations** (count), **Became sales** (count + amount), **Waiting** (sent/draft, count). A white pill **"+ New quotation"** only when `can.create`.
4. **Two tiles** (`MetricTile`): **Sold from quotations** (sum of the turned-into-order totals) and **Win rate** (became sales ÷ quotations that got an answer, %), with an ⓘ explaining both in plain words.
5. **Who is making them** — a short list of staff with count and amount (the CEO sees who works).
6. **Status chips** All / Waiting / Became sale / Lost (rejected + expired), then the **list**: one `SoftListRow` per quotation — customer name, phone, number · date · reference, amount, a status pill (Draft / Sent / Accepted / Became sale / Rejected / Expired). Phone has the call/WhatsApp actions already used elsewhere.
7. **One quotation** page: customer (name, phone with call), reference, who made it and when, valid until, status, the lines (product, qty × price = subtotal), discount, total, and, if it became a sale, the order number, status and total (tap → the order when `can.orders`).

## 5. API (CEO-only, this branch)

All under `/api/v1/app/office/` (AuthenticateMobileApp), controller `OfficeCeoQuotationsController`.

| Endpoint | Method | Permission | Purpose |
|---|---|---|---|
| `ceo-quotations` | GET | `crm.view` | Summary + list for one company. Query: `company_id` (default: first company), `period` = `today\|week\|month\|range` (+ `from`, `to` as `Y-m-d`), `status` = `all\|waiting\|won\|lost`, `q` (name / phone / number). |
| `ceo-quotations/{company}/{quotation}` | GET | `crm.view` | One quotation with lines and its order. |
| CEO home payload (`office/home`) | GET | — | New key `quotations`: `{open_count, month_count, month_won_amount, currency}` or `null` without `crm.view`. |

Rules: companies come from `MobileAppStaffAccess::companiesFor()`; another company's id → **404**; no `crm.view` → **403**; every read runs inside `CompanyContext::within()`. The payload carries `can: {view, create (crm.manage), orders (sales.view)}`. Money is sent as decimal strings; the app does no money maths beyond display.

Figures (no invented rules — the ERP's own fields):

- **Quotations in the days** = quotations created in the days (`created_at`, app timezone).
- **Waiting** = status `draft` or `sent`; **Became sale** = `converted_order_id` set (the ERP's "Convert to order"); **Accepted** but not yet converted is shown as Accepted; **Lost** = `rejected` or `expired`.
- **Sold from quotations** = sum of the linked orders' `total_amount` (orders not cancelled).
- **Win rate** = became sale ÷ (became sale + lost) — shown only when there is at least one answered quotation.

When the Noor Solar branch adds reference and retail/wholesale, the list and the detail add those fields, and the summary adds a **Retail / Wholesale** split ("how much sold where").

## 6. App

- `ui/pages/CeoQuotationsScreens.kt`: `CeoQuotationsScreen`, `CeoQuotationScreen`; the home card `CeoQuotationsCard` in `HomeScreens.kt` `CeoBody`.
- Data classes in `data/Api.kt` (`CeoQuotations`, `CeoQuotationRow`, `CeoQuotationDetail` …), repository calls in `data/Repository.kt`, `SampleData` for "Sample preview → Open as CEO".
- CEO design parts only (BentoSummary, MetricTile, SoftListRow, StatusPill, InfoTipButton, rememberDateRangePicker), `CeoIcons` only, EN + BN strings.
- JSON tests in `androidHostTest` with payloads from the server tests.

## 7. Open questions for the owner

1. **Card place:** Quotations card under the four tiles (after the Accounts card) — OK? Or inside the Office tile instead?
2. **Which companies:** quotations of every company the CEO opens, or only Noor Solar? (The staff portal is Noor Solar-only.)
3. **"Sold"** = a quotation that the staff turned into an order (the ERP's "Convert to order"). Is that right, or should "Accepted" also count as sold?
4. **Win rate** — useful to show, or leave it out?
5. **Making a quotation from the CEO screen:** the same form as the staff portal (customer name, phone, reference, products, retail/wholesale) — OK?
6. **Notification:** should the CEO get a push when a big quotation becomes a sale? (Not built until the owner says.)
