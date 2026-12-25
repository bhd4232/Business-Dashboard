# Moving the two websites' admin panels into the ERP and the IMS app

Owner request (2026-12-11): everything that can be done in the own admin panel of **noorsolaren.com** (Noor Solar,
repo `bhd4232/noorsolarweb`) and **tasneemknitindustry.com** (Tasneem Knit Industry, repo
`bhd4232/tasneemknittingweb`) must be doable from this ERP, and in the end from the **IMS Android app**
(`ims-app/`). "From projects to leads, everything." The work is done step by step; any agent that continues it starts
by reading this file and updates the status table at the end of each step.

## How it fits together

```
IMS app (Android)  →  ERP API (/api/v1/app/...)  →  ERP database  ←  both websites (read/write the ERP API)
```

The app never talks to a website. Each website stops having its own database and `/admin`; the ERP is its only
backend (the same decision the owner took for Noor Solar on 2026-11-17..19, see
`docs/noor-solar-website-settings-map.md`). Both websites keep their Next.js frontend and design.

## Rules for this work

- Each repository gets its own feature branch; nothing goes to `main` of any repository without the owner's yes
  (Coolify / the website hosts deploy `main`).
- The old `/admin` of a website is switched off only in the last step (cutover), with the owner's yes.
- Owner decisions still open (do not build until answered): **Affiliates** (both sites; dropped for Noor on
  2026-11-22, Tasneem has its own), and the **Noor staff Android app** (`/api/mobile/v1` of the website; assumed to be
  replaced by the IMS app).
- A VPS-agent prompt is written only at the very end, and only if something must be done on the server.

## Steps and status

