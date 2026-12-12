# CEO-011 — Bangla mode has untranslated English sections and switching language signs the CEO out

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | language |
| Page | More → Language → Home, Investment Center, Approvals |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/27-approvals-bangla.png` |
| Status | done |

## What happened

1. Opened `More` (`06-settings-from-home.png`) and tapped `বাংলা`.
2. Switching language immediately signed the CEO out to the login screen (`24-more-bangla.png`). Switching back to `English` also signed out to the login screen.
3. Signed back in as CEO in Bangla and checked Home (`25-home-bangla.png`), Investment Center (`26-investment-bangla.png`), and Approvals (`27-approvals-bangla.png`):
   - On `Approvals` (`27-approvals-bangla.png`), the entire `আপনার অপেক্ষায়` list (`Money to confirm (investments waiting)`, `KYC waiting for review`, `Profit proposals to approve`, `Payouts still to send`) is completely untranslated in English, and `KYC` is untranslated.
   - On `Investment Center` (`26-investment-bangla.png`), subtitles mix English words into Bangla: `"আগে group বাছাই, তারপর লাভ আর পেমেন্ট"` and `"সব project"`.
   - On `Home` (`25-home-bangla.png`), `৳50L পুল` mixes English `50L` with Bangla, and the `অনুমোদন` badge uses English `8` right next to `৮টি বাকি`.

## What was expected

Switching language should keep the user signed in and translate every visible label, list row, and subtitle cleanly into Bangla without mixed English words.

## Why it matters

Getting kicked back to the sign-in screen just for changing language is jarring, and half-English approvals lists look unfinished to Bangla-preferring executives.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:

2026-12-10 (Claude): Two causes, both fixed. (1) The server never switched to Bangla for app requests, so to-do labels came in English: AuthenticateMobileApp now sets the language from the Accept-Language header (test added), and the app shows its own Bangla labels for every to-do. (2) Changing the language rebuilt the screen and lost the sample session: the session now survives the rebuild.
