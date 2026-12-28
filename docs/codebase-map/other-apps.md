# Non-Laravel Apps & Folders
> Last checked: 2026-12-27, branch `feature/ims-app-owner-test-staff-quotes` (desktop/web layout of the Staff Quotations pages in `ui/staff/StaffQuotations.kt` and `StaffQuoteLook` in `ui/staff/QuoteFormLook.kt`; no new files)
> Last checked: 2026-12-26, branch `feature/noor-solar-staff-quotations` (ZamZam One app: Staff portal page Quotations, `ui/staff/StaffQuotations.kt`, routes `quotations*` in `ImsApp.kt`, `AppUser.quotationCompanies` / `canOpenQuotations`, `Quote*` data classes and calls in `Api.kt` / `Repository.kt`, test `ApiJsonQuotationsTest`)
> Last checked: 2026-12-16 (iPhone web app served at `/zamzam-one/`: `ims_web_releases`, `ImsWebRelease`, `ImsWebReleaseService`, `ImsWebAppController` + `routes/ims-web.php`, `POST /api/ims-web-releases`, Settings → iPhone app releases, `release-ims-web` job in `ims-app.yml`), before that: 2026-11-18 (in-app Android update: `AppUpdateBridge`/`AppUpdatePolicy`/`AppUpdateReceiver`, `android_releases`, App releases + App update pages, `POST /api/android-releases`), before that: 2026-11-16 (`build-android` signs the `erp` debug APK with a fixed key from the `ERP_KEYSTORE_BASE64` secret and sets the version code), before that: 2026-11-15 (`build-android` moved to the self-hosted runner with its own Android SDK install), before that: 2026-11-14 (merge with main; ShareBridge.shareFile for the order summary PDF). Before that: 2026-11-14 (merge with main; audit branch: bridge `webhook-url.js` added, `n8n Workflows/` removed). Main: 2026-11-13, branch `feature/self-hosted-runner` (the `tests`, `cut-release` and MySQL-migrations CI jobs run on the owner's own AWS runner; `build-android` stays on GitHub-hosted; earlier: 2026-10-20, commit 0e5316d)

## What it does
The repository houses several auxiliary applications, standalone microservices, design specifications, workflow automations, and build tooling that operate outside the core Laravel PHP framework. These include an Android hybrid wrapper application providing native thermal POS printing and crash reporting, a lightweight Capacitor mobile shell, and a containerized Node.js Baileys WhatsApp Web microservice (`whatsapp-bridge`). It also stores n8n workflow definitions for external chatbot automations, comprehensive UI design systems and prototypes for storefront themes, deployment metadata generators for containerized releases, and GitHub Actions CI/CD workflows that validate MySQL migration compatibility.

## Where to start
- `docs/android-app-update.md` — the Android app updates itself from the ERP: `android/.../AppUpdateBridge.java` (`window.ZzAppUpdate`), `AppUpdatePolicy.java`, `AppUpdateReceiver.java`, `android/app/src/erp/AndroidManifest.xml` (erp flavor only); server side `app/Models/AndroidRelease.php`, `app/Services/AndroidReleaseService.php`, `AndroidReleasePushService.php`, `app/Jobs/SendAndroidReleasePushJob.php`, `app/Support/AndroidReleaseUploadToken.php`, `app/Http/Controllers/Api/AndroidReleaseUploadController.php`, `Admin/AndroidAppController.php`, `app/Filament/Pages/AndroidAppUpdate.php`, `app/Filament/Resources/AndroidReleases/`, `resources/js/android-app-update.js`.
- `docs/mobile-app/WEB-IPHONE-PLAN.md` §5b — the IMS app for iPhone (web build of `ims-app/`) served at `/zamzam-one/`: `app/Models/ImsWebRelease.php`, `app/Services/ImsWebReleaseService.php`, `app/Http/Controllers/ImsWebAppController.php` + `routes/ims-web.php` (loaded in `bootstrap/app.php`, outside the `web` group), `app/Http/Controllers/Api/ImsWebReleaseUploadController.php` (`POST /api/ims-web-releases`, same token as the APK), `app/Filament/Resources/ImsWebReleases/` (Settings → iPhone app releases), CI job `release-ims-web` in `.github/workflows/ims-app.yml`.
- `android/app/src/main/java/com/zamzamint/erp/MainActivity.java` — Android Capacitor entry point injecting native POS print and crash bridges into the webview.
- `whatsapp-bridge/src/server.js` — Node.js Express server running the Baileys WhatsApp Web QR-socket microservice.
- `docs/whatsapp-web-rules.md` — Authoritative rules, legal restrictions, and safety invariants for the WhatsApp Web bridge.
- `scripts/write-deployment-metadata.mjs` — Build script hashing source directories and embedding deployment IDs into production containers.
- `.github/workflows/mysql-migrations.yml` — CI workflow testing all migrations against production MySQL 8.4 to prevent SQLite divergence.
- `.github/workflows/deploy.yml` — GitHub Actions automated testing and deployment workflow triggering Coolify webhooks.
- `ERP Frontend Design System/design_handoff_storefront_themes/README.md` — Design handoff documentation for Blade storefront themes.
- `design-system/noor-solar-energy/MASTER.md` — Master design specifications and color tokens for the Noor Solar Energy storefront.

## Files

### Android Native Wrapper (`android/`)
| Path | What it does |
| --- | --- |
| `android/app/build.gradle` | Android Gradle build script: SDK versions, Capacitor dependencies and two product flavors sharing all Java code — `erp` (ZamZam Dashboard, `com.zamzamint.erp`) and `mail` (ZamZam Mail, `com.zamzamint.mail`). |
| `android/app/src/mail/` | What differs in ZamZam Mail (staff email app): `res/values/strings.xml` (name), adaptive mail icon, and `assets/capacitor.config.json` (start URL `/admin/crm/email`, `ZamZamMail/1.0` appended to the User-Agent). `cap sync` does not update this config. |
| `app/Support/MailApp.php`, `app/Http/Middleware/RestrictMailAppToEmailPages.php` | Server side of ZamZam Mail ("mail app mode"): a request whose User-Agent has `ZamZamMail` gets a sidebar with the email pages only (`AdminPanelProvider::navigation()`), and other admin pages redirect to the inbox. Plan: `docs/mail-android-app-plan.md`. |
| `app/Models/PushDevice.php` (`app` column), `BusinessNotificationService::appWantsAlert()` | Push per app: the mail app gets `email.received` only; a user with both apps gets new-mail pushes in the mail app alone. |
| `.github/workflows/android-mail.yml` | Runs the Android unit tests and builds the `mail` flavor when `android/` changes on `main` or by hand: signed release APK (`zamzam-mail-release-apk`, needs the four `MAIL_KEYSTORE_*` / `MAIL_KEY_*` secrets) else debug APK (`zamzam-mail-debug-apk`); `deploy.yml` `build-android` builds only the `erp` flavor. |
| `android/.../erp/AppLock.java`, `AppLockPolicy.java`, `AttachmentDownloader.java`, `AttachmentDownloads.java` | ZamZam Mail only (`BuildConfig.MAIL_APP`): unlock with the phone's biometric / screen lock on start and after 60 s away; email attachment taps saved with `DownloadManager` (https, app host only). Wired in `MainActivity.load()`. Tests in `android/app/src/test/.../erp/`. |
| `docs/mail-app-install.md` | Owner setup (release keystore, secrets, handing out a release) and the Bangla staff install steps for ZamZam Mail. |
| `android/app/src/main/AndroidManifest.xml` | Android application manifest declaring permissions (Internet, Bluetooth, Camera, Notifications). |
| `android/app/src/main/java/com/zamzamint/erp/MainActivity.java` | Main activity initializing Capacitor plugins, network monitors, and native JavaScript bridges. |
| `android/app/src/main/java/com/zamzamint/erp/CrashReporter.java` | Native uncaught exception handler transmitting Android crash logs to `/webhooks/mobile-crash-reports`. |
| `android/app/src/main/java/com/zamzamint/erp/PrintBridge.java` | JavaScript interface (`window.ZzPrintBridge`) driving `WebView.createPrintDocumentAdapter` through Android's `PrintManager` to open Android's native print dialog. |
| `android/app/src/main/java/com/zamzamint/erp/ShareBridge.java` | JavaScript bridge (`window.ZzShareBridge`) invoking native Android system share dialogs for receipts, images and, since 2026-11-13, the order summary PDF (`shareFile`; an app without it still sends the image). |
| `android/app/src/main/java/com/zamzamint/erp/PushAvailabilityBridge.java` | Checks Google Play Services availability and registers FCM push tokens. |
| `android/app/src/main/java/com/zamzamint/erp/NetworkMonitor.java` | Monitors active connectivity and renders offline fallback screens when connection is lost. |
| `android/app/src/main/java/com/zamzamint/erp/ResilientBridgeWebViewClient.java` | Custom WebView client handling SSL error fallbacks and deep-link routing. |
| `android/app/src/main/java/com/zamzamint/erp/ZamZamApplication.java` | Custom Android Application class initializing crash logging upon app cold boot. |

### Mobile Shell Wrapper (`mobile-shell/`)
| Path | What it does |
| --- | --- |
| `mobile-shell/README.md` | Documentation detailing Capacitor setup, local development sync, and APK building. |
| `mobile-shell/www/index.html` | Minimal fallback HTML loader used by the mobile shell before loading the live ERP dashboard. |

### WhatsApp Web Microservice (`whatsapp-bridge/`)
| Path | What it does |
| --- | --- |
| `whatsapp-bridge/Dockerfile` | Alpine Node.js container recipe for running the Baileys bridge in Docker/Coolify. |
| `whatsapp-bridge/package.json` | Node.js manifest requiring `@whiskeysockets/baileys`, `express`, and `qrcode`. |
| `whatsapp-bridge/README.md` | Architecture and setup guide for the QR-linked WhatsApp Web microservice. |
| `whatsapp-bridge/src/server.js` | Express HTTP server providing `/session`, `/qr`, `/send`, and `/status` endpoints. |
| `whatsapp-bridge/src/session.js` | Manages Baileys multi-device socket lifecycle, authentication state, and reconnection. |
| `whatsapp-bridge/src/normalize.js` | Normalizes Baileys message objects into standardized JSON payloads for Laravel webhooks. |
| `whatsapp-bridge/src/outbox.js` | Disk-backed, ordered event delivery queue persisting outbound events to disk until ERP responds with 2xx. |
| `whatsapp-bridge/src/webhook-url.js` | Checks a session's `webhook_url` (http/https, and the `ALLOWED_WEBHOOK_HOSTS` list when set). |
| `whatsapp-bridge/src/browser.js` | Emulates browser user-agent and platform signatures for WhatsApp Web pairing. |

### Design Systems & Storefront Specifications
| Path | What it does |
| --- | --- |
| `design-system/noor-solar-energy/MASTER.md` | Master design specification, component hierarchy, and Tailwind tokens for Noor Solar Energy. |
| `ERP Frontend Design System/Tasneem-Website-Redesign-Plan.pdf` | Visual architectural redesign plan for the corporate client website. |
| `ERP Frontend Design System/design_handoff_storefront_themes/README.md` | Index and technical handoff notes for storefront theme prototypes. |
| `ERP Frontend Design System/noor-solar-tailwind-livewire-threejs-v6.html` | High-fidelity interactive prototype featuring 3D product previews for solar storefronts. |
| `ERP Frontend Design System/solar-3d-homepage-prototype.html` | Standalone HTML/Three.js prototype for solar engineering e-commerce themes. |

### Build Scripts & CI/CD Workflows
| Path | What it does |
| --- | --- |
| `scripts/write-deployment-metadata.mjs` | Node.js script executed during builds to hash source files and write `deployment.json`. |
| `.github/workflows/deploy.yml` | GitHub Actions CI workflow executing PHPUnit, frontend builds, and Coolify webhook deployment. `tests` and `cut-release` run on the self-hosted runner (labels `self-hosted, linux, X64, zamzam`); `build-android` runs there too since 2026-11-15 and installs the Android SDK itself into `~/android-sdk` on first use; since 2026-11-16 it signs the APK with one fixed key (secret `ERP_KEYSTORE_BASE64`, see `docs/deployment.md` "Android app signing key") and uses the run number as the version code. |
| `.github/workflows/mysql-migrations.yml` | GitHub Actions CI workflow running migrations against MySQL 8.4 service to catch dialect issues. Runs on the self-hosted runner; a newer push to the same ref cancels the unfinished older run (`concurrency`). |

## Routes and panels
- **Native Android Endpoints**:
  - `POST webhooks/mobile-crash-reports` (name `mobile-crash-reports.store`) -> `App\Http\Controllers\MobileCrashReportController@store`
  - `POST admin/push-devices` (name `admin.push-devices.store`) -> `App\Http\Controllers\Admin\PushDeviceController@store`
  - `DELETE admin/push-devices` (name `admin.push-devices.destroy`) -> `App\Http\Controllers\Admin\PushDeviceController@destroy`
- **WhatsApp Bridge Endpoints**:
  - `POST webhooks/whatsapp-web/{channel}` (name `webhooks.whatsapp-web.handle`) -> `App\Http\Controllers\WhatsAppWebWebhookController@handle`
  - `POST webhooks/whatsapp-web/{channel}/media` (name `webhooks.whatsapp-web.media`) -> `App\Http\Controllers\WhatsAppWebWebhookController@media`
  - `GET|HEAD admin/crm/whats-app-web-login` (name `filament.admin.crm.pages.whats-app-web-login`) -> `App\Filament\Pages\WhatsAppWebLogin`
- **CI/CD Triggers**:
  - `.github/workflows/deploy.yml`: Triggered on push to `main` branch.
  - `.github/workflows/mysql-migrations.yml`: Triggered on push to all branches and pull requests.

## Data
- Deployment metadata generated by `scripts/write-deployment-metadata.mjs`: stores deployment metadata (`commit`, `deployment_id`, `built_at`, source hashes) read by `AppDeployment`.
- `whatsapp_contacts`: Database table in Laravel populated by contacts synced from the `whatsapp-bridge` microservice. Key columns: `id`, `company_id`, `channel_id`, `jid`, `lid`, `phone`, `name`, `push_name`, `verified_name`, `customer_id`, `lead_id`, `first_seen_at`, `last_seen_at`, `created_at`, `updated_at`.
- `conversation_messages`: Stores inbound messages forwarded by the `whatsapp-bridge` via HTTP POST. Key columns: `id`, `conversation_id`, `direction`, `type`, `body`, `media_path`, `media_mime`, `external_message_id`, `delivery_status`, `sent_by`, `raw_payload`, `sent_at`, `generated_by`, `ai_confidence`, `ai_meta` (JSON), `delivery_channel`, `revoked_at`, `created_at`, `updated_at`.
- `push_devices`: Stores FCM device tokens registered by native Android devices. Key columns: `id`, `user_id`, `token`, `token_hash`, `device_id`, `platform`, `app_version`, `is_active`, `last_seen_at`, `disabled_at`, `last_error_code`, `last_error_at`, `created_at`, `updated_at`.

## Rules that matter
- **Native Android Printing**: The Android app embeds the web application in a WebView and injects `window.ZzPrintBridge`. When staff prints an invoice or thermal packing slip (`resources/views/orders/print[-bulk].blade.php`), the web application calls `ZzPrintBridge.print`, which invokes `WebView.createPrintDocumentAdapter` through Android's own `PrintManager` to open Android's native print dialog (there is no ESC/POS or Bluetooth printing). Enforced by `android/app/src/main/java/com/zamzamint/erp/PrintBridge.java`.
- **WhatsApp Web Safety Policy**: The `whatsapp-bridge` Node.js service must strictly adhere to the guidelines in `docs/whatsapp-web-rules.md`:
  - It must never initiate chats to new numbers (inbound replies only).
  - Bulk broadcasts, marketing campaigns, and AI auto-replies are prohibited on the bridge (must use official Cloud API).
  - Outbound events are queued on disk (`outbox.js`) and removed only after the ERP acknowledges delivery with 2xx.
  - Disconnect or ban events must never delete archived chat records in the ERP database.
  Enforced by `whatsapp-bridge/src/server.js`, `whatsapp-bridge/src/outbox.js`, and `docs/whatsapp-web-rules.md`.
- **MySQL Migration CI Verification**: Because unit tests run on SQLite (which ignores index length limitations and table lock constraints), `.github/workflows/mysql-migrations.yml` spins up a live MySQL 8.4 service container on every pull request and branch push. Migrations must pass on MySQL before being merged to `main`. Enforced by `.github/workflows/mysql-migrations.yml`.
- **Deployment Hash Immutability**: Production releases hash 10 critical source directories (`app`, `bootstrap`, `config`, `database`, `lang`, `public`, `resources`, `routes`, `scripts`) using SHA-256 via `scripts/write-deployment-metadata.mjs`. The resulting `deployment_id` uniquely identifies the build in `AppDeployment::current`. Enforced by `scripts/write-deployment-metadata.mjs` and `app/Support/AppDeployment.php`.
- **Design System Source of Truth**: When building new Blade storefront themes or modifying Tailwind CSS classes, developer implementations must conform to the design tokens, typography, and component structures defined in `ERP Frontend Design System/` and `design-system/noor-solar-energy/MASTER.md`.

## Links to other modules
- **core-platform.md**: `scripts/write-deployment-metadata.mjs` writes the deployment metadata read by `AppDeployment` and displayed on the App Versions page.
- **crm-messaging.md**: The `whatsapp-bridge/` service directly powers the WhatsApp Web channel in `ConversationChannelResource` and `WhatsAppWebLogin`.
- **sales-orders-couriers.md**: The Android `PrintBridge` is called by the invoice print pages (`resources/views/orders/print[-bulk].blade.php`, routes `orders.print` / `orders.print.bulk`) when they run inside the app.
- **storefront-blade.md**: Storefront Blade views (`resources/views/storefront/themes/`) are derived directly from the HTML prototypes in `ERP Frontend Design System/`.
- **api-integrations.md**: n8n workflows interact with the ERP via `/api/v1/*` website API endpoints and inbound webhook endpoints.

## Related docs
- `docs/whatsapp-web-rules.md` — Mandatory compliance rules and safety invariants for the WhatsApp Web bridge.
- `docs/deployment.md` — Coolify deployment guides and build instructions.
- `mobile-shell/README.md` — Guide for building and running the Capacitor Android application.
- `whatsapp-bridge/README.md` — Setup, environment variables, and Docker deployment guide for the Baileys bridge.
