# Putting back lost WooCommerce product pictures from the old site's backup

Written 2026-11-30. Command: `php artisan woocommerce:repair-images`.

## When to use it

The storefront shows broken pictures for products that were imported from the old WooCommerce site, and the broken
picture addresses look like `https://storage.<domain>/products/woo-XXXXXXXXXXXXXXXXXXXX.jpg` (no `companies/<id>/public`
in the path). The files are on neither the server's disk nor in R2: the import saved them on a local disk that was
later wiped by a deploy (`/app/storage` was not a persistent volume), and they were never copied to R2.

Pictures uploaded after R2 was switched on live at `companies/<id>/public/...` and are fine; this command does not touch
them.

The old site does not need to be online. Everything comes from its **WordPress backup**:

- the database dump (`.sql` or `.sql.gz`), which says which product used which picture;
- the `wp-content/uploads` folder, which holds the picture files.

## Before you start (do these first, or the pictures are lost again at the next deploy)

1. In the app's Coolify terminal run `df -h /app/storage | tail -1`. If the first column says `overlay`, add a
   **Persistent Storage → Volume Mount** (name `erp-storage`, destination `/app/storage`) and redeploy.
   See `docs/deployment.md`, "Check that `/app/storage` really is persistent".
2. In **Cloud Storage** make sure R2 reads **R2 uploads active**. The command refuses `--apply` while public files
   would go to the local disk (override only with `--allow-local` when `/app/storage` is persistent).

## Get the backup ready

Unpack the backup so that you have one database file and one `uploads` folder. How depends on the backup plugin:

| Backup made with | Database | Pictures |
| --- | --- | --- |
| UpdraftPlus | `backup_..._db.gz` | `backup_..._uploads.zip` (and `uploads2`, `uploads3` ... when it is split) |
| Duplicator | `database.sql` inside the archive | `wp-content/uploads` inside the archive |
| cPanel full backup (`.tar.gz`) | `mysql/<name>.sql` | `homedir/public_html/wp-content/uploads` |
| All-in-One WP Migration (`.wpress`) | needs a `.wpress` extractor first, then `database.sql` | `wp-content/uploads` |

The command reads the database file directly (plain or gzip); nothing is imported into MySQL.

The backup is big and the pictures are only a small part of it. Copy to the server only what is needed:

1. Put the database file on the server and make an **empty** folder, e.g. `/tmp/wp-uploads`.
2. Run the dry run (below) with `--list-files=/tmp/needed.txt`. Every file the repair wants is listed there, one path
   per line, relative to `uploads` (with an empty folder they all show as "not in the uploads folder", which is fine).
3. Copy just those files from the backup's `uploads` folder into `/tmp/wp-uploads`, keeping the folders
   (for example `rsync -a --files-from=needed.txt <backup>/uploads/ <server>:/tmp/wp-uploads/`).

## Run it

Dry run first (nothing is saved):

```bash
php artisan woocommerce:repair-images <company-slug> --sql=/tmp/wp-db.sql.gz --uploads=/tmp/wp-uploads --report=/tmp/repair-plan.json --list-files=/tmp/needed.txt
```

Add `--prefix=` if the old database's tables are not named `wp_*`,
and `--sku=SKU1 --sku=SKU2` to try a few products first.

It prints how many pictures load, how many are missing, how many the backup can restore, and **why each other one is
kept**. When the numbers look right:

```bash
php artisan woocommerce:repair-images <company-slug> --sql=/tmp/wp-db.sql.gz --uploads=/tmp/wp-uploads --apply
```

Saving a product tells the website to refresh (the usual product webhook), so the pictures show up on the site within
moments.

## What it will and will not do

It restores a picture only when **all** of these are true:

- the picture's file is missing from every storage disk (so a picture that still loads is never replaced);
- its name starts with `woo-` (the name the import gave it; pictures the team uploaded by hand are never replaced);
- the old site's product is found in the dump by SKU, then slug (the order the import used);
- the backup has a picture for that place: main picture first, then the gallery in order;
- for a **gallery**, the product has the same number of gallery pictures in the ERP and in the backup (otherwise a
  position could point at the wrong photo, so the gallery is listed, not guessed; the main picture is still restored);
- for a **variant**, the variant has a SKU that the backup's variation has too (a variant without a SKU is listed,
  never guessed);
- the file is in the `uploads` folder you gave (a path that climbs out of it is ignored and never listed).

The restored file is copied to the company's public storage under a new `woo-<random>` name (JPEG/PNG become WebP like
every upload; GIF and WebP are kept) and the product points at the new path. Running it again changes nothing.

## Undo

Each `--apply` keeps, in `storage/app/private/image-repair/`:

- `<company>-<date-time>.json`: the old path of every picture it changed;
- `<company>-<date-time>-result.json`: old and new path of each change, and any file that failed.

The old paths were already broken, so an undo is rarely needed; the copied files stay in R2.

## The ones it cannot fix

Pictures listed as "file not in the uploads folder" are not in your backup, "product not found in the backup" are
products added after the backup was made or with a different SKU and slug. Those are uploaded again by hand on the
product's edit page.
