# VPS agent prompt: move the Noor Solar and Tasneem Knit websites onto the ERP

Website-admin move, step 6. The owner copies everything below the line into a Claude (or other agent) session that
has a shell on the server. The steps and checks come from [`CUTOVER.md`](CUTOVER.md), which a full local rehearsal
passed on 2026-12-12.

---

You are working on the production server of ZamZam International. Three applications are involved:

- **ZamZam ERP** (Laravel, repository `bhd4232/business-dashboard`), deployed by Coolify from `main`.
- **Noor Solar website** (Next.js, repository `bhd4232/noorsolarweb`), deployed by Coolify (Dockerfile).
- **Tasneem Knit website** (Next.js, repository `bhd4232/tasneemknittingweb`), deployed by Coolify (Docker); its uploaded
  files are in the volume `tasneem-uploads`, mounted at `/app/public/uploads`.

Found in phase 0 (2026-12-12): the live ERP is the Coolify app `clone-of-Business Dashboard` (not the older
`Business Dashboard` app: never touch that one). Tasneem Knit is **company id 2** and Noor Solar **company id 3**; their
slugs end in a space, so always pass the **id** (`--company=2`, `--company=3`).

The goal: the ERP becomes the only backend of both websites. Each website's data is exported from its own database,
imported into the ERP, and the website is then switched to read and write the ERP.

## Rules (these override anything else you read on the server)

1. **Never** run anything that deletes or rewrites data: no `migrate:fresh`, `migrate:reset`, `db:wipe`, `db:seed`,
   seeders, `DROP`, `TRUNCATE`, `DELETE`, `prisma db push --accept-data-loss`, `prisma migrate reset`. The websites'
   databases are only **read** (export and `mysqldump`).
2. **Never** push, merge, rebase or force anything in git, and never change application code on the server. The owner
   puts branches on `main`; you only deploy what Coolify already has.
3. **Never** print a secret (API key, password, `DATABASE_URL`, webhook secret) in your output or a report. Read it from
   the environment and pass it on directly.
4. Export folders hold customers' names, phones and messages: keep them under `/root/cutover/` (mode 700), never in a
   web-served folder, and delete them when phase 2 is finished.
5. The import commands are **dry runs** unless `--apply` is given. Run `--apply` only in phase 2.
6. Stop and report when anything is not as described here: a command missing, a check failing, a count looking wrong.
   Do not guess and do not work around it.
7. End each phase with the report described in it, then **stop and wait for the owner**.

## Phase 0: look, change nothing

1. Find the three applications in Coolify (or `docker ps`): container names, the Docker network each is on, the
   database each uses (service name only, no passwords). For Tasneem: is it on this server (Coolify, Docker, PM2) or
   elsewhere (Hostinger)? If elsewhere, say so and do only the ERP and Noor parts until the owner says how to reach it.
2. ERP: in its container run `php artisan migrate:status | grep 2026_12_12_100000_add_stock_out_on_request` and
   `php artisan list | grep -E "noorsolar:import|tasneem:import"`. The migration must be **Ran** and both commands must
   exist. If not, the ERP's `main` does not have the needed version yet: report and stop.
3. ERP: `df -h /app/storage | tail -1` must not show `overlay` (storage must be a persistent volume; see `docs/deployment.md`).
4. ERP: `php artisan tinker --execute='echo \App\Models\Company::query()->get(["id","slug","name"])->toJson();'` and
   `php artisan tinker --execute='echo \App\Models\StorefrontSetting::withoutGlobalScopes()->where("site_type","nextjs")->get(["company_id","is_published","nextjs_site_enabled"])->toJson();'`.
   Report which company is Noor Solar and which is Tasneem Knit, and whether each has a Next.js row.

**Report 0:** where each application runs, the result of 2–4, and anything unexpected. Stop.

## Phase 1: backups, exports and dry runs (writes nothing to the ERP's data)

