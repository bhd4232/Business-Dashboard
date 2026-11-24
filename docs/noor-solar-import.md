# Moving the Noor Solar website's data into the ERP (step 6)

The website keeps its content in its own database. This is how that content is brought into the ERP, safely and as
often as needed. **Step 6a** covers the short lists (testimonials, FAQ, figures, certificates, partners), projects
and the blog. **Step 6b** covers the catalogue: categories, products (with pictures, specification rows and
documents) and product reviews. Quotation requests, customer accounts and the site settings follow in 6c, with the
same command.

Nothing here touches the old website or its database: the export only reads.

## 1. Export from the website

On the website's server (or anywhere the website's code and `DATABASE_URL` are):

```bash
cd noorsolarweb
npx tsx scripts/export-for-erp.ts --out=erp-export
```

This writes the folder `erp-export/` with `noor-export.json` (every table the ERP takes) and `files/` (every
picture and document the rows point to, read from the website's upload table or its `public/` folder). It prints how
many rows and files it found and lists every file it could **not** find. The 20-odd article files of
`articles/queue/` are included.

Add `--with-accounts` only in the run that moves the customer accounts (step 6c): it also writes the customers'
**password hashes**. Without that flag no password data leaves the website.

Keep the folder private (it holds customers' names, phones and quotation messages) and delete it from the server
when the move is finished.

## 2. Dry run on the ERP

Copy the folder to the ERP server, then:

```bash
php artisan noorsolar:import /path/to/erp-export --company=noor-solar
```

`--company` is the company's id or slug. Without `--apply` **nothing is written**: the command runs the very same
steps as a real run inside a database transaction and rolls it back, writes no file and tells no website. It prints a
table (what would be created, what is already here, what waits for your confirmation, what failed) and notes
(files missing from the export, addresses that already exist, rows flagged as samples).

`--only=project --only=blog` limits a run to some parts. The parts are `category`, `product`, `product_review`,
`testimonial`, `faq`, `stat`, `certification`, `partner`, `project` and `blog`. They run in that order; a product
needs its category imported first (in the same run or an earlier one), or it comes in without one and the notes say
so.

## 3. Say yes to the short lists

The website shows a built-in set of testimonials, FAQs, figures, certificates and partners when its tables are
empty, and its "sample" flag cannot tell a real row from a seed row. So the ERP **never imports these rows until you
confirm each one**. The dry run writes `noor-import-review.json` next to the export, one line per row with what it
says and whether the old site showed it:

```json
{
  "testimonial": {
    "cmwtjk...": { "label": "Rahim Uddin — \"Great panels.\" (shown on the old site; sample flag off)", "confirm": false }
  }
}
```

Change `"confirm": false` to `true` for every row that is true and should be on the site. `"*": true` confirms
every row of that kind.

**Products flagged "demo"** wait for your yes in the same way (the old table marks every product `isDemo` until the
old admin saves it, so a product still flagged demo is most likely seed data). They are listed under `product`; a
product that is not flagged demo is imported without asking. A review of a product that was not imported is skipped
and counted.

## 4. Apply

```bash
php artisan noorsolar:import /path/to/erp-export --company=noor-solar --apply --confirm=/path/to/erp-export/noor-import-review.json
```

A real run copies the pictures into the company's storage, creates the records and tells the connected website once
at the end (not once per row).

## 5. Running it again

Safe at any time. Every imported row is remembered (`import_records`), so a second run creates nothing twice, never
overwrites what staff edited, and never brings back a row staff put in Trash. Confirm more rows and run again to add
them.

## Rules the import follows

- **Only database rows are read, never the website's built-in fallbacks.** The 14 sample posts of
  `prisma/seed-blog.ts` and the seed text of `prisma/seed-content.ts` are not copied.
- **Blog:** the database comes first. A post keeps its date (a published post that has none takes the day it was
  written); a draft stays a draft. A file of `articles/queue/` comes in as a **draft** only when its address is not
  already in the database or the ERP (the daily workflow has most likely published the others). A post flagged as a
  sample comes in as a draft.
- **Projects:** `isPublished` becomes Active; one flagged as a sample comes in switched off. The old `gallery` and
  `clientLogo` have no field in the ERP: any project that holds one is listed in the notes so nothing is lost
  unseen.
- **An address that already exists in the ERP** (a project or post with the same address, even in Trash) is left as
  it is and reported.
- **Pictures:** a full web address stays as it is; a path of the old website (`/uploads/...`, `/images/...`) is
  copied from the export into the company's public storage; a path the export does not hold is listed and the field
  is left empty.
- **One bad row never stops the others:** it is counted as failed and explained in the notes.
- **Categories:** one already here, found by its address or by its name (Trash counts), is kept as it is and the
  products go into it. The ERP lists categories by name, so the old manual order is not kept.
- **Products** (the old table's rows, with `ProductImage`, `ProductSpec` and the documents):
  - A product already here, found by its address (Trash counts) or because its old ERP link (`erpProductId`) is the
    SKU or id of an ERP product, is **not touched and not copied**: it is listed, and its website fields are
    completed by hand. This is what stops the products the old site pushed to the ERP from being made twice. Its
    reviews still go to it.
  - **Prices:** the old `priceBdt` is one price, so it becomes both the list price and the sale price and no
    discount is shown. `showPrice` was **off** by default on the old site and is **on** by default in the ERP, so the
    old value is set on every product explicitly. A product that was set to show a price but has none stays hidden
    (a price of 0 is never published) and is listed.
  - **Availability:** `IN_STOCK`, `INCOMING` and `ON_REQUEST` become the ERP's "In stock", "Incoming" and "On
    request" labels; any other value becomes "On request" and is listed. The ERP's stock is 0 for every imported
    product: the label is what the website shows.
  - **Minimum order:** the old text is read only when it is a plain quantity ("10 pcs", "Min. 5 sets", "১০ পিস",
    "10-50 pcs" reads as 10). Anything else ("1 container (400 pcs)", "20ft container") is left empty and listed.
  - **SKU:** the old table has none. The model number is used (a number already taken, even by a product in Trash,
    gets `-2`, `-3` ...), else the address.
  - **Pictures:** the first picture is the main image and the others are the gallery. The per-picture alt text is not
    kept (the website uses the product name). A picture the export does not hold is listed and left out.
  - **Documents:** the old `datasheetUrl` is a single address or a JSON text of up to six (datasheet, warranty,
    certificate, manual, test report, packing sheet). Each usable address becomes a document of that kind, in that
    order; the file is copied into the company's storage (an outside web address stays an address). The addresses
    the old site itself ignored (`#`, `example.com`, anything not starting with `http` or `/`) are ignored too.
  - **Not moved:** `isFeatured` (featured products come from Offers in the ERP: the imported ones that were featured
    are listed so you can put them into an offer), `sortOrder` (the ERP shows the newest product first; a product
    keeps the date it was created), `erpProductId` and `erpSyncedAt`.
- **Product reviews** keep their rating, title, author, role, company, text, date and status (pending stays pending,
  approved is shown, rejected stays rejected). The old "written by the admin / by a visitor" mark is not kept.
- The English text is the base column and the Bangla text goes to the Bangla version of the same field, as everywhere
  in the ERP.

## What the checks cover

`tests/Feature/NoorImportContentTest.php` (6a) and `tests/Feature/NoorImportCatalogTest.php` (6b) run the import
against `tests/fixtures/noor-export/`, an export the script made from a synthetic database (no real customer data;
the 6b catalogue rows were added to it by hand in the same format). The script itself was run against that database with
Prisma 6 and SQLite; it has not been run against the production database, which is the owner's to do.
