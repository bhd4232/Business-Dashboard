# CEO-013 — Add-investor form lacks bank/company/project fields and shows no validation errors

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | missing |
| Page | Home → Investment Center → Investors → Add + |
| Found | 2026-12-10, report `reports/2026-12-10-ceo.md`, section B |
| Sign-in mode | Sample |
| Screenshot | `reports/shots/2026-12-10-ceo/46-add-by-office-bot.png` |
| Status | wont-fix |

## What happened

1. Opened `Investors → Add + → Add by the office` (`44-add-by-office-top.png`, `45-add-by-office-mid.png`, `46-add-by-office-bot.png`).
2. The form has `Person / Company`, `Name`, `Phone`, `NID number`, `Front/Back NID Scan`, `Father / spouse name`, `Date of birth`, `E-mail`, `Address`, and `Add nominee`, **but it has no Bank / bKash / payment account fields and no Company / Group / Project / initial investment amount fields**.
3. Tapped `Save investor` with empty required fields (`47-add-by-office-empty-save.png`): the button stays disabled grey and shows **no error message** explaining which fields are required (required fields have no `*` mark either).
4. Tested `Send an invite → Invite an investor` (`43b-invite-form.png`, `43c-invite-empty-error.png`): there is no company or project selector, and tapping `Make the invite` with empty fields does nothing with no error message.

## What was expected

Adding an investor in the office should let the CEO optionally attach their company, project/group, starting amount, and payout bank/MFS account in one flow, mark required fields with `*`, and show clear inline errors when tapping Save/Make invite with missing fields.

## Why it matters

When an investor is sitting in front of me, I want to enter their details, payout account, and first investment in one go — not save an empty shell and go to a computer later.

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

2026-12-10 (Claude): Partly done: required fields have a *, and pressing Save with a field empty now lists what is missing instead of a silent grey button (same for the Invite dialog). Still open: bank, project and amount fields when adding an investor — a new flow, owner decision.

2026-12-10 (b) (Claude): The part about missing fields and validation is fixed (earlier note). Following ERP practice, an investor's record and their money stay as separate steps. The bank account must be approved, and the first investment goes through "Money to confirm" until the money really arrives. One combined form would skip those checks. After saving an investor, the office adds the investment and the payout account in the usual steps.
