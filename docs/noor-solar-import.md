# Moving the Noor Solar website's data into the ERP (step 6)

The website keeps its content in its own database. This is how that content is brought into the ERP, safely and as
often as needed. **Step 6a** covers the short lists (testimonials, FAQ, figures, certificates, partners), projects
and the blog. **Step 6b** covers the catalogue: categories, products (with pictures, specification rows and
documents) and product reviews. **Step 6c** covers the customer accounts, the quotation requests (with their items,
history and files) and the website's own settings.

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

Add `--with-accounts` only in the run that moves the customer accounts: it also writes the customers'
**password hashes** (never an admin's: a row whose role is `admin` is not exported). Without that flag no password
data leaves the website.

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
`testimonial`, `faq`, `stat`, `certification`, `partner`, `project`, `blog`, `blog_comment`, `blog_subscriber`, `account`,
`quote_request`, `form_capture`, `contact_log` and `setting`.
They run in that order: a product needs its category imported first, and a request needs the products and the accounts it
points to (in the same run or an earlier one), or it comes in without those links and the notes say so.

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
  sample comes in as a draft. The post's **likes and views** come with it. A post the old site had **scheduled**
  (`SCHEDULED`) is published with its date: the ERP shows a published post from its date on, so it appears when the old
  site would have shown it.
- **Blog comments and subscribers (website main of 2026-12-01):** a comment keeps its author, company, text, likes, date
  and status (shown, waiting, hidden); a comment points at its article by the old id, else by the article's address; a
  comment of an article that is not here is counted, not imported; a reply is linked to the comment it answered, whatever
  the order of the rows. A subscriber keeps the e-mail (written in lower case), language and date; an address that is
  already here (even one staff unsubscribed) is left as it is; a bad address is skipped.
- **Projects:** `isPublished` becomes Active; one flagged as a sample comes in switched off. The old `gallery` and
  `clientLogo` have no field in the ERP: any project that holds one is listed in the notes so nothing is lost
  unseen.
- **Not moved from the staff app's tables (website main of 2026-12-01), and why:** `AdminUser` (staff accounts: as before,
  staff are the ERP's own users), `MobileSession` and `MobileDevice` (a phone's sign-in and its push token are sessions,
  not data; staff sign in to the ERP and the ERP has its own push devices), and `EmailThread`, `EmailMessage` and
  `MailboxCursor` (the staff app's own e-mail: the ERP has its own shared mailbox, which keeps its own mail). If the
  old threads hold mail that must be kept, say so: it needs a mailbox to put them in and is a separate piece of work.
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
  - **Availability:** `IN_STOCK`, `INCOMING`, `ON_REQUEST` and `OUT_OF_STOCK` become the ERP's "In stock", "Incoming",
    "On request" and "Out of stock" labels; any other value becomes "On request" and is listed. A product whose
    `websiteStockMode` is `AUTO` (the staff app's automatic mode: follow the real stock, "On request" when it is empty)
    becomes "Follow the stock, 'On request' when empty"; `MANUAL` and `PINNED` keep their label.
  - **Stock (staff app, website main of 2026-12-01):** `stockQty`, `stockUnit`, `lowStockAt` and `costPriceBdt` become the
    product's stock, unit, low-stock limit (*reorder level*) and buying price. The old stock ledger (`StockMovement`:
    IN, SALE, RETURN, ADJUST) becomes ERP stock movements (purchase, sale, return, adjustment) with their own dates, so
    the ERP's stock is what the old site counted; the customer, price and staff name of a row stay readable in the
    movement's note. A ledger that does not add up to the stock count (or a count with no ledger) gets one opening
    movement, or one negative adjustment, to close the gap, and the notes list it. **A product that was already here is
    never touched**, its stock included. An export from before these columns still imports (no stock, as before).
  - **Minimum order:** the old text (`moq`, `moqBn`) is kept **word for word** as the product's *Minimum order (text
    for the website)* in both languages, and the website prints it. The number the cart enforces is read from it only
    when it is a plain quantity ("10 pcs", "Min. 5 sets", "১০ পিস", "10-50 pcs" reads as 10). Anything else ("31 pcs
    (1 Pallet)", "1 container (400 pcs)") leaves the number empty (nothing is guessed) and is listed: set the number by
    hand if the cart must enforce a minimum.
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
- **Customer accounts** (only when the export was made with `--with-accounts`; otherwise nobody is moved and the notes
  say so):
  - A customer comes in as an ERP customer (source *Website*) who signs in with **the password they used on the old
    site**. The old bcrypt hash is kept as it is; only its spelling changes (`$2a$` / `$2b$` become `$2y$`, the one PHP
    accepts for the same algorithm). A hash that is not bcrypt is not imported.
  - **The ERP's rule stays: a phone number is required.** An account with only an e-mail address is **not imported**
    and is listed with name and e-mail, so you can decide. That person registers again with a phone; their old
    requests still come in (without the link to an account).
  - **A phone that already belongs to a customer here** (a CRM record, a past buyer, one in Trash) is **not taken
    over**: the old site never proved the phone, and adopting the record would show that customer's orders to whoever
    typed the number. That person signs in on the new site with a code sent to the phone. The same goes for an e-mail
    address already used by a customer.
  - Company name goes to *Business name*; the district (the only place the old account knew) goes to *Address*. An
    admin row (`role` "admin") is never a customer.
- **Quotation requests** become CRM leads (source *Website*) under **the same number the buyer was given**
  (`Q-2026-000123`; the next request the new site receives is numbered after the highest imported one). They keep
  name, phone, e-mail, company, place, quantity text, message, the page and campaign, and the date.
  - **Status:** `CLOSED` becomes **lost**; `SPAM` goes to **Trash** (as lost, restorable); the others keep their name.
  - **Items:** the buyer's lines with the product linked when it was imported; a request from before items existed
    becomes one item from its product. The staff's old unit prices have no field on a request item, so they are written
    once into the request's history.
  - **History:** the internal note, and every old line of the timeline (status changes, notes, e-mails, quotation
    sent, files, assignments, the customer's acceptance) with its date and who did it. The lines of the old ERP sync
    (`ERP_SYNC`, `ERP_TRACKING`) and the "submitted" line are not imported (counted).
  - **Outreach (staff app, website main of 2026-12-01):** the follow-up date becomes the lead's *Next follow-up* (a
    reminder that already went out is not sent again, one that is due is sent by the ERP as usual); the last contact (when
    and who), and the count of tries with no answer, become the lead's *Last contacted*, *Contacted by* and *Tries with no
    answer*. The staff app's own history lines (reached, no answer, follow-up set or cleared) become history lines of the
    right kind (call, message, meeting, note). The **contact log** (`ContactLog`) becomes history lines of the request it
    is about (channel, who was written to, the subject, whether it failed, who did it). An e-mail that was SENT is not
    copied (the request's history already has it); lines about customer accounts, affiliates, e-mail threads and unfinished
    forms are counted and listed. An export from before these columns still imports.
  - **Unfinished forms (staff app, website main of 2026-12-01):** the old `FormLead` rows (a form a visitor started and
    did not send) become CRM → *Unfinished forms* with their phone (written the ERP's way), e-mail, name, place, form,
    product (linked when it was imported), page, campaign, status and dates. A row the old staff turned into a request is
    linked to that request's lead. A row still "captured" stays so (the ERP moves it to "needs follow-up" after its 15
    minutes). A row older than 90 days that never became a request is **not imported** (the old site deletes those too).
    Contact-log lines about a form go to the lead it became, or into the form's own note.
  - **Files** (the buyer's file and the staff's quotation PDFs) are copied to the company's **private** storage, like a
    file sent through the new site.
  - **Needs attention:** a request still **new** is put on the list with its real age, so an old one shows as late; a
    request that was answered keeps when staff first answered (shown on the lead page). The notes say how many are
    waiting.
  - **A number already used here** (a test request, even one in Trash) is **not renumbered**: that request fails and
    the notes say so, because the customer holds the number in an e-mail. Remove the test requests (and empty their
    Trash) and run again.
  - **Not moved:** who a request was assigned to (the staff are not in the export; the history names them), the ERP
    sync fields and the old tracking status. Requests that carried a tracking number are listed.
- **The website's settings** (`site_config` and the other keys of its settings table) go into the company's **Next.js
  site row** in Storefront Settings (create the row first; if it is missing the notes say so):
  - **Only what is empty is filled; nothing staff already wrote is overwritten.** English and Bangla count one by one,
    so a Bangla text can be added next to an English text staff wrote. A field filled once is remembered: if staff clear
    it on purpose, a re-run does not fill it again. The notes list the fields that were already filled and kept.
  - What comes in: tagline, description (the search-engine text), address, opening hours, the hero headline, text and
    both buttons, the "how it works" heading and steps, the closing call to action, the about text (each with its
    Bangla text), the phone, WhatsApp number and e-mail, the four Google links, the nine business photos (copied into
    the company's storage; a picture the export lacks is listed), the social links (the old *twitter* is **X**; a link
    that is not a web address is listed) and the visitors-can-review switch (only ever turned **on**).
  - Only values stored in the database are read. **The phone lines "Sales Desk" and "Owner" were in the website's
    code, not its database**, so they are not imported: enter them under Website Content → Company details → Phone
    lines (the notes say so while that list is empty). A text longer than its field is cut and listed.
  - Not imported, listed in the notes: the printed phone forms (the ERP makes them), the FAQ inside `site_config` (the
    FAQ list is its own part), the old reply target in hours (set the *Reply target* in the messaging AI settings
    under Integrations if it should change: it also drives chat hand-overs), the affiliate keys (the feature is
    dropped) and any key the ERP has no field for.
- The English text is the base column and the Bangla text goes to the Bangla version of the same field, as everywhere
  in the ERP.

## What the checks cover

`tests/Feature/NoorImportContentTest.php` (6a) and `tests/Feature/NoorImportCatalogTest.php` (6b) run the import
against `tests/fixtures/noor-export/`, an export the script made from a synthetic database (no real customer data;
the 6b catalogue rows were added to it by hand in the same format). The script itself was run against that database with
Prisma 6 and SQLite; it has not been run against the production database, which is the owner's to do.
