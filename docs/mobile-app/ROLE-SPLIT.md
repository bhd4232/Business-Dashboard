# মালিক বনাম অফিস কর্মচারী আলাদা করার পরিকল্পনা

> উৎস: `APP-VISION.md` §১ ও §৭, এবং বর্তমান ERP ও `ims-app` কোড। কোনো কোড বদলানো হয়নি এবং মালিকের কোনো সিদ্ধান্ত নিজে নেওয়া হয়নি।

---

## ১. এখন কোডে কী আছে

### ১.১ ERP মালিক / Super Admin কীভাবে চেনে
- **`app/Models/User.php`:**
  - বিল্ট-ইন ৫টি ভূমিকা (`User::ROLES`): `super_admin`, `manager`, `sales_staff`, `inventory_staff`, `accountant`।
  - `User::ROLE_PERMISSIONS`: শুধু `super_admin`-এর অনুমতি `['*']` (সবকিছু)। `manager` ও `accountant`-এর `ims.office.access` আছে; `sales_staff` ও `inventory_staff`-এর নেই।
  - `User::isSuperAdmin()`: `$this->is_active !== false && $this->effectiveRole() === 'super_admin'`।
  - `User::effectiveRole()`: বর্তমান কোম্পানির পিভট `role` থাকলে সেটি, না হলে `users.role`।
- **`app/Models/UserRole.php`:**
  - অ্যাডমিন প্যানেল থেকে কাস্টম ভূমিকা (যেমন `trade_owner` বা অন্য কোনো কাস্টম slug) বানানো যায়, প্রতিটিতে আলাদা `permissions` তালিকা থাকে।

### ১.২ Mobile API login এখন কী উত্তর দেয়
- **`app/Models/MobileAppToken.php`:**
  - শুধু দুটি `side` আছে: `SIDE_OFFICE = 'office'` এবং `SIDE_INVESTOR = 'investor'`।
- **`app/Http/Controllers/Api/MobileApp/AuthController.php`:**
  - ইমেইল দিয়ে ঢুকলে `staffLogin()` চলে এবং `ImsOfficeCompanies::for($user)` খালি হলে `403 no_office_access` দেয় (তাই এখন `sales_staff` বা `inventory_staff` অ্যাপে ঢুকতেই পারেন না)।
  - সফল হলে `officePayload()` ফেরত দেয়:
    `{ id, name, role: "office", companies: [...] }` — এখানে ইউজারের ERP ভূমিকা (`super_admin` / `manager` / `accountant`) বা `permissions` এখনো পাঠানো হয় না।
  - `AuthenticateMobileApp` middleware-ও শুধু `office` বনাম `investor` যাচাই করে।

### ১.৩ `ims-app`-এ `AppRole` যেখানে যেখানে ব্যবহৃত হয়
পুরো অ্যাপে মাত্র ৪টি ফাইলে `AppRole` (`Office` / `Investor`) আছে:
1. **`data/Api.kt`:** `enum class AppRole { Office, Investor }`, `AppUser.role`, `ProfileInfo.role`।
2. **`MainActivity.kt`:**
   - হোম স্ক্রিন বেছে নেওয়া: `if (s.user.role == AppRole.Office) Routes.Ceo else Routes.Investor` (লাইন ১৭৪)
   - নিচের ট্যাব: `AppRole.Office -> officeTabs` বনাম `AppRole.Investor -> investorTabs` (লাইন ২০২–২০৩)
3. **`data/Repository.kt`:**
   - নোটিফিকেশন লোড: `session.user.role == AppRole.Office -> officeNotifications()` (লাইন ২৭৬)
   - নমুনা মোডের ডেমো ইউজার (`ceoUser`, `investorUser`) এবং প্রোফাইলের নমুনা ইমেইল/ফোন।
4. **`ui/pages/AccountScreens.kt`:**
   - প্রোফাইল ব্যাজ (`side_office` / `side_investor`) এবং পাসওয়ার্ড নিয়ম (ইনভেস্টর হলে ১০ অক্ষরের নিয়ম)।

---

## ২. আলাদা করার ৩টি প্রস্তাবিত পথ

