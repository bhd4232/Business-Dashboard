# Test 5 — Release check after the fine-tune of 2026-12-16

Owner request (2026-12-16): after the fine-tune is on `main`, a local agent with the phone on ADB
installs the newest build and checks the fixed points below **on the real accounts** the owner
gives in the chat. The agent **only reports bugs**. If nothing is wrong, it writes nothing and
pushes nothing.

Read `00-TESTER-GUIDE.md` §2 (open the app) and §3 (safety) first. This file changes two safety
rules for this run only — see "Allowed in this run".

---

## 0. Get the newest build onto the phone

```powershell
cd D:\Projects\code\Business-Dashboard-main
git checkout main
git pull origin main
cd ims-app
.\gradlew.bat assembleDebug
adb install -r app\build\outputs\apk\debug\app-debug.apk
adb shell monkey -p com.zamzamint.app 1
```

If the build fails, that is bug #1: copy the last 30 lines of the Gradle error into the report and stop.

## Allowed in this run (owner, 2026-12-16)

- **One feed post** (check A) and **one blog post** (check B) may be saved. Write them so nobody
  mistakes them for real news: title `TEST — please ignore (2026-12-16)`, text `Release check, will be removed.`
- **A feed post sends a notification to every investor of the company it is posted as.** Before
  pressing **Post**, ask the owner in the chat: "Post the test to <company> now? Its <N> investors get a
  notification." Post only after a yes.
- After check B, delete the test blog post in the app (type its name, it goes to Trash). Tell the owner
  the feed test post must be deleted on the website (the app does not delete feed posts).
- Everything else in §3 of the guide still holds: never approve, pay, confirm, settle, send money, or
  change a password or setting.

---

## Checks

Do each check, then go on. Note only what is **wrong**.

### A. CEO Feed post reaches the investor portal

1. Sign in as the CEO / Executive account. Home → More work → **Feed** → round **+**.
2. Look under the company name at the top of "Create post": it must say how many investors will see it
   ("Investors who will see it: N"). Tap the company name: every company in the list shows its own number;
   the company with the most investors is first and is picked at the start.
   - Bug if: no number, the number is 0 for the company your investors are in, or the list is in another order.
3. With the owner's yes (see above), write the test post and press **Post**.
4. Sign out. Sign in as the **investor** account the owner gave. Home → **Feed**.
   - Bug if: the test post is not there within a minute (pull down / reopen the page once).
5. Also open the investor website portal (`/investor` → Feed) in the phone's browser, if the owner gave its address.
   - Bug if: the post is missing there.

### B. Website blog post is published and listed

1. Sign in as the CEO again. Home → **Website** → pick one website at the top (note which).
2. Open **Blog posts** → **+ Add**.
   - Bug if: the form asks again "which company / website" (it must use the one picked at the top).
3. Fill title and text, turn **Published** on, press **Save**.
4. Go back to the Blog posts list.
   - Bug if: the new post is not under **Latest** at the top of the list.
5. Open the website you picked in the phone's browser → its Blog page.
   - Bug if: the post is not on the website after 2 minutes and one reload.
6. Make a second blog post with **Published** off → Save.
   - Bug if: no message saying it was saved as a draft, or the list does not mark it "Draft · not on the website".
7. Delete both test blog posts (type the name).

### C. One press of Back

On at least 10 pages (Approvals, Notifications, Investment → Investors → one investor, Warehouse → one import,
Website → Blog posts → one post, E-mail, Orders, Stock, Profile, investor Feed):

1. Open the page. Tap into a search box or text field, type a letter, close the keyboard.
2. Press the phone's **Back** button once (the navigation bar, not the arrow in the app). Use
   `adb shell input keyevent 4` too.
   - Bug if: the page stays (or reloads) and only a second Back leaves it. Write the page name.
3. With the keyboard open, one Back must only close the keyboard (that is correct, not a bug).

### D. Duplicate questions and repeated loading

1. Website → pick a website → open **Products → New product**, **Website settings**, **Staff sheets → New**.
   - Bug if: any of them asks for the company / website again.
2. In 3 list pages with a search box (Orders, Stock, Website → Blog posts), type a word quickly.
   - Bug if: the list flashes a full-screen spinner on every letter, or the phone stutters.
   - Note any page that takes more than 3 seconds to open on Wi-Fi (write the page and the seconds).
3. Open the same page 3 times in a row (back and forth).
   - Bug if: it shows a full-screen spinner every time instead of the list at once.

### E. Investor side quick pass

Sign in as the investor. Open Home, Analytics, Projects, Activity, Settings, Feed, Notifications.
- Bug if: any page shows an error, stays loading, or Back needs two presses.

### F. Animations still there

The fine-tune was meant to keep every animation. While doing A–E, note it only if something that used to move
(page fade, tile press, bottom-bar pill, toast) no longer does.

---

## Writing the result

- **No bug found:** write nothing, push nothing. End with: `Release check 2026-12-16: no bugs found.`
- **Bugs found:**
  1. `ims-app-testing/reports/2026-12-16-release-check.md` — a short list: check letter, page, what was wrong,
     screenshot path. No long logs, no list of files you opened.
  2. One file per bug in `ims-app-testing/fixes/open/`, named from `fixes/FIX-TEMPLATE.md`, numbers going on from
     the highest in `fixes/` (on 2026-12-16: CEO-034, INV-013, STF-015, MGR none) — so the next are CEO-035, INV-014 …
  3. Screenshots (only of the bugs) in `ims-app-testing/reports/shots/2026-12-16-release-check/`.
  4. Never write a password, phone number, NID or e-mail of a real person in any file.
  5. Push to a **new branch**, never to `main` (Coolify deploys `main` on every push):
     ```powershell
     git checkout -b test-report/2026-12-16-release-check
     git add ims-app-testing/reports ims-app-testing/fixes/open
     git commit -m "Release check 2026-12-16: bug report"
     git push -u origin test-report/2026-12-16-release-check
     ```
  6. End with: `Report: ims-app-testing/reports/2026-12-16-release-check.md (branch test-report/2026-12-16-release-check)`.
