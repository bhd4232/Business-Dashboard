# STF-012 — Bangla mode leaves English digits, order statuses, and English product names; Profile missing username

| | |
|---|---|
| Side | Staff |
| Severity | P3 minor |
| Type | language |
| Page | Home, Orders & sales, Products, More, Profile |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section A, B, C, G |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/26-orders-bn.png` |
| Status | open |

## What happened

Switching language from `English` to `বাংলা` (`24-more-bn.png`) keeps the user signed in (unlike earlier CEO builds), **but** leaves mixed English across Bangla screens (plus triggers an OS notification permission prompt on recreation):

1. `Home` (`25-home-bn.png`, `27-products-bn.png`): numbers and abbreviations stay English (`৳48,500`, `৳36K`, `৳1.3L`, `ইমেইল ও SMS`, `KYC, টাকা, প্রস্তাব ও ব্যাচ`, badges `1`, `3`, `9+`).
2. `Orders & sales` (`26-orders-bn.png`): order status pills stay untranslated English (`Confirmed`, `Shipping`, `Completed`) while the filter chips above them say `কনফার্ম`, `পথে`, `শেষ`; filter counts (`3`, `1`, `0`, `1`) are English digits next to `২টি পণ্য`.
3. `Products` (`27-products-bn.png`): `Solar Table Fan` still shows its English name even though it has a Bangla name (`সোলার টেবিল ফ্যান`) stored on its detail card (`09c-product-detail.png`); summary counts (`3`, `2`) stay English while stock pills (`স্টক: ২৫`) use Bangla digits.
4. `More` (`24-more-bn.png`): `কোম্পানি 1` uses English `1`, and `মালিকের ৩ডি হোমে যান` refers to an old "3D home".
5. Also `Profile & password` (`23-profile.png`) has no `Username` field and no profile picture edit option.

## What was expected

In Bangla mode, status badges, digits, and product Bangla names should all render consistently in Bangla, and Profile should display the staff member's username and photo option.

## Why it matters

Seeing `কনফার্ম` in the filter and `Confirmed` on the card right below it looks half-translated for staff who work in Bangla.

## Error log (only for crashes / errors)

```
```

## Seen again

- 2026-12-13 — `reports/2026-12-13-live-superadmin.md` (live Super Admin run: `কোম্পানি: 4` still English digit; `অ্যাপ ছাড়ুন` literal phrasing)

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:

2026-12-13 (Claude): Part done with `CEO-034`: Staff More company count, chip counts and bar badges use Bangla digits. The rest of this file is still open.
