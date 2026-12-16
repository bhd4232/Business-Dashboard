# STF-004 — Staff cannot add an investor in person or book a courier parcel from Courier

| | |
|---|---|
| Side | Staff |
| Severity | P1 blocker |
| Type | missing |
| Page | Home → Investors → Add, Home → Courier |
| Found | 2026-12-10, report `reports/2026-12-10-staff.md`, section D, F |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-staff/18b-add-investor.png` |
| Status | open |

## What happened

1. Opened `Investors → Add` (`18b-add-investor.png`). The dialog only shows one option: `Send an invite` ("The investor opens the link and fills in their own details and NID"). Unlike the CEO side, there is no `Add by the office` option for an employee sitting with an investor at the office.
2. Opened `Courier & returns → Bookings` (`14-courier.png`): there is no `+` button to book a new courier parcel from the Courier module, and `Order detail → Book courier` fails without opening any courier-partner/weight/zone booking form (`05h-book-courier.png`).

## What was expected

Staff with IMS access should be able to add a new investor directly (name, phone, NID scan, nominee, company/project, bank details), and Staff handling orders should have a `+ Book parcel` flow in Courier (pick order, courier partner like Steadfast/Pathao/RedX, weight, COD amount).

## Why it matters

Office employees do the actual data entry when walk-in investors arrive or parcels are ready for dispatch — without these two forms on Staff, the employee still has to walk back to the desktop computer.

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
