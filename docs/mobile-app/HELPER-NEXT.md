# ছোট agent-এর জন্য তৈরি কাজ (হালনাগাদ 2026-12-08)

> **মালিকের জন্য:** নিচে প্রতিটা কাজ একটা আলাদা বাক্সে। একবারে **একটা** বাক্স copy করে ছোট agent-কে দিন। সে শেষ করে "শেষ" বললে পরেরটা দিন। ক্রম: ক → খ → গ → ঘ → ঙ।
>
> এগুলো ইচ্ছা করে সহজ রাখা হয়েছে: প্রতিটা কাজে **একটাই নতুন file**, app বা server-এর কোনো code বদলানো নেই, আর কাজ শেষে চালানোর একটাই command। ভুল হলেও মূল app ভাঙবে না; মূল agent merge-এর আগে দেখে নেবে।
>
> নকশা বা সিদ্ধান্তের কাজ (আগের তালিকার ২৬, ২৭, ২৯) মূল agent নিজে করছে, ছোট agent-কে দেবেন না।

---

## ক — Role-split JSON test (আগের কাজ ২০)

```
তুমি একটা ছোট, নিরাপদ কাজ করবে। ঠিক এই ধাপগুলো মানো, এর বাইরে কিছু করবে না।

1. PowerShell-এ চালাও:
   cd D:\Projects\code\Business-Dashboard-main
   git worktree add ..\bd-role-split-tests -b feature/ims-app-role-split-tests feature/ims-mobile-app
   cd ..\bd-role-split-tests
   Copy-Item ..\Business-Dashboard-main\ims-app\local.properties ims-app\local.properties

2. এই দুটো file শুধু পড়ো (বদলাবে না):
   ims-app\app\src\test\java\com\zamzamint\ims\data\ApiJsonTest.kt   (test কীভাবে লেখা হয় তার নমুনা)
   ims-app\app\src\main\java\com\zamzamint\ims\data\Api.kt          ("class AppUser" আর "class ProfileInfo" খোঁজো)

3. শুধু এই একটা নতুন file বানাও:
   ims-app\app\src\test\java\com\zamzamint\ims\data\ApiJsonRoleSplitTest.kt
   ApiJsonTest.kt-এর মতো একই package, একই "private val json = Json { ... }" লাইন।
   এই ৫টা test লেখো:
   - নতুন ফিল্ডসহ AppUser decode হয়: is_owner, erp_role, has_ims_access, permissions
   - পুরোনো ছোট AppUser (শুধু id, name, role) decode হয়, ভাঙে না
   - canOpenExecutive (Api.kt-এর লাইন ~53 দেখো): অফিসের user-এ isOwner=true হলে true; hasImsAccess=true হলে true;
     দুটোই false হলে false; investor user হলে সবসময় false
   - hasPermission(): isOwner=true বা permissions-এ "*" থাকলে যেকোনো permission true; নইলে শুধু তালিকার permission true
   - ProfileInfo is_owner/erp_role সহ আর ছাড়া — দুভাবেই decode হয়

4. চালাও:
   cd ims-app
   $env:JAVA_HOME='C:\Users\USER\tools\jdk-21.0.13.1+2'
   .\gradlew.bat testDebugUnitTest
   লাল (fail) হলে শুধু তোমার নতুন test file ঠিক করো। Api.kt বা অন্য কোনো file কখনো বদলাবে না।

5. পাস হলে:
   cd ..
   git add ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonRoleSplitTest.kt
   git commit -m "IMS app: role-split JSON unit tests"
   push করবে না। অন্য কোনো branch-এ যাবে না।

6. মালিককে এক লাইনে বাংলায় বলো: "কাজ ক শেষ, branch feature/ims-app-role-split-tests, commit <hash>, test পাস।"

নিষেধ: password/token টাইপ করবে না, কিছু download করবে না, Claude memory-তে কিছু save করবে না,
main বা feature/ims-mobile-app-এ কিছু করবে না, D:\Projects\code\Business-Dashboard-main folder-এ কিছু বদলাবে না।
```

---

## খ — Orders ও Customers JSON test (আগের কাজ ২৩)

