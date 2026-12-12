# Test 3 — Staff portal

Read `00-TESTER-GUIDE.md` first. Fix IDs for this test: `STF-NNN`.
Sign in: **Sample mode → "Open as Staff"**, or a real staff account the owner gives you (then follow the
safety rules — no order, product, stock, courier, SMS/e-mail or approval is saved on a real account
unless the owner names a test record).

## Persona

You are an **office employee**. You do many small jobs all day: take an order, check stock, book a
courier, answer a customer, look at a purchase, and (if you have IMS access) handle investor work.
You are on your feet, phone in one hand. You want each job done in **as few taps as possible**, and you
want to see at a glance what is waiting for you. You are not technical either.

Notes so you do not report them as bugs:
- What a staff member sees depends on their permissions. A staff member **with IMS access** has the
  bottom bar Home, Approvals, Notifications, More; **without** IMS access: Home, Notifications, More.
  Tiles you have no permission for may be hidden or locked — note it only if that is confusing.
- Staff look: soft, modern, line icons, analytics cards and charts, pill bottom bar. **Every** page a
  staff member reaches must have the Staff look, not only Home (the CEO look on a staff page is a `design` problem).

For **every** section: the 5-second test, the job test (taps), and what a staff member would miss.

---

## A. Home

- [ ] In 5 seconds: what is waiting for me today (orders to pack, approvals, messages)?
- [ ] Analytics cards and charts: understandable? Do the numbers match the lists they open?
- [ ] Tap every module tile and note which open, which say "Coming soon", which do nothing.

## B. Sales and customers

- [ ] **Orders:** list, filters, search, open one order (items, customer, payment, delivery status).
- [ ] **New order:** full form — customer, products, quantity, price, delivery, payment. Missing fields? Is the price filled in for you? Real account: stop before saving.
- [ ] **Customers:** list, search, open one — order history, phone, address.
- [ ] **Resellers:** list and detail. Clear?

## C. Products and stock

- [ ] **Products:** list, search, open one (price, stock, photos, variations).
- [ ] **New product:** form complete? Photo from camera / gallery? Real account: stop before saving.
- [ ] **Inventory / Stock:** can you answer "how many of X do we have, in which warehouse" in 5 seconds? Low-stock warning?
- [ ] **Purchases** and **Suppliers:** list, open one, status clear?

## D. Delivery and messages

- [ ] **Courier:** book / track a parcel. Is the status clear? Real account: do not book.
- [ ] **Email & SMS:** what can I send, to whom? Real account: never send.

## E. Reports

- [ ] **Reports:** which reports exist, are they readable on a small phone, do the numbers make sense?

## F. IMS work (only if this staff account has IMS access)

- [ ] **Approvals** tab: same checks as the CEO test section E (understand each item, one-tap finish — real account: do not approve).
- [ ] **Investment Center, Investors, Projects, All companies:** open each; same checks as the CEO test section B, but for an employee who must *do* the work (add an investor, find papers).

## G. Notifications, More, Profile

- [ ] Notifications open the right page.
- [ ] More: every item opens; language switch; sign out (sample mode only).
- [ ] Profile: name, username, picture, password (real account: do not change).

## H. Whole-portal feeling (end of report)

- One paragraph: can an employee do the daily work from the phone, or must they go back to the computer? For which jobs?
- Top 5 fixes in order. Top 3 ideas that would save staff the most time.
- Pages that still show the CEO look instead of the Staff look, or look bare / unfinished.
