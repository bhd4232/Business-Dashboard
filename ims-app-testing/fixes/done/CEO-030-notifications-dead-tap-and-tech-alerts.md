# CEO-030 — Notifications do nothing on tap, lack bottom-bar unread badge, and show deploy logs

| | |
|---|---|
| Side | CEO |
| Severity | P2 major |
| Type | broken |
| Page | Bottom bar → Notifications |
| Found | 2026-12-13, report `reports/2026-12-13-live-superadmin.md`, section G |
| Sign-in mode | Real |
| Screenshot | `reports/shots/2026-12-13-live-superadmin/14-notifications.png` |
| Status | fixed |

## What happened

Came back — was `CEO-008`.

1. Opened `Notifications` (`14-notifications.png`) while signed in as Super Admin on the live server.
2. It lists `All · 100` and `New · 92` with technical server alerts (`Deploy error: backup:health:daily`, `backup:health:offsite-r2`, `backup:health:drill`, `backup:health:hourly`, `App update v2.165.3 available`), each with a green unread dot.
3. Tapped the top notification card: nothing happened (`clickable=false`), it did not open any detail or mark as read.
4. Despite `New · 92`, the `Notifications` bell icon in the bottom navigation bar has no unread badge or dot (unlike `Approvals` which shows `9`).

## What was expected

Tapping a notification should open the relevant screen or full detail and mark it read, the Notifications tab should show an unread indicator when unread alerts exist, and technical `backup:health:*` keys should be plain-language business summaries.

## Why it matters

A non-technical CEO sees raw `backup:health:offsite-r2` strings, cannot tap any item to act on it, and gets no badge alert on the bottom bar.

## Error log (only for crashes / errors)

```
```

## Seen again

---

## Fix notes (filled in by Claude when fixed — tester leaves this empty)

- Fixed on: 2026-12-13
- Branch / commit: `feature/ims-app-ceo-028-034` (see the commit on this branch)
- What changed: Every notification opens its whole message on tap and is marked read (new `POST office/notifications/{id}/read`); "Open page" when it has a target; "Mark all read" (`read-all`); the Notifications tab shows the unread count (CEO and Staff bars). Tech-team server alerts (`deployment-error`) read "Server alert for the tech team" with the task name in the message. Not done: hiding these alerts from the phone — they still go to Super Admins as the project rules say.
- Files: `OfficeController.php`, `routes/api.php`, `lang/{en,bn}.json`, app `Pages.kt`, `StaffAccount.kt`, `MainActivity.kt`, `Api.kt`, `Repository.kt`, `SoftBento.kt`, `StaffKit.kt`
- How it was checked: `MobileAppApiTest::test_a_tap_marks_a_notification_read_and_server_alerts_get_a_plain_title` (own notification read, someone else's 404, read-all). On the phone the bar shows the unread badge (9+). Tapping on live was not tried (it would mark the owner's real notifications read).