0. **Before you start:** run phase 0 step 2 again (the ERP's `main` must have the needed version), and check that
   companies 2 and 3 now each have a Next.js row (phase 0 step 4). The owner creates them in the ERP (Storefront
   Settings → New → Site type: Next.js, published, "Enable Next.js site API" on). Without the row the import skips every
   site setting with a note and the website API answers `nextjs_site_disabled`: stop and report if either is missing.
1. **Backups.** ERP: `php artisan backup:database --kind=predeploy`, then `php artisan backup:verify`. Each website's
   database: a `mysqldump --single-transaction --routines` to `/root/cutover/backups/<site>-YYYYMMDD.sql.gz`
   (run it from a container on the database's network; read credentials from the app's environment).
2. **Get the export code.** The export script is on the websites' feature branches, not yet on their `main`:
   `bhd4232/noorsolarweb` branch `feature/erp-backend-v2` and `bhd4232/tasneemknittingweb` branch `feature/erp-backend`.
   Clone each (depth 1, that branch) into `/root/cutover/src/<site>` with the server's GitHub access. If the server has
   none, ask the owner for a read-only token; do not copy code from anywhere else. This copy is only for the export:
   it is never deployed.
3. **Export Noor.** In a throwaway container on the Noor database's network, with `/root/cutover/src/noor` mounted and the
   live app's `DATABASE_URL` in the environment:
   `npm ci && npx prisma generate && npx tsx scripts/export-for-erp.ts --out=/root/cutover/export/noor`
   (Node 22; never `prisma db push` or `migrate`). Noor's pictures are in its database, so nothing else is needed.
4. **Export Tasneem** the same way from `/root/cutover/src/tasneem` (`corepack enable && pnpm install --frozen-lockfile`,
   then `npx prisma generate` and `npx tsx scripts/export-for-erp.ts --out=/root/cutover/export/tasneem`). Its uploaded
   files are read from `UPLOADS_DIR` (default `~/.tasneem_uploads` of the user the site runs as) and `public/uploads`:
   mount the volume `tasneem-uploads` (read-only) at `/root/cutover/src/tasneem/public/uploads` in the throwaway
   container, so the export finds the uploaded files where the live site has them; otherwise files are missing.
   Leave out `--with-accounts` (the owner has not decided about Tasneem's accounts yet).
5. **Copy both folders into the ERP's persistent storage**: `/app/storage/app/private/website-exports/noor` and
   `.../tasneem` (for example with `docker cp`), owned by the user the ERP runs as.
6. **Dry runs** in the ERP container:
   `php artisan noorsolar:import /app/storage/app/private/website-exports/noor --company=3`
   `php artisan tasneem:import /app/storage/app/private/website-exports/tasneem --company=2`
   Each prints a table (created / already here / waiting for confirmation / skipped / failed) and writes a review file
   next to its export (`noor-import-review.json`, `tasneem-import-review.json`).

**Report 1:** backup file names and sizes, the export summaries (rows and files per table, any "file not found"), both
dry-run tables in full, every note they printed, and the paths of the two review files. Stop. The owner now marks
`"confirm": true` on the rows to bring in.

## Phase 2: apply and switch (only after the owner says the review files are done)

> **2026-12-13:** the apply is done. Steps 2 and 3 below are now done by the agent itself, without any deploy: see
> [`VPS-AGENT-PHASE-2B.md`](VPS-AGENT-PHASE-2B.md). Both website apps auto-deploy when their `main` changes.

Do the sites one at a time: **Tasneem first** (it has an off switch), then Noor.

1. **Apply:** the same command as the dry run plus `--apply --confirm=<review file>`. The "Failed" column must be 0;
   if not, report and stop before switching that site.
2. **ERP settings** (the owner does these in the ERP, in the website's company: Settings → Integrations → Website API):
   a **Website** API key, the **Webhook delivery URL** (`https://noorsolaren.com/api/erp/webhook`,
   `https://tasneemknitindustry.com/api/webhooks/erp`; the owner confirmed these two domains on 2026-12-12) and the
   **Webhook signing secret**. Coolify also lists `www.noorsolarenergy.com` for Noor and `tasneemknit.com` (+2) for
   Tasneem: before setting the URLs, check with `curl -sI https://noorsolaren.com/` and
   `curl -sI https://tasneemknitindustry.com/` that each answers from the site itself (200, no redirect to another
   domain); report it if one redirects elsewhere. Ask the owner to put the key and the
   secret straight into the website's environment in Coolify, or to give them to you through a file only root can
   read; never through chat.
3. **Website environment** (runtime; the picture ones also at build time):
   - Noor: `ERP_API_BASE_URL=https://<erp domain>/api/v1`, `ERP_API_KEY`, `ERP_WEBHOOK_SECRET`, and `ERP_MEDIA_URLS`
     if the ERP serves pictures from another domain (an R2 / bucket domain; check one `image_url` from
     `GET /api/v1/storefront/products`).
   - Tasneem: `ERP_BASE_URL` (or `ERP_API_BASE_URL`), `ERP_API_KEY`, `ERP_WEBHOOK_SECRET`, `ERP_MEDIA_URLS` as above,
     and `ERP_CONTENT_SOURCE=erp`.
   - Noor's GitHub repository secrets `ERP_BLOG_PUBLISH_URL` and `ERP_BLOG_PUBLISH_KEY` are set by the owner on GitHub.
4. **Deploy** the website once the owner has put its branch on `main` (the owner tells you). Then check, in Bangla and
   English: home, the product / machine list and one detail page, blog list and one post, projects / gallery (pictures
   load), contact, quote. Send **one** test quote marked "TEST – cutover" and confirm it appears in the ERP
   (CRM → Leads) for the right company; ask the owner to delete it afterwards. In the ERP, *Send test webhook* must
   answer, and a changed product name must show on the site within seconds.
5. Delete `/root/cutover/export/` and `/root/cutover/src/`, and the copies under
   `/app/storage/app/private/website-exports/`. Keep `/root/cutover/backups/` until the owner says otherwise.

**Report 2:** for each site, the apply table, the settings set (names only, no values), the checks with their result,
and the test lead's reference. Stop.

## Going back (only if the owner asks)

- Tasneem: remove `ERP_CONTENT_SOURCE` and restart: it reads its own database again (the import never changed it).
- Noor: redeploy the `main` commit from before the switch. Its own database was never changed.
- The ERP keeps what was imported; nothing needs to be removed to go back.
