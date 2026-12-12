# Cutover runbook: Noor Solar and Tasneem Knit websites onto the ERP (step 5)

Written 2026-12-12 after a full local rehearsal (below). **Nothing here is done without the owner's explicit yes**:
it puts three branches on `main`, and Coolify deploys `main` on push.

| Repository | Branch | What it brings |
| --- | --- | --- |
| Business-Dashboard (ERP + IMS app) | `claude/happy-goldberg-iowny6` | app API and screens for the websites, `tasneem:import` / `noorsolar:import` fixes, storefront API additions |
| noorsolarweb | `feature/erp-backend-v2` | the site reads and writes **only** the ERP (no switch: the branch itself is the change) |
| tasneemknittingweb | `feature/erp-backend` | the site reads and writes the ERP when `ERP_CONTENT_SOURCE=erp` (off = the old database, unchanged) |

The server work is written as a prompt for an agent with a shell on the server: [`VPS-AGENT-PROMPT.md`](VPS-AGENT-PROMPT.md).

## Order

1. **ERP first** (`claude/happy-goldberg-iowny6` → `main`). The websites keep working as today: nothing reads the new parts
   yet. The migrations of the branch run on deploy.
2. **Tasneem next.** It has an on/off switch, so going back is one setting.
3. **Noor last.** Going back means deploying the previous `main` commit again.

## Per site

### A. In the ERP (production)

1. The company exists (live: Tasneem Knit = id 2, Noor Solar = id 3; their slugs end in a space, so the import is
   given the id) and has its **Next.js** row in Storefront Settings (published, "Enable Next.js site API" on). On
   2026-12-12 neither had one yet: the owner creates them before the dry runs.
2. Settings → Integrations → Website API: generate the company's **Website** API key; set the **Webhook delivery URL**
   (Noor `https://noorsolaren.com/api/erp/webhook`, Tasneem `https://tasneemknitindustry.com/api/webhooks/erp`; domains confirmed by the owner 2026-12-12) and note the secret.

### B. Export from the live website, import into the ERP

On the website server, from its folder (the old database is only read):

```bash
npx tsx scripts/export-for-erp.ts --out=erp-export
```

Copy `erp-export/` to the ERP server, then (Tasneem shown; Noor is `noorsolar:import ... --company=noor-solar`):

```bash
php artisan tasneem:import /path/to/erp-export --company=tasneem-knit
```

That is a **dry run**: it writes nothing and leaves `tasneem-import-review.json` next to the export. The owner sets
`"confirm": true` on the rows to bring in (sample content, closed quotes), then:

```bash
php artisan tasneem:import /path/to/erp-export --company=tasneem-knit --apply --confirm=/path/to/erp-export/tasneem-import-review.json
```

Running it again later is safe (no copies; what staff changed is kept). Customer accounts move only with
`--with-accounts` on both the export and the import (Tasneem: owner question still open).

### C. Website settings (server environment)

| | Noor | Tasneem |
| --- | --- | --- |
| ERP address | `ERP_API_BASE_URL` | `ERP_BASE_URL` (already there) or `ERP_API_BASE_URL` |
| key | `ERP_API_KEY` | `ERP_API_KEY` |
| webhook secret | `ERP_WEBHOOK_SECRET` | `ERP_WEBHOOK_SECRET` |
| switch | — | `ERP_CONTENT_SOURCE=erp` |
| pictures from another domain | `ERP_MEDIA_URLS` | `ERP_MEDIA_URLS` |
| daily blog publishing (GitHub secrets) | `ERP_BLOG_PUBLISH_URL`, `ERP_BLOG_PUBLISH_KEY` | — |

Picture settings are read when the site is **built**: set them before the deploy. A product picture that is a link to
another website (the import keeps such links) needs that domain in `ERP_MEDIA_URLS`, or the product page fails
(the rehearsal showed this with the sample data; the live Noor site allowed no outside picture domains, so its real
pictures are all its own files, which the import copies into the ERP).

### D. Deploy the website branch to `main`, then check

- Home, product / machine list and one detail page, blog list and one post, projects / gallery, contact, in Bangla and English.
- Send one quote from the site: it appears as a lead in the ERP (CRM → Leads) and in the IMS app.
- ERP → Integrations → Website API: *Send test webhook* answers; change a product's name in the ERP and see it on the site.

### E. Going back

- **Tasneem:** empty `ERP_CONTENT_SOURCE` and restart: the site reads its own database again, which the import never changed.
- **Noor:** deploy the previous `main` commit. Its old database is untouched by the import; quotes sent through the ERP
  meanwhile stay in the ERP.

The old website admin panels stay until the owner says they can go (a later step).

## Local rehearsal (2026-12-12)

A throwaway ERP (empty database in the session's scratch folder, never the demo database) got both companies, a
Next.js row and a Website key each; `tasneem:import` and `noorsolar:import` ran with `--apply` on the test samples
(`tests/fixtures/*-export`), the Tasneem one also with its review file confirmed. Both websites then ran against it:

- **Tasneem** (`ERP_CONTENT_SOURCE=erp`): every page 200 with the ERP's data — machines, machine detail, blog and post,
  gallery (real browser, pictures loaded), reviews, verified reviews, FAQ, team, guest-post page, Bangla pages; ERP and
  built-in redirects; quote form → lead `Q-2026-000003` with the machine linked and its details; tracking with the phone;
  review → waiting for approval; portal request saved and a too-low DR refused; signed `storefront.updated` webhook → the
  changed blog title showed at once.
- **Noor**: home, products, product detail, blog, post, projects, contact, quote, reviews, about — Bangla and English
  names from the ERP; the quote form in a real browser → lead `Q-2026-000008` in Noor's company; signed webhook → a
  changed project title showed at once. Found: an outside picture link needs `ERP_MEDIA_URLS` (above).
- Not covered (needs the live servers): the real exports, the production ERP's storage domain, e-mail and SMS sending.
