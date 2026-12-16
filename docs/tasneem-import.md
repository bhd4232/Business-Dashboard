# Moving the Tasneem Knit website's data into the ERP (`tasneem:import`, step 2b)

Website-admin move, step 2b of [`website-admin-move/PLAN.md`](website-admin-move/PLAN.md). The command brings what the
Tasneem Knit website (tasneemknitindustry.com, repo `bhd4232/tasneemknittingweb`) holds — its database **and** the
content its public pages read from the code — into the ERP company **Tasneem Knit Industry**, safely and as often as
needed. Every field goes where [`website-admin-move/tasneem-mapping.md`](website-admin-move/tasneem-mapping.md) says.
It is built exactly like the Noor Solar import ([`noor-solar-import.md`](noor-solar-import.md)) and shares its pieces.

Nothing here touches the old website or its database: the export only reads.

## 1. Export from the website

On the website's server, from the project folder (branch `feature/erp-backend`, format described in the website repo's
`docs/erp-export-format.md`):

```bash
npx tsx scripts/export-for-erp.ts --out=erp-export                  # tables + code content + files
npx tsx scripts/export-for-erp.ts --out=erp-export --with-accounts  # + customers' password hashes
```

The folder holds `tasneem-export.json` and `files/` (every picture, video and document the rows and the code content
point to). The script lists the files it could not find (`missingFiles`). Keep the folder private (customers' names,
phones, quotation messages) and delete it from both servers when the move is finished. `--with-accounts` only in the
run that moves the accounts.

## 2. Dry run on the ERP

```bash
php artisan tasneem:import /path/to/erp-export --company=tasneem-knit
```

`--company` is the company's id or slug. Without `--apply` **nothing is written**: the very same steps run inside a
database transaction that is rolled back, no file is copied and the website is told nothing. The command prints a
table (would be created / already here / waiting for your confirmation / skipped / failed), how many files would be
copied, and notes per part.

`--only=blog --only=project` limits a run to some parts. The parts, in the order they run: `category`, `product`,
`blog`, `project`, `testimonial`, `case_study`, `team`, `faq`, `redirect`, `portal`, `company`, `quote`, `account`,
`affiliate`. A product needs its category, a project its category and a quote request its machine imported first (in
the same run or an earlier one), or it comes in without that link and the notes say so.

## 3. Say yes in the review file

The dry run writes `tasneem-import-review.json` next to the export (`--review=` writes it elsewhere). It lists every row
that waits for the owner:

- **Built-in sample content**: the gallery seed (`gallerySeed`, project ids `gallery-1` …), the built-in verified
  reviews (`staticVerifiedReviews`, stock portraits and made-up phone numbers) and the FAQs of `faq.items` (they only
  filled the old admin's local screen and never reached the public site).
- **Closed quotation requests**: whether the website's `closed` means won or lost is an open owner question (mapping,
  question 3), so nothing is guessed.

```json
{
  "project": { "gallery-1": { "label": "Double Jersey … (shown on the old site; built-in gallery seed)", "confirm": false } },
  "quote": { "TK-QUOTE-1A2B3C4D5E6F": { "label": "TK-QUOTE-… — Name, Company, …", "confirm": false, "status": null } }
}
```

Set `"confirm": true` on each row to import; for a closed request also `"status": "won"` or `"lost"` (confirmed
without one, it still waits). `"*": true` (or `"*": {"confirm": true, "status": "lost"}`) answers every row of a kind.

## 4. Apply

```bash
php artisan tasneem:import /path/to/erp-export --company=tasneem-knit --apply --confirm=/path/to/erp-export/tasneem-import-review.json
# the run that moves the accounts as well:
php artisan tasneem:import /path/to/erp-export --company=tasneem-knit --apply --confirm=… --with-accounts
```

A real run copies the files into the company's public storage, creates the records and tells the connected website
once at the end (the website webhook is muted while it runs).

## 5. Running it again

