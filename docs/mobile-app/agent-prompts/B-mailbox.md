# Task B (strong agent): make the Mailbox the real mailbox

**Branch:** `feature/ims-app-mailbox` (start: `git fetch origin`, `git checkout -b feature/ims-app-mailbox origin/feature/ims-mobile-app`). First read `_COMMON.md`.

**What exists now:** server `app/Http/Controllers/Api/MobileApp/OfficeEmailSmsController.php` (routes `email/threads`, `email/threads/{company}/{thread}`, `.../reply`, `email/{company}/compose`) and app `ims-app/.../ui/pages/EmailInboxScreens.kt` (inbox, chips per mailbox, conversation, reply/new mail with plain text only). The web module: `app/Filament/Pages/EmailInbox.php`, `EmailInboxSettings.php`, services `app/Services/Email/Inbox/*` (`OutboundEmailService::startNew/startReply/startForward/saveDraft/addAttachment/removeAttachment/queue`), access check `EmailMailboxAccess` / `User::canOpenEmailMailbox()`.

## What to do (owner, 2026-12-10)
1. **Company first:** a highlighted button at the top of the mailbox: "Which company are you writing for?" Picking one (e.g. Noor Solar or ZamZam) shows **every mailbox that company has in the ERP** (only those this person may open). This must be fully dynamic, so when a mailbox is added in the ERP it shows up in the app.
2. **The real mailbox:** every mailbox's inbox, sent, drafts and other folders, exactly as on the web (only the folders the web has).
3. **Rich text:** bold, italic, list and link when writing or replying. Send HTML through the web's `saveDraft`/`queue` (the web's HTML cleaning rules stay as they are). When reading, show the HTML cleanly (no WebView JS).
4. **Attachments:**
   - Sending: pick a file or a photo with the camera, add it with `addAttachment`, see the list, remove one. Follow the web's size and type limits.
   - Receiving: show the attachments in a message and open or download them. The endpoint checks the user may open that mailbox.
5. **Notifications on/off:** each mailbox's `notify` setting (`EmailMailbox::setting('notify')`, set on the web in `EmailInboxSettings`). If the web lets only certain people change it (check the permission), the app follows the same rule. When it is on, new mail already reaches the phone through `BusinessNotificationService` → `MobileAppPushService` (Firebase, C8). Check this works, and make tapping the push open that conversation (`data.thread_id`, `company_id`).

## Done means
- New or changed endpoints + tests (403, a mailbox the person may not open, another company, attachment limits).
- App screens in the Soft Bento look, `assembleDebug` builds.
- Update `TRD.md`, `CHANGELOG.md`, `UPDATE_NOTES.md`, then commit and push to `feature/ims-app-mailbox`.
