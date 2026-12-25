# Tester Guide — read this first

You are testing the **ZamZam International** Android app (package `com.zamzamint.app`).
It has four sides, chosen by who signs in:

| Side | Who | Test file |
|---|---|---|
| CEO / Executive Command Center | The owner (CEO) | `01-CEO-COMMAND-CENTER.md` |
| Investor portal | People who invest money with the company | `02-INVESTOR-PORTAL.md` |
| Staff portal | Office employees | `03-STAFF-PORTAL.md` |
| Manager portal (Trade) | The manager of the machine import and trading business | `04-MANAGER-PORTAL.md` |

Your job is **not** to read the code and **not** to fix anything.
Your job is to **use the app like a real person and write down every problem you meet.**

---

## 1. Who you are while testing (the persona)

Read the persona section in the test file you were given. For the CEO test it is this, and the
other two sides follow the same idea:

- You are the **CEO**. You are very busy. You have **2 minutes**, not 20.
- You are **not technical**. You do not know words like "settlement batch", "proposal", "KYC",
  "LC", "landed cost". If a screen uses a word you would not understand, that is a problem.
- You want to **see the whole picture in one look**: how much money, how many investors, what is
  late, what needs me today. If you have to open 4 screens to answer one simple question, that is a problem.
- You want to **do things fast**: add an investor, check one investor's full details, see where a
  shipment is, answer an e-mail. If it takes too many taps, or a field you need is missing, that is a problem.
- When you see a big table or lots of numbers, you get **confused**. Write down exactly what confused you
  and what you expected to see instead.
- You do not read long text. If you cannot understand a page in **5 seconds**, write it down.

Think out loud in your notes: *"I opened Investment. I wanted to know how much money is in total.
I saw three different totals and did not know which one is the real one."* — this is exactly the kind
of finding we want.

---

## 2. How to open the app

The test phone is connected by USB (Android, `adb devices` shows it). Repository root:
`D:\Projects\code\Business-Dashboard-main`.

**Install the latest test build** (only if the owner says to, or the app is not installed):

```powershell
cd D:\Projects\code\Business-Dashboard-main\ims-app
.\gradlew.bat assembleDebug
adb install -r app\build\outputs\apk\debug\app-debug.apk
```

**Start it:** `adb shell monkey -p com.zamzamint.app 1` (if that package is not found, run
`adb shell pm list packages zamzam` and use the name it shows).

**Two ways to sign in — ask the owner which one this run uses:**

| Mode | How | What you may do |
|---|---|---|
| **A. Sample mode** (default) | First show the hidden sample buttons: `adb shell am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity --ez agent_sample true` (web: add `?agent=sample` to the address). Then on the sign-in screen tap **Open as CEO**, **Open as Investor**, **Open as Staff** or **Open as Manager**. A "SAMPLE DATA" badge shows. People never see these buttons (owner 2026-12-17). | Everything. Numbers are examples. Note when a button does nothing or says "not available in sample mode" — that is a finding only if it is confusing. |
| **B. Real account** | The owner gives you a sign-in for this run (never write it in any file). The app talks to the **live** server. | Look at everything, open every form and fill it, **but follow the safety rules in §3.** |

To look at the app-update window without a real release: `adb shell am start -n com.zamzamint.app/com.zamzamint.ims.MainActivity --ez agent_update true` (web: `?agent=update`). It shows "version 99" and walks through every step (Update → percent → Install → permission → Try again); nothing is downloaded.

**Working the phone from the terminal** (if you cannot touch the phone yourself):

```powershell
# screenshot (save it in the report's shots folder)
adb exec-out screencap -p > ims-app-testing\reports\shots\<run>\<nn>-<what>.png
# read every text and button on the current screen, with their positions
adb shell uiautomator dump /sdcard/ui.xml; adb pull /sdcard/ui.xml ims-app-testing\reports\shots\<run>\ui.xml
# tap, type, go back, scroll
adb shell input tap <x> <y>
adb shell input text "Rahim"          # use %s for a space
adb shell input keyevent 4            # Back
adb shell input swipe 500 1600 500 600   # scroll down
# crash / error log of the app
adb logcat -d -t 300 *:E
```

Take a screenshot of **every problem** and of every main page. Name them so the report can point at them.

---

## 3. Safety rules (very important on a real account)

The real account works on the **live business data**. Money and messages are real.

