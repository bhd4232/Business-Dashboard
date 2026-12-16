# VPS agent prompt, phase 2b: prepare the switch, deploy nothing (2026-12-13)

Paste this whole file to the agent on the server. It follows `VPS-AGENT-PROMPT.md` (phases 0, 1 and the apply of
phase 2 are done: the 2026-12-12 report, "failed 0" for both sites, ERP v2.165.1).

## Goal

Make everything ready so that on deploy day Tony only has to push the two website branches to `main`. You set the ERP
side (domains, keys, webhooks) and the websites' environment in Coolify. **You deploy nothing.**

## Rules for this phase (on top of the rules in `VPS-AGENT-PROMPT.md`)

1. **No deploy, no restart, no redeploy of either website app**, and no push to any repository. Both website apps
   auto-deploy when their `main` changes; that push is for Tony with the owner present.
   Why it matters: the code running today on both sites already sends quotes to the ERP as soon as it sees an ERP key
   (Noor's also sends product changes). Coolify applies new environment values only at the next deploy or restart,
   so until then they are inert. A restart before the deploy would wake up that old code.
2. **Never print a key or a secret** (not in output, not in a report, not in a command line someone can read in `ps`).
   They go from the ERP into a root-only file, from that file into Coolify, and the file is then deleted.
3. **Do not set `ERP_CONTENT_SOURCE`** on Tasneem. That is the switch itself; Tony sets it on deploy day.
4. **Webhooks stay off** (`is_enabled = false`) until deploy day.
5. If anything differs from what this file expects, stop and report instead of improvising.

Values: Tasneem = company **2**, domain `tasneemknitindustry.com`, webhook `https://tasneemknitindustry.com/api/webhooks/erp`.
Noor = company **3**, domain `noorsolaren.com`, webhook `https://noorsolaren.com/api/erp/webhook`. Noor's Next.js
settings row is id **11**.

## Step 1: look first (writes nothing)

In the ERP container, `php artisan tinker`:

```php
foreach ([2, 3] as $id) {
    $c = App\Models\Company::find($id);
    $n = App\Models\StorefrontSetting::nextjsFor($id);
    $b = App\Models\StorefrontSetting::bladeFor($id);
    dump([
        'company' => $id,
        'company_domain' => $c?->domain,
        'nextjs_row' => $n?->id,
        'nextjs_enabled' => $n?->nextjs_site_enabled,
        'nextjs_domain' => $n?->nextjs_site_domain,
        'nextjs_webhook_url' => $n?->website_api_credentials['webhook_url'] ?? null,
        'blade_row' => $b?->id,
        'blade_webhook_url' => $b?->website_api_credentials['webhook_url'] ?? null,
        'blade_webhook_on' => $b?->website_api_credentials['is_enabled'] ?? null,
        'active_website_keys' => App\Models\CompanyApiKey::withoutGlobalScopes()->where('company_id', $id)
            ->where('scope', 'website')->whereNull('revoked_at')->pluck('key_prefix')->all(),
    ]);
}
```

Also run `curl -sI https://noorsolaren.com/` and `curl -sI https://tasneemknitindustry.com/`. Each should answer from
the site itself (200, no redirect to another domain).

In Coolify, read (names only, never values) the environment of both website apps, and note whether `ERP_BASE_URL`,
`ERP_API_BASE_URL`, `ERP_API_KEY` or `ERP_WEBHOOK_SECRET` are already set there.

**Stop and report** if the Next.js row of either company is missing, if Noor's is not id 11, or if a domain redirects
elsewhere.

## Step 2: domains, key and webhook secret in the ERP

Run once per company, in the ERP container, with the values of that site. Saved as a file, for example
`/tmp/prep.php`, run with `php artisan tinker --execute="require '/tmp/prep.php';"`, then delete `/tmp/prep.php`.

```php
<?php
// Set these three for the site: Noor = 3 / noorsolaren.com / https://noorsolaren.com/api/erp/webhook
//                                Tasneem = 2 / tasneemknitindustry.com / https://tasneemknitindustry.com/api/webhooks/erp
$companyId = 3;
$domain = 'noorsolaren.com';
$webhookUrl = 'https://noorsolaren.com/api/erp/webhook';

$out = storage_path("app/private/cutover-{$companyId}.env");
if (file_exists($out)) {
    throw new RuntimeException("{$out} already exists: this step already ran. Stop and report.");
}

$company = App\Models\Company::findOrFail($companyId);
$nextjs = App\Models\StorefrontSetting::nextjsFor($companyId) ?? throw new RuntimeException('No Next.js row.');

// 1. The domain belongs to the Next.js site. The Blade storefront gives it up (DNS points to the Next.js site anyway).
if (App\Models\Company::normalizeDomain($company->domain) === $domain) {
    $company->forceFill(['domain' => null, 'domain_verified' => false])->save();
}
if ($why = App\Models\StorefrontSetting::nextjsDomainConflict($domain, $companyId)) {
    throw new RuntimeException($why);
}

// 2. A new Website API key (only its hash is stored in the ERP) and a webhook secret.
[$key, $token] = App\Models\CompanyApiKey::generate($company, 'Website (cutover 2026-12)');
$secret = Illuminate\Support\Str::random(40);

// 3. The Next.js row: on, its domain, the webhook (still off).
$nextjs->forceFill([
    'nextjs_site_enabled' => true,
    'nextjs_site_domain' => $domain,
    'website_api_credentials' => array_merge($nextjs->website_api_credentials ?? [], [
        'webhook_url' => $webhookUrl,
        'webhook_secret' => $secret,
        'is_enabled' => false,
    ]),
])->save();

// 4. The two values go into a root-only file, never on screen.
file_put_contents($out, "ERP_API_KEY={$token}\nERP_WEBHOOK_SECRET={$secret}\n");
chmod($out, 0600);
echo "done: company {$companyId}, key prefix {$key->key_prefix}, file {$out}\n";
```

Copy each file out of the container to `/root/cutover/secrets/` (`chmod 700` on the folder, `600` on the files), then
delete it inside the container.

## Step 3: the websites' environment in Coolify

You need a Coolify API token (write permission) and the two apps' UUIDs. Ask the owner for the token through a
root-only file, never through chat. If there is no token, stop here: Tony enters the values on the Coolify page from
the two files.

For each site, with `ERP=https://<erp domain>/api/v1` and `F=/root/cutover/secrets/cutover-<id>.env`:

```bash
K=$(grep '^ERP_API_KEY=' "$F" | cut -d= -f2-)
S=$(grep '^ERP_WEBHOOK_SECRET=' "$F" | cut -d= -f2-)
# Noor (company 3):
jq -n --arg u "$ERP" --arg k "$K" --arg s "$S" \
  '{data:[{key:"ERP_API_BASE_URL",value:$u},{key:"ERP_API_KEY",value:$k},{key:"ERP_WEBHOOK_SECRET",value:$s}]}' \
  | curl -fsS -o /dev/null -X PATCH -H "Authorization: Bearer $COOLIFY_TOKEN" -H 'Content-Type: application/json' \
      --data-binary @- "$COOLIFY_URL/api/v1/applications/$NOOR_UUID/envs/bulk"
# Tasneem (company 2): the same, plus ERP_BASE_URL with the same address as ERP_API_BASE_URL
# (its current code reads ERP_BASE_URL first), and to $TASNEEM_UUID. NOT ERP_CONTENT_SOURCE.
unset K S
```

Do **not** call `/restart` or `/deploy`. Afterwards list the env keys of both apps (names only) to confirm.

`ERP_MEDIA_URLS`: call `GET $ERP/storefront/products?per_page=1` with the new key (header from the file, not typed on
the command line) and look at one picture address. If its host is not the ERP's own domain, set `ERP_MEDIA_URLS` to
that origin (for example `https://media.example.com`). If it is the ERP's own domain, leave it unset.

When both apps are done, delete `/root/cutover/secrets/` (the key and secret now live only in Coolify and, as a hash
and an encrypted value, in the ERP).

## Report 2b (then stop)

For each site:
- Step 1 findings.
- Which domain was cleared from the Blade storefront.
- The Next.js row id and domain.
- The new key's prefix (8 characters, not the key).
- Webhook URL set, still off.
- Env names set in Coolify (no values).
- `ERP_MEDIA_URLS` decision.
- Confirmation that nothing was restarted or deployed.

## Deploy day (Tony, with the owner; not for you unless asked)

1. Bring in what changed on the old sites since 2026-12-12: export again and run the import again (dry run, review,
   apply). Running it again creates no copies.
2. Tasneem: set `ERP_CONTENT_SOURCE=erp` in Coolify.
3. In the ERP, each company: Settings → Integrations → Website API → **Send webhooks** on.
4. Push the branches (this starts the auto-deploy):
   - In `tasneemknittingweb`: `git push origin ddb6c76:main`
   - In `noorsolarweb`: `git push origin d54c3e7:main`

   Both are fast-forwards; if one is refused, `main` moved, so stop and merge normally.
5. Checks from `VPS-AGENT-PROMPT.md` phase 2 step 4: pages in both languages, one test quote, **Send test webhook**.
   After that, turn **Domain verified** on for both Next.js rows.
6. Going back:
   - Tasneem: empty `ERP_CONTENT_SOURCE` and restart.
   - Noor: redeploy `fd04b53`.
