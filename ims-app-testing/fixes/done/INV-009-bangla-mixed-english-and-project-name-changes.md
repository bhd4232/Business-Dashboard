# INV-009 — Bangla mode leaves Transaction types and digits in English and changes P-001's name

| | |
|---|---|
| Side | Investor |
| Severity | P3 minor |
| Type | language |
| Page | Settings → বাংলা → Home / Projects / Analytics |
| Found | 2026-12-10, report `reports/2026-12-10-investor.md`, section G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-investor/32-settings-bn.png`, `reports/shots/2026-12-10-investor/33-home-bn.png`, `reports/shots/2026-12-10-investor/34-projects-bn.png`, `reports/shots/2026-12-10-investor/35-analytics-bn.png` |
| Status | done |

## What happened

1. Switched Language to **বাংলা** in Settings (`32-settings-bn.png`), then checked Home, Projects, and Analytics.
2. On **Home** (`33-home-bn.png`):
   - Transaction titles remain in English (`"Investment"`, `"Profit share"`, `"Capital returned"`) while their status labels are in Bangla (`"টাকা এসেছে"`).
   - Dates mix English digits with Bangla months (`"1 সেপ্টেম্বর 2026"`, `"30 আগস্ট 2026"`).
   - Amounts use English digits (`"৳25,00,000"`, `"+৳5,00,000"`) alongside Bangla digits (`"৩-এর মধ্যে ৩"`).
   - Switching to Bangla also changed `P-001`'s project name from `"Sample project"` (in English mode) to `"Solar fan import"` (`33-home-bn.png`, `34-projects-bn.png`), and the subtitle `"P-001 — Solar fan import · ⟳ সেপ্টেম্বর 1, ..."` truncates.
3. On **Settings** (`32-settings-bn.png`), `"KYC"` remains untranslated in English.

## What was expected

All UI labels (`Investment`, `Profit share`, `Capital returned`, `KYC`), numerals, and dates should translate consistently into natural Bangla, and project names should not change depending on the selected UI language.

## Why it matters

Seeing half-English, half-Bangla lines next to my money amounts looks unfinished and makes me wonder why my project's name changed when I switched to Bangla.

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

2026-12-10 (c) (Claude): In Bangla, row titles, notes, dates, amounts and counts are all Bangla (Bangla digits too). KYC reads "পরিচয় যাচাই (KYC)". The project name no longer changes: it was an old build; names are data and stay as the company wrote them.
