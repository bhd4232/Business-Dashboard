# INV-010 — Text truncations, tab crossfade ghosting, and tight bottom spacing on KYC and Settings

| | |
|---|---|
| Side | Investor |
| Severity | P3 minor |
| Type | design |
| Page | Home / Activity / Documents / Feed / Support / KYC / Profile / Settings |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, sections B, D, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/07b-home-back.png`, `reports/shots/2026-12-10-investor/09-home-search.png`, `reports/shots/2026-12-10-investor/19-project-docs-btn.png`, `reports/shots/2026-12-10-investor/27b-support-thread.png`, `reports/shots/2026-12-10-investor/28-kyc-scan.png`, `reports/shots/2026-12-10-investor/31-feed.png`, `reports/shots/2026-12-10-investor/36-signout.png` |
| Status | done |

## What happened

1. **Tab transition & blank flash:** Switching tabs shows a slow crossfade where the previous and next screen text overlap (`07b-home-back.png`), and opening Activity briefly shows a blank lower half before the Transactions sheet renders (`09-home-search.png`).
2. **Truncated text on 411dp screen:**
   - Support thread title truncates to `"Support messa..."` next to the `SAMPLE DATA` badge (`27b-support-thread.png`).
   - Documents subtitle truncates to `"P-001 — Sample project · Sample Comp..."` (`19-project-docs-btn.png`).
   - Feed comment placeholder truncates to `"Write a comment (others see it without your na..."` (`31-feed.png`).
3. **Tight bottom padding / clipping:**
   - On **KYC** (`28-kyc-scan.png`), `"Send for checking"` clips slightly against the bottom gesture bar before scrolling.
   - On **Settings** (`36-signout.png`), `"Sign out"` touches the top edge of the bottom navigation bar when scrolled down.
4. **Warning icons on Profile (`24-change-password.png`):** `Your details` and `Change password` cards show grey `!` icons in circles, which look like alerts/errors.
5. **Sign-in & Tester Guide theme note:** All signed-in investor screens consistently use the sky-and-cloud frosted glass theme (no page fell back to the CEO lime theme), though the Sign-in screen still displays the CEO crown-button logo and lime sample buttons (`01-signin.png`).

## What was expected

Clean instant tab switches without ghosting, non-truncated titles/placeholders, generous bottom padding above the navigation/gesture bar, and neutral/info icons instead of `!` on Profile cards.

## Why it matters

Cut-off titles and flashing blank screens make the app feel less polished when an investor is checking sensitive financial records.

## Error log (only for crashes / errors)

N/A

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:

2026-12-10 (c) (Claude): Tab-to-tab switches are instant (no cross-fade overlap); other pages keep a short fade. Page titles get two lines before they are cut. Documents rows show only the project. The feed comment hint is shorter. More gets space above the bottom bar, and pages get more space at the bottom. The ⓘ looks like "i", not "!". The sign-in screen keeps the shared look on purpose, because the app does not yet know who is signing in.