| # | Step | Repository / branch | Status |
| --- | --- | --- | --- |
| 0 | Inventory of both admin panels (`docs/website-admin-move/noor-inventory.md`, `tasneem-inventory.md`) | Business-Dashboard / `claude/trusting-ptolemy-xyfoy5` | done 2026-12-11 |
| 1a | Noor website: merge `main` (65 newer commits) into the ERP-wiring branch `claude/funny-lamport-a3a61v` | noorsolarweb / `feature/erp-backend-v2` | done 2026-12-11 (merge `ac78296`; Next.js 16.4.3 → 16.4.5 security fix `af692c9`) |
| 1b | ERP: Noor features still missing (form leads, blog comments / likes / subscribers, writers, stock movements, staff sheets, contact log, email inbox) + their import | Business-Dashboard | part 1 done: form leads, lead outreach (contact log, follow-ups), blog engagement (comments, likes, views, subscribers); part 2 done 2026-12-11: stock desk (Inventory → Stock desk on the ERP stock ledger, low-stock alert, Dhaka ledger, summary), staff sheets (CRM → Staff sheets, 409 on a stale save), roles *Website sales* / *Blog writer*, e-mail inbox mapping (`Q-` reference → lead → unfinished form, link / unlink, quotation PDF on a reply), blog cards with counters, view throttle — branch `claude/trusting-ptolemy-xyfoy5`; **import done 2026-12-12** (branch `claude/happy-goldberg-iowny6`, which merged `claude/trusting-ptolemy-xyfoy5`): `noorsolar:import` parts `form_lead`, `contact_log`, `blog_comment`, `blog_subscriber`, `stock_movement`, `staff_sheet`, `email_thread` (+ `--mailbox=`), lead contact fields on `quote_request`; rules in `docs/noor-solar-import.md`. All tests of steps 1b–2b run and pass on 2026-12-12 (PHP 8.4 present in that session) |
| 1c | Noor website: wire the new pieces to the ERP API; extend `scripts/export-for-erp.ts` | noorsolarweb / `feature/erp-backend-v2` | done 2026-12-11 (`d54c3e7`: unfinished forms and blog engagement go to the ERP; the export gains `StockMovement`, `ContactLog`, `FormLead`, `BlogComment`, `BlogSubscriber`, `StaffSheet`, `EmailThread`, `EmailMessage`, `AdminUser` without password) |
| 2a | ERP: Tasneem company data model (machines' extra fields, gallery, redirects, verified reviews, guest portal …) | Business-Dashboard / `claude/trusting-ptolemy-xyfoy5` | done 2026-12-11: mapping `tasneem-mapping.md` (machine fields = specification rows with fixed labels, `out_of_stock` label, category parent / key fact / tags, project video gallery, redirects, verified reviews, guest-post portal, management team, company details, quote `details`, quote tracking, visitor testimonials); tests written but not run (PHP 8.4 needed); not built: affiliates, e-mail-only customer accounts with approval (owner questions in the mapping file) |
| 2b | ERP: `tasneem:import` (like `noorsolar:import`) | Business-Dashboard / `claude/trusting-ptolemy-xyfoy5` | done 2026-12-11: `php artisan tasneem:import` (runbook `docs/tasneem-import.md`), all parts of the mapping; sample content (gallery seed, built-in verified reviews, `faq.items`) and closed quotes (owner question 3) wait in the review file; accounts only with `--with-accounts` and only approved + verified ones (owner question 1); affiliates counted only; tests written (`TasneemImportTest`) but not run (PHP 8.4 needed) |
| 2c | Tasneem website: export script + read/write the ERP API instead of its own DB | tasneemknittingweb / `feature/erp-backend` | part 1 done 2026-12-11 (`6c96fb9`: `scripts/export-for-erp.ts`, ERP contract fixed); part 2 part A done 2026-12-12 (`bea282e`: machines, categories, blog and gallery read from the ERP, quote form posts to `storefront/quote-requests`, webhook refresh; all behind `ERP_CONTENT_SOURCE=erp`, off until the cutover — `docs/erp-content-source.md` in that repo); part B done 2026-12-12 (`8beb31e`: quote tracking, visitor reviews, verified reviews, guest-post portal, team, FAQ, redirects, `client_ip` on visitor forms, ERP picture host in `next.config.ts`; same switch). Company facts (`COMPANY_INFO`, ~700 uses, mostly browser components) still read from the website code — a later step; customer accounts and affiliates wait for the owner |
| 3 | ERP: app API for the website-admin work (`/api/v1/app/office/websites/...`, next to the app's other office calls) | Business-Dashboard / `claude/happy-goldberg-iowny6` | part 1 done 2026-12-12: leads (list with the web's filters, detail with history, log contact, follow-up, status), unfinished forms (list, status, convert), Stock desk (summary, ledger, record), blog comments (list, moderate) — `OfficeWebsiteStaffController`, tests pass; part 2 done 2026-12-12: website content (`content`, `content/{type}` …: projects, blog posts, testimonials, FAQ, statistics, certificates, partners, verified reviews, team, redirects, guest-post requests (status + note), subscribers (read); Bangla as `<field>_bn`; picture upload; delete with the typed name to Trash), the Next.js site's plain text settings (`settings/{company}`), staff sheets (`sheets` …, 409 on a stale save) — `OfficeWebsiteContentController`, `OfficeStaffSheetController`, `WebsiteContentTypes`, tests pass. Still on the web only: products' website fields (the app's product screens already edit products), the settings' lists (offices, process steps, contact lines …) and videos |
| 4 | IMS app: "Websites" section (pick company → products, quotes/leads, projects, blog, reviews, content, settings) | Business-Dashboard `ims-app/` | part 1 done 2026-12-12 (branch `claude/happy-goldberg-iowny6`): the Website page lists the website tools by permission (also a *Website* tile on the Staff home): leads (filters, detail, log contact, follow-up, status), unfinished forms (status, make a lead), stock desk (per company, record with product search), blog comments (approve / hide), website content (every kind the server describes, Bangla boxes, picture upload, delete by typing the name), the Next.js site settings, staff sheets (grid editor, 409 on a stale save). `ui/pages/WebsiteWorkScreens.kt`, `data/WebsiteWork.kt`; compiles (`assembleDebug`). Still to do: check on a phone against the design references; products' website fields |
| 5 | Cutover: old `/admin` off, branches to `main` — **owner's yes needed** | all three | **done 2026-12-13** (except the old `/admin` panels, which stay until the owner says): both sites live on the ERP (Tasneem `ddb6c76`, Noor `d54c3e7` → `af69f40` with ERP-answer logging); imports applied twice, failed 0; webhooks on, domains verified. Noor quotes failed with 503 until ERP `2a169d9b` (imported numbers ending in `-OLD` broke `Lead::nextReference()`); test quote `Q-2026-000010` → Lead 2879, staff app push received |
| 6 | VPS-agent prompt, only if needed | – | written 2026-12-12: [`VPS-AGENT-PROMPT.md`](VPS-AGENT-PROMPT.md) (phase 0 look, phase 1 backups / exports / dry runs, phase 2 apply and switch after the owner's yes; stops after each phase) |

## Open points (step 2a)

The owner questions at the end of [`tasneem-mapping.md`](tasneem-mapping.md) (customer accounts, affiliates, the quote
status `closed`, machine prices, Trustpilot, picture alt texts, blog Bangla slug / category, portal e-mail recipients).
Step 2b (`tasneem:import`) follows that file; its own choices that the owner may want to change are listed in `UPDATE_NOTES.md` (2026-12-11, step 2b).

## Open points (step 1b)

- **Affiliate form captures:** the website sends unfinished forms of its affiliate application (`form_id` `affiliate`) to
  the ERP, but affiliates stay on the website until the owner decides (see above). The ERP can therefore never convert
  such a capture (no affiliate application arrives in the ERP), so every one of them becomes "Not sent" after 15 minutes
  and raises an alert to the CRM staff. Decide with the affiliates question: stop sending them, or let the ERP skip them.
- **Stock desk vs. orders:** a sale made through an ERP order is in the same ledger but carries no price on the movement,
  so the desk's money totals count only desk sales with a price; profit shows only when every sale this month has one.
- **Website sales and customers:** the role gets `sales.view` to open customers, which also opens orders (read only);
  a customers-only permission would need a new module.
- **Website stock label:** the website's AUTO / PINNED / MANUAL map to `availability_mode` (`auto` = follow the stock,
  the three labels = pinned). With no stock, `auto` hides the product unless the site's "Show sold-out products as On
  request" is on (2026-12-12; the Noor import turns it on, as the website showed "On request").

## Environment notes for agents

- 2026-12-12: the session on `claude/happy-goldberg-iowny6` had PHP 8.4.28 and ran the tests; a container may or may not have it, check `php -v` first.
- 2026-12-11: installing PHP 8.4 in the container (even into the scratch folder) was refused by the session's safety check, also after the owner said "all proceed"; ERP code written in this session is therefore **not test-run** until a machine with PHP 8.4 runs `php artisan test`.
- The ERP needs PHP 8.4 (`composer.json`); a cloud container with only PHP 8.3 cannot run `php artisan test`.
  The per-push CI (`mysql-migrations.yml`) only checks migrations.
