# Task E (Gemini): the whole app in simple Bangla, with one "বাংলা" button

> Owner request 2026-12-10 (Bangla, by voice). Given to Gemini because Gemini writes good Bangla.
> মালিকের কথা সংক্ষেপে: পুরো অ্যাপটা একটা বাংলা ভার্সনে চাই। একটা "বাংলা" বাটন থাকবে, চাপলেই সব কিছু খুব সহজ বাংলায় হয়ে যাবে। মেশিন ট্রান্সলেট না — প্রত্যেকটা লেখা ধরে ধরে নিজে অনুবাদ করবে, সহজ ভাষায়।

**Repo:** `D:\Projects\code\Business-Dashboard-main` (Laravel ERP + Android app in `ims-app/`, Kotlin + Jetpack Compose).
**Branch:** `feature/ims-app-bangla`. Start: `git fetch origin`, then `git worktree add ../bd-bangla -b feature/ims-app-bangla origin/feature/ims-mobile-app` and work in `D:\Projects\code\bd-bangla`.
**Read first:** `CLAUDE.md` (all rules apply to you too, especially the Bilingual rule and the Git rules), `docs/mobile-app/agent-prompts/_COMMON.md`, `docs/mobile-app/CONTEXT.md`, `docs/i18n-bangla-english-plan.md`.

Other agents are changing the CEO home / Approvals / Notifications and the Warehouse at the same time. You own the **text** (Bangla values) and the **language switch**. Do not change layouts, colours or screens beyond what the switch needs.

## 1. The "বাংলা" button (works on every phone)
- Today the language choice is in More (`ui/pages/AccountScreens.kt` ~line 203) and in the investor More (`ui/investor/InvestorScreens.kt` ~line 1173, `setAppLanguage` in `ui/investor/FinSupport.kt`). It uses Android 13+ per-app language only; **on Android 12 and older (the owner's test phone, Nokia G10) it does nothing** — the phone's language is used.
- Make one clear toggle **"বাংলা / English"** that:
  - works on **every Android version the app supports (minSdk 26)** — use AndroidX's per-app language support (`AppCompatDelegate.setApplicationLocales` with `autoStoreLocales`, or an equivalent that wraps the activity's `Configuration`); check the current API with Context7 before writing it;
  - switches the whole app at once (all three sides: CEO/office, Staff, Investor) and is remembered after the app is closed;
  - is easy to find: on the sign-in page, and at the top of the More page of each side (keep the side's own look: Soft Bento for CEO, `StaffLook` for Staff, Fin look for Investor);
  - also sends the chosen language to the server: the app already sends `Accept-Language` from `Locale.getDefault()` in `data/Api.kt` ~line 2626 — make sure it follows the in-app choice, so labels that come from the server (statuses, ERP choices) arrive in Bangla too.

## 2. Translate every string yourself — simple Bangla
- App strings: `ims-app/app/src/main/res/values/strings.xml` (English) and `res/values-bn/strings.xml` (Bangla), 1,257 keys each today. **Go through every key one by one** and rewrite the Bangla value. Do not run a translation tool or API; write it yourself.
- Server strings the app shows: `lang/bn.json` for the keys the mobile API returns (statuses, ERP option labels, error messages from `app/Http/Controllers/Api/MobileApp/*` and `app/Http/Requests/*` used by them).
- **Style — খুব সহজ বাংলা:**
  - Write the way a busy business owner speaks, not office/sadhu Bangla. Short words. Example: "অনুমোদনের অপেক্ষায়" → "আপনার অনুমতির অপেক্ষায়"; "সম্পন্ন" → "হয়ে গেছে"; "প্রক্রিয়াধীন" → "চলছে".
  - Common business words that people say in English stay in Bangla script as people say them: এলসি (LC), কেওয়াইসি (KYC), ইনভয়েস, অর্ডার, স্টক, কুরিয়ার, ড্যাশবোর্ড. Don't invent a hard Bangla word for them.
  - Numbers: follow what `docs/i18n-bangla-english-plan.md` says; if it says nothing, show Bangla digits (০১২৩…) in Bangla mode, but **money must stay exact** (no rounding change, same currency sign).
  - The same English word gets the same Bangla word everywhere (keep a small glossary file `docs/mobile-app/BANGLA-GLOSSARY.md` and follow it).
  - Keep every placeholder exactly: `%1$d`, `%1$s`, `%2$d` … same count and order, same `\'` and `&amp;` escaping. Keep the text short enough for a 360 dp screen (the Nokia G10) — no word much longer than the English on buttons, tabs and pills.
- Ten keys still have the English text as the Bangla value (`kyc_label`, `courier_cod_label`, `email_tab_sms`, `bento_kyc`, `my_kyc_title`, `group_project_now`, `col_kyc`, `wh_etd`, `wh_eta_hint`, `language_english`). Fix those that should be Bangla.

## 3. Text that is still hard-coded in English
- About 170 places in `ims-app/.../ui/**/*.kt` may still have an English text literal in the code (not from `stringResource`). Find them (grep for quoted English words inside `Text(`, `contentDescription =`, `label =`, `placeholder =`). Every one that a person can see moves to `strings.xml` + `values-bn/strings.xml` with a new key. Do not touch log messages, API field names, `@SerialName` or route names.
- Help text stays inside the ⓘ icon (`CLAUDE.md`, "Instruction text goes in an ⓘ icon").

## 4. Check
- `php artisan test --filter=ImsAppStringsParity`, `--filter=TranslationParity`, `--filter=InfoTip` pass (never `--env`, never a seeder).
- `cd ims-app; .\gradlew.bat assembleDebug` builds.
- If a phone is connected: switch to বাংলা in sample mode and take screenshots of the CEO home, Approvals, Warehouse, Investor home, Staff home, More. Look for cut-off text and fix it by shortening the Bangla, not by changing the layout.
- Put any word you are not sure about in `UPDATE_NOTES.md` under "Needs Bangla review".

## Done means
- One "বাংলা / English" toggle that works on every phone and switches the whole app at once.
- Every key has a hand-written, simple Bangla value; no visible hard-coded English left in the app code.
- `CHANGELOG.md`, `UPDATE_NOTES.md`, one dated line in `docs/mobile-app/CONTEXT.md`; commit and push to `feature/ims-app-bangla`. Never to `main`, no force push, no rebase.
- Report to the owner in short, simple Bangla: what was done, which words need the owner's look, what is left.
