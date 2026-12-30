# Investor Google Sheet sync — setup and rules

Owner request and decisions, 2026-12-30. Code: `app/Services/Investment/InvestorSheetSyncService.php`, `app/Ims/Sheets/GoogleSheetsClient.php`, page `app/Filament/Pages/InvestorSheetSyncSettings.php` (Investments → Google Sheet sync), command `investments:sync-sheets` (every 10 minutes).

## Owner decisions (2026-12-30)

1. The sheet is connected with a **Google service account** (the sheet stays private, shared only with the service account's e-mail). Not with a public link.
2. A **new row makes the investor at once** — no review step. The sheet is written carefully; a mistake is corrected in the sheet.
3. **A correction in the sheet corrects the ERP** (name, phone, NID, address, nominee, bank account …).
4. The sheet holds the **investor's details and their investment amount and group**.

## What the sync does — and does not do

- New row → investor (NID / passport, name and phone are required, as for the file import), the bank block as an **approved payment account**, and — when the row has a group and an amount — the **group deposit**, through the same `InvestorGroupService::addMember` the group page uses (voucher, KYC "pending" rule and all).
- Changed row → the investor's fields are corrected; a new bank account number becomes the account payments go to. An empty cell never clears what the ERP has. An unchanged row is not applied again, so a correction made in the ERP stays.
- The investor is found by NID, else by phone (a corrected NID still finds them).
- **Money already booked is never changed from the sheet** (vouchers, settled profit and payouts depend on it). A deposit amount that differs from the ERP, or new money for a group that is already **running**, is listed under "Rows that need attention" to be fixed on the group page. New money from the sheet joins only an **open** group.
- **When in doubt the sync changes nothing and lists the row** (added before the first release, 2026-12-30):
  - A new deposit is not booked when the ERP already has money of that investor that no row of the sheet shows (a group written wrongly and then corrected, or money entered in the ERP before). Check it on the group page. For a wrong group: remove the wrong deposit there, and the next sync books the right one.
  - A deposit removed in the ERP is not added again with the same amount.
  - Each investor needs their **own phone number** (the ERP does not allow two investors on one phone): a row whose phone belongs to someone with another name or NID changes nothing. The same for a mistyped NID that belongs to someone else.
  - NID and phone both changed at once would look like a new person; change one at a time.
  - The same person twice for one group on a tab: only the first row is money.
  - Two runs never overlap ("Sync now" while the 10-minute run is working says so).
- An assigned channel partner is not changed from the sheet (it needs a reason and a Super Admin).
- Nothing is deleted because a row is gone. The ERP never writes to the sheet (read-only scope).
- The deposits and approved bank accounts are recorded under the person who saved the settings.

## Setting it up (once)

**The file must be a real Google Sheet.** An uploaded Excel file opened in Google Sheets (it shows **.XLSX** beside the name) cannot be read: use **File → Save as Google Sheets**, share the new file and paste its link. From then on the team writes in the new file.

1. Google Cloud console → make a project → **APIs & Services → Enable APIs → Google Sheets API → Enable**.
2. **IAM & Admin → Service accounts → Create service account** (no roles needed) → open it → **Keys → Add key → JSON** → a `.json` file downloads.
3. In the ERP: **Investments → Google Sheet sync**: paste the sheet link, paste the whole `.json` file into "Service account key", pick the payment method, Save.
4. The page shows the service account's e-mail. In Google Sheets: **Share** the sheet with that e-mail as **Viewer**.
5. Press **Test connection**, then **Sync now**. Turn on "Sync this sheet every 10 minutes".

## The sheet's columns

The same column names as the file import (`config/investor_import.php`, English or Bangla, e.g. `ইনভেস্টরদের নাম`, `পিতার নাম`, `ফোন নাম্বার`, `NID/Passport`, `বিনিয়োগ (৳)`, `A/C Name`, `Bank`, `Branch`, `A/C Number`, `Routing`), plus:

- `Group` / `গ্রুপ` — the group code as in the ERP (e.g. `G1`). Or name the tab on the settings page and pick its group, when a whole tab is one group.
- `Date` / `তারিখ` / `বিনিয়োগের তারিখ` — the day the money came in (today when empty).

One person in two groups is two rows (same NID, different group): one investor, two deposits.
