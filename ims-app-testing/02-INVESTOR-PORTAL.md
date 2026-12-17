# Test 2 — Investor portal

Read `00-TESTER-GUIDE.md` first. Fix IDs for this test: `INV-NNN`.
Sign in: **Sample mode → "Open as Investor"**, or a real investor account the owner gives you
(then follow the safety rules — never send a request, payment, support message or KYC on a real account
unless the owner says so).

## Persona

You are an **investor**. You gave the company money (maybe in more than one project). You are not
technical and you are a little worried about your money. You open the app to answer, fast:
*"How much did I put in? How much profit did I get? When is the next payout? Is my money safe? Where are
my papers?"* You trust the app more when numbers are clear and match each other. Anything that looks
wrong with money makes you very nervous — write it as `P1` or `P2`.

Important rules of this side (so you do not report them as bugs):
- There is **one portal** for the investor. There is **no company switching** — projects of different
  businesses and investment groups all show inside the same portal.
- No public sign-up: the sign-in page says "Authorized staff & partners only".
- Look: "clean fintech" — green, near-black, white, big bold numbers, **black cards and black pills are
  intended**, bottom bar with a round green centre button (Transactions).

For **every** section: the 5-second test, the job test (taps), and what an investor would miss.

---

## A. Sign-in

- [ ] Sign-in page: field takes e-mail, phone or username. Is it clear what to type?
- [ ] "Sign in with SMS code" and "Forgot password" — open both, check the steps are clear (do not finish them on a real account unless the owner allows).
- [ ] Wrong password → is the error clear and polite?

## B. Home

- [ ] In 5 seconds: invested amount, current return, status, next payout. Clear?
- [ ] Do the numbers on Home match the numbers in Projects and Transactions?
- [ ] Every tile / card on Home (KYC, Agreements, Profit history, Documents, …) opens the right page.
- [ ] Unread notification count matches the Notifications page.

## C. Projects (bottom bar)

- [ ] List of my projects: name, amount, profit so far, status. Understandable?
- [ ] Open one project: progress ring, updates from the company, my papers, expected return, dates. What is missing?
- [ ] More than one currency? Is each amount clearly marked?

## D. Transactions (round green centre button) / Statement

- [ ] Every money movement: what, when, how much, in or out. Can a normal person read it?
- [ ] Filter / search by date or project? If not, is it needed?
- [ ] Download or share a statement (PDF)? If missing, write it.
- [ ] **Add payment** (tell the company you sent money): open the form, check fields (amount, method, date, receipt photo). Real account: stop before saving.

## E. Profit history and payouts

- [ ] Can you see every profit paid and the next one due, with dates?
- [ ] Is it clear **why** a profit amount is what it is?

## F. Notifications

- [ ] Each notification makes sense and opens the right page.

## G. More → every item

Open each one: **Profile & password, Feed, Requests (and New request), KYC, Agreements, Support (new
message, thread), My businesses, My details, Documents, Profit history, Language, Sign out.**

- [ ] **Feed:** company posts with photos — do photos load, is it readable?
- [ ] **Requests / New request:** what kinds of requests can I make (withdraw, change bank, …)? Form clear? Real account: do not send.
- [ ] **KYC:** document scanner opens? Steps clear? Status clear (pending / approved / rejected and why)? Real account: do not submit.
- [ ] **Agreements:** can I read my agreement? Accept button clear? Real account: do not accept.
- [ ] **Support:** start a message, read a thread. Real account: do not send.
- [ ] **My details:** my info, masked ID, nominee(s). Nominees are view-only in the app — is it clear where to change them?
- [ ] **My businesses:** what is this page for? Clear to an investor?
- [ ] **Documents:** find my agreement / receipts quickly.
- [ ] **Profile:** picture, password (real account: do not change).
- [ ] Language Bangla ↔ English on Home + 2 inner pages.

## H. Whole-portal feeling (end of report)

- One paragraph: does the investor feel safe and informed? What would they still phone the office about?
- Top 5 fixes in order. Top 3 ideas that would make investors trust the app more.
- Any page that does **not** have the investor fintech look (looks like the CEO lime look instead) — that is a `design` problem.