Safe at any time. Every imported row is remembered in `import_records` under the source `tasneem-knit` (the Noor Solar
import uses `noor-solar`; the two never see each other's rows), so a second run creates nothing twice, never
overwrites what staff edited and never brings back what staff put in Trash. Confirm more rows and run again to add
them.

## Rules the import follows

- **Database and code content.** The public pages merged database rows with content in the code; the export carries
  both and the import takes both: machines (`Machine` + `staticMachines`), categories (`Category` +
  `staticCategories`), blog (`BlogPost` + `staticBlogPosts`), verified reviews (`VerifiedReview` over
  `staticVerifiedReviews`), gallery (`GalleryItem` + `gallerySeed`), FAQ, team, company facts and redirects.
- **Something already here is kept as it is** (found by address / slug, by name for a category, by SKU = the old
  `erpItemCode` for a product, by `external_reference` for a quote request; Trash counts) and reported.
- **Files:** a path of the old website (`/uploads/…`, `/images/…`, `/product-image/…`, or a full
  `https://tasneemknitindustry.com/…` link) is copied from the export into the company's public storage; another web
  address (Unsplash, YouTube, Google Drive) stays an address; a path the export lacks is listed and left empty.
- **One bad row never stops the others** (its own savepoint): it is counted as failed and explained, and the command
  ends with a failure code.
- **Categories:** remembered by their address. The old *typical gauge* is the key fact, the *common applications* the
  tags, the tagline comes too (each with Bangla). Parent and child, one level: the code category names its parent, a
  database category gets it from the machines (`mainCategory` above `subCategory`). Only a category made by the import
  gets a parent. A picture `icon` becomes the category picture, a text icon stays the icon.
- **Machines → products:** the old id is the address (old links keep working); `erpItemCode` the SKU (when free).
  Manufacturer, machine type, cylinder diameter, gauge, feeders, systems, speed, fabric type, production capacity,
  application (one item per line), power, dimensions, weight, origin and warranty become **specification rows** with
  the fixed labels of `MachineSpecLabels`, in that order, with their Bangla values; an empty column gets no row.
  Features are added to the description as a list (English and Bangla). Pictures: `images`, then the gallery pictures
  not already in it, the gallery's primary one first; alt texts and `ogImage` are not kept (owner question 6).
  **Price:** one price, list and sale price; without a price `show_price` is off (owner question 4 may change this).
  **Availability:** in-stock / contact-for-availability / out-of-stock → the pinned labels In stock / On request / Out
  of stock (unknown → On request, listed). `stockQuantity` becomes an **opening stock movement** in the main warehouse.
  Draft → inactive. A product the website had pushed to the ERP (same SKU) is not changed, except that it gets the
  machine's specification rows **when it has none** (the new website filters on them); this is noted.
- **Blog:** remembered by the English address. A post without its own cover takes the one the website showed
  (`blogCovers`); a generated title card (`/blog-cover/…`) is a page, so the cover stays empty. Tags become the comma
  list. The Bangla address and the blog category are not kept (owner question 7, counted). Pictures inside the text
  keep their old address; posts that point to `/uploads/…` are listed (those files are served by the old site only).
- **Gallery → projects:** picture or video (a video file is copied, a YouTube / Drive link stays a link, the thumbnail
  is the still picture); installed date, related category and the published switch come along. Seed items wait for
  the owner; a seed item that was never shown (the gallery table had rows) is skipped.
- **Reviews → testimonials** written by a visitor: approved = shown, pending = switched off; rejected ones are not
  imported (counted). The old site took reviews from visitors, so the Next.js row's *Reviews from visitors* switch
  (`guest_reviews_enabled`) is turned on once when it is off (never again after staff turn it off).
- **Verified reviews → case studies:** a built-in one is the base and an *approved* database row with the same address
  lays its non-empty fields over it, as on the website; built-in ones wait for the owner and come in approved. A
  database-only one keeps its status. The built-in story sections become one story; metrics, specification list,
  audio note and phone numbers have no field and are listed.
- **Team:** `managementTeam` in the website's order; an empty name stays empty (the website shows the role only).
- **FAQ:** the /faq page's questions (dictionary q1… in English and Bangla, then the extra items) come in directly;
  `faq.items` wait for the owner; a duplicate question is skipped.
- **Redirects:** the 301s of the website's code come in active and permanent; the old admin's `RedirectRule` rows were
  never applied by the website and come in **switched off**. A destination that is neither a path nor a web address
  is listed and skipped. The ERP keeps the path; the website adds `/en` and `/bn` itself.
- **Portal:** `PortalSettings` fill the empty portal fields of the Next.js site row; `PortalRequest` rows become
  guest-post requests with status and staff notes (counted as `portal_request`).
- **Company facts** (`companyInfo`) fill **only empty fields** of the Next.js site row, and a field filled once is not
  filled again after staff clear it: registered name, tagline, address (+ Bangla), hours, phone, WhatsApp, e-mail, the
  phone lines, the second e-mail, the three offices (head office, China sourcing office, showroom, with Bangla),
  registration numbers (BIN, e-TIN, trade licence, IRC, DCCI, BKOA with validity and certificate link), Facebook and
  LinkedIn, the map link, embed link and coordinates. Not imported, listed: the company name (the ERP company keeps its
  own), the owner (the founder is in the team), Trustpilot (owner question 5), the registered address and the other
  facts the ERP has no field for.
- **Quote requests → CRM leads** (source *Website*): the `TK-QUOTE-…` id is the `external_reference` (the website's
  "track my quote" keeps working), the ERP gives its own `Q-` number, the machine is one request item (linked to the
  product when it was imported), the form's other answers are the request details with the form's labels (Machine
  Type, Gauge, Cylinder Diameter, Feeders, Production Target, Preferred Brand, Delivery Requirement), the staff notes a
  history line, the date is kept. new / contacted / quoted keep their name; **closed waits for the owner** (see 3). A
  request still *new* goes on Needs attention with its real age. **A request the website had already sent to the ERP**
  is kept (its status untouched); only its empty company, details and items are filled.
- **Customer accounts** only with `--with-accounts` (and an export made with it). The owner has not decided how
  accounts work on the new site (e-mail accounts that staff approve, or the ERP's phone accounts — mapping question 1),
  so **only accounts the old site had approved and whose e-mail was verified** are imported; pending, rejected and
  unverified accounts are listed. As in the Noor import: a phone number is required (e-mail-only accounts are listed),
  the old bcrypt hash keeps the old password working, a phone or e-mail that already belongs to a customer here is not
  taken over. Company → business name, address + district → address; staff notes have no field (counted).
- **Affiliates** are not imported until the owner decides (counted as skipped).

## What the checks cover

`tests/Feature/TasneemImportTest.php` runs the import against `tests/fixtures/tasneem-export/`, a small export written
by hand in the format of the website's script (no real customer data; `make` it again from the description above if
the format changes): dry run writes nothing and gives the same numbers as the real run, the website told once, every
part's mapping, the review / confirm flow (samples and closed requests), what is already here, re-runs, a bad row, a
file entry outside the folder, `--only`, a wrong export, company isolation and the command.
