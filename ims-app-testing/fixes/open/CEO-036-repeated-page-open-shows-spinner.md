# CEO-036 — Reopening list/data pages shows a full-screen loading spinner every time

| | |
|---|---|
| Side | CEO / Staff / Investor |
| Severity | P2 major |
| Type | slow-flow |
| Page | Website → Blog posts; Warehouse → Stock; Staff → Orders; Investor → Analytics |
| Found | 2026-12-16, report `reports/2026-12-16-release-check.md`, section D.3 |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-16-release-check/02-blog-posts-repeat-spinner.png` |
| Status | open |

## What happened

1. Opened **Website → Blog posts**, waited for the list to load, then pressed Back.
2. Reopened **Blog posts** and went back again, then opened **Blog posts** a 3rd time in a row.
3. Each time the page opened, it showed a blank screen with a centered loading spinner instead of showing the already-loaded list right away.
4. Repeated the same 3x back-and-forth check on **Warehouse → Stock** (`Inventory & Stock`), **Staff → Orders** (`Orders & sales`), and **Investor → Analytics** (reopening after earlier visit). Every one of them showed the full-screen loading spinner again on repeat opens.

Screenshots:
- `reports/shots/2026-12-16-release-check/02-blog-posts-repeat-spinner.png`
- `reports/shots/2026-12-16-release-check/03-stock-repeat-spinner.png`
- `reports/shots/2026-12-16-release-check/04-orders-repeat-spinner.png`
- `reports/shots/2026-12-16-release-check/05-investor-analytics-repeat-spinner.png`

## What was expected

When opening a page you just visited in the same session, the cached list or screen should appear immediately (with any background refresh happening quietly without blanking the screen).

## Why it matters

When I jump back and forth between orders, stock, or blog posts, seeing an empty screen with a spinner every single time makes the app feel slow and makes me wait again for things I already looked at.

## Error log (only for crashes / errors)

```
```

## Seen again

- 

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on:
- Branch / commit:
- What changed:
- Files:
- How it was checked:
