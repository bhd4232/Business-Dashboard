# ZamZam International app — মালিকের পুরো চাওয়া (সব agent আগে এটা পড়বে)

> লেখা: 2026-12-08, মালিকের নিজের কথা থেকে (বাংলায় বলা, এখানে ছোট করে লেখা)।
> এই app-এ কাজ করা **প্রত্যেক agent** (মূল agent, ছোট helper agent, VPS agent) কাজ শুরুর আগে এই ফাইলটা পড়বে।
> এখানের কোনো কথা অন্য ফাইলের সাথে না মিললে **এই ফাইলটাই ঠিক**, আর বাকি ফাইল এর সাথে মিলিয়ে নিতে হবে।

## ১. এক কথায়

একটাই Android app। কে login করছে, তার ওপর নির্ভর করে তিনটা আলাদা দিক খুলবে:

| কে login করে | কোথায় যাবে | কী থাকবে |
|---|---|---|
| **ইনভেস্টর** | ইনভেস্টর portal | web-এর `/investor` portal-এ যা করা যায়: নিজের প্রজেক্ট, লাভ, পেআউট, স্টেটমেন্ট, কাগজ, অনুরোধ, support ইত্যাদি |
| **মালিক / CEO** | 3D "Executive Command Center" (`final-ceo-home-lime.webp`) | সব ব্যবসার **overview**, আর চাইলে সব **নিয়ন্ত্রণ**: অনুমোদন দেওয়া, email পাঠানো, সব কিছু দেখা। কঠিন খুঁটিনাটি কাজের form এখানে ভিড় করবে না |
| **অফিস / কর্মচারী** | সাধারণ ERP কাজের দিক | web-এর ERP-তে যে কাজ তারা করে, সেগুলোই: নিচের §৩-এর তালিকা, তাদের role-এর অনুমতি অনুযায়ী |

**আগের সিদ্ধান্ত বদলেছে:** 2026-12-06-এ ঠিক ছিল "CEO আর অফিস কর্মচারী একই দিকে" (`AppRole.Office`)। মালিক এখন চান মালিক আর অফিস কর্মচারী **আলাদা দিকে** যাক। এখনকার code-এ দুজনই একই 3D দিকে যায়। এটা বদলানো একটা পরের কাজ (§৬)।

## ২. Investment (IMS v2): web-এ যা আছে, সবই app-এ

ERP-র ভেতরে IMS v2 (`/office` আর `/investor` panel; পরিকল্পনা `IMS-V2/` folder-এ, code-এর মানচিত্র `docs/codebase-map/investments-ims.md`)। ওই portal-এ যে কাজ করা যায়, সেগুলোই app থেকে করা যাবে। নিয়ম নতুন করে বানানো হবে না। web-এর একই service, একই অনুমতি ব্যবহার হবে।
- কোন কাজ হয়েছে আর কোনটা বাকি: `ARCHITECTURE.md`-এর O1–O19 (অফিস) আর I1–I12 / C1–C11 (ইনভেস্টর / সাধারণ) টেবিল।

## ৩. শুধু investment না: ERP-র বাকি কাজও

ERP-তে আগে থেকে যা আছে, app-এও আসবে। মালিকের তালিকা, আর ERP-তে সেটা কোথায় আছে:

| মালিকের কথা | ERP-তে এখন (Filament resource / page) |
|---|---|
| Email পাঠানো | `EmailLogs`, `Broadcasts` (SMS: `SmsLogs`) |
| Product যোগ করা / upload | `Products`, `Categories`, `Media`, `ProductCarousels` |
| Sales আর তার বিষয়গুলো | `Orders`, `Customers`, `CustomerPayments`, `Quotations`, `Offers`, `Leads` |
| Sales report | ERP-র report page / widget (`app/Filament/Widgets`, `Pages`) |
| Inventory | `StockMovements`, `StockPools`, `Warehouses`, `Containers`, `Shipments` |
| Purchasing | `Purchases`, `PurchaseReceipts`, `Suppliers`, `SupplierOrders`, `SupplierPayments` |
| Courier | `CourierBookings`, `CourierProviders`, `CourierReturns`, `CourierStatusLogs` |
| Reseller (যদি "this sale" বলতে এটা বোঝানো হয়) | `Resellers`, `ResellerCommissions`, `ResellerPayoutRequests` |

- **অফিস কর্মচারী:** এগুলোর পুরো কাজ (যোগ করা, বদলানো, পাঠানো) পাবেন, তাঁর role যতটুকু অনুমতি দেয়।
- **মালিক:** এগুলোর overview (সংখ্যা, আজকের অবস্থা, সমস্যা) দেখবেন, আর দরকার হলে নিজে নিয়ন্ত্রণ করবেন (যেমন email পাঠানো, অনুমোদন দেওয়া)। 3D দিকটা সহজ থাকবে।

## ৪. Firebase push notification

- ফোনে notification আসবে। যেমন:
  - কেউ টাকা দিলে
  - পেআউট বা লাভ দেওয়া হলে
  - কিছু অনুমোদনের অপেক্ষায় থাকলে
  - ইনভেস্টরের অনুরোধ বা support বার্তা এলে
- ERP-তে Firebase পাঠানোর code আগে থেকেই আছে:
  - `app/Services/FirebaseHttpV1Sender.php`
  - `app/Support/FirebaseSettings.php`
  - `app/Filament/Pages/PushNotificationSettings.php`
  - পুরোনো `android/` app `firebase-messaging` ব্যবহার করে।
