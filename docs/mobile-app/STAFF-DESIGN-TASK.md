# Staff portal-এর নতুন design — অন্য PC-র agent-এর কাজ (2026-12-08)

## মালিকের সিদ্ধান্ত (2026-12-08)
- অন্য PC-র agent শুধু **Staff portal**-এর design বদলাবে। CEO (Executive Command Center) আর Investor-এর design হুবহু আগের মতো থাকবে।
- `CLAUDE.md` আর `DESIGN.md` §৯-এর "সব পেজে একই design" নিয়মটা Staff portal-এর নতুন design-এর জন্য খাটবে না। এই সিদ্ধান্ত `CONTEXT.md`-এর log-এ তারিখসহ লেখো।
- কেমন design হবে, মালিক নিজে বলবেন। নিজে থেকে ঠিক কোরো না।

## শুরুতে
1. `git fetch origin`, তারপর `origin/feature/ims-mobile-app` থেকে নতুন branch `feature/ims-app-staff-design`। `main` থেকে নয় (app-এর code `main`-এ নেই)।
2. পড়ো: `CLAUDE.md`, `docs/mobile-app/CONTEXT.md`, `DESIGN.md`, `ROLE-SPLIT.md`, `APP-VISION.md`, `NEXT-SESSION.md`।
3. `git log -5` দিয়ে শেষ commit-গুলো দেখো।
4. তারপর মালিককে জানাও: "আমি up to date", শেষ commit-এর নাম, আর Staff portal-এ এখন কী কী পেজ আছে। এরপর মালিকের কথার জন্য অপেক্ষা করো। কোনো code লিখবে না।

## কাজের নিয়ম
- আগে ২-৩টা নমুনা ছবি দেখাও। মালিক একটা পছন্দ করার আগে code নয়।
- প্রথম ধাপ শুধু Staff হোম।
- নতুন অংশ রাখবে `ims-app/app/src/main/java/com/zamzamint/ims/ui/staff/`-এ। পুরোনো ফাইলের মধ্যে বদলাবে `ui/home/StaffHomeScreen.kt`।
- **বদলাবে না:** `SoftBento.kt`, `Components.kt`, `Theme.kt`, `HomeScreens.kt`, `GroupScreens.kt`, `Investor*` / `Investment*` ফাইল, server code (`app/`, `routes/`, `database/`)।
- `MainActivity.kt` আর দুটো `strings.xml`: শুধু যা না হলেই নয়, শুধু নতুন লাইন যোগ। নতুন string-এর নাম `staff_` দিয়ে শুরু, ইংরেজি আর বাংলা একসাথে।
- Staff-এর ভেতরের পেজ (`OrdersScreens`, `ProductsScreens`, `InventoryScreens`, `OperationsScreens`, `AccountScreens`, `Pages`) মালিকের দিকেও খুলতে পারে। এগুলোতে হাত দেওয়ার আগে মালিককে জিজ্ঞেস করো, আর এমনভাবে করো যাতে CEO ও Investor-এর চেহারা না বদলায়।
- `InventoryScreens.kt`-এর Warehouse অংশ আরেকটা কাজে আছে (`WAREHOUSE-AGENT-TASK.md`), এখন হাত দেবে না।

## শেষে
- App build (`assembleDebug`) আর unit test পাস, `CHANGELOG.md` ও `UPDATE_NOTES.md` লেখা।
- Commit + push **শুধু `feature/ims-app-staff-design`-এ**। `main` বা `feature/ims-mobile-app`-এ নয়, কোনো force নয়।
- এই PC-র মূল agent পরে merge করে ফোনে তিনটা design মিলিয়ে দেখবে।
- নতুন PC-তে `ims-app/local.properties` বানাতে হবে: `sdk.dir=…` আর `imsApiBaseUrl=https://zamzaminv.app/` (git-এ যায় না)।