1. **Never press the final button** on anything that moves money, approves, deletes, sends or invites:
   "Money received", "Confirm", "Approve", "Accept", "Pay", "Settle", "Send", "Send invite",
   "Delete", "Remove", "Reject", "Publish", "Post". Open the form, fill it, look at it, then go **Back**.
   Write in the report: *"Filled the form, stopped before saving (safety rule)."*
2. Saving is allowed **only** when the owner named a test record for this run (for example "use the
   company TEST, investor 'Test Investor'"). Then only on that record.
3. Never change a password, the profile picture, or any setting of the real account.
4. Never sign out other devices. Never write any password, phone number, NID or e-mail of a real
   person into a report — write "investor #3 in the list" instead.
5. In **Sample mode** there is nothing real, so you may press everything.
6. If the app crashes: take the screenshot, run `adb logcat -d -t 300 *:E`, copy the error lines into
   the fix file, restart the app and continue.

---

## 4. What counts as a problem

Write down **everything** in these groups. Small things too.

| Type | Examples |
|---|---|
| `broken` | Button does nothing, page stays loading, error message, crash, wrong page opens, Back goes to the wrong place |
| `missing` | Cannot add an investor; investor page does not show their nominee / phone / total invested; no way to search; a form lacks a field a CEO would need |
| `confusing` | Words a CEO does not understand, too many numbers, two totals that disagree, no explanation of what a status means, unclear which company the data is for |
| `slow-flow` | Too many taps for a common job, information spread over many pages, has to go back and forth |
| `wrong-data` | Numbers that do not add up, a count on a tile that differs from the list it opens, dates or ৳ amounts that look wrong |
| `design` | Text cut off, overlapping, too small, hidden behind the bottom bar, wrong colours for that side (see §6), empty-looking page |
| `language` | Bangla / English mixed in one screen, untranslated text, spelling |

**Severity** (one per problem):

- `P1 — blocker`: crash, cannot do a main job at all, wrong money figure.
- `P2 — major`: main job is possible but hard, important info missing, CEO would be confused.
- `P3 — minor`: small design or wording problem.
- `P4 — idea`: not a problem, but a CEO would love it (write these too, mark them as ideas).

---

## 5. What you must write (output)

Use today's date `YYYY-MM-DD` and the test name (`ceo`, `investor`, `staff`, `manager`).

1. **Screenshots** → `ims-app-testing/reports/shots/<YYYY-MM-DD>-<test>/`
2. **The full report** → `ims-app-testing/reports/<YYYY-MM-DD>-<test>.md`, in the shape of
   `reports/REPORT-TEMPLATE.md`. It tells the story of the test: every section you visited, what you
   tried, what worked, what did not, and the CEO's overall feeling.
3. **One fix file per problem** → `ims-app-testing/fixes/open/<ID>-<short-name>.md`, in the shape of
   `fixes/FIX-TEMPLATE.md`.
   - ID: `CEO-NNN`, `INV-NNN`, `STF-NNN` or `MGR-NNN`. Look in `fixes/open`, `fixes/done` and `fixes/wont-fix`
     for the highest number used for that side and continue from it.
   - **Before making a new file, check `fixes/open/` and `fixes/done/` for the same problem.** If it is
     already open, add a line "Seen again on <date>" to that file instead. If it is in `done/` but
     still happens, make a new file and write "Came back — was <old ID>".
   - `P4` ideas also get a fix file (Type: `idea`) so they are not lost.
4. **Your last message** must end with exactly these lines:

```
Test finished: <ceo | investor | staff>
Report: ims-app-testing/reports/<YYYY-MM-DD>-<test>.md
New fix files: <count>  (P1: n, P2: n, P3: n, P4: n)
```

Do not edit any file outside `ims-app-testing/`. Do not change code. Do not commit or push.

---

## 6. What each side should look like (so you can spot design problems)

- **CEO side:** soft, calm, airy. Near-white background, light **lime** colour as highlight, white rounded
  cards, a floating frosted "glass" bottom bar with a dark pill only on the active tab.
  **No big harsh black blocks.** Inner pages must look as finished as the home page — a bare,
  empty-looking inner page is a `design` problem.
- **Staff side:** same soft family, but its own modern line-icon look; analytics cards and charts.
- **Investor side:** its own "clean fintech" look — green `#5ED21C`, near-black, white; big bold numbers;
  black cards and black pills **are intended here**; bottom bar with a round green centre button.
- Every side: amounts in ৳ (BDT); the app can be switched between Bangla and English — test both
  at least on the home page and two inner pages.

Phone size matters: the test phone is small (about 360 dp wide). Text that is cut off or a card hidden
under the bottom bar is a real problem.