```
তুমি একটা ছোট, নিরাপদ কাজ করবে। ঠিক এই ধাপগুলো মানো, এর বাইরে কিছু করবে না।

1. PowerShell-এ চালাও:
   cd D:\Projects\code\Business-Dashboard-main
   git worktree add ..\bd-orders-json-tests -b feature/ims-app-orders-json-tests feature/ims-mobile-app
   cd ..\bd-orders-json-tests
   Copy-Item ..\Business-Dashboard-main\ims-app\local.properties ims-app\local.properties

2. শুধু পড়ো (বদলাবে না):
   ims-app\app\src\test\java\com\zamzamint\ims\data\ApiJsonTest.kt   (নমুনা)
   ims-app\app\src\main\java\com\zamzamint\ims\data\Api.kt          ("class OrderList", "class OrderRow", "class OrderDetail", "class CustomerRow", "class CustomerDetail")
   app\Http\Controllers\Api\MobileApp\OfficeOrdersController.php      (server আসলে কোন JSON পাঠায়)

3. শুধু এই নতুন file বানাও:
   ims-app\app\src\test\java\com\zamzamint\ims\data\ApiJsonOrdersTest.kt
   প্রতিটা class-এর জন্য একটা test: server-এর মতো একটা JSON লিখে decode করো, আর কয়েকটা মান assertEquals দিয়ে মেলাও।
   - টাকা সবসময় string ("4500.00"), সংখ্যা না
   - একটা test-এ null হতে পারে এমন ফিল্ড (যেমন tracking বা phone) বাদ দিয়ে দেখো decode ভাঙে না
   - একটা test-এ অজানা বাড়তি key দিয়ে দেখো decode ভাঙে না

4. চালাও:
   cd ims-app
   $env:JAVA_HOME='C:\Users\USER\tools\jdk-21.0.13.1+2'
   .\gradlew.bat testDebugUnitTest
   fail হলে শুধু তোমার নতুন file ঠিক করো।

5. পাস হলে:
   cd ..
   git add ims-app/app/src/test/java/com/zamzamint/ims/data/ApiJsonOrdersTest.kt
   git commit -m "IMS app: orders and customers JSON unit tests"
   push করবে না।

6. মালিককে বলো: "কাজ খ শেষ, branch feature/ims-app-orders-json-tests, commit <hash>, test পাস।"

নিষেধ: password/token টাইপ, download, Claude memory, main বা feature/ims-mobile-app-এ কিছু করা, মূল folder-এ কিছু বদলানো।
```

---

## গ — Inventory ও Products JSON test (আগের কাজ ২৪)

```
কাজ "খ"-এর মতোই, শুধু এগুলো বদলাও:
- worktree: ..\bd-inventory-products-json-tests, branch: feature/ims-app-inventory-products-json-tests
- পড়বে: Api.kt-এর "class StockList", "class StockRow", "class PurchaseRow", "class PurchaseDetail", "class SupplierRow",
  "class ProductList", "class ProductRow", "class ProductDetail"; আর
  app\Http\Controllers\Api\MobileApp\OfficeInventoryController.php ও OfficeProductsController.php
- নতুন file: ims-app\app\src\test\java\com\zamzamint\ims\data\ApiJsonInventoryProductsTest.kt
- commit message: "IMS app: inventory and products JSON unit tests"
- শেষে বলো: "কাজ গ শেষ, branch ..., commit <hash>, test পাস।"
বাকি সব নিয়ম ও নিষেধ কাজ খ-এর মতো।
```

---

## ঘ — Reports, Courier, Email/SMS, Resellers JSON test (আগের কাজ ২১)

```
কাজ "খ"-এর মতোই, শুধু এগুলো বদলাও:
- worktree: ..\bd-operations-json-tests, branch: feature/ims-app-operations-json-tests
- পড়বে: Api.kt-এ "CompanySalesReport", "CourierBookingRow", "CourierReturnRow", "FraudCheckResponse",
  "EmailThreadList", "SmsSummaryResponse", "ResellerRow", "ResellerPayoutRow" খোঁজো; আর
  OfficeReportsController.php, OfficeCourierController.php, OfficeEmailSmsController.php, OfficeResellersController.php
- নতুন file: ims-app\app\src\test\java\com\zamzamint\ims\data\ApiJsonOperationsTest.kt
- commit message: "IMS app: operations JSON unit tests"
- শেষে বলো: "কাজ ঘ শেষ, branch ..., commit <hash>, test পাস।"
বাকি সব নিয়ম ও নিষেধ কাজ খ-এর মতো।
```

---

## ঙ — বাংলা ব্যবহার-নির্দেশিকায় Staff ERP (আগের কাজ ২৫)

```
তুমি একটা ছোট লেখার কাজ করবে। শুধু একটা docs file বদলাবে, কোনো code না।

1. PowerShell:
   cd D:\Projects\code\Business-Dashboard-main
   git worktree add ..\bd-user-guide-erp -b feature/ims-app-user-guide-erp feature/ims-mobile-app
   cd ..\bd-user-guide-erp

2. পড়ো: docs\mobile-app\USER-GUIDE-BN.md (আগের অংশ কীভাবে লেখা), আর
   ims-app\app\src\main\res\values-bn\strings.xml (বোতামের বাংলা নাম এখান থেকে হুবহু নেবে)

3. শুধু docs\mobile-app\USER-GUIDE-BN.md-এর শেষে একটা নতুন অংশ যোগ করো: "অফিস কর্মচারীর ERP (৮টি মডিউল)"
   প্রতিটা মডিউলের জন্য ২–৪ লাইন সহজ বাংলায়: কোথায় পাবেন, কী দেখা যায়, কোন বোতাম কী করে।
   মডিউল: Orders ও কাস্টমার, Products, Inventory/Stock, Purchasing ও সাপ্লায়ার, Sales Reports, Courier ও Fraud Check, Email ও SMS, Resellers।
   আর এক লাইনে: More পেজের কোনার ছোট বোতাম দিয়ে Executive আর Staff ভিউ বদলানো যায়।
   যা app-এ দেখোনি, তা বানিয়ে লিখবে না।

4. git add docs/mobile-app/USER-GUIDE-BN.md
   git commit -m "IMS app: Bangla user guide for Staff ERP"
   push করবে না।

5. মালিককে বলো: "কাজ ঙ শেষ, branch feature/ims-app-user-guide-erp, commit <hash>।"

নিষেধ: password/token, download, Claude memory, main বা feature/ims-mobile-app-এ কিছু করা, মূল folder-এ কিছু বদলানো।
```
