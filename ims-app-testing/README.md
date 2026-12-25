# IMS App — CEO-style testing (ZamZam International app)

This folder runs the user-testing of the Android app (`ims-app/`).
The tests are done by an outside agent (Gemini). Claude only fixes what the tests find.

## How it works

```
1. Owner pastes a prompt from PROMPTS.md into Gemini
2. Gemini reads 00-TESTER-GUIDE.md + one test file (01 / 02 / 03 / 04)
3. Gemini tests the app on the phone, thinking like a busy CEO / investor / staff member
4. Gemini writes:
     reports/<date>-<test>.md          ← the full test report
     fixes/open/<ID>-<short-name>.md   ← one file per problem to fix
5. Gemini ends with one line: "Report: ims-app-testing/reports/<file>.md"
6. Owner tells Claude: "fix the open fixes" (prompt in PROMPTS.md)
7. Claude fixes them, moves each fixed file to fixes/done/ with what was changed
```

## Files

| File | What |
|---|---|
| `00-TESTER-GUIDE.md` | Read first. Who the tester is, how to open the app, safety rules, how to write problems |
| `01-CEO-COMMAND-CENTER.md` | Test 1 — the CEO / Executive Command Center |
| `02-INVESTOR-PORTAL.md` | Test 2 — the investor portal |
| `03-STAFF-PORTAL.md` | Test 3 — the staff portal |
| `04-MANAGER-PORTAL.md` | Test 4 — the Manager portal (the web Trade Portal in the app) |
| `05-RELEASE-CHECK-2026-12-16.md` | Test 5 — release check after the 2026-12-16 fine-tune (real accounts, bugs only) |
| `PROMPTS.md` | The short prompts to paste into Gemini (and to Claude for fixing) |
| `reports/` | Full reports, one per test run. `REPORT-TEMPLATE.md` shows the shape |
| `fixes/open/` | Problems waiting to be fixed, one file each. `fixes/FIX-TEMPLATE.md` shows the shape |
| `fixes/done/` | Fixed problems (Claude moves them here and writes what changed) |
| `fixes/wont-fix/` | Problems the owner decided not to fix, or that are not real (with the reason) |

## IDs

Fix files are named `<SIDE>-<NNN>-<short-name>.md`:
`CEO-001-add-investor-no-nominee.md`, `INV-004-…`, `STF-012-…`, `MGR-001-…`.
Numbers keep going up across test runs; check `fixes/` (open, done, wont-fix) for the highest number first.