### পথ ক — `role` আগের মতোই রেখে নতুন ফিল্ড `side: "owner" | "staff" | "investor"` + `permissions` যোগ করা (সবচেয়ে নিরাপদ)
- **কীভাবে:** `AuthController::officePayload()`-এ `role: "office"` রাখাই থাকবে (পুরোনো অ্যাপ যেন না ভাঙে), সাথে নতুন `side: "owner"` (যেমন `isSuperAdmin()`) অথবা `"staff"`, এবং `permissions: [...]` পাঠানো হবে।
- **ভালো দিক:** পুরোনো অ্যাপ ভার্সনের সাথে পুরোপুরি backward-compatible; `MobileAppToken::SIDE_OFFICE` ও `/api/v1/app/office/*` রুট বদলাতে হয় না; কর্মচারীরা `permissions` দেখে শুধু নিজেদের অনুমোদিত ERP মডিউল দেখতে পারবেন।
- **মন্দ দিক:** `role` আর `side` — দুটি কাছাকাছি নামের ফিল্ড থাকে।

### পথ খ — `AppRole`-এ সরাসরি ৩টি মান: `owner` | `staff` | `investor`
- **কীভাবে:** `MobileAppToken`-এ `SIDE_OWNER`, `SIDE_STAFF`, `SIDE_INVESTOR` (অথবা API-তে `role: "owner" | "staff" | "investor"`), এবং নতুন রুট গ্রুপ `/api/v1/app/erp/*`।
- **ভালো দিক:** কোড খুব পরিষ্কার, `owner` ও `staff` ডেটা মডেলেই স্পষ্ট আলাদা।
- **মন্দ দিক:** পুরোনো APK চালু থাকলে নতুন `role` চিনতে না পেরে ভেঙে যেতে পারে (যতক্ষণ না সবাই আপডেট করে); `AuthenticateMobileApp` ও অনেকগুলো টেস্ট আপডেট করতে হবে।

### পথ গ — `role: "office"`-এর সাথে `is_owner: Boolean` + `erp_role: String` + `permissions: List<String>`
- **কীভাবে:** লগইন উত্তরে `is_owner` (true/false), `erp_role` (`super_admin` / `manager` / `accountant` / `sales_staff`...) ও `permissions` পাঠানো। অ্যাপে `is_owner == true` হলে 3D Executive Command Center খুলবে, আর `false` হলে সাধারণ ERP কর্মচারী হোম খুলবে।
- **ভালো দিক:** সবচেয়ে কম পরিবর্তনে কাজ হয়, backward-compatible, এবং একজন মালিক চাইলে "Staff view" দেখতে বা কর্মচারী নিজের অনুমতি অনুযায়ী মডিউল দেখতে পারবেন।
- **মন্দ দিক:** `staffLogin()`-এর `ims.office.access` শর্তটি শিথিল করতে হবে যাতে `sales_staff` ও `inventory_staff`-ও ERP-র সাধারণ কাজে ঢুকতে পারেন (তবে IMS `/office/*` এন্ডপয়েন্টে এখনো `ims.office.access` পাহারা থাকবে)।

---

## ৩. মালিককে যা জিজ্ঞেস করতে হবে (সিদ্ধান্তের তালিকা)

1. **কে "মালিক" (3D Command Center)?** শুধু `super_admin` (Super Admin) ভূমিকাধারীরা, নাকি বিশেষ কোনো কাস্টম ভূমিকা (যেমন ম্যানেজিং ডিরেক্টর / পার্টনার)কেও মালিকের 3D দিকে ঢুকতে দিতে হবে?
2. **মালিক কি কর্মচারীর ERP স্ক্রিনেও যেতে পারবেন?** যেমন 3D Command Center-এ overview দেখার পাশাপাশি "ERP কাজে যান" চাপলে কর্মচারীর সাধারণ স্ক্রিন খোলা যাবে কিনা?
3. **কোন কোন কর্মচারী অ্যাপে লগইন করতে পারবেন?** এখন শুধু `ims.office.access` থাকা স্টাফরা (Super Admin, Manager, Accountant) ঢুকতে পারেন। `sales_staff` ও `inventory_staff`-কেও কি অ্যাপে লগইনের অনুমতি দেওয়া হবে?
4. **একাধিক কোম্পানি থাকলে কী হবে?** কোনো কর্মচারী যদি এক কোম্পানিতে `manager` আর অন্য কোম্পানিতে `sales_staff` হন, তবে তাঁর হোম কোনটা হবে?
5. **Manager ও Accountant-এর IMS অনুমোদন কোথায় থাকবে?** তাঁরা কি সাধারণ ERP কর্মচারীর হোমের ভেতর থেকেই IMS অনুমোদন (KYC, টাকা নিশ্চিত, মূলধন ফেরত, ব্যাচ) করবেন?
6. **নমুনা মোডে (debug build):** এখন "CEO হিসেবে খুলুন" ও "ইনভেস্টর হিসেবে খুলুন" আছে — তৃতীয় বোতাম "অফিস কর্মচারী হিসেবে খুলুন" কি দরকার?
