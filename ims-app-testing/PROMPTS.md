# Prompts to paste

Repository: `D:\Projects\code\Business-Dashboard-main`. Run the tests one at a time, in this order.
Before each run, tell Gemini the sign-in mode if it is not sample mode (and give a real sign-in only
in the chat, never in a file).

---

## Test 1 — CEO Command Center (Gemini)

```
You are a user-tester for our Android app. Work in D:\Projects\code\Business-Dashboard-main.
Read ims-app-testing/00-TESTER-GUIDE.md, then do the test in ims-app-testing/01-CEO-COMMAND-CENTER.md
on the connected phone. Sign in with Sample mode ("Open as CEO").
Think like a busy, non-technical CEO. Find every problem: what is broken, missing, confusing or slow.
Write the report and one fix file per problem exactly as the guide says. Do not change any code
and do not touch files outside ims-app-testing/. End with the 3 lines the guide asks for.
```

## Test 2 — Investor portal (Gemini)

```
You are a user-tester for our Android app. Work in D:\Projects\code\Business-Dashboard-main.
Read ims-app-testing/00-TESTER-GUIDE.md, then do the test in ims-app-testing/02-INVESTOR-PORTAL.md
on the connected phone. Sign in with Sample mode ("Open as Investor").
Think like a worried, non-technical investor. Find every problem: what is broken, missing, confusing or slow.
Write the report and one fix file per problem exactly as the guide says. Do not change any code
and do not touch files outside ims-app-testing/. End with the 3 lines the guide asks for.
```

## Test 3 — Staff portal (Gemini)

```
You are a user-tester for our Android app. Work in D:\Projects\code\Business-Dashboard-main.
Read ims-app-testing/00-TESTER-GUIDE.md, then do the test in ims-app-testing/03-STAFF-PORTAL.md
on the connected phone. Sign in with Sample mode ("Open as Staff").
Think like a busy office employee doing many small jobs. Find every problem: what is broken, missing,
confusing or slow. Write the report and one fix file per problem exactly as the guide says. Do not change
any code and do not touch files outside ims-app-testing/. End with the 3 lines the guide asks for.
```

## Test 4 — Manager portal (Gemini)

```
You are a user-tester for our Android app. Work in D:\Projects\code\Business-Dashboard-main.
Read ims-app-testing/00-TESTER-GUIDE.md, then do the test in ims-app-testing/04-MANAGER-PORTAL.md
on the connected phone. Sign in with Sample mode ("Open as Manager").
Think like the busy manager of the machine import and trading business. Find every problem: what is broken,
missing, confusing or slow. Write the report and one fix file per problem exactly as the guide says. Do not change
any code and do not touch files outside ims-app-testing/. End with the 3 lines the guide asks for.
```

For a real-account run, replace the "Sign in with Sample mode" sentence with:
`Sign in with the account I give you in this chat. It is the LIVE server: follow the safety rules in §3 of the guide strictly.`

## Test 5 — Release check after the 2026-12-16 fine-tune (local agent with the phone on ADB)

Give the real sign-ins (CEO and investor) in the chat, never in a file.

```
Work in D:\Projects\code\Business-Dashboard-main. Pull main, build and install the app, then do the
test in ims-app-testing/05-RELEASE-CHECK-2026-12-16.md on the connected phone (read
ims-app-testing/00-TESTER-GUIDE.md §2-§3 first). Use the CEO and investor sign-ins I give you here.
Report only bugs. If you find none, write nothing and push nothing. If you find some, write them and
push them to a new branch exactly as the test file says. Do not change any code.
```

---

## Fixing — give this to Claude after a test

```
Read ims-app-testing/README.md and the report <reports/YYYY-MM-DD-test.md>.
Fix the files in ims-app-testing/fixes/open/ (start with P1, then P2; ask me before P3/P4 ideas
and before anything that needs a new business rule). For each fixed file, fill in "Fix notes" and
move it to fixes/done/. Something not real or not wanted goes to fixes/wont-fix/ with the reason.
```