- **Firebase project যুক্ত করবে মালিকের VPS agent।** তার কাছে Firebase-এর access আছে। এই app-এর agent নিজে কোনো Firebase key বা password চাইবে না, টাইপও করবে না। দরকার হলে মালিককে বলবে, মালিক VPS agent-কে দিয়ে করাবেন।
  - VPS agent-এর জন্য লেখা brief: `IMS-V2/VPS-AGENT-BRIEF.md`। push-এর অংশ যোগ হলে ওখানেও লিখতে হবে।
- App-এর দিকে লাগবে:
  - `google-services.json` (VPS agent / মালিক দেবেন)
  - FCM token server-এ পাঠানো
  - কোন ঘটনায় কাকে notification যাবে, সেটা ERP-র এখনকার notification থেকে নেওয়া

## ৫. যা আগের মতোই থাকবে ও চূড়ান্ত ডিজাইন নিয়ম

- **CEO Home (`references/final-ceo-home-lime.webp`) + সব ভেতরের পেজে Soft Minimalist + Bento Grid + Subtle Liquid Glass (`DESIGN.md` §৯, `references/cohesive-flow-samples/07-soft-lime-bento-minimalist.jpg` ও `08-soft-lime-top-glow-minimalist.jpg`):**
  - **মালিকের চূড়ান্ত অনুমোদন (2026-12-08):** শুধু Homepage সুন্দর করে ভেতরের পেজগুলো (Approvals, Notifications, Profile, More, Orders, Products, Inventory, Reports, Investor পেজ ইত্যাদি) খালি রাখা যাবে না — আবার **ভারী/brutal কালো ব্লকও করা যাবে না**। হোমপেজ থেকে একদম শেষ পেজ পর্যন্ত প্রতিটা পেজে একই নরম ফ্লো থাকবে: **Minimalist প্রথম ফোকাস**, **Soft Bento Grid** (অ্যাসিমেট্রিক ও ৩-কলাম KPI কার্ড, সফট প্যাস্টেল-লাইম হাইলাইট কার্ডের ভেতর সাদা পিল বাটন, প্যাস্টেল আইকন ব্যাজ), এবং **হালকা Liquid Glass** (হেডারে নরম লাইম আভা, ফ্রস্টেড চিপ, নিচে ভাসমান লিকুইড-গ্লাস বটম বার)।
  - প্রতিটা design কাজের পর ফোনের ছবি `final-ceo-home-lime.webp` ও `07-soft-lime-bento-minimalist.jpg` / `08-soft-lime-top-glow-minimalist.jpg`-এর পাশে রেখে মেলাতে হবে।
- নিয়ম ERP-র code পড়ে নেওয়া হবে, নতুন business rule বানানো হবে না।
- কাজ শুধু `feature/ims-mobile-app` branch-এ হবে।
  - `main`-এ merge বা push করা যাবে না।
  - force push করা যাবে না।
- Password বা token কোনো agent নিজে টাইপ করবে না।

## ৬. পরের কাজের ক্রম (প্রস্তাব; মালিক বদলাতে পারেন)

1. **ফেজ ২ শেষ করা:** O17–O19, I-দিকের বাকি অংশ।
2. **তিন দিকে ভাগ করা:**
   - server-এর login উত্তরে "owner" আর "staff" আলাদা করা (কোন role মালিক, সেটা ERP-র `UserRoles` থেকে)।
   - app-এ staff-এর জন্য সাধারণ (3D না) ERP কাজের home বানানো।
3. **Firebase push:** VPS agent Firebase যুক্ত করবে, তারপর app-এ token আর notification খোলার ব্যবস্থা।
4. **ERP module, একটা একটা করে, অফিস দিকে:** Orders / Sales → Products → Inventory → Purchasing → Courier → Email / SMS → Reports।
   - প্রতিটার জন্য আগে web-এর resource পড়া, তারপর API + test, তারপর app-এর পেজ।
5. **মালিকের দিকে ERP-র overview tile আর নিয়ন্ত্রণ:** sales আজ কত, stock কম কোথায়, courier-এ আটকে থাকা, email পাঠানো।

## ৭. মালিকের কাছে খোলা প্রশ্ন (উত্তর এলে এখানে লিখে রাখো)

1. ~~কে "মালিক" আর কে "অফিস কর্মচারী"~~ — **সিদ্ধান্ত (2026-12-08):** Super Admin ডিফল্ট ৩ডি Executive Command Center-এ ঢুকবেন, অন্য সব সক্রিয় অফিস কর্মচারী (Manager, Accountant, Sales Staff, Inventory Staff) সাধারণ Staff ERP হোমে। যাদের অ্যাপ নিয়ন্ত্রণের অনুমতি আছে (Super Admin ও IMS-অ্যাক্সেস থাকা অফিস স্টাফ), তাঁরা More/Settings-এর এক কোনায় সাধারণ (unhighlighted) বোতাম দিয়ে ৩ডি আর Staff ERP-র মধ্যে switch করতে পারবেন।
2. "this sale" বলতে কী বোঝানো হয়েছে: Reseller, নাকি অন্য কিছু?
3. অফিস কর্মচারীর দিক কি পুরোপুরি app-এর ভেতরে বানানো হবে, নাকি প্রথমে শুধু সবচেয়ে বেশি ব্যবহার হওয়া কাজগুলো (Orders, Courier, Stock), বাকিগুলো web-এ?
4. Push notification-এর জন্য Firebase project কি পুরোনো ERP app-এরটাই, নাকি নতুন? (`NEXT-SESSION.md`-এও আছে)
5. ERP module-এর কোনটা আগে লাগবে?
