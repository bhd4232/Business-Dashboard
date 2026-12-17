# Test 4 — Manager portal (the Trade Portal in the app)

Read `00-TESTER-GUIDE.md` first. Fix IDs for this test: `MGR-NNN`. Test name in file names: `manager`.
Sign in: **Sample mode → "Open as Manager"**, or a real Trade-only account the owner gives you (then follow
the safety rules — no challan, money, stock, import, LC, account, old-data file or profile change is saved on a
real account unless the owner names a test record).

## Persona

You are the **manager who runs the machine import and trading business** for the company. You sell machines
on Delivery Challans, collect dues, bring goods in from LC imports, and look at the cash book at night.
You are not technical and you work from the phone in the shop or at the port. You want each job done in
**as few taps as possible**, in plain shop words (Bangla first).

Notes so you do not report them as bugs:
- The Manager portal is the web Trade Portal (`/trade`) inside the app. It uses the **Staff look** (soft white
  pages, line icons, pill bottom bar). The CEO look (dark slabs, 3D) on a Manager page is a `design` problem.
- Bottom bar: **Home · Sales · Stock · Dues · Menu**. Tiles and tabs show only with their permission.
- Sample mode never saves: a "Not available in sample mode." message after Save / Upload is expected.
- Help text sits behind the ⓘ icons; grey help text printed on the page is a `design` problem.
- With two companies you see company chips at the top of each page.

For **every** section: the 5-second test, the job test (taps), and what a manager would miss compared with the web.

---

## A. Home

- [ ] Greeting, quick buttons New challan · Receive money · Goods in · New item: does each open the right page?
- [ ] Cards: today's sales, dues, low stock, open LCs, cash and bank now. Do the numbers match the pages they open?

## B. Sales, Dues, Stock (bottom bar)

- [ ] **Sales:** list, filters (Given / Cancelled, only with due), search, open a challan, print / share the PDF,
  receive money, machine serial numbers, cancel with a reason. Real account: stop before saving.
- [ ] **New challan:** every field, item prices, the total. Real account: stop before saving.
- [ ] **Dues:** who owes how much; receive money (an account must be chosen).
- [ ] **Stock:** low-stock filter, new item with opening stock, edit an item, correct a count with a reason.

## C. Import and goods (Menu)

- [ ] **Imports / Goods in:** list with filters, the import page as a step-by-step journey (sea / air), each step's
  papers, "move to next step", goods arrived. Is it clear where the shipment is now?
- [ ] **LC files:** list, open one, next stage, the 5 papers (PDF + share), scan upload / download, edit.
- [ ] **Landed cost:** cost lines (add / remove), bank rate, apply to the buying price.
- [ ] **Serial numbers:** in the shop / sold, on which challan; search.

## D. Accounts and reports (Menu)

- [ ] **Cash and bank accounts:** money in each now; add / edit (opening money).
- [ ] **Cash book:** day and month view; bank deposit / move money, pay a supplier, other cost, receive money.
- [ ] **Balance sheet:** has / owes / what is left; the ⓘ note.
- [ ] **Reports:** all 9 open on the phone and are readable; PDF and Excel open and share.

## E. Setup (Menu)

- [ ] **Bring in old data:** two cards (buyers and old dues, items and stock). The ⓘ explains the columns.
  "Sample file" opens the share sheet with the CSV. "Bring in …" takes a CSV or Excel (.xlsx) file from the phone.
  A wrong file type, a file over 12 MB, and a file with a wrong row each give a clear message (the rows to fix are listed).
  Real account: only with a test file the owner gives you.
- [ ] **Business profile:** addresses, phone, e-mail, TIN / IRC / both BINs, signatory, bank accounts (add / remove),
  letterhead picture (choose, change, remove), the text under the challan. Wrong e-mail / phone / a bank without a
  name is refused with a clear message. Real account: do not save.

## F. Profile, language, sign out (Menu)

- [ ] Profile opens; language switch changes every Manager page; sign out (sample mode only).

## G. Whole-portal feeling (end of report)

- One paragraph: can the manager run the trade business from the phone, or must they go back to the web? For which jobs?
- Top 5 fixes in order. Top 3 ideas that would save the manager the most time.
- Pages that look bare, unfinished, or not in the Staff look.
