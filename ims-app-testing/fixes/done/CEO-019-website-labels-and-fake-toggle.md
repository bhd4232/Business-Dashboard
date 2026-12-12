# CEO-019 — Website page swaps Main/Store labels, shows only Sample Company, and Home tile looks like a switch

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | wrong-data |
| Page | Home → Website |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section A, D |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/74-website-top.png` |
| Status | done |

## What happened

1. On Home (`02-home-top.png`), the `Website` tile displays a black-and-lime pill shaped like an interactive ON/OFF toggle switch saying `ONLINE`, even though Website is read-only. It also doesn't say which site or whether all sites are online.
2. Opened `Website` (`74-website-top.png`): it only shows `Sample Company` (`2 of 2 websites open`), leaving out other companies like Noor Solar or Tasnim Net Industry.
3. Inside `Sample Company`, `zamzamint.com` is labeled `Store website` and `zamzamgadgetbd.com` is labeled `Main website (Next.js)` (per business rules, `zamzamint.com` is ZamZam International wholesale/main site and `zamzamgadgetbd.com` is ZamZam Gadget retail store).

## What was expected

1. Home's Website tile should look like a read-only status pill (`2/2 Online` or `1 Offline`), not a toggle switch.
2. The Website screen should list all companies' sites with accurate labels (without `(Next.js)`) and explain why a site is offline if one is down.

## Why it matters

A toggle switch on Home tricks me into thinking I can turn the website on/off with one tap, and seeing our two main domain names labeled backwards is confusing.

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

2026-12-10 (Claude): "Main website (Next.js)" → "Main website". The Website tile shows a status pill (Online / Offline) instead of a switch that looked pressable but did nothing. Sample sites now match the real setup (zamzamint.com = main website, zamzamgadgetbd.com = store).
