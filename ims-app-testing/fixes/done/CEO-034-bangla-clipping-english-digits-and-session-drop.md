# CEO-034 — Bangla mode clips "ডিসেম্ব" on sign-in card, leaves English digits, and Staff switch drops session

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | language |
| Page | Sign-in, Home, Investment Center, Approvals, More |
| Found | 2026-12-13, report `reports/2026-12-13-live-superadmin.md`, section A, B, E, G |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-13-live-superadmin/01b-signin-bn.png`, `reports/shots/2026-12-13-live-superadmin/29-ceo-home-bn.png`, `reports/shots/2026-12-13-live-superadmin/30-ceo-investment-bn.png`, `reports/shots/2026-12-13-live-superadmin/33-ceo-more-bn.png` |
| Status | fixed |

## What happened

Came back — partially regressed from `CEO-011`.

1. **Sign-in date card (`01b-signin-bn.png`):** In Bangla mode, `ডিসেম্বর` is clipped on the right edge to `ডিসেম্ব`, and the year/day stay English digits (`2026`, `রবিবার 13`, `ডিসেম্বর 2026`).
2. **English digits left in Bangla mode:**
   - Bottom-bar `অনুমতি` badge and Approvals red badge show English `9` (`29-ceo-home-bn.png`, `33-ceo-more-bn.png`).
   - `Investment Center` (`30-ceo-investment-bn.png`) shows `সব · 5`, `চলছে · 5`, `টাকা নেওয়া হচ্ছে · 0`, `বন্ধ · 0`, `সেপ্টেম্বর 2026 – ফেব 2027`, `1 নভেম্বর 2026 → 1 জানু 2027` (`ফেব`/`জানু` also look abruptly shortened).
   - `More` (`28-staff-more-bn.png`, `33-ceo-more-bn.png`) shows `কোম্পানি: 4` and `অ্যাপের সংস্করণ: 0.1.0`.
3. **Glossary / phrasing mismatches:**
   - CEO Home tile says `নতুন ইনভেস্টর যোগ` (instead of glossary `বিনিয়োগকারী`).
   - `More` uses `পছন্দ` for `Preferences` ("পছন্দসমূহ" or "সেটিংস" is clearer) and `অ্যাপ ছাড়ুন` for `Leave app` (literal translation).
4. **Session dropped after Staff language switch:** Switching `English` → `বাংলা` in Staff `More` (`28-staff-more-bn.png`) and then tapping `Home` dropped back to the Sign-in screen (re-login was required, though switching back in CEO `More` later kept the session).

## What was expected

All digits, dates, and badges in Bangla mode should use Bangla numerals (`০১২৩৪৫৬৭৮৯`), the month name `ডিসেম্বর` must fit without clipping, and switching language must never drop the signed-in session.

## Why it matters

Clipped month names, mixed `9` / `৯` digits on the same screen, and getting logged out after changing language break trust in Bangla mode.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on: 2026-12-13
- Branch / commit: `feature/ims-app-ceo-028-034` (see the commit on this branch)
- What changed: Session drop: `repo` was made per activity, so after a language change (activity rebuilt) it had no token; the next page got 401 and `signedOut()` wiped the saved sign-in. The Repository now lives with the session for the whole process. Office Sign out asks first. Sign-in date card: long Bangla month sized down, Bangla digits. Bangla digits on bar badges, Overview chips and dates, staff chip counts, More (companies, app version), notification times. Wording: নতুন বিনিয়োগকারী, সেটিংস, অ্যাপ থেকে বের হন.
- Files: app `MainActivity.kt`, `AuthLook.kt`, `GroupScreens.kt`, `AccountScreens.kt`, `StaffAccount.kt`, `StaffKit.kt`, `SoftBento.kt`, `values-bn/strings.xml`
- How it was checked: The drop was reproduced on the phone before the fix (language change, then a page → sign-in screen). After the fix the live account could not be re-tried (it needs the owner's sign-in). The Bangla date card was checked on the phone (ডিসেম্বর fits, ২০২৬, রবিবার ১৩).
