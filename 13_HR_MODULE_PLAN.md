# HR Module — ডিজাইন ও ধাপে ধাপে ইমপ্লিমেন্টেশন প্ল্যান

> **স্ট্যাটাস (২০২৬-১২-১৮):** শুধু ডিজাইন। এখনো কোনো কোড লেখা হয়নি।
> Owner এ পর্যন্ত ৩০টা সিদ্ধান্ত দিয়েছেন (অংশ ২)। মূল কথা: বেতন, ছুটি, late, ওভারটাইম, বোনাস, অগ্রিম, TDS/PF,
> কমিশন, স্টাফের কেনাকাটা, ভ্রমণ আর "কর্মীর পক্ষে খরচ"-এর সব নিয়ম Admin panel-এর কোম্পানিভিত্তিক **HR Settings** থেকে আসবে।
> কোডে কোনো মান hardcode থাকবে না, কোনো ডিফল্ট মানও বসানো হবে না। ঐচ্ছিক ফিচারগুলোর নিজস্ব চালু/বন্ধ টগল থাকবে।
>
> **২০২৬-১২-১৮-এর পুনর্বিন্যাস:** owner বলেছেন "আরো ডিপলি সাজাও যাতে ভুলভাল না হয়, স্টেপ বাই স্টেপ, ফেজ বাই ফেজ।"
> তাই ফাইলটা নতুন করে সাজানো হয়েছে। আগের সব সিদ্ধান্ত ও বিষয়বস্তু রাখা হয়েছে। নতুন যা যোগ হয়েছে:
> - অংশ ১১: প্রতিটা ধাপের আলাদা কার্ড। প্রতিটা কার্ডে আছে লক্ষ্য, আগে কী লাগবে, কোন সিদ্ধান্ত বাকি থাকলে ধাপ আটকে যাবে, কোন ফাইল, কোন টেস্ট, কখন "শেষ" বলা যাবে আর commit-এর চেকলিস্ট।
> - অংশ ১০: আসল কোড পড়ে যাচাই করা তথ্য।
> - অংশ ৮.৩: হিসাবের তিনটা ফাঁদ, যেগুলো আগের প্ল্যানে ধরা পড়েনি।
> - আগের লেখার কয়েকটা অসঙ্গতি ঠিক করা হয়েছে (পরিশিষ্ট খ)।

---

## সূচিপত্র

1. [মডিউলের উদ্দেশ্য ও মূল নীতি](#১-মডিউলের-উদ্দেশ্য-ও-মূল-নীতি)
2. [Owner-এর সিদ্ধান্ত (১–৩০)](#২-owner-এর-সিদ্ধান্ত-১৩০)
3. [HR Settings — ফিল্ডের তালিকা](#৩-hr-settings--ফিল্ডের-তালিকা-কোম্পানিভিত্তিক)
4. [স্কোপ — কোন Phase-এ কী](#৪-স্কোপ--কোন-phase-এ-কী)
5. [ডেটা মডেল](#৫-ডেটা-মডেল)
6. [ফিচারের নকশা](#৬-ফিচারের-নকশা) (লগইন, ছুটি, আগে বের হওয়া, payslip, স্টাফের কেনাকাটা, ভ্রমণ, কর্মীর পক্ষে খরচ)
7. [Payroll হিসাব ও Payroll Run](#৭-payroll-হিসাব-ও-payroll-run)
8. [টাকার হিসাবের নিয়ম ও ফাঁদ](#৮-টাকার-হিসাবের-নিয়ম-ও-ফাঁদ)
9. [Permissions, UI, Jobs, Audit](#৯-permissions-ui-jobs-audit)
10. [কোডে যাচাই করা তথ্য](#১০-কোডে-যাচাই-করা-তথ্য-২০২৬-১২-১৮)
11. [ধাপে ধাপে ইমপ্লিমেন্টেশন (ফেজ ও ধাপের কার্ড)](#১১-ধাপে-ধাপে-ইমপ্লিমেন্টেশন)
12. [খোলা বিষয় — কোনটা কোন ধাপ আটকায়](#১২-খোলা-বিষয়--কোনটা-কোন-ধাপ-আটকায়)
13. [টেস্ট পরিকল্পনা](#১৩-টেস্ট-পরিকল্পনা)
14. [ঝুঁকি ও সিদ্ধান্ত](#১৪-ঝুঁকি-ও-সিদ্ধান্ত)
- [পরিশিষ্ট ক — কর্পোরেট সুবিধার তালিকা](#পরিশিষ্ট-ক--কর্পোরেট-সুবিধার-তালিকা-সিদ্ধান্ত-২৭)
- [পরিশিষ্ট খ — এই সংস্করণে ঠিক করা অসঙ্গতি](#পরিশিষ্ট-খ--এই-সংস্করণে-ঠিক-করা-অসঙ্গতি)

---

## ১. মডিউলের উদ্দেশ্য ও মূল নীতি

প্রতিটা কোম্পানির কর্মীদের তথ্য, হাজিরা, ছুটি, বেতন, অগ্রিম, স্টাফের কেনাকাটা, ভ্রমণের খরচ আর কর্মীর পক্ষে খরচ এক জায়গায় রাখা।
বেতন দেওয়াটা বিদ্যমান **Voucher → Fund Source → Expense** হিসাবের ভেতর দিয়ে যাবে। এতে বেতনের খরচ আলাদা খাতায়
না থেকে কোম্পানির আসল হিসাবে ঢুকবে।

```txt
Employee প্রোফাইল (কোম্পানিভিত্তিক) + কর্মীর নিজের লগইন
→ হাজিরা (প্রতিদিন, হাতে এন্ট্রি) + ছুটির আবেদন (কর্মীর লগইনে) / অনুমোদন (ম্যানেজমেন্ট)
→ মাস শেষে Payroll Run (draft) — হাজিরা, ছুটি, অগ্রিম, কেনাকাটা, খরচ থেকে হিসাব
→ রিভিউ → অনুমোদন (lock)
→ বেতন প্রদান = প্রতি মাধ্যমে একটা Debit Voucher (business_expense) → যার যার Fund Source থেকে টাকা বের হয়
→ Expense (category: বেতন) + TransactionLedger — বিদ্যমান হিসাব অপরিবর্তিত থাকে
→ Payslip (প্রিন্ট/PDF, বাংলা + ইংরেজি), কর্মী নিজের লগইনে দেখেন
```

**মূল নীতি:**

1. **বিদ্যমান হিসাব আবার লেখা হবে না।** টাকা বের হওয়া বা ঢোকা মানে একটা `Voucher`। Voucher-এর verify/approve flow,
   Fund Source-এর balance, Expense আর TransactionLedger যেভাবে চলছে সেভাবেই চলবে। Voucher প্ল্যানের তিনটা নিয়ম এখানেও মানা হবে:
   - Rule 1: মালামাল কেনা খরচ নয়।
   - Rule 2: বেতন খরচ।
   - Rule 5: টাকার কোনো রেকর্ড hard delete হবে না, ভুল হলে উল্টো এন্ট্রি দিয়ে ঠিক করা হবে।
2. **Employee আর User আলাদা মডেল।** HR-এর তথ্য (বেতন, হাজিরা, ব্যাংক নম্বর) `User`-এ রাখা হবে না।
   সিদ্ধান্ত ২৩ অনুযায়ী **প্রতিটা কর্মীর লগইন খোলা হবে।** তবে লগইন খোলা একটা আলাদা কাজ ("লগইন খুলুন")।
   তাই কর্মী তৈরির মুহূর্তে `user_id` খালি থাকতে পারে (nullable)। লগইন খোলার পর `employees.user_id` দিয়ে কর্মী তাঁর `User`-এর সাথে যুক্ত হন।
3. **কোম্পানিভিত্তিক আলাদা ডেটা।** প্রতিটা নতুন মডেলে `company_id`, `BelongsToCompany` আর `CompanyScope` থাকবে,
   আর প্রতিটা মডেল `MultiCompanyIsolationTest`-এ যোগ হবে। একজন মানুষ দুই কোম্পানিতে কাজ করলে দুই কোম্পানিতে তাঁর
   দুইটা আলাদা Employee রেকর্ড থাকবে।
4. **সংবেদনশীল তথ্য এনক্রিপ্টেড থাকবে।** NID, ব্যাংক অ্যাকাউন্ট আর মোবাইল ব্যাংকিং নম্বর `encrypted` cast দিয়ে রাখা হবে।
   বেতনের অঙ্ক দেখতে আলাদা permission লাগবে।
5. **Bilingual.** সব UI string `__()` দিয়ে যাবে, আর `lang/en.json` ও `lang/bn.json` দুই ফাইলেই যোগ হবে।
6. **কোনো নিয়মের মান আমরা বানাব না।** সংখ্যা (কত দিন, কত শতাংশ, কত টাকা) owner বা ম্যানেজমেন্ট দেবেন, admin সেটিংয়ে বসাবেন।
   কোনো সেটিং খালি থাকলে ওই নিয়ম বন্ধ থাকবে।
7. **সময় বাংলাদেশের।** অ্যাপের `config/app.php`-এ timezone `UTC` সেট করা। কিন্তু অফিস সময়, late, ছুটির তারিখ আর মাসের সীমা সব
   `Asia/Dhaka` সময়ে ধরা হবে। HR কোড সময় নেবে একটাই জায়গা থেকে, `App\Support\Hr\HrClock`। কোথাও খালি `now()` বা `today()` লেখা যাবে না।

---

## ২. Owner-এর সিদ্ধান্ত (১–৩০)

| # | প্রশ্ন | সিদ্ধান্ত | ডিজাইনে প্রভাব |
|---|---|---|---|
| ১ | কোন কোম্পানিতে HR চালু | **কোম্পানিভিত্তিক টগল** | `companies.hr_module_enabled` (ডিফল্ট বন্ধ)। বন্ধ থাকলে HR cluster দেখা যাবে না |
| ২ | বেতনের কাঠামো | **শুধু মোট বেতন** | salary structure-এ শুধু `gross_amount`। Basic বা বাড়িভাড়ার মতো ভাগ থাকবে না (Phase 4-এর আগে) |
| ৩ | বেতনের ভিত্তি | **মাসিক** | শুধু মাসিক বেতন। দৈনিক বা ঘণ্টাভিত্তিক বেতন থাকবে না |
| ৪ | শিফট | **একটাই শিফট। সময় আর সাপ্তাহিক ছুটি Admin সেটিং থেকে** | আলাদা shift টেবিল লাগবে না (Phase 4-এর আগে)। অফিস শুরু-শেষ আর সাপ্তাহিক ছুটির দিন HR Settings-এ থাকবে |
| ৫ | Late | **Admin থেকে সেট করা যাবে** | late কখন ধরা হবে (grace মিনিট) আর কাটার নিয়ম সেটিংয়ে থাকবে, টগলসহ |
| ৬ | ওভারটাইম | **সেটিং + চালু/বন্ধ টগল** | টগল বন্ধ থাকলে OT-এর ঘর আর হিসাব কোথাও দেখাবে না |
| ৭ | ছুটির ধরন | **Admin সেটিং থেকে** | `leave_types` admin-এ তৈরি হবে। কোনো ধরন seed করা হবে না |
| ৮ | সরকারি ছুটি | **সরকারি তালিকা + সম্পাদনা** | admin সরকারি ছুটির তালিকা CSV থেকে import করবেন, তারপর দরকারমতো বদলাবেন। কোডে কোনো তালিকা থাকবে না |
| ৯ | উৎসব বোনাস | **সেটিং + টগল** | বছরে কয়টা বোনাস, কত টাকা, কত মাস চাকরি হলে পাবে — সব সেটিংয়ে |
| ১০ | অগ্রিম/লোন | **ক্ষেত্রবিশেষে দেওয়া হয় — অপশন থাকবে** | অগ্রিম ফিচার টগলসহ থাকবে। প্রতিটা অগ্রিমে ঠিক করা যাবে এককালীন কাটা হবে নাকি কিস্তিতে |
| ১১ | পেমেন্ট মাধ্যম | **নগদ, ব্যাংক, মোবাইল ব্যাংকিং** | তিনটাই থাকবে। প্রতিটা মাধ্যমের জন্য আলাদা Voucher আর আলাদা Fund Source |
| ১২ | হাজিরা | **Admin/Manager হাতে এন্ট্রি দেবেন** | শুধু panel-এর মাসিক গ্রিড। মোবাইল check-in বা মেশিন Phase 4-এর আগে নয় |
| ১৩ | TDS / PF | **সেটিং + টগল** | দুটোর আলাদা টগল আর হার সেটিংয়ে |
| ১৪ | বিক্রয় কমিশন | **সেটিং + টগল** | Order ডেটা থেকে কমিশন, নিয়ম সেটিংয়ে (Phase 3) |
| ১৫ | অনুমোদন/প্রদান | **Role থেকে ঠিক হবে** | `hr.payroll.prepare/approve/pay` যেকোনো role-এ দেওয়া যাবে। Super Admin ছাড়া কোনো role-এ আগে থেকে দেওয়া থাকবে না |
| ১৬ | দুপুরের লাঞ্চ (২০২৬-১২-১২) | **কর্মী নিজের খরচে করবেন** | লাঞ্চ ভাতা বা লাঞ্চ বাবদ কাটার কোনো লাইন বা সেটিং থাকবে না। লাঞ্চ বিরতিও আলাদা করে ট্র্যাক হবে না |
| ১৭ | অতিরিক্ত অগ্রিম (২০২৬-১২-১২) | **প্রয়োজনে নিতে পারবেন, বেতন থেকে কাটা যাবে** | সিদ্ধান্ত ১০-এর অগ্রিম ফিচারই। সীমা আর অনুমোদনের নিয়ম **Phase 2-তে** ঠিক হবে (owner) |
| ১৮ | অফিসে ঢোকা (২০২৬-১২-১২) | **নির্দিষ্ট সময়ের মধ্যে ঢুকতে হবে** | সিদ্ধান্ত ৫-এর late নিয়মই প্রযোজ্য |
| ১৯ | অফিস ছাড়া (২০২৬-১২-১২) | **নির্দিষ্ট সময়ের আগে ছাড়া যাবে না। আগে বের হলে late-এর মতো আলাদা টার্ম ("আগে বের হওয়া", early leave) থাকবে** | late-এর মতোই আলাদা সেটিং, আলাদা গণনা, আলাদা কাটার লাইন (অংশ ৬.৩) |
| ২০ | ছুটির আবেদন (২০২৬-১২-১২) | **কর্মী নিজের লগইন থেকে আবেদন করবেন। ম্যানেজমেন্ট অনুমোদন দিলেই ছুটি পাবেন** | কর্মীর লগইন আর একটা ছোট self-service অংশ লাগবে (অংশ ৬.২) |
| ২১ | ছুটির নিয়ম (২০২৬-১২-১২) | **কর্পোরেট লেভেলের ছুটির নিয়ম প্রযোজ্য হবে** | নিয়মের সংখ্যা আমরা বসাব না। ম্যানেজমেন্ট দেবেন, admin ছুটির ধরনের সেটিংয়ে বসাবেন |
| ২২ | আবেদন ছাড়া বা অনুমোদনের আগে অনুপস্থিতি (২০২৬-১২-১২) | **আলাদা করে রাখা হয়েছে। পরে ম্যানেজমেন্টের সাথে বসে ঠিক হবে** | অমীমাংসিত (অংশ ১২)। সিদ্ধান্ত না হওয়া পর্যন্ত সিস্টেম এর জন্য নিজে থেকে কিছু কাটবে না |
| ২৩ | লগইনহীন কর্মী (২০২৬-১২-১২) | **লগইনহীন কর্মীদেরও লগইন খোলা হবে** | প্রতিটা কর্মীর লগইন থাকবে (অংশ ৬.১) |
| ২৪ | স্টাফের কেনাকাটা (২০২৬-১২-১৫) | **স্টাফ অফিস থেকে কিছু নিলে সেটা তাঁর বেতন থেকে আপনা থেকে কাটা যাবে** | বিক্রয়ের ফর্মে "ক্রেতা: গ্রাহক / স্টাফ" বাছাই থাকবে (অংশ ৬.৫) |
| ২৫ | গ্রাহক আর স্টাফের হিসাব (২০২৬-১২-১৫) | **গ্রাহকের হিসাব আলাদা, স্টাফের হিসাব আলাদা** | স্টাফ-ক্রেতা গ্রাহক তালিকা, ঝুঁকি স্কোর, বকেয়া সতর্কবার্তা আর গ্রাহকের রিপোর্টে আসবেন না। স্টাফের নিজস্ব খাতা থাকবে |
| ২৬ | কর্মীর payslip (২০২৬-১২-১৫) | **কর্মী নিজের payslip দেখতে পারবেন। প্রতিটা payslip-এ শুধু ওই মাসের হিসাব থাকবে। আগের সব মাসের payslip-ও দেখা যাবে** | payslip-এ থাকবে কত পেলেন, কত খরচ করলেন, অগ্রিম কত নিলেন ও কত কাটা হলো, আর কোন পণ্য নিলেন (অংশ ৬.৪) |
| ২৭ | কর্পোরেট তালিকা (২০২৬-১২-১৫) | **তালিকার সবকিছু লাগবে** (C1–C5, O1–O24, L1–L6) | পরিশিষ্ট ক |
| ২৮ | শেষের কাজ (২০২৬-১২-১৫) | **fingerprint check-in, একাধিক শিফট, বেতনের ভাগ আর বার্ষিক আয়কর সনদ সবার শেষে। তারপর নিয়োগ মডিউল, তারপর কর্মক্ষমতা মূল্যায়ন** | Phase 4–6। এখনকার ডেটা মডেল এমনভাবে বানানো হবে যাতে পরে এগুলো যোগ করতে আগের কিছু ভাঙতে না হয় |
| ২৯ | অফিসের কাজে ভ্রমণ ও খরচ (২০২৬-১২-১৬) | **স্টাফকে অফিসের কাজে বিভিন্ন জায়গায় যেতে হলে তার খরচ অফিস বহন করে** | এটা বেতনের অংশ নয়। আলাদা "ভ্রমণ ও খরচ" প্রবাহ থাকবে (অংশ ৬.৬) |
| ৩০ | কর্মীর পক্ষে অফিসের খরচ (২০২৬-১২-১৭) | **অফিস স্টাফের হয়ে কোনো খরচ করলে: অফিস অনুমতি দিলে অফিসের খরচ, না দিলে স্টাফের বেতন থেকে কাটা** | আলাদা "কর্মীর পক্ষে খরচ" রেকর্ড, প্রতিটার সাথে সিদ্ধান্ত (অংশ ৬.৭) |

> **নিয়ম:** যে ফিচারের টগল বন্ধ বা সেটিং খালি, সেটা payroll-এর হিসাবে কোনো প্রভাব ফেলবে না। টগল চালু থাকলেও কোনো
> প্রয়োজনীয় মান খালি থাকলে payroll run তৈরির সময় সতর্কবার্তা দেখাবে, আর ওই নিয়ম প্রয়োগ হবে না।
>
> Bangladesh Labour Act 2006 (সংশোধিত) অনুযায়ী ছুটি, বোনাস আর বেতন থেকে কাটার কিছু বাধ্যতামূলক নিয়ম থাকতে পারে।
> সঠিক মান owner বা তাঁর হিসাবরক্ষক সেটিংয়ে দেবেন। আইনের কোনো সংখ্যা কোডে বসানো হবে না।

---

## ৩. HR Settings — ফিল্ডের তালিকা (কোম্পানিভিত্তিক)

সেটিংগুলো থাকবে `hr_settings` টেবিলে (প্রতি কোম্পানিতে একটা row, `company_id` unique)। নিচের কোনো ফিল্ডের ডিফল্ট মান নেই।
টেবিলটা কোন ধাপে আসবে, তা "যোগ হবে" কলামে দেখানো আছে। পরের ধাপের ঘর সেই ধাপের migration-এ যোগ হবে।
এতে আগে থেকে না-ব্যবহৃত কলাম জমা হবে না।

| গ্রুপ | ফিল্ড | যোগ হবে |
|---|---|:---:|
| অফিস সময় | `office_start_time`, `office_end_time`, `weekly_off_days` (json) | ধাপ ১.১ |
| মাসের দিন গণনা | `salary_day_basis`: calendar_days \| working_days \| fixed_days (+ `fixed_days_count`) → অনুপস্থিতি বা বিনা বেতনে ছুটির জন্য এক দিনের বেতন = gross ÷ এই দিন | ধাপ ১.১ |
| আনুপাতিক বেতন | `prorate_joiners_leavers` (bool) — মাসের মাঝে যোগ দিলে বা চলে গেলে | ধাপ ১.১ |
| টাকার রাউন্ডিং | `net_rounding`: খালি (রাউন্ড হবে না) \| nearest_1 \| nearest_10 ইত্যাদি — owner বাছবেন (অংশ ৮.২) | ধাপ ১.১ |
| অনুমোদন | `allow_self_approval` (bool — যিনি run তৈরি করেছেন তিনি নিজে অনুমোদন করতে পারবেন কি না), `leave_approver_mode`: reporting_manager_only \| any_with_permission (C1) | ধাপ ১.১ |
| ছুটি | `allow_leave_beyond_balance` (bool) — ব্যালান্সের বেশি চাইলে বিনা বেতনে ধরা, নাকি আটকানো | ধাপ ১.৩ |
| Late | `late_enabled`, `late_grace_minutes`, `late_deduction_enabled`, `late_count_per_day_deduction` (যেমন "N-টা late = ১ দিনের বেতন") | ধাপ ১.৪ |
| আগে বের হওয়া | `early_leave_enabled`, `early_leave_grace_minutes`, `early_leave_deduction_enabled`, `early_leave_count_per_day_deduction` | ধাপ ১.৪ |
| অনুপস্থিতি | `absent_deduction_enabled` — আবেদন ছাড়া বা অনুমোদনের আগে অনুপস্থিতির কাটা (সিদ্ধান্ত ২২: বন্ধ থাকবে, ম্যানেজমেন্ট ঠিক করলে চালু হবে) | ধাপ ১.৪ |
| হিসাব | `salary_expense_category_id`, `voucher_mode`: pending_review \| auto_approve, `default_fund_source_cash_id`, `default_fund_source_bank_id`, `default_fund_source_mobile_id` | ধাপ ১.৭ |
| payslip | `payslip_visible_from`: approved \| paid | ধাপ ১.৮ |
| অগ্রিম | `advance_enabled`, `advance_max_amount` (nullable), `advance_max_installments` (nullable) | ধাপ ২.১ |
| বকেয়া কাটার সীমা | `staff_dues_max_deduction_percent` (nullable) — এক মাসে বেতনের সর্বোচ্চ কত শতাংশ কাটা যাবে। অগ্রিম, স্টাফের কেনাকাটা, কর্মীর পক্ষে খরচ আর ভ্রমণের বাকি অগ্রিম সব মিলিয়ে একটাই সীমা | ধাপ ২.১ |
| কর্মীর পক্ষে খরচ | `charge_enabled`, `charge_decide_before_payment` (bool), `charge_dispute_enabled`, `charge_split_enabled` | ধাপ ২.২ |
| স্টাফের কেনাকাটা | `staff_purchase_enabled`, `staff_purchase_recorded_at`: order_created \| order_confirmed \| order_delivered, `staff_purchase_price_basis`: selling_price \| cost_price \| discount_percent (+ `staff_purchase_discount_percent`) | ধাপ ২.৩ |
| ওভারটাইম | `overtime_enabled`, `overtime_rate_type`: per_hour_fixed \| gross_multiplier, `overtime_rate_value`, `overtime_hour_divisor` (gross ÷ ? = এক ঘণ্টার বেতন) | ধাপ ২.৪ |
| উৎসব বোনাস | `bonus_enabled`, `bonus_percent_of_gross`, `bonus_min_service_months` (বোনাসের নাম আর মাস প্রতিবার payroll run-এ বাছাই হবে) | ধাপ ২.৪ |
| TDS | `tds_enabled`, `tds_mode`: fixed_per_employee \| percent, `tds_percent` | ধাপ ২.৪ |
| PF | `pf_enabled`, `pf_employee_percent`, `pf_employer_percent` | ধাপ ২.৪ |
| ভ্রমণ ও খরচ | `trip_module_enabled`, `trip_advance_enabled`, `trip_receipt_required` (none \| all \| above_threshold) + `trip_receipt_threshold`, `per_diem_enabled`, `mileage_enabled` + `mileage_rate_per_km`, `expense_limit_per_day` / `expense_limit_per_trip` (nullable), `trip_unsettled_deduct_after_days` (nullable) | ধাপ ২.৬ |
| কমিশন | `commission_enabled` (নিয়মের বিস্তারিত Phase 3-এ owner-এর সাথে ঠিক হবে) | ধাপ ৩.৪ |

> `salary_day_basis`, `prorate_joiners_leavers`, `allow_leave_beyond_balance` আর `net_rounding` নিয়ে owner এখনো কিছু বলেননি।
> তাই এগুলো সেটিং হিসেবে থাকবে, admin নিজে বেছে নেবেন। admin বাছাই না করা পর্যন্ত payroll run তৈরি করা যাবে না
> (অংশ ১১, ধাপ ১.৬-এর "আটকানোর শর্ত")।

---

## ৪. স্কোপ — কোন Phase-এ কী

| Phase | কী আসবে | ধাপ |
|---|---|---|
| **1 (মূল)** | `hr_module_enabled` টগল ও HR Settings; বিভাগ, পদবি, Employee প্রোফাইল, ডকুমেন্ট, রিপোর্টিং ম্যানেজার (C1); কর্মীর লগইন খোলা আর অন্য panel থেকে আটকানো | ১.১–১.২ |
| 1 | ছুটির ধরন, ব্যালান্স, কর্মীর লগইনে আবেদন, অনুমোদন, সরকারি ছুটি CSV import, ছুটির ক্যালেন্ডার (C3), নোটিফিকেশন (C2) | ১.৩ |
| 1 | হাজিরা — হাতে এন্ট্রি, মাসিক গ্রিড, late আর আগে বের হওয়া (টগলসহ) | ১.৪ |
| 1 | PayrollCalculator; Payroll Run (draft → অনুমোদন → প্রদান); payment method অনুযায়ী Voucher/Expense; বেতন প্রদানের শিট (C5) | ১.৫–১.৭ |
| 1 | কর্মীর "আমার payslip" (মাসওয়ারি, আগের সব মাসসহ) (O15) | ১.৮ |
| **2 (হিসাব ও কর্মীর খাতা)** | স্টাফের খাতা (ledger); অগ্রিম/লোন (এককালীন বা কিস্তি) | ২.১ |
| 2 | কর্মীর পক্ষে অফিসের খরচ (সিদ্ধান্ত ৩০) | ২.২ |
| 2 | স্টাফের কেনাকাটা বেতন থেকে অটো কাটা (সিদ্ধান্ত ২৪, ২৫) | ২.৩ |
| 2 | ওভারটাইম, উৎসব বোনাস, TDS/PF (সব টগলসহ) | ২.৪ |
| 2 | চাকরি ছাড়া ও চূড়ান্ত হিসাব (C4); বেতন আটকে রাখা ও বকেয়া (O13) | ২.৫ |
| 2 | অফিসের কাজে ভ্রমণ ও খরচ (O14), বাইরে ডিউটির চিহ্ন (O3-এর অংশ), দৈনিক ভাতা ও কিমি ভাতা (টগল) | ২.৬ |
| 2 | HR রিপোর্ট (হাজিরা সারাংশ, বেতন রেজিস্টার, বিভাগভিত্তিক খরচ, স্টাফের হিসাব) | ২.৭ |
| **3 (বাকি সব অপশন)** | হাজিরা ও ছুটির অপশন: O1, O2, O3-এর বাকি অংশ (WFH), O4–O7 | ৩.১ |
| 3 | কর্মী ও সংগঠন: O8–O12, O16, O24 | ৩.২ |
| 3 | নীতি, শৃঙ্খলা ও যোগাযোগ: O17–O21, O23 | ৩.৩ |
| 3 | গ্র্যাচুইটি (O22), বিক্রয় কমিশন | ৩.৪ |
| **4 (hardware ও জটিল নিয়ম — সবার শেষে)** | একাধিক শিফট ও রোস্টার (L4), বেতনের ভাগ (L5), fingerprint/লোকেশন check-in (L3), বার্ষিক আয়কর সনদ (L6) | ৪.১–৪.৪ |
| **5** | নিয়োগ মডিউল (L1) — আলাদা প্ল্যান ফাইল | ৫.১ |
| **6** | কর্মক্ষমতা মূল্যায়ন (L2) — আলাদা প্ল্যান ফাইল | ৬.১ |

---

## ৫. ডেটা মডেল

সব টেবিলে `company_id` থাকবে। এটা foreign key, কিন্তু `cascadeOnDelete` নয়, `restrictOnDelete`। কারণ কোম্পানি মুছে ফেলার কাজ
`CompanyDeletionService` দিয়ে হয়। সব মডেলে `BelongsToCompany` থাকবে। টাকার সব কলাম `decimal(14,2)`।
যে index বা foreign key-এর স্বয়ংক্রিয় নাম ৬৪ অক্ষর ছাড়ায়, তার নাম হাতে দেওয়া হবে (`MigrationIdentifierLengthTest`)।

### ৫.১ ER সারসংক্ষেপ

```txt
Company ─┬─ HrSetting (কোম্পানিতে একটা)
         ├─ HrDepartment ──< Employee >── HrDesignation
         │                     │  ├── user_id → User (nullable — "লগইন খুলুন"-এর পরে বসে)
         │                     │  └── reports_to_employee_id → Employee (C1)
         │                     ├──< EmployeeDocument
         │                     ├──< EmployeeSalaryStructure (effective_from অনুযায়ী ইতিহাস)
         │                     ├──< AttendanceRecord (প্রতিদিন একটা)
         │                     ├──< LeaveRequest >── LeaveType
         │                     ├──< LeaveBalance (বছর × ছুটির ধরন)
         │                     ├──< EmployeeAdvance                         (Phase 2)
         │                     ├──< EmployeeCharge (কর্মীর পক্ষে খরচ)        (Phase 2)
         │                     ├──< OfficialTrip ──< TripExpenseItem        (Phase 2)
         │                     │         └──< TripSettlement
         │                     └──< EmployeeLedgerEntry (স্টাফের নিজস্ব খাতা)  (Phase 2)
         │                              source: Order (buyer_type = staff) | EmployeeAdvance |
         │                                      EmployeeCharge | OfficialTrip | PayrollItem
         ├─ HrHoliday
         └─ PayrollRun ──< PayrollItem (প্রতি কর্মী একটা) ──< PayrollItemLine (আয়/কাটার প্রতিটা লাইন)
                  └──< payroll_run_vouchers >── Voucher (প্রতি payment method একটা)
```

### ৫.২ Phase 1-এর টেবিল

**`hr_settings`** — অংশ ৩-এর ফিল্ড; `company_id` unique।

**`hr_departments`** — `id, company_id, name, is_active, softDeletes` · unique(company_id, name)

**`hr_designations`** — `id, company_id, name, is_active, softDeletes` · unique(company_id, name)

**`employees`**
```txt
id, company_id, employee_code (কোম্পানিভিত্তিক sequence — GeneratesSequentialNumber, যেমন EMP-0001)
user_id (nullable; unique(company_id, user_id))
reports_to_employee_id (nullable, একই কোম্পানির কর্মী — C1)
name, phone, email (nullable), photo_path (nullable, CompanyStorageService)
hr_department_id, hr_designation_id
employment_type        enum: permanent, probation, contract, part_time
(pay_basis কলাম নেই — owner-এর সিদ্ধান্ত ৩: শুধু মাসিক বেতন)
join_date, confirmation_date (nullable), exit_date (nullable), exit_reason (nullable)
status                 enum: active, on_leave, resigned, terminated
nid_number             encrypted
date_of_birth, gender, blood_group, present_address, permanent_address (nullable)
emergency_contact_name, emergency_contact_phone (nullable)
payment_method         enum: cash, bank, mobile_banking
bank_name, bank_account_number (encrypted), mobile_banking_provider, mobile_banking_number (encrypted)
notes, timestamps, softDeletes
```
> কর্মী চলে গেলে রেকর্ড মোছা হবে না। `status` = resigned/terminated হবে আর `exit_date` বসবে, পুরনো payroll-এর ইতিহাস ঠিক থাকবে।
> যে কর্মীর payroll, খাতা বা টাকার কোনো রেকর্ড আছে, তাঁকে Trash-এও পাঠানো যাবে না (`LinkedRecordsGuard`)।

**`employee_documents`** — `id, company_id, employee_id, type (nid, cv, appointment_letter, other), title, file_path (private disk), uploaded_by, softDeletes`

**`employee_salary_structures`** — বেতনের ইতিহাস রাখার জন্য। বেতন বাড়লে নতুন row যোগ হয়, পুরনোটা বদলায় না।
```txt
id, company_id, employee_id, effective_from, gross_amount   (owner: শুধু মোট বেতন, কোনো ভাগ নেই)
tds_fixed_amount (nullable — tds_mode = fixed_per_employee হলে; কলামটা ধাপ ২.৪-এ যোগ হবে)
created_by, note
unique(employee_id, effective_from)
```

**`hr_holidays`** — `id, company_id, date, name, is_paid, source (import, manual)` · unique(company_id, date)
> সরকারি ছুটির তালিকা admin CSV থেকে import করবেন (কলাম: date, name)। তারপর তালিকায় যোগ, বাদ বা সম্পাদনা করবেন।

**`attendance_records`**
```txt
id, company_id, employee_id, date (Asia/Dhaka তারিখ)
status enum: present, absent, half_day, leave, holiday, weekly_off
is_late (bool), late_minutes, is_early_leave (bool), early_leave_minutes
   (late আর আগে বের হওয়া একই দিনে দুটোই হতে পারে, তাই এগুলো আলাদা চিহ্ন, status-এর অংশ নয়)
check_in_at, check_out_at (nullable), worked_minutes
overtime_minutes (ধাপ ২.৪-এ যোগ), work_mode (ধাপ ২.৬-এ যোগ: office, field; ধাপ ৩.১-এ wfh)
source enum: manual    (owner: শুধু হাতে এন্ট্রি; Phase 4-এ নতুন মান যোগ হবে)
leave_request_id (nullable — অনুমোদিত ছুটি থেকে বসলে)
recorded_by, note
unique(employee_id, date)
```

**`leave_types`** — `id, company_id, name, annual_quota_days, is_paid, carry_forward (bool), max_carry_forward_days (nullable), is_active, softDeletes`
কর্পোরেট নিয়মের জন্য কয়েকটা ঐচ্ছিক ঘর থাকবে। সবগুলো nullable, কোনোটার ডিফল্ট নেই। খালি মানে ওই নিয়ম নেই।
- `min_notice_days`: কত দিন আগে আবেদন করতে হবে।
- `max_consecutive_days`: একটানা সর্বোচ্চ কত দিন।
- `allow_half_day`: অর্ধদিন নেওয়া যাবে কি না।
- `document_required_after_days`: কত দিনের বেশি হলে কাগজ বা সনদ লাগবে।
- `eligible_after_months`: চাকরির কত মাস পর থেকে এই ছুটি পাওয়া যাবে।
- **নতুন:** `count_non_working_days`। ছুটির মাঝে সাপ্তাহিক ছুটি বা সরকারি ছুটি পড়লে সেই দিনগুলো ছুটির দিন হিসেবে গোনা হবে কি না (sandwich নিয়ম)।
  খালি বা `false` হলে গোনা হবে না।

> কোনো ছুটির ধরন আগে থেকে seed করা হবে না (সিদ্ধান্ত ৭, ২১)।

**`leave_balances`** — `id, company_id, employee_id, leave_type_id, year, entitled_days, used_days, carried_forward_days` · unique(employee_id, leave_type_id, year)

**`leave_requests`**
```txt
id, company_id, employee_id, leave_type_id, from_date, to_date, days (decimal 4,1 — অর্ধদিন সাপোর্ট)
reason, status enum: pending, approved, rejected, cancelled
requested_by (কর্মীর নিজের User), reviewed_by, reviewed_at, review_note, attachment_path (nullable)
```
নিয়মগুলো:
- `pending` অবস্থায় কিছুই বদলায় না। হাজিরা আর ব্যালান্স আগের মতো থাকে। ছুটি কার্যকর হয় শুধু `approved` হলে (সিদ্ধান্ত ২০)।
- কর্মী নিজের `pending` আবেদন বাতিল করতে পারবেন।
- কেউ নিজের আবেদন নিজে অনুমোদন করতে পারবেন না। এটা সবসময় নিষেধ, `allow_self_approval` টগল এখানে খাটে না।
- অনুমোদন হলে দুটো কাজ একই transaction-এ হবে: ওই দিনগুলোর `attendance_records` `leave` স্ট্যাটাসে বসবে, আর `leave_balances.used_days` বাড়বে।
- **বছর পার হওয়া ছুটি** (যেমন ৩০ ডিসেম্বর থেকে ৩ জানুয়ারি): প্রতিটা বছরের দিন সেই বছরের ব্যালান্স থেকে কাটা হবে।
  নতুন বছরের ব্যালান্স তখনো তৈরি না হয়ে থাকলে অনুমোদনের সময় তৈরি হবে।
- একই কর্মীর একই দিনে দুটো `pending`/`approved` আবেদন থাকতে পারবে না।

**`payroll_runs`**
```txt
id, company_id, payroll_number (PR-2026-09), period_year, period_month, period_start, period_end
status enum: draft, approved, paid, cancelled
total_gross, total_deductions, total_net
settings_snapshot (json — হিসাবের সময় যে HR Settings ছিল; approve-এর পর আর বদলায় না)
prepared_by, approved_by, approved_at, paid_at, reopen_reason (nullable)
active_period_key (nullable, generated: status ≠ cancelled হলে "company-year-month", নইলে null)
unique(active_period_key)  → এক মাসে একটাই সক্রিয় run; বাতিল run-এর পর আবার তৈরি করা যায়
```
> "বাতিল run বাদে unique" সরাসরি MySQL-এ হয় না। তাই এই nullable কলামে unique দেওয়া হবে। MySQL আর SQLite দুটোতেই
> একাধিক `NULL` চলে, তাই বাতিল run-এ কলামটা খালি থাকলে কোনো সমস্যা হবে না।

**`payroll_items`** — প্রতি run-এ প্রতি কর্মীর একটা row
```txt
id, company_id, payroll_run_id, employee_id, salary_structure_id (যে কাঠামো থেকে হিসাব হয়েছে)
working_days, present_days, absent_days, leave_days_paid, leave_days_unpaid, late_count, early_leave_count
gross_amount, total_earnings, total_deductions, net_amount, rounding_adjustment
payment_method (হিসাবের সময়ের ছবি), paid_at (nullable), note
unique(payroll_run_id, employee_id)
```

**`payroll_item_lines`** — প্রতিটা আয় বা কাটা আলাদা লাইনে থাকে, তাই payslip-এ পুরো হিসাব দেখা যায়
```txt
id, company_id, payroll_item_id, type enum: earning, deduction
code   earning:   salary, overtime, bonus, commission, arrears, adjustment_plus
       deduction: unpaid_absence, unpaid_leave, late, early_leave,          ← "আয় কমানো" (অংশ ৮.৩)
                  tds, pf,                                                 ← "আটকে রাখা" (সরকার/তহবিলের পাওনা)
                  advance_recovery, staff_purchase, staff_charge,          ← "পাওনা আদায়"
                  trip_advance_recovery, adjustment_minus
label, amount, sort_order
source_type/source_id (nullable morph — EmployeeAdvance, EmployeeCharge, OfficialTrip, Order)
meta (json, nullable — payslip-এর পণ্যের তালিকা ইত্যাদির ছবি)
```
> code-এর তালিকা `App\Models\Hr\PayrollItemLine::CODES`-এ একটা জায়গায় থাকবে। প্রতিটা code-এর সাথে থাকবে তার "ধরন"
> (আয় কমানো, আটকে রাখা, নাকি পাওনা আদায়)। Phase 1-এ শুধু salary, unpaid_*, late, early_leave আর adjustment code ব্যবহার হবে।

**`payroll_run_vouchers`** — `id, company_id, payroll_run_id, voucher_id, payment_method, amount` · unique(payroll_run_id, payment_method)

### ৫.৩ Phase 2-এর টেবিল

**`employee_advances`**
```txt
id, company_id, employee_id, advance_number, amount, issued_on, reason
recovery_mode enum: one_time, installments; installment_amount (nullable), start_recovery_month
remaining_amount, status enum: requested, approved, issued, settled, cancelled
approved_by, voucher_id (অগ্রিম দেওয়ার Debit Voucher), note
```
> **Voucher-এর transaction_type:** বিদ্যমান তালিকায় (`Voucher::TRANSACTION_TYPES`) কর্মীকে অগ্রিম দেওয়ার কোনো ধরন নেই।
> অগ্রিম খরচ নয়, এটা কর্মীর কাছে অফিসের পাওনা। তাই নতুন ধরন `employee_advance` যোগ হবে, আর সেটা `NON_EXPENSE_TRANSACTION_TYPES`-এও থাকবে।
> **সাথে `VoucherService::applyAccountingEffect()`-এ এর জন্য একটা `match` শাখা যোগ করতে হবে** (`bookAccountLedger($voucher, 'out')`)।
> নইলে Voucher approve হলেও টাকা বের হওয়ার হিসাব কোথাও বসবে না (অংশ ১০, তথ্য ১)।
> ভ্রমণের অগ্রিম আর "আগে টাকা, পরে সিদ্ধান্ত"-এর খরচও এই ধরন ব্যবহার করবে।

**`employee_ledger_entries`** — স্টাফের নিজস্ব খাতা, গ্রাহকের খাতা থেকে সম্পূর্ণ আলাদা
```txt
id, company_id, employee_id, entry_date
kind enum: purchase, purchase_reversed, purchase_recovered,
           advance_given, advance_recovered,
           trip_advance_given, trip_advance_settled, trip_advance_recovered,
           charge_on_behalf, charge_recovered, charge_reversed,
           cash_repaid, adjustment
direction enum: debit (কর্মীর কাছে পাওনা বাড়ে), credit (কমে)
amount decimal(14,2)
source_type/source_id (morph — Order, EmployeeAdvance, EmployeeCharge, OfficialTrip, PayrollItem, Voucher)
payroll_run_id (nullable — কোন run-এ কাটা হয়েছে), reverses_entry_id (nullable — উল্টো এন্ট্রি হলে কোনটার)
note, created_by
```
- এন্ট্রি কখনো মোছা বা বদলানো হয় না। ভুল হলে উল্টো এন্ট্রি দেওয়া হয় (Rule 5)।
- `balance_after` কলাম রাখা হবে না। বকেয়া সবসময় query থেকে হিসাব হবে (Σdebit − Σcredit)। এতে দুটো সংখ্যা কখনো আলাদা হয়ে যাবে না।
  বিদ্যমান `FundSource::balance()`-ও এই নীতিতে চলে।

**`employee_charges`** — অফিস কর্মীর পক্ষে যে খরচ করেছে, আর তার সিদ্ধান্ত (সিদ্ধান্ত ৩০)
```txt
id, company_id, employee_id, charge_number, charge_date, title, description, expense_category_id, amount
attachment_path (বিল/প্রমাণ, private storage), requested_by
status enum: pending_decision, office_borne, employee_borne, split, cancelled
office_amount, employee_amount (যোগফল = amount; split না হলে একটা শূন্য)
decided_by, decided_at, decision_note (কারণ বাধ্যতামূলক)
paid_voucher_id (অফিস যে Voucher-এ টাকা দিয়েছে), expense_id (অফিসের অংশ খরচ হিসেবে বসলে)
recovery_mode enum: next_payroll, installments (+ installment_amount)
disputed_at, dispute_note, dispute_resolved_by, dispute_resolved_at
```

**`orders`-এ নতুন ঘর (বিদ্যমান টেবিল):** `buyer_type` (customer | staff, পুরনো সব অর্ডারে `customer`), `employee_id` (nullable)।

**অন্যান্য Phase 2 টেবিল** (বিস্তারিত ঘর ওই ধাপের কার্ডে):

| ধাপ | টেবিল | কাজ |
|---|---|---|
| ২.৫ | `employee_exits` | চাকরি ছাড়ার কারণ, শেষ কর্মদিবস, চেকলিস্ট, চূড়ান্ত হিসাবের ছবি (C4) |
| ২.৫ | `payroll_items`-এ `is_held`, `held_reason`, `released_in_run_id` | বেতন আটকে রাখা আর বকেয়ার লাইন (O13) |
| ২.৬ | `official_trips`, `trip_expense_items`, `trip_settlements` | অফিসের কাজে ভ্রমণ, বিলসহ খরচ, মিটানো (O14, সিদ্ধান্ত ২৯) |
| ২.৬ | `hr_per_diem_rates` | পদবিভিত্তিক দৈনিক ভাতা (টগল চালু থাকলে) |

### ৫.৪ পরের Phase-এর টেবিল (বিস্তারিত ওই Phase শুরুর আগে লেখা হবে)

| Phase | টেবিল | কাজ |
|---|---|---|
| 3 | `attendance_corrections` | হাজিরা সংশোধনের আবেদন (O1) |
| 3 | `attendance_records.work_mode`-এ `wfh` | ওয়ার্ক ফ্রম হোম (O3) |
| 3 | `leave_comp_offs`, `leave_encashments`, `leave_cancel_requests` | O4, O5, O6 |
| 3 | `approval_steps` | বহুস্তর অনুমোদন (O7) |
| 3 | `hr_branches` + `employees.hr_branch_id` | শাখা/কর্মস্থল (O8) |
| 3 | `employee_history`, `salary_revisions` | পদোন্নতি, বদলি, বেতন বৃদ্ধি ও তার অনুমোদন (O10) |
| 3 | `employee_assets` | কর্মীকে দেওয়া সম্পদ ও ফেরত (O12) |
| 3 | `employee_profile_requests` | প্রোফাইল বদলের অনুরোধ (O16) |
| 3 | `disciplinary_records` | সতর্কীকরণ, কারণ দর্শাও নোটিশ (O17), আলাদা permission |
| 3 | `grievances` | অভিযোগ বাক্স (O18) |
| 3 | `hr_policies`, `hr_policy_acknowledgements` | নীতি আর "পড়েছি" স্বীকৃতি (O19) |
| 3 | `hr_notices` | নোটিশ বোর্ড (O20) |
| 3 | `hr_letter_templates`, `hr_letters` | চিঠির টেমপ্লেট (admin-এর) আর তৈরি চিঠি (O21) |
| 3 | `gratuity_settings` আর তার লাইন | গ্র্যাচুইটি (O22), নিয়ম পেলে |
| 3 | `employee_trainings` | প্রশিক্ষণ ও সনদ (O23) |
| 3 | `onboarding_templates`, `onboarding_tasks` | নতুন কর্মীর চেকলিস্ট (O24) |
| 3 | `commission_rules`, `commission_entries` | বিক্রয় কমিশন (Order ডেটা থেকে) |
| 4 | `attendance_device_logs`, `hr_shifts`, `hr_rosters` | fingerprint, একাধিক শিফট |
| 5, 6 | নিয়োগ ও মূল্যায়ন | আলাদা প্ল্যান ফাইলে |

---

## ৬. ফিচারের নকশা

### ৬.১ কর্মীর লগইন (সিদ্ধান্ত ২৩)

- Employee পাতায় **"লগইন খুলুন"** action থাকবে (`hr.employees.manage` লাগবে)। এটা কর্মীর জন্য একটা `User` তৈরি করে,
  ওই কোম্পানির সাথে যুক্ত করে (`company_user`), আর `employees.user_id`-এ বসায়।
- **লগইনের নাম:** বিদ্যমান লগইন ফর্ম (`App\Filament\Auth\AdminLogin`) "Email or username" নেয়। কিন্তু username আসলে
  User-এর email খুঁজে বের করে, তারপর email দিয়ে লগইন হয়। আর `users.email` **বাধ্যতামূলক ও unique** (অংশ ১০, তথ্য ২)।
  তাই যে কর্মীর ইমেইল নেই, তাঁর জন্য একটা পথ বাছতে হবে। এটা **ধাপ ১.২-এর আগে owner-এর সিদ্ধান্ত** (অংশ ১২, D9)।
  - প্রস্তাব (ক): সিস্টেম কর্মীর জন্য একটা ভেতরের ঠিকানা বানাবে, যেটায় কখনো মেইল যাবে না (যেমন `emp-0001.<company-slug>@staff.invalid`)।
    কর্মী লগইন করবেন username দিয়ে। `.invalid` ডোমেইন কখনো সত্যিকারের ঠিকানা হয় না, তাই ভুল করেও কারো কাছে মেইল যাবে না।
  - প্রস্তাব (খ): `users.email` nullable করা। এতে পুরো অ্যাপের password reset, নোটিফিকেশন আর investor/reseller অংশ নড়ে যায়। তাই এটা সুপারিশ করছি না।
- **পাসওয়ার্ড:** admin দেবেন, অথবা reset লিংক পাঠানো হবে। কর্মীকে প্রথম লগইনে পাসওয়ার্ড বদলাতে হবে।
  পাসওয়ার্ড কোথাও দেখানো বা সংরক্ষণ করা হবে না। কর্মীর কাছে প্রথম পাসওয়ার্ড কীভাবে পৌঁছাবে, সেটা owner-এর সিদ্ধান্ত (D9)।
- **Role:** কর্মীর User-এর role হবে একটা **শুধু-self-service** role, যাতে কোনো HR বা অন্য permission নেই।
  role-টা admin বানাবেন, আমরা কোনো role seed করব না।
- **গুরুত্বপূর্ণ ঝুঁকি:** এখন `User::canAccessPanel()` প্রতিটা সক্রিয় staff-কে `/admin`-এ ঢুকতে দেয়, শুধু Trade-only role বাদে।
  ফলে permission ছাড়া একজন কর্মীও `/admin`-এ ঢুকে পড়তে পারতেন। তাই "শুধু-self-service কর্মী" চেনার জন্য
  `User::isEmployeeSelfServiceOnly()` থাকবে। এর শর্ত: কোনো সক্রিয় কর্মী-রেকর্ড আছে আর role-এ কোনো permission নেই।
  এমন কর্মীকে `admin`, `office` আর `trade` panel থেকে আটকানো হবে, ঠিক `isTradePortalOnly()`-এর প্যাটার্নে।
- **চলে গেলে:** কর্মী `resigned`/`terminated` হলে তাঁর User `is_active = false` হবে। রেকর্ড মুছবে না।
  একই User অন্য কোম্পানিতে সক্রিয় কর্মী হলে নিষ্ক্রিয় হবে শুধু এই কোম্পানির সংযোগ, পুরো User নয়।
- **দুই কোম্পানিতে কাজ:** একজন মানুষ দুই কোম্পানিতে কাজ করলে তাঁর দুইটা Employee রেকর্ড থাকে, কিন্তু User একটাই থাকবে।
  লগইনের পর কোম্পানি বাছাই বিদ্যমান `company_user` আর `CompanyContext` দিয়ে হবে।
- **কর্মী কোন panel-এ ঢুকবেন:** এটা ধাপ ১.২-এর আগে ঠিক হওয়া দরকার (D8)। তিনটা পথ আছে:

  | পথ | সুবিধা | অসুবিধা |
  |---|---|---|
  | **নতুন ছোট `/employee` Filament panel (সুপারিশ)** | panel-এ শুধু self-service পাতা থাকবে, তাই ভুল করে অন্য মেনু খুলে যাওয়ার সুযোগ নেই। আটকানোর নিয়ম সহজ, পরীক্ষাও সহজ | একটা নতুন panel provider লাগবে |
  | বিদ্যমান IMS Office `/office` | panel আগে থেকেই আছে | CONTEXT.md অনুযায়ী অফিস স্টাফের অধিকার CEO-র সমান। সাধারণ কর্মীর জন্য এটা অনেক বেশি অধিকার |
  | IMS Android অ্যাপের Staff side, API দিয়ে | কর্মী ফোনে ব্যবহার করতে পারবেন | API, টোকেন আর অ্যাপের ডিজাইন সব লাগবে। পরে করা যায়: `/employee` panel-এর service-গুলোই API থেকে ডাকা হবে |

  সুপারিশ: Phase 1-এ `/employee` panel বানানো হবে। অ্যাপের Staff side পরে একই service-গুলো ব্যবহার করবে।
  অ্যাপের কাজ শুরু করার আগে `docs/mobile-app/CONTEXT.md` আর `DESIGN.md` পড়তে হবে।

### ৬.২ ছুটির আবেদন (কর্মীর লগইন)

- কর্মী নিজের লগইন থেকে আবেদন করেন। আবেদনে থাকে ছুটির ধরন, তারিখ আর কারণ। ধরনে অনুমতি থাকলে অর্ধদিনও নেওয়া যায়।
  কর্মী নিজের আবেদনের অবস্থা আর ছুটির ব্যালান্স দেখতে পান।
- আবেদন যায় রিপোর্টিং ম্যানেজারের কাছে, অথবা `hr.leave.approve` আছে এমন কারো কাছে (`leave_approver_mode`, C1)।
  তিনি Approve বা Reject করেন। Reject করলে কারণ লেখা বাধ্যতামূলক। অনুমোদন পেলেই ছুটি কার্যকর হয়।
- আবেদনের সময় যাচাই হয় (`App\Services\Hr\LeavePolicy`):
  - ছুটির ধরনের নিয়ম: `min_notice_days`, `max_consecutive_days`, `eligible_after_months`, `allow_half_day`।
  - কাগজ লাগলে সংযুক্তি দেওয়া হয়েছে কি না।
  - ব্যালান্স (`allow_leave_beyond_balance` অনুযায়ী)।
  - একই দিনে আগের আবেদন আছে কি না।

  যে নিয়মের মান খালি, সেটা যাচাই হয় না।
- দিন গোনার নিয়ম: `count_non_working_days` বন্ধ থাকলে ছুটির মাঝের সাপ্তাহিক ছুটি আর `hr_holidays`-এর দিন বাদ দিয়ে গোনা হয়।
- কর্মী শুধু নিজের আবেদন, ব্যালান্স আর payslip দেখেন। অন্য কারো কিছু দেখতে পান না।

### ৬.৩ আগে বের হওয়া (early leave) — late-এর মতো আলাদা টার্ম

- কর্মী অফিস শেষের সময়ের আগে বের হলে ওই দিনের হাজিরায় `is_early_leave` চিহ্ন বসে। শর্ত: `check_out_at` পড়েছে `office_end_time − early_leave_grace_minutes`-এর আগে।
  কত মিনিট আগে বের হলেন, সেটা `early_leave_minutes`-এ থাকে।
- late আর আগে বের হওয়া সম্পূর্ণ আলাদা। দুটোর আলাদা টগল, আলাদা grace আর আলাদা কাটার নিয়ম আছে।
  payroll-এ দুটো আলাদা গোনা হয় (`late_count` আর `early_leave_count`), আর আলাদা লাইনে কাটা হয় (`late` আর `early_leave`)।
- টগল বন্ধ থাকলে চিহ্নও বসে না, কাটাও হয় না।
- Admin/Manager বের হওয়ার সময় দিলে চিহ্ন আপনা থেকে বসে। সময় না দিলে বসে না।
- অনুমোদিত ভ্রমণের দিনে (`work_mode = field`) late বা আগে বের হওয়ার চিহ্ন বসে না।
- আগে বের হলে কত কাটা হবে, সেই সংখ্যা ম্যানেজমেন্ট দেবেন।

### ৬.৪ কর্মীর payslip দেখা (সিদ্ধান্ত ২৬)

- কর্মী নিজের লগইনে **"আমার payslip"** পাতায় মাসের তালিকা দেখেন, সবচেয়ে নতুন মাস আগে। একটা মাসে ক্লিক করলে সেই মাসের payslip খোলে।
  জানুয়ারির payslip-এ শুধু জানুয়ারির হিসাব থাকে। আগের সব মাসের payslip দেখা যায়।
- payslip-এ যা থাকে:
  - মোট বেতন
  - সব আয় (বোনাস, ওভারটাইম)
  - সব কাটা (late, আগে বের হওয়া, অগ্রিমের কিস্তি, স্টাফের কেনাকাটা, কর্মীর পক্ষে খরচ, TDS/PF)
  - হাতে পাওয়া টাকা (net) আর কোন মাধ্যমে পেলেন
  - "আপনার হিসাব" অংশ (অংশ ৬.৫)
- payslip কখন থেকে দেখা যাবে, তা `payslip_visible_from` ঠিক করে (approved বা paid)। draft কখনো দেখা যাবে না।
- কর্মী শুধু নিজের payslip দেখেন। প্রিন্ট করা বা PDF ডাউনলোড করা যায়। দেখা আর ডাউনলোড audit log-এ থাকে।
- payslip তৈরি হয় run-এর সংরক্ষিত লাইন থেকে। নতুন করে হিসাব হয় না। তাই পরে সেটিং, দাম বা নাম বদলালেও পুরনো payslip বদলায় না।

### ৬.৫ স্টাফের কেনাকাটা ও স্টাফের হিসাব (সিদ্ধান্ত ২৪, ২৫)

**লক্ষ্য:** স্টাফ অফিস থেকে পণ্য নিলে দাম তাঁর বেতন থেকে আপনা থেকে কাটা যাবে। গ্রাহকের হিসাব আর স্টাফের হিসাব পুরোপুরি আলাদা থাকবে।

**১. বিক্রয়ের ফর্মে "ক্রেতা" বাছাই** (বিদ্যমান `OrderForm`):
- নতুন বাছাই: **ক্রেতার ধরন = গ্রাহক / স্টাফ**।
- **স্টাফ** বাছলে গ্রাহক বাছাইয়ের জায়গায় কর্মী বাছাই আসে। শুধু ওই কোম্পানির সক্রিয় কর্মীদের দেখায়।
  গ্রাহক-সংক্রান্ত অংশগুলো লুকানো বা বাদ থাকে: courier fraud check, ঝুঁকি স্কোর, ঠিকানা কার্ড, শিপিং ফি।
- "স্টাফ" বাছাই করতে `hr.staff_sales` permission লাগে। যাঁর নেই, তিনি শুধু "গ্রাহক" দেখেন।
  server-side-এও যাচাই হবে, শুধু ফর্মে লুকানো যথেষ্ট নয়।
- পণ্যের দাম `staff_purchase_price_basis` অনুযায়ী হবে। সেটিং খালি থাকলে বিদ্যমান ফর্মের মতো হাতে দাম বদলানো যাবে।

**২. আলাদা খাতা:** স্টাফের অর্ডার `staff_purchase_recorded_at`-এ বলা ধাপে পৌঁছালে খাতায় **বকেয়া (debit)** বসে।
অর্ডার বাতিল বা ফেরত হলে উল্টো এন্ট্রি (credit) বসে। একই অর্ডারে দুইবার বকেয়া বসবে না (source অনুযায়ী unique যাচাই)।
- স্টাফের অর্ডার **গ্রাহকের কোনো তালিকা বা হিসাবে ঢোকে না।** এর মধ্যে আছে গ্রাহক তালিকা, গ্রাহকের বকেয়া ও due alert,
  customer risk, গ্রাহক স্টেটমেন্ট আর Meta/বিপণন ইভেন্ট। এগুলোর query-তে `buyer_type = customer` শর্ত বসবে।
  **কোন কোন query বদলাতে হবে, তার তালিকা ধাপ ২.৩-এর প্রথম কাজ** (`Order` আর `customer_id` ব্যবহারের সব জায়গা খুঁজে)।
- বিক্রয় রিপোর্টে স্টাফের বিক্রি মোট বিক্রির ভেতরেই থাকবে, তবে আলাদা সারিতে চেনা যাবে। স্টক কমা বিদ্যমান অর্ডারের নিয়মেই হবে।

**৩. বেতনে অটো কাটা:** payroll run তৈরির সময় খাতার **অনাদায়ী বকেয়া** নিজে থেকে কাটার লাইন হয়ে যায় (`staff_purchase`)।
- এক মাসে কাটার সীমা `staff_dues_max_deduction_percent`। সীমার পরে যা বাকি থাকে, সেটা পরের মাসে যায়।
  net কখনো ঋণাত্মক হয় না। কোন বকেয়া আগে কাটা হবে, তার ক্রম অংশ ৭.২-এ।
- payroll **approve** হলে খাতায় আদায় (credit) বসে। draft অবস্থায় বসে না। reopen হলে ওই আদায় উল্টো এন্ট্রিতে ফেরত যায়।
- চাকরি ছাড়ার সময় অনাদায়ী বকেয়া চূড়ান্ত হিসাবে (C4) কাটা হয়।

**৪. payslip-এর "আপনার হিসাব" অংশ:**
- আগের বকেয়া
- এই মাসে কেনা পণ্য (নাম, পরিমাণ, দাম, অর্ডার নম্বর)
- এই মাসে পাওয়া অগ্রিম
- এই মাসে কাটা টাকা
- বাকি বকেয়া

পণ্যের তালিকা আসে `payroll_item_lines.meta`-এর ছবি থেকে।

### ৬.৬ অফিসের কাজে ভ্রমণ ও খরচ (সিদ্ধান্ত ২৯)

**নীতি:** অফিসের কাজে গিয়ে করা খরচ **অফিসের খরচ**। এটা কর্মীর বেতনের অংশ নয়, আর বেতন বা স্টাফের কেনাকাটার হিসাবের সাথে মেশানো হবে না।
টাকা দুইভাবে আসতে পারে: অফিস আগে টাকা দেয় (অগ্রিম), অথবা কর্মী নিজের পকেট থেকে খরচ করে পরে ফেরত পান। দুটোই চলবে।

**প্রবাহ (ছয় ধাপ):**
1. **ভ্রমণ অনুরোধ** (`official_trips`): কর্মী নিজের লগইনে দেন, অথবা ম্যানেজার তাঁর হয়ে দেন।
   অনুরোধে থাকে উদ্দেশ্য, কোথায় যাবেন, কত তারিখ থেকে কত তারিখ, যানবাহন আর আনুমানিক খরচ।
   ঐচ্ছিকভাবে বিদ্যমান Lead, Customer, Order বা Purchase-এর সাথে জোড়া যায়।
2. **অনুমোদন** (`hr.trips.approve`): অনুমোদন হলে ওই তারিখগুলোর হাজিরায় `work_mode = field` বসে (O3)।
   ফলে ওই দিন `absent` হয় না, আর late বা আগে বের হওয়ার নিয়ম খাটে না।
3. **অগ্রিম** (ঐচ্ছিক, `trip_advance_enabled`): খাতায় `trip_advance_given` বসে। Voucher হয় `employee_advance` ধরনের, তাই খরচ ধরা হয় না।
   এই অগ্রিম বেতন থেকে কাটা হয় শুধু তখন, যখন `trip_unsettled_deduct_after_days` সেট আছে আর সেই সময় পেরিয়েছে।
4. **খরচ জমা** (`trip_expense_items`): প্রতিটা সারিতে থাকে তারিখ, ধরন (বিদ্যমান Expense Category), অঙ্ক, কারণ আর বিলের ছবি।
   বিল কখন বাধ্যতামূলক, তা `trip_receipt_required` ঠিক করে।
5. **খরচ অনুমোদন:** ম্যানেজার প্রতিটা সারি অনুমোদন করেন, কমিয়ে অনুমোদন করেন (কারণসহ), অথবা বাতিল করেন।
   কোনো সারি সীমা (`expense_limit_*`) ছাড়ালে তাতে চিহ্ন পড়ে।
6. **মিটানো** (`trip_settlements`, `hr.trips.pay`): মিটানোর অঙ্ক = অনুমোদিত মোট খরচ − দেওয়া অগ্রিম।
   - **ইতিবাচক হলে:** অফিস কর্মীকে বাকি টাকা ফেরত দেয়। Voucher হয় debit, `business_expense`।
     **বিদ্যমান `bookExpense()` একটা Voucher থেকে একটাই Expense বানায়, একটাই category দিয়ে** (অংশ ১০, তথ্য ৩)।
     তাই প্রতিটা খরচের ধরনের জন্য আলাদা Voucher হবে।
   - **অগ্রিম থাকলে:** খরচ হয়েছে অগ্রিমের টাকা থেকে, আর সেই টাকা আগেই নগদ থেকে বের হয়েছে।
     এখানে নতুন করে নগদ কমানো যাবে না। তাই ব্যবহৃত অগ্রিম খরচে রূপান্তর করতে "নগদ ছাড়া খরচ" পদ্ধতি লাগবে (অংশ ৮.৩, ফাঁদ ২)।
   - **নেতিবাচক হলে (অগ্রিম বেশি ছিল):** কর্মী বাকি টাকা ফেরত দেন (খাতায় `cash_repaid`, সাথে credit Voucher)।
     অথবা সেটিং অনুযায়ী পরের বেতন থেকে কাটা হয়।
   - Expense বসে তখনই, যখন খরচ অনুমোদিত হয়ে মিটানো হয়। অগ্রিম দেওয়ার সময় বসে না।

**ঐচ্ছিক ভাতা** (টগল, ডিফল্ট বন্ধ, কোনো হার বসানো নেই):
- দৈনিক ভাতা (`per_diem_enabled`, `hr_per_diem_rates`)।
- কিমি ভাতা (`mileage_enabled`)।

**কর্মী যা দেখেন ("আমার ভ্রমণ ও খরচ"):** অনুরোধ ও তার অবস্থা, অগ্রিম, জমা দেওয়া খরচ, আর কত ফেরত পাবেন বা দেবেন।
ভ্রমণের খরচ ফেরত net বেতনের অংশ নয়। তাই payslip-এ এটা শুধু তথ্য হিসেবে দেখায়।

**রিপোর্ট:** ভ্রমণভিত্তিক, কর্মীভিত্তিক আর খরচের ধরনভিত্তিক খরচ; গ্রাহক বা অর্ডারের সাথে জোড়া খরচ; অমীমাংসিত অগ্রিম।

### ৬.৭ কর্মীর পক্ষে অফিসের খরচ (সিদ্ধান্ত ৩০)

**নিয়ম (owner):** অফিস স্টাফের হয়ে কোনো খরচ করলে, অফিস অনুমতি দিলে সেটা **অফিসের খরচ**।
অনুমতি না দিলে সেটা **স্টাফের বেতন থেকে কাটা হবে**।

**এটা ভ্রমণ আর কেনাকাটা থেকে আলাদা:** ভ্রমণের খরচ অফিস আগে থেকেই বহন করে। কেনাকাটার দায় কর্মীর নিজের।
এখানে অফিস আগে খরচটা করে, আর **কে বহন করবে সেটা পরে ঠিক হয়।** তাই প্রতিটা খরচের সাথে একটা সিদ্ধান্ত থাকবে।

**প্রবাহ:**
1. **নথিভুক্ত করা** (`hr.charges.create`): কোন কর্মী, কী খরচ, কত টাকা, কবে, কোন খরচের ধরন, আর বিল বা প্রমাণ।
2. **সিদ্ধান্ত** (রিপোর্টিং ম্যানেজার, অথবা `hr.charges.decide` আছে এমন কেউ):
   - তিনটা পথ: **অফিস বহন করবে**, **কর্মী বহন করবে**, অথবা **ভাগ** (`charge_split_enabled` চালু থাকলে)।
   - কারণ লেখা বাধ্যতামূলক।
   - নিজের নামের খরচে কেউ নিজে সিদ্ধান্ত দিতে পারবেন না।
3. **হিসাব বসা:**
   - **অফিসের অংশ:** Voucher হয় debit, `business_expense`, আর বাছাই করা খরচের ধরনে Expense বসে।
   - **কর্মীর অংশ:** এটা খরচ হিসেবে **বসে না**। কর্মীর খাতায় `charge_on_behalf` বকেয়া বসে, আর পরের payroll-এ `staff_charge` লাইনে কাটা হয়।
     **তবে অফিস টাকাটা নিজের তহবিল থেকেই দিয়েছে।** তাই সেই টাকা বের হওয়াটা `employee_advance` ধরনের Voucher হবে, `business_expense` নয়।
4. **কর্মীকে জানানো:** সিদ্ধান্ত হলেই কর্মী নোটিফিকেশন পান। লাইনটা তাঁর "আমার হিসাব" পাতায় আর payslip-এ দেখা যায়।
5. **আপত্তি** (`charge_dispute_enabled`): কর্মী payroll অনুমোদনের আগে আপত্তি জানাতে পারেন।
   আপত্তি থাকলে ওই অঙ্ক মীমাংসা না হওয়া পর্যন্ত কাটা হয় না।

**কখন টাকা দেওয়া হবে — দুই পথ (`charge_decide_before_payment`):**
- **আগে সিদ্ধান্ত, তারপর টাকা (সুপারিশ):** সিদ্ধান্ত অনুযায়ী Voucher হয়: অফিসের অংশ `business_expense`, কর্মীর অংশ `employee_advance`।
  এতে হিসাব সবচেয়ে সোজা, পরে কিছু উল্টাতে হয় না। **ধাপ ২.২-এ শুধু এই পথ বানানো হবে।**
- **জরুরি: আগে টাকা, পরে সিদ্ধান্ত:** অফিস আগে টাকা দেয় (`employee_advance`), খরচ থাকে `pending_decision` অবস্থায়।
  পরে অফিস বহন করার সিদ্ধান্ত হলে টাকাটা খরচে রূপান্তর করতে হয়, **নগদ আবার না কমিয়ে।**
  বিদ্যমান কোডে এমন কোনো উপায় নেই: আরেকটা `business_expense` Voucher দিলে নগদ দুইবার কমে যাবে (অংশ ১০, তথ্য ১)।
  তাই "নগদ ছাড়া খরচ" পদ্ধতি (অংশ ৮.৩, ফাঁদ ২) তৈরি হলে এই পথ আসবে। ততদিন সেটিংটা লুকানো থাকবে।
- `pending_decision` অবস্থায় বেতন থেকে কিছু কাটা হয় না, আর এটা অফিসের খরচেও ধরা হয় না।

**সীমা:** স্টাফের কেনাকাটা, অগ্রিম আর এই খরচ সব মিলিয়ে একটাই মাসিক কাটার সীমা (`staff_dues_max_deduction_percent`)।

**আইনি সতর্কতা:** বাংলাদেশের শ্রম আইনে বেতন থেকে কী কী আর কত পর্যন্ত কাটা যায়, তার শর্ত থাকতে পারে।
এটা মালিক বা তাঁর আইন উপদেষ্টা/হিসাবরক্ষক নিশ্চিত করবেন।

**ভ্রমণের সাথে সম্পর্ক:** ভ্রমণের খরচের যে অংশ অনুমোদন পায় না, সেটা ভ্রমণের মিটানোর ধাপেই কর্মীর কাছে পাওনা হিসেবে বসে।
এর জন্য "কর্মীর পক্ষে খরচ"-এ আলাদা সিদ্ধান্ত লাগে না।

**রিপোর্ট:** অমীমাংসিত খরচ (কত দিন ধরে), অফিস বনাম কর্মী বহন করা মোট টাকা, কর্মীভিত্তিক আর খরচের ধরনভিত্তিক।

---

## ৭. Payroll হিসাব ও Payroll Run

### ৭.১ হিসাবের ধারা (`App\Services\Hr\PayrollCalculator`)

এটা একটা **pure service**। ইনপুট: কর্মী, মাস, ওই মাসের হাজিরা/ছুটি/খাতার ডেটা, আর HR Settings-এর snapshot।
আউটপুট: লাইনগুলোর তালিকা। এটা নিজে DB-তে কিছু লেখে না, তাই আলাদা করে unit test করা যায়।
**টাকার হিসাব পয়সায় (integer) হবে।** float ব্যবহার করা যাবে না। DB-তে লেখার সময় টাকায় রূপান্তর হবে।

```txt
১. মাসের শুরুতে যে Salary Structure কার্যকর ছিল, তার gross নেওয়া
   (মাসের মাঝে বেতন বাড়লে: কার্যকর তারিখ থেকে দিনভিত্তিক ভাগ, salary_day_basis অনুযায়ী)
২. মাসের মাঝে যোগ দিলে বা চলে গেলে: prorate_joiners_leavers চালু থাকলে আনুপাতিক বেতন
৩. হাজিরা থেকে দিনের হিসাব: উপস্থিত / অনুপস্থিত / বেতনসহ ছুটি / বিনা বেতনে ছুটি / ছুটির দিন / সাপ্তাহিক ছুটি
   (কোনো দিনের হাজিরা না থাকলে "এন্ট্রি নেই" ধরা হবে, অনুপস্থিত নয়। run তৈরির সময় এর সতর্কবার্তা দেখাবে)
৪. আয়ের লাইন: salary [+ overtime, bonus, commission, arrears — টগল চালু থাকলে]
৫. "আয় কমানো" কাটা: অনুমোদিত বিনা বেতনের ছুটি (gross ÷ salary_day_basis × দিন)
   [+ অনুপস্থিতি — শুধু absent_deduction_enabled চালু থাকলে; এখন বন্ধ, সিদ্ধান্ত ২২]
   [+ late, আগে বের হওয়া — টগল চালু থাকলে]
৬. "আটকে রাখা" কাটা: TDS, PF (টগল চালু থাকলে)
৭. "পাওনা আদায়" কাটা: অগ্রিমের কিস্তি, কর্মীর পক্ষে খরচ, স্টাফের কেনাকাটা, ভ্রমণের বাকি অগ্রিম
   (মাসিক সীমা আর ৭.২-এর ক্রম মেনে)
৮. হাতে দেওয়া adjustment লাইন (কারণ বাধ্যতামূলক; শুধু draft অবস্থায়, hr.payroll.prepare থাকলে)
৯. net = earnings − deductions; net_rounding সেট থাকলে রাউন্ড করে পার্থক্য rounding_adjustment-এ রাখা
```

যে নিয়মের সেটিং খালি, সেটা **বন্ধ** থাকে। কোনো নিয়মের ডিফল্ট মান বসানো হবে না।

### ৭.২ কাটার ক্রম আর net ঋণাত্মক হওয়া ঠেকানো — **প্রস্তাব, owner নিশ্চিত করবেন (D10)**

আগের প্ল্যানে বলা ছিল "net কখনো ঋণাত্মক হবে না, বাকিটা পরের মাসে যাবে"। কিন্তু **কোনটা আগে কাটা হবে আর কোনটা পিছিয়ে যাবে**, সেটা বলা ছিল না।
প্রস্তাবিত ক্রম:

| ক্রম | কাটা | কম পড়লে কী হবে |
|:---:|---|---|
| ১ | "আয় কমানো" (বিনা বেতনে ছুটি, অনুপস্থিতি, late, আগে বের হওয়া) | এগুলো আয় কমায়, তাই সবসময় কাটা হবে। এগুলোতেই net শূন্যের নিচে গেলে net = ০ হবে, আর সতর্কবার্তা দেখাবে |
| ২ | TDS, তারপর PF | আইনের পাওনা, তাই "পাওনা আদায়"-এর আগে কাটা হবে |
| ৩ | অগ্রিমের কিস্তি | মাসিক সীমায় না কুলালে বাকিটা পরের মাসে |
| ৪ | কর্মীর পক্ষে খরচ | একই |
| ৫ | স্টাফের কেনাকাটা | একই |
| ৬ | ভ্রমণের বাকি অগ্রিম | একই |

"পাওনা আদায়" (৩–৬) কাটা হবে দুই সীমার মধ্যে যেটা ছোট, সেটা পর্যন্ত। প্রথম সীমা: `staff_dues_max_deduction_percent` × (আয় − "আয় কমানো")। দ্বিতীয় সীমা: বাকি net।
যা পিছিয়ে যায়, সেটা খাতায় বকেয়া হিসেবেই থেকে যায়। পরের মাসে আপনা থেকে আবার কাটার চেষ্টা হয়।

### ৭.৩ Payroll Run-এর ধাপ (state machine)

```txt
draft ──(Recalculate: যতবার খুশি; settings_snapshot নতুন করে নেয়)──> draft
draft ──approve [hr.payroll.approve]──> approved
        (সব item lock; খাতায় আদায়ের এন্ট্রি বসে; এরপর হাজিরা বা ছুটি বদলালে এই run-এ প্রভাব পড়বে না)
approved ──pay [hr.payroll.pay + প্রতি মাধ্যমের Fund Source]──> (Voucher তৈরি) ──সব Voucher approved──> paid
approved ──reopen [hr.payroll.approve, কারণ বাধ্যতামূলক]──> draft
        (শুধু Voucher তৈরির আগে; খাতার আদায় উল্টো এন্ট্রিতে ফেরত যায়; audit log)
draft/approved ──cancel──> cancelled
        (Voucher তৈরি হয়ে গেলে cancel করা যাবে না; আগে Voucher-এর নিজস্ব cancel/reject নিয়ম মানতে হবে)
```

**Approve-এর পরে হাজিরা আটকানো:** কোনো মাসের run `approved` বা `paid` হলে সেই মাসের `attendance_records` আর `leave_requests` বদলানো যাবে না।
বদলাতে হলে আগে run reopen করতে হবে।

### ৭.৪ Pay ধাপে কী হয় (`App\Services\Hr\PayrollPaymentService`)

পুরো কাজটা একটা DB transaction-এ হবে। শুরুতেই `PayrollRun::query()->lockForUpdate()` দিয়ে run আটকে নেওয়া হবে।
এই প্যাটার্ন `GroupDepositCorrectionService`-এ আগে থেকেই আছে।

1. **দুইবার pay আটকানো:** run-এর status `approved` না হলে, অথবা `payroll_run_vouchers`-এ আগে থেকে row থাকলে, কাজ থেমে যাবে।
   pivot-এ unique(payroll_run_id, payment_method) থাকায় দুটো একসাথে চাপ পড়লেও দ্বিতীয়টা ব্যর্থ হবে।
2. প্রতিটা payment method (নগদ, ব্যাংক, মোবাইল ব্যাংকিং)-এর মোট net-এর জন্য বিদ্যমান `VoucherService::submit()` দিয়ে একটা Voucher তৈরি হবে।
   Voucher-এর ঘর: type=`debit`, transaction_type=`business_expense`, `expense_category_id` = HR Settings-এর বেতনের category,
   ওই মাধ্যমের `fund_source_id`, reference = payroll_number।
   Voucher `pending` অবস্থায় তৈরি হয়ে বিদ্যমান verify/approve flow দিয়ে যাবে।
   `voucher_mode = auto_approve` হলে সাথে সাথে verify আর approve হবে। তখন যিনি pay করছেন, তাঁর Voucher অনুমোদনের অধিকার থাকতে হবে।
3. Voucher approve হলে বিদ্যমান `bookExpense()` Expense তৈরি করবে।
4. শেষ Voucher approve হলে run `paid` হবে। এটা হবে Voucher-এর status বদলের observer বা listener দিয়ে।
   Voucher reject বা cancel হলে run `approved`-এ থেকে যাবে, আর ওই মাধ্যমের pivot row উল্টো চিহ্নিত হবে, যাতে নতুন Voucher দেওয়া যায়।
5. যে মাধ্যমের Fund Source সেট নেই, সেই মাধ্যমের কর্মী থাকলে pay শুরুই হবে না। পরিষ্কার বার্তা দেখাবে।

> **নিয়ম (সিদ্ধান্ত ১১):** নগদ, ব্যাংক আর মোবাইল ব্যাংকিং — প্রতিটা মাধ্যমের কর্মীদের মোট টাকার জন্য আলাদা Voucher হবে,
> যার যার Fund Source থেকে। কারণ প্রতিটা Fund Source-এর balance আলাদা।

---

## ৮. টাকার হিসাবের নিয়ম ও ফাঁদ

### ৮.১ কোন জিনিস কোন Voucher ধরনে

| ঘটনা | Voucher | Expense বসে? | কর্মীর খাতা |
|---|---|:---:|---|
| বেতন প্রদান (net) | debit, `business_expense` | হ্যাঁ (বেতন) | — |
| বেতনের অগ্রিম দেওয়া | debit, `employee_advance` (নতুন) | না | `advance_given` (debit) |
| ভ্রমণের অগ্রিম দেওয়া | debit, `employee_advance` | না | `trip_advance_given` (debit) |
| ভ্রমণের খরচ ফেরত (অগ্রিমের বাইরে) | debit, `business_expense` (প্রতি খরচের ধরনে একটা) | হ্যাঁ | — |
| কর্মীর পক্ষে খরচ — অফিসের অংশ | debit, `business_expense` | হ্যাঁ | — |
| কর্মীর পক্ষে খরচ — কর্মীর অংশ | debit, `employee_advance` | না | `charge_on_behalf` (debit) |
| কর্মী নগদে বকেয়া ফেরত দিলেন | credit, `employee_advance` (ফেরত) | না | `cash_repaid` (credit) |
| স্টাফের কেনাকাটা | কোনো Voucher নয় (বিক্রয় অর্ডারের হিসাবেই থাকে) | না | `purchase` (debit) |
| বেতন থেকে আদায় | আলাদা Voucher নয় (নিচে ফাঁদ ১) | — | `*_recovered` (credit) |

### ৮.২ রাউন্ডিং

- সব হিসাব পয়সায় হবে। প্রতিটা লাইন আলাদাভাবে দুই দশমিকে রাউন্ড হবে (half-up), তারপর যোগ হবে।
  এতে payslip-এর লাইনগুলোর যোগফল সবসময় মোটের সাথে মিলবে।
- `net_rounding` সেট থাকলে শুধু net রাউন্ড হবে, আর পার্থক্যটা `rounding_adjustment`-এ থাকবে। খালি থাকলে কোনো রাউন্ড হবে না।

### ৮.৩ হিসাবের তিনটা ফাঁদ (২০২৬-১২-১৮-এ ধরা পড়েছে) — **হিসাবরক্ষকের সাথে ঠিক করতে হবে (D11)**

**ফাঁদ ১ — বেতনের খরচ কম দেখানো।** বিদ্যমান `bookExpense()` Voucher-এর পুরো অঙ্ককে Expense বানায়।
বেতনের Voucher-এর অঙ্ক = net। কিন্তু net থেকে অগ্রিম, কেনাকাটা, TDS আর PF কাটা গেছে।

উদাহরণ: gross ২০,০০০। অগ্রিমের কিস্তি ২,০০০। net ১৮,০০০।
- বেতনের খরচ বসবে ১৮,০০০, অথচ আসল খরচ ২০,০০০।
- অগ্রিমের ২,০০০ আগেই নগদ থেকে বেরিয়েছে, কিন্তু কখনো খরচে রূপান্তর হবে না।

ফলে কোম্পানির খরচ চিরকাল ২,০০০ কম দেখাবে। TDS আর PF-এর ক্ষেত্রেও একই সমস্যা, বাড়তি একটা জিনিসসহ: ওই টাকা সরকার বা তহবিলের পাওনা, আর সেটা কোথাও দায় হিসেবে বসছে না।

- **সঠিক নিয়ম:** বেতনের খরচ = আয় − "আয় কমানো" কাটা। নগদ বের হয় শুধু net।
  পার্থক্যটা ("আটকে রাখা" আর "পাওনা আদায়") নগদ না নড়িয়ে খরচে বসাতে হবে, আর সাথে সাথে কর্মীর পাওনা বা সরকারের দায়ের সাথে মেলাতে হবে।
- **Phase 1-এ এই সমস্যা নেই:** Phase 1-এ শুধু "আয় কমানো" কাটা থাকে। তাই সেখানে net আর খরচ সমান।
  **ধাপ ২.১-এর কোড শুরুর আগে এটা ঠিক করতেই হবে।** এটা আটকানোর শর্ত।

**ফাঁদ ২ — নগদ দুইবার কমা।** `employee_advance` Voucher-এ নগদ একবার বের হয় (`bookAccountLedger(..., 'out')`)।
পরে সেই টাকা অফিসের খরচ বলে ঠিক হলে কেউ আরেকটা `business_expense` Voucher দিলে নগদ আবার কমবে।
এটা ঘটতে পারে তিন জায়গায়: "আগে টাকা, পরে সিদ্ধান্ত"-এর খরচ, ভ্রমণের অগ্রিম থেকে করা খরচ, আর ফাঁদ ১।

**তিন ফাঁদের একটাই সমাধান: একটা "নগদ ছাড়া খরচ" (non-cash expense posting) পদ্ধতি।** দুটো পথ আছে:
- (ক) নতুন Voucher transaction_type `expense_reclass`। এটা Expense বানাবে, কিন্তু কোনো Fund Source বা Account-এর balance কমাবে না।
  verify আর approve বিদ্যমান flow-তেই হবে, তাই অনুমোদন আর audit বিদ্যমান ব্যবস্থাতেই থাকবে। **সুপারিশ এটা।**
- (খ) HR service সরাসরি Expense তৈরি করবে। এটা মূল নীতি ১ ("শুধু Voucher দিয়ে") ভাঙে, তাই সুপারিশ নয়।

TDS আর PF-এর দায় কোথায় বসবে (আলাদা Account, নাকি শুধু রিপোর্ট), সেটাও হিসাবরক্ষক বলবেন।
ততদিন TDS/PF-এর টগল চালু করা যাবে না।

**ফাঁদ ৩ — খরচের ধরন একটাই।** `bookExpense()` একটা Voucher থেকে একটাই Expense বানায়, একটাই category দিয়ে।
ভ্রমণের মিটানো বা ভাগ করা খরচে একাধিক ধরন থাকলে প্রতিটা ধরনের জন্য আলাদা Voucher লাগবে। প্ল্যানে এটা ধরে নেওয়া হয়েছে।

---

## ৯. Permissions, UI, Jobs, Audit

### ৯.১ Permissions (নতুন keys)

এগুলো যোগ হবে `User::ROLE_PERMISSIONS`-এর permission তালিকায় আর তার label-এ। `docs/roles-and-permissions.md`-এও যোগ হবে।

```txt
hr.view                    — HR মেনু আর কর্মীর তালিকা দেখা (বেতন ছাড়া)
hr.employees.manage        — কর্মী যোগ/সম্পাদনা, ডকুমেন্ট, "লগইন খুলুন"
hr.salary.view             — বেতনের অঙ্ক, salary structure, অন্যের payslip দেখা
hr.salary.manage           — salary structure পরিবর্তন
hr.attendance.manage       — হাজিরা এন্ট্রি/সংশোধন
hr.leave.approve           — ছুটি অনুমোদন/বাতিল
hr.payroll.prepare         — payroll run তৈরি, recalculate, adjustment
hr.payroll.approve         — run অনুমোদন / reopen
hr.payroll.pay             — প্রদান (Voucher তৈরি)
hr.advances.manage         — অগ্রিম অনুমোদন ও দেওয়া (ধাপ ২.১; আগের প্ল্যানে ছিল না)
hr.charges.create          — কর্মীর পক্ষে অফিসের খরচ নথিভুক্ত করা
hr.charges.decide          — অফিস বহন করবে না কর্মী, সেই সিদ্ধান্ত (নিজের নামের খরচে নিষেধ)
hr.trips.approve           — ভ্রমণ অনুরোধ ও খরচ অনুমোদন/বাতিল
hr.trips.pay               — ভ্রমণের অগ্রিম ও খরচ মিটানো (Voucher তৈরি)
hr.staff_sales             — বিক্রয়ের ফর্মে "স্টাফ" ক্রেতা বাছাই
hr.ledger.view             — স্টাফের হিসাবের খাতা দেখা
hr.settings.manage         — HR Settings, ছুটির ধরন, ছুটির দিন, বিভাগ, পদবি
```

- কর্মী নিজের আবেদন, ব্যালান্স, খাতা আর payslip দেখতে কোনো permission লাগবে না। শুধু নিজের লগইন লাগবে।
- Role mapping (সিদ্ধান্ত ১৫): Super Admin (`*`) ছাড়া কোনো built-in role-এ HR permission আগে থেকে দেওয়া থাকবে না।
- `User`-এ helper যোগ হবে: `canManageEmployees()`, `canViewSalaries()`, `canApprovePayroll()`, `isEmployeeSelfServiceOnly()`।
- নতুন প্রতিটা মডেল `User::MODEL_MODULES`-এ একটা module-এর সাথে যুক্ত হবে, যাতে Delete/Trash-এর Gate কাজ করে।

### ৯.২ Filament UI

নতুন cluster: **`App\Filament\Clusters\Hr`**। এটা `App\Filament\Clusters\NavigationCluster` extend করবে।
label "HR" / "মানবসম্পদ", icon `Heroicon::OutlinedUserGroup`, navigationSort Finance-এর পরে।
কোম্পানিতে `hr_module_enabled` বন্ধ থাকলে cluster দেখা যাবে না।

| মেনু | ধরন | মূল বৈশিষ্ট্য | ধাপ |
|---|---|---|:---:|
| Employees | Resource | তালিকায় ফিল্টার: বিভাগ, স্ট্যাটাস, employment type। ফর্মের ট্যাব: ব্যক্তিগত / চাকরি / বেতন (`hr.salary.view` থাকলে) / পেমেন্ট / ডকুমেন্ট। RelationManager: salary history, হাজিরা, ছুটি, payslip। "লগইন খুলুন" action | ১.২ |
| Departments / Designations / Leave Types / Holidays | ছোট Resources | HR Settings-এর সাব-নেভিগেশন। Holidays-এ "CSV Import" action | ১.২, ১.৩ |
| HR Settings | Page | অংশ ৩-এর ফিল্ড, ভাগ করা section-এ। প্রতিটা ঐচ্ছিক section-এর মাথায় টগল; বন্ধ থাকলে ফিল্ড লুকানো | ১.২ থেকে বাড়বে |
| Leave Requests + ছুটির ক্যালেন্ডার | Resource + Page | pending ব্যাজ (`HasGuardedNavigationBadge`), Approve/Reject (কারণসহ), একই দিনে কতজন ছুটিতে | ১.৩ |
| Attendance | Custom Page | **মাসিক গ্রিড** (সারি = কর্মী, কলাম = তারিখ); "আজকের হাজিরা" বাল্ক মোড; late আর আগে বের হওয়ার চিহ্ন আপনা থেকে বসে | ১.৪ |
| Payroll | Resource | run তৈরি → item টেবিল (inline adjustment) → Approve → Pay (Fund Source modal)। প্রতিটা item-এ "Payslip"। বেতন প্রদানের শিট (C5) | ১.৬–১.৭ |
| Advances, Charges, Staff Ledger, Trips, Exits | Resources | Phase 2 | ২.x |
| **`/employee` panel** | আলাদা panel | আমার ছুটি, আমার payslip, (Phase 2) আমার হিসাব, আমার ভ্রমণ ও খরচ | ১.২ থেকে |

- **ড্যাশবোর্ড উইজেট** (`hr.view`, `GuardsWidgetRendering`): আজ কতজন উপস্থিত, অনুপস্থিত আর ছুটিতে; pending ছুটির আবেদন; এই মাসের payroll-এর অবস্থা।
- **Payslip:** Blade প্রিন্ট ভিউ, বিদ্যমান invoice branding দিয়ে। PDF-এর জন্য প্রজেক্টে `barryvdh/laravel-dompdf` আর `mpdf/mpdf` দুটোই আছে।
  বাংলা লেখা ঠিকমতো দেখাতে বিদ্যমান PDF service-গুলো (যেমন `OrderSummaryCardPdfService`) যেটা ব্যবহার করে, payslip-ও সেটাই নেবে। এটা ধাপ ১.৬-এ দেখে ঠিক হবে।
- সব সাহায্যের লেখা ⓘ আইকনে যাবে (`->infoTip()` ইত্যাদি)। `helperText()`, `description()` বা `hint()` ব্যবহার হবে না।

### ৯.৩ Scheduled কাজ ও Jobs

| কমান্ড | কখন | কাজ | ধাপ |
|---|---|---|:---:|
| `hr:leave-balances:rollover` | বছরের প্রথম দিন (Asia/Dhaka) | নতুন বছরের `leave_balances` তৈরি, carry-forward সেটিং অনুযায়ী। আবার চালালেও ডুপ্লিকেট হবে না | ১.৩ |
| `hr:attendance:mark-defaults` (ঐচ্ছিক) | প্রতিদিন রাতে | ছুটির দিন আর সাপ্তাহিক ছুটির row তৈরি (হাতে এন্ট্রি কমাতে) | ১.৪ |
| `hr:trips:overdue-advances` | প্রতিদিন | মেয়াদ পেরোনো ভ্রমণ-অগ্রিম চিহ্নিত করা, সেটিং থাকলে | ২.৬ |

- scheduled command প্রতিটা কোম্পানির জন্য আলাদা করে loop করবে, আর প্রতিবার `CompanyContext` সেট ও clear করবে।
- queued job (যেমন বাল্ক payslip PDF) নিজে `CompanyContext` সেট করবে।
- শুধু যে কোম্পানিতে `hr_module_enabled` চালু, সেখানেই কাজ চলবে।

### ৯.৪ Audit ও নিরাপত্তা

- `AuditLogService` দিয়ে লগ হবে:
  - salary structure পরিবর্তন
  - payroll approve, reopen, pay আর cancel
  - হাজিরা সংশোধন
  - ছুটি approve/reject
  - "লগইন খুলুন"
  - কর্মীর পক্ষে খরচের সিদ্ধান্ত
  - payslip দেখা আর ডাউনলোড
- বেতনের কলামগুলো তালিকা, export আর API-তে `hr.salary.view` ছাড়া দেখা যাবে না।
- ডকুমেন্ট আর বিল থাকবে private disk-এ (`CompanyStorageService`), খোলা যাবে signed URL দিয়ে।
- NID, ব্যাংক আর মোবাইল ব্যাংকিং নম্বর `encrypted` cast দিয়ে রাখা হবে, তালিকায় masked দেখাবে (শেষ ৪ ডিজিট)।
- নতুন প্রতিটা টেবিল দুই জায়গায় যোগ হবে: backup/restore (`CompanyDataMigrationService`) আর কোম্পানি মোছা (`CompanyDeletionService`)।
  এটা প্রতিটা ধাপের চেকলিস্টে আছে।

---

## ১০. কোডে যাচাই করা তথ্য (২০২৬-১২-১৮)

প্ল্যানের অনুমানগুলো আসল কোড পড়ে যাচাই করা হয়েছে। কোড বদলালে এই তালিকা নতুন করে যাচাই করতে হবে।

| # | কী দেখা হয়েছে | কী পাওয়া গেছে | প্ল্যানে প্রভাব |
|---|---|---|---|
| ১ | `app/Services/VoucherService.php` → `applyAccountingEffect()` | `match` দিয়ে প্রতিটা transaction_type-এর হিসাব বসে। অচেনা ধরন হলে `default => null`, মানে কিছুই বসে না। `business_expense` → `bookExpense()`, `other` → ledger | নতুন `employee_advance`-এর জন্য শাখা যোগ করতেই হবে (ধাপ ২.১)। আরেকটা `business_expense` দিলে নগদ আবার কমে (ফাঁদ ২) |
| ২ | `users` migration, `App\Filament\Auth\AdminLogin` | `users.email` বাধ্যতামূলক ও unique। username দিলে আগে User-এর email খোঁজা হয়, তারপর email দিয়ে লগইন | ইমেইলহীন কর্মীর পথ ঠিক করতে হবে (D9, ধাপ ১.২) |
| ৩ | `VoucherService::bookExpense()` | একটা Voucher থেকে একটা Expense, Voucher-এর একটা `expense_category_id` দিয়ে, তারিখ `now()` | প্রতিটা খরচের ধরনে আলাদা Voucher (ফাঁদ ৩) |
| ৪ | `app/Models/FundSource.php` → `balance()` | Account-যুক্ত উৎস (নগদ, ব্যাংক, মোবাইল) Account-এর ledger থেকে balance পড়ে; অন্যগুলো approved Voucher থেকে | Pay ধাপে আলাদা balance আপডেট লাগবে না, বিদ্যমান flow-ই যথেষ্ট |
| ৫ | `User::canAccessPanel()` | `admin` panel-এ `isTradePortalOnly()` ছাড়া সব সক্রিয় User ঢুকতে পারে। `office` panel `ImsOfficeCompanies::mayEnter()` দিয়ে, `trade` panel `TradePortalCompanies` দিয়ে | `isEmployeeSelfServiceOnly()` লাগবে (ধাপ ১.২) |
| ৬ | `config/app.php` | timezone `UTC` | `HrClock` দিয়ে সবসময় `Asia/Dhaka` (মূল নীতি ৭) |
| ৭ | `composer.json` | `barryvdh/laravel-dompdf`, `mpdf/mpdf` দুটোই আছে | নতুন PDF প্যাকেজ লাগবে না |
| ৮ | `GroupDepositCorrectionService` | টাকার কাজে `lockForUpdate()` প্যাটার্ন আগে থেকে আছে | Pay-তে একই প্যাটার্ন (৭.৪) |
| ৯ | `User::ROLE_PERMISSIONS` (প্রায় লাইন ২০৮), permission label (প্রায় লাইন ৩২৩), `User::MODEL_MODULES` (প্রায় লাইন ৪১২) | permission আর Delete Gate কোথায় যোগ হবে | ধাপ ১.১, প্রতিটা নতুন মডেল |
| ১০ | `docs/codebase-map/` | HR-এর কোনো ফাইল নেই | ধাপ ১.১-এ নতুন `docs/codebase-map/hr.md` তৈরি হবে, আর `CODEBASE_MAP.md`-এ লিংক যোগ হবে |

---

## ১১. ধাপে ধাপে ইমপ্লিমেন্টেশন

### ১১.১ এই অংশ কীভাবে ব্যবহার করবেন

- প্রতিটা **ধাপ একটা আলাদা feature branch আর এক বা একাধিক commit।** ধাপ শেষ হলে branch push হবে।
  CLAUDE.md অনুযায়ী feature branch-এ commit আর push-এর জন্য আলাদা অনুমতি লাগে না।
  **`main`-এ push বা merge কখনো owner-এর স্পষ্ট অনুমতি ছাড়া হবে না।**
- ধাপগুলো ক্রম মেনে করতে হবে। প্রতিটা কার্ডের **"আগে লাগবে"** অংশ পূরণ না হলে ধাপ শুরু করা যাবে না।
- কার্ডের **"আটকানোর সিদ্ধান্ত"** অংশে যা লেখা, তার উত্তর owner-এর কাছ থেকে না পেলে সেই অংশ বানানো হবে না।
  অনুমান করে কোনো নিয়ম বসানো যাবে না।
- কার্ডের **"শেষ হয়েছে কখন"** অংশের প্রতিটা শর্ত সত্যি হলে তবেই ধাপ শেষ।
- প্রতিটা Phase শেষে একটা **Phase gate** আছে। gate পার না হলে পরের Phase শুরু হবে না।

### ১১.২ প্রতিটা ধাপের সাধারণ চেকলিস্ট (Definition of Done)

প্রতিটা ধাপের commit-এর আগে নিচের সবগুলো করতে হবে। কার্ডে এগুলো আবার লেখা নেই, তবু প্রতিটা ধাপে প্রযোজ্য।

- [ ] **Multi-company:** প্রতিটা নতুন মডেলে `BelongsToCompany` + `CompanyScope`, আর সেটা `MultiCompanyIsolationTest::test_every_company_owned_model_uses_the_company_scope_contract`-এ যোগ হয়েছে।
- [ ] **Delete:** ব্যবহারকারী মুছতে পারে এমন মডেলে `SoftDeletes`, Trash পাতা (`TrashedRecords`, `TrashFollowsDelete`), Filament-এর `DeleteAction` (নাম টাইপ করে মোছা)।
  টাকা বা অন্য মডিউল যার ওপর নির্ভর করে, সেটা `GuardedDelete` / `LinkedRecordsGuard::LINKS`-এ আছে।
  মডেলটা `User::MODEL_MODULES`-এ আছে। permission ছাড়া Delete আর Trash যে দেখা যায় না, তার টেস্ট আছে।
  delete-এর কাজ শুরুর আগে `docs/rules/delete-and-trash.md` পড়া হয়েছে।
- [ ] **ⓘ আইকন:** কোনো `helperText()`, `description()` বা `hint()` নেই। স্ক্রিন বদলালে `docs/rules/info-tip.md` পড়া হয়েছে, আর `php artisan test --filter=InfoTip` সফল।
- [ ] **Bilingual:** প্রতিটা নতুন লেখা `__()` দিয়ে, `lang/en.json` আর `lang/bn.json` দুটোতেই, একই `:placeholder` দিয়ে।
  অনিশ্চিত বাংলা `UPDATE_NOTES.md`-এ "Needs Bangla review"-এ তোলা হয়েছে। `TranslationParityTest` সফল।
- [ ] **Error isolation:** sidebar badge `HasGuardedNavigationBadge` দিয়ে, উইজেট `GuardsWidgetRendering` দিয়ে। `ModuleGuardTest` সফল।
- [ ] **Migration:** MySQL 8.4-এ চলে (লম্বা index-এর নাম হাতে দেওয়া)। `MigrationIdentifierLengthTest` সফল। `down()` ঠিকমতো কাজ করে।
- [ ] **Backup ও কোম্পানি মোছা:** নতুন টেবিল `CompanyDataMigrationService` আর `CompanyDeletionService`-এর তালিকায় যোগ হয়েছে।
- [ ] **Code map:** `docs/codebase-map/hr.md` (আর অন্য মডিউলের ফাইল ছুঁলে সেই ফাইলও) আপডেট হয়েছে, "Last checked" তারিখসহ। `CODEBASE_MAP.md` আর `PROJECT_GUIDE.md`-ও আপডেট।
- [ ] **টেস্ট:** নতুন টেস্ট লেখা হয়েছে। প্রভাবিত টেস্ট ফাইল আর পুরো `php artisan test` সফল, কোনো `--env` flag ছাড়া।
  frontend asset বদলালে `npm run build`-ও চালানো হয়েছে। demo ডেটায় হাত দেওয়া হয়নি।
- [ ] **Release notes:** `CHANGELOG.md`-এর `Unreleased`-এ ঠিক category-তে এন্ট্রি আছে। `UPDATE_NOTES.md`-এ এন্ট্রি আছে (তারিখ, কারণ, ফাইল, যাচাই, commit status)।
  commit-এর আগে `docs/rules/release-notes.md` পড়া হয়েছে।
- [ ] **নিয়মের মান:** কোডে কোনো সংখ্যা hardcode করা নেই। খালি সেটিং মানে নিয়ম বন্ধ।
- [ ] **সময়:** তারিখ আর সময় নেওয়া হয়েছে `HrClock` দিয়ে।

---

### Phase 1 — মূল (কর্মী, ছুটি, হাজিরা, বেতন, payslip)

**Phase 1 শুরুর আগে লাগবে:** D8 (কর্মীর panel) আর D9 (ইমেইলহীন কর্মীর লগইন, প্রথম পাসওয়ার্ড) নিয়ে owner-এর উত্তর।
এগুলো ধাপ ১.২ আটকায়। ধাপ ১.১ এগুলো ছাড়াই শুরু করা যায়।

---

#### ধাপ ১.১ — ভিত্তি: টগল, সেটিং, সংগঠন, কর্মী, permission

**লক্ষ্য:** HR-এর ডেটা রাখার জায়গা আর permission তৈরি করা। এই ধাপে কোনো UI নেই।

**আগে লাগবে:** কিছু না।
**আটকানোর সিদ্ধান্ত:** নেই।

**Migrations** (প্রতিটা আলাদা ফাইল):
1. `companies.hr_module_enabled` (bool, default false)।
2. `hr_settings` (শুধু অংশ ৩-এ "ধাপ ১.১" লেখা ঘরগুলো)।
3. `hr_departments`, `hr_designations`।
4. `employees` (`reports_to_employee_id`-সহ)।
5. `employee_documents`।
6. `employee_salary_structures`।

**Models** (`app/Models/Hr/`):
- `HrSetting`, `HrDepartment`, `HrDesignation`, `Employee`, `EmployeeDocument`, `EmployeeSalaryStructure`
- `Employee`-এর relation: `department`, `designation`, `user`, `reportsTo`, `directReports`, `salaryStructures`, `currentSalaryStructure(date)`।
- encrypted cast: `nid_number`, `bank_account_number`, `mobile_banking_number`।
- `employee_code`: `GeneratesSequentialNumber`।

**Support:**
- `App\Support\Hr\HrClock` — `today()`, `now()`, `monthBounds(year, month)`, সবই `Asia/Dhaka`।
- `App\Services\Hr\HrSettingsService` — কোম্পানির সেটিং পড়া, `isEnabled(feature)`, `snapshot()`।

**Permissions:** অংশ ৯.১-এর সব key (Phase 2-এর key-ও এখনই যোগ করা ভালো, যাতে role editor একবারেই সাজানো যায়)।
- যোগ হবে `User::ROLE_PERMISSIONS`-এর তালিকায় আর label-এ।
- `docs/roles-and-permissions.md`-এ যোগ হবে।
- কোনো built-in role-এ দেওয়া হবে না।
- নতুন মডেল যোগ হবে `User::MODEL_MODULES`-এ।

**Docs:** `docs/codebase-map/hr.md` তৈরি হবে আর `CODEBASE_MAP.md`-এ লিংক যোগ হবে।

**টেস্ট:**
- `MultiCompanyIsolationTest`-এ ছয়টা মডেল।
- `HrSettingsServiceTest`: খালি সেটিং মানে বন্ধ, অন্য কোম্পানির সেটিং পড়া যায় না।
- `EmployeeModelTest`: code-এর sequence কোম্পানিভিত্তিক; encrypted ঘর DB-তে plain থাকে না; একই তারিখে দুইটা salary structure হয় না; `currentSalaryStructure` ঠিক row দেয়।
- `HrPermissionKeysTest`: সব key তালিকায় আছে, Super Admin ছাড়া কোনো role-এ নেই।

**শেষ হয়েছে কখন:** migration চলে (SQLite আর MySQL); সব টেস্ট সফল; `hr_module_enabled` বন্ধ থাকলে অ্যাপের কোথাও কিছু বদলায়নি।

**ঝুঁকি:** `employees.user_id`-এ unique(company_id, user_id), কিন্তু user_id nullable। একাধিক NULL চলে, তাই সমস্যা নেই।

---

#### ধাপ ১.২ — Hr cluster, কর্মীর পাতা, HR Settings পাতা, কর্মীর লগইন

**লক্ষ্য:** admin কর্মী যোগ করতে পারবেন, সেটিং বসাতে পারবেন, আর কর্মীর লগইন খুলতে পারবেন। কর্মী লগইন করে শুধু নিজের panel দেখবেন।

**আগে লাগবে:** ধাপ ১.১।
**আটকানোর সিদ্ধান্ত:** D8 (কোন panel), D9 (ইমেইলহীন কর্মী, প্রথম পাসওয়ার্ড)।

**Filament:**
- `App\Filament\Clusters\Hr` (NavigationCluster)। `canAccess()`-এ দুটো শর্ত: `hr_module_enabled` চালু, আর ব্যবহারকারীর `hr.view` আছে।
- `EmployeeResource`: ফর্মের ট্যাব; বেতনের ট্যাব `hr.salary.view` ছাড়া লুকানো; salary history RelationManager (নতুন row যোগ হয়, পুরনো row সম্পাদনা নিষেধ)।
- `EmployeeResource`-এ "লগইন খুলুন" action।
- `HrDepartmentResource`, `HrDesignationResource`।
- `HrSettingsPage`: এই পর্যন্ত যে ঘর আছে সেগুলো, টগলসহ section-এ।
- নতুন `/employee` panel (D8-এর উত্তর অনুযায়ী): শুধু লগইন আর একটা খালি "আমার তথ্য" পাতা।

**কর্মীর লগইন:**
- `App\Services\Hr\EmployeeAccountService::openLogin(Employee)`: User তৈরি (D9-এর উত্তর অনুযায়ী email আর username) → `company_user`-এ যুক্ত → self-service role → `employees.user_id`।
- `User::isEmployeeSelfServiceOnly()` + `canAccessPanel()`-এ `admin`, `office` আর `trade` panel-এর জন্য বাধা। `employee` panel-এ শুধু এমন User ঢুকবেন, যাঁর ওই কোম্পানিতে একটা সক্রিয় কর্মী-রেকর্ড আছে।
- কর্মী `resigned`/`terminated` হলে User নিষ্ক্রিয় হবে (একাধিক কোম্পানির নিয়ম অংশ ৬.১-এ)।

**Lang:** cluster, মেনু, ঘরের নাম, action, ⓘ লেখা — সব দুই ফাইলে।

**টেস্ট:**
- `EmployeeResourceTest`: `hr.view` ছাড়া মেনু দেখা যায় না; `hr.salary.view` ছাড়া বেতনের ট্যাব দেখা যায় না; HR বন্ধ থাকলে cluster দেখা যায় না; delete করতে নাম টাইপ লাগে, তারপর রেকর্ড Trash-এ যায়; payroll থাকা কর্মী মোছা যায় না (ধাপ ১.৬-এর পরে এই টেস্ট যোগ হবে)।
- `EmployeeLoginTest`: "লগইন খুলুন" User বানিয়ে লিংক করে; সেই কর্মী `/admin`, `/office` আর `/trade`-এ ঢুকতে পারেন না, `/employee`-এ পারেন; চলে গেলে আর ঢুকতে পারেন না; অন্য কোম্পানির কর্মীর লগইন খোলা যায় না; একই কর্মীর জন্য দুইবার লগইন খোলা যায় না।
- `PanelAccessRegressionTest`: আগে যাঁরা `/admin`-এ ঢুকতে পারতেন (permission আছে এমন staff), তাঁরা এখনো পারেন।

**শেষ হয়েছে কখন:** উপরের সব টেস্ট সফল; হাতে পরীক্ষা: কর্মী যোগ → লগইন খোলা → কর্মী `/employee`-এ ঢোকেন, `/admin`-এ ঢুকতে পারেন না।

**ঝুঁকি:** `canAccessPanel()` বদলালে বিদ্যমান staff আটকে যেতে পারেন। তাই regression টেস্ট বাধ্যতামূলক।

---

#### ধাপ ১.৩ — ছুটি: সরকারি ছুটি, ছুটির ধরন, ব্যালান্স, আবেদন, অনুমোদন, ক্যালেন্ডার, নোটিফিকেশন

**লক্ষ্য:** কর্মী নিজের লগইন থেকে ছুটির আবেদন করবেন, ম্যানেজমেন্ট অনুমোদন দেবেন।

**আগে লাগবে:** ধাপ ১.২।
**আটকানোর সিদ্ধান্ত:** নেই। নিয়মের সংখ্যা (D2) না পেলেও ফিচার বানানো যায়, কারণ খালি নিয়ম মানে যাচাই নেই। admin পরে মান বসাবেন।

**Migrations:**
- `hr_holidays`
- `leave_types` (`count_non_working_days`-সহ)
- `leave_balances`
- `leave_requests`
- `hr_settings`-এ `allow_leave_beyond_balance`

**Services:**
- `App\Services\Hr\LeavePolicy`: আবেদন যাচাই করে, দিন গোনে, বছর পার হলে ভাগ করে।
- `App\Services\Hr\LeaveWorkflow`: submit, approve, reject আর cancel। approve-এ একই transaction-এ হাজিরা আর ব্যালান্স বদলায়। নিজের আবেদন নিজে অনুমোদন নিষেধ।
  অনুমোদনকারী ঠিক হয় `leave_approver_mode` অনুযায়ী।
- `App\Services\Hr\HolidayCsvImporter`: date আর name কলাম পড়ে, ডুপ্লিকেট বাদ দেয়, ভুল সারির জন্য পরিষ্কার error দেয়।

**নোটিফিকেশন (C2):** বিদ্যমান `BusinessNotificationService` বা Filament database notification ব্যবহার হবে।
কোনটা নেওয়া হবে, সেটা ধাপের শুরুতে দেখে ঠিক হবে। আবেদন জমা হলে অনুমোদনকারীর কাছে যাবে, সিদ্ধান্ত হলে কর্মীর কাছে।

**Filament:**
- admin: `HrHolidayResource` (CSV Import action), `LeaveTypeResource`, `LeaveRequestResource` (pending ব্যাজ, Approve/Reject), `LeaveCalendarPage`।
- `/employee`: "আমার ছুটি" — আবেদন, অবস্থা, ব্যালান্স, pending আবেদন বাতিল।

**Command:** `hr:leave-balances:rollover` (প্রতি কোম্পানিতে loop, আবার চালালে ডুপ্লিকেট হয় না)।

**টেস্ট:**
- `HrHolidayImportTest`
- `LeaveRequestTest`
- `EmployeeLeaveSelfServiceTest`
- `LeaveYearBoundaryTest`: ডিসেম্বর-জানুয়ারির ছুটি দুই বছরের ব্যালান্সে ভাগ হয়।
- `LeaveNonWorkingDaysTest`
- `LeaveBalanceRolloverTest`: carry-forward আর সর্বোচ্চ সীমা মানা হয়; আবার চালালে কিছু বদলায় না।

**শেষ হয়েছে কখন:** কর্মী আবেদন করেন → ম্যানেজার নোটিফিকেশন পান → Approve → হাজিরায় `leave` বসে আর ব্যালান্স কমে। সব টেস্ট সফল।

**ঝুঁকি:** হাজিরার টেবিল তখনো তৈরি না হলে "approve-এ হাজিরা বসানো" কাজ করবে না।
তাই **`attendance_records` migration এই ধাপেই আসবে** (শুধু টেবিল আর মডেল)। গ্রিড আসবে ধাপ ১.৪-এ।

---

#### ধাপ ১.৪ — হাজিরা: মাসিক গ্রিড, late, আগে বের হওয়া

**লক্ষ্য:** Admin/Manager প্রতিদিনের হাজিরা হাতে দেবেন। late আর আগে বের হওয়ার চিহ্ন আপনা থেকে বসবে।

**আগে লাগবে:** ধাপ ১.৩।
**আটকানোর সিদ্ধান্ত:** নেই। কাটার সংখ্যা (D4) payroll-এর বিষয়, চিহ্ন বসানো তার ওপর নির্ভর করে না।

**Migrations:** `hr_settings`-এ late, early_leave আর `absent_deduction_enabled` ঘর।

**Services:** `App\Services\Hr\AttendanceRecorder`: একটা দিন বা বাল্ক সেভ করে, late আর আগে বের হওয়ার চিহ্ন হিসাব করে, `worked_minutes` বের করে।
তিনটা অবস্থায় সেভ আটকানো:
- অনুমোদিত ছুটির দিন। প্রথমে ছুটি বাতিল করতে হবে।
- approved বা paid payroll-এর মাস।
- কর্মীর যোগদানের আগের দিন বা চলে যাওয়ার পরের দিন।

**Filament:** `AttendanceGridPage` (Filament-এর ডিফল্ট উপাদান দিয়ে): মাস আর বিভাগ বাছাই, "আজকের হাজিরা" বাল্ক মোড।
৫০০-এর বেশি কর্মী হলে বিভাগ অনুযায়ী ভাগ করে দেখানো হবে।

**Command (ঐচ্ছিক):** `hr:attendance:mark-defaults`।

**টেস্ট:**
- `EarlyLeaveTest`
- `LateMarkTest`
- `AttendanceLockTest`: approved মাসে বদলানো যায় না।
- `AttendanceGridPerformanceTest`: query-এর সংখ্যা কর্মীর সংখ্যার সাথে বাড়ে না।

**শেষ হয়েছে কখন:** গ্রিডে এক মাস পূরণ করা যায়; টগল বন্ধ থাকলে চিহ্ন বসে না; সব টেস্ট সফল।

---

#### ধাপ ১.৫ — PayrollCalculator (pure service)

**লক্ষ্য:** বেতনের হিসাব। কোনো UI বা DB লেখা নেই, শুধু unit-testable service।

**আগে লাগবে:** ধাপ ১.৪।
**আটকানোর সিদ্ধান্ত:** D1 আর D4 লাগবে না, কারণ খালি সেটিং মানে বন্ধ। D10 (কাটার ক্রম) Phase 1-এ লাগে না, কারণ তখন শুধু "আয় কমানো" কাটা থাকে।

**কোড:**
- `App\Services\Hr\PayrollCalculator`
- `App\Services\Hr\Payroll\PayrollInput` (DTO: কর্মী, মাস, হাজিরার সারাংশ, ছুটি, salary structure-এর তালিকা, settings snapshot)
- `PayrollResult` (লাইনের তালিকা আর মোট)
- টাকার হিসাব পয়সায়, অংশ ৮.২-এর রাউন্ডিং নিয়মে।

**টেস্ট (`PayrollCalculatorTest`):**
- পুরো মাস
- মাসের মাঝে যোগ দেওয়া বা চলে যাওয়া (prorate চালু ও বন্ধ)
- মাসের মাঝে বেতন বৃদ্ধি
- বিনা বেতনে ছুটি
- তিনটা `salary_day_basis`
- late আর আগে বের হওয়া আলাদা গোনা
- প্রতিটা টগল বন্ধ থাকলে ওই লাইন আসে না
- খালি সেটিং মানে নিয়ম বন্ধ
- net কখনো ঋণাত্মক নয়
- হাজিরা নেই এমন দিন অনুপস্থিত গোনা হয় না
- `net_rounding`
- লাইনের যোগফল মোটের সমান

**শেষ হয়েছে কখন:** টেস্টের সব case সফল, আর কোড DB-তে কিছু লেখে না (টেস্টে query log খালি)।

---

#### ধাপ ১.৬ — Payroll Run: তৈরি, recalculate, অনুমোদন, reopen, cancel, payslip ভিউ

**লক্ষ্য:** মাসের run তৈরি করা, পর্যালোচনা, adjustment আর অনুমোদন।

**আগে লাগবে:** ধাপ ১.৫।
**আটকানোর শর্ত:** run তৈরির আগে HR Settings-এ `salary_day_basis` আর `prorate_joiners_leavers` বাছাই করা থাকতে হবে। নইলে পরিষ্কার বার্তা দেখাবে।

**Migrations:** `payroll_runs` (`settings_snapshot`, `active_period_key`), `payroll_items`, `payroll_item_lines`।

**Services:** `App\Services\Hr\PayrollRunService`। কাজগুলো:
- `create(year, month)`: সক্রিয় কর্মী নিয়ে প্রতিজনের জন্য `PayrollCalculator` চালায়। যে কর্মীর হাজিরা অসম্পূর্ণ, তাঁর জন্য সতর্কবার্তা দেয়।
- `recalculate`
- `addAdjustment`
- `approve`: `allow_self_approval` যাচাই করে। খাতার কাজ এখনো নেই।
- `reopen`: কারণ বাধ্যতামূলক।
- `cancel`

প্রতিটা অবস্থা বদল audit log-এ যায়।

**Filament:**
- `PayrollRunResource`: item টেবিল, inline adjustment, Approve, Reopen আর Cancel action।
- payslip-এর Blade প্রিন্ট ভিউ আর PDF। কোন PDF প্যাকেজ নেওয়া হবে, তা এই ধাপে বিদ্যমান PDF service দেখে ঠিক হবে, যাতে বাংলা ঠিকমতো দেখায়।

**টেস্ট:**
- `PayrollRunWorkflowTest`
  - সব অবস্থা বদল
  - approved অবস্থায় হাজিরা বদলালে item বদলায় না
  - এক মাসে দুইটা সক্রিয় run হয় না, কিন্তু বাতিলের পরে নতুন run হয়
  - নিজের run নিজে অনুমোদন (টগল বন্ধ থাকলে) আটকায়
  - সেটিং বাছাই ছাড়া run তৈরি হয় না
- `PayrollSnapshotTest`: approve-এর পরে সেটিং বদলালে run বদলায় না।
- `HrPermissionTest`

**শেষ হয়েছে কখন:** একটা মাসের run তৈরি থেকে approve পর্যন্ত চলে; payslip প্রিন্ট আর PDF-এ বাংলা ঠিক দেখায়।

---

#### ধাপ ১.৭ — বেতন প্রদান: Voucher/Expense, বেতন প্রদানের শিট, উইজেট

**লক্ষ্য:** অনুমোদিত run-এর টাকা Voucher দিয়ে দেওয়া, আর বিদ্যমান হিসাবে বসানো।

**আগে লাগবে:** ধাপ ১.৬।
**আটকানোর শর্ত:** HR Settings-এ বেতনের Expense Category আর প্রতিটা ব্যবহৃত মাধ্যমের Fund Source সেট থাকতে হবে।

**Migrations:**
- `payroll_run_vouchers` (unique(payroll_run_id, payment_method))
- `hr_settings`-এ হিসাবের ঘর

**Services:**
- `App\Services\Hr\PayrollPaymentService` (অংশ ৭.৪): `lockForUpdate`, দুইবার pay আটকানো, প্রতি মাধ্যমে `VoucherService::submit()`, `voucher_mode` মানা।
- Voucher-এর status বদলের listener: সব Voucher approved হলে run `paid` হবে; reject বা cancel হলে pivot ফেরত যাবে।

**Filament:**
- Pay action (প্রতিটা মাধ্যমের Fund Source আর তার balance দেখাবে)।
- বেতন প্রদানের শিট (C5): নগদ, ব্যাংক আর মোবাইল ব্যাংকিংয়ের আলাদা তালিকা, CSV আর প্রিন্ট।
- ড্যাশবোর্ড উইজেট (`GuardsWidgetRendering`)।

**টেস্ট (`PayrollPaymentVoucherTest`):**
- প্রতিটা মাধ্যমে একটা Voucher, ঠিক অঙ্ক, ঠিক Fund Source আর transaction_type।
- approve হলে বেতনের category-তে Expense বসে, আর Fund Source-এর balance net পরিমাণ কমে।
- দুইবার pay চাপলেও দ্বিতীয়বার Voucher তৈরি হয় না।
- Fund Source না থাকলে pay হয় না।
- Voucher reject হলে run `paid` হয় না, আর আবার pay করা যায়।
- অন্য কোম্পানির Fund Source বাছা যায় না।

**শেষ হয়েছে কখন:** run → pay → Voucher approve → run `paid`। Fund Source-এর রিপোর্টে বেতন দেখা যায়।

**ঝুঁকি:** `auto_approve` মোডে Voucher-এর verify আর approve-এর নিজস্ব permission পাশ কাটানো যাবে না।
যিনি pay করছেন, তাঁর ওই অধিকার না থাকলে Voucher `pending`-এ থাকবে।

---

#### ধাপ ১.৮ — কর্মীর "আমার payslip"

**লক্ষ্য:** কর্মী নিজের লগইনে নিজের সব মাসের payslip দেখবেন (সিদ্ধান্ত ২৬, O15)।

**আগে লাগবে:** ধাপ ১.৭।
**আটকানোর সিদ্ধান্ত:** D7 (`payslip_visible_from`)। উত্তর না পেলে সেটিং হিসেবে থাকবে, আর admin বাছাই না করা পর্যন্ত কর্মী কোনো payslip দেখবেন না।

**কাজ:**
- `hr_settings.payslip_visible_from`।
- `/employee` panel-এ "আমার payslip": মাসের তালিকা, একটা মাসের payslip, প্রিন্ট আর PDF।
  query-তে সবসময় `employee_id = নিজের` শর্ত থাকবে। URL-এ অন্যের item id দিলে 404 দেখাবে।
- দেখা আর ডাউনলোড audit log-এ যাবে।

**টেস্ট (`EmployeePayslipTest`):**
- শুধু নিজের payslip দেখা যায়, আগের সব মাসসহ।
- প্রতিটা payslip-এ শুধু ওই মাসের হিসাব।
- draft দেখা যায় না।
- `payslip_visible_from` মানা হয়।
- অন্যের id দিয়ে খোলা যায় না।

**শেষ হয়েছে কখন:** সব টেস্ট সফল; হাতে পরীক্ষা: কর্মী লগইন করে দুই মাসের payslip আলাদা দেখেন।

---

#### ✅ Phase 1 gate (Phase 2 শুরুর আগে)

- [ ] ধাপ ১.১–১.৮-এর সব চেকলিস্ট পূরণ হয়েছে, আর পুরো টেস্ট suite সফল।
- [ ] owner অন্তত একটা কোম্পানিতে demo ডেটায় একটা পুরো মাস হাতে চালিয়ে দেখেছেন (কর্মী → ছুটি → হাজিরা → run → pay → payslip)।
- [ ] **D11 (হিসাবের ফাঁদ) হিসাবরক্ষকের সাথে মীমাংসা হয়েছে।** "নগদ ছাড়া খরচ" পদ্ধতি বাছাই হয়েছে। এটা ছাড়া ধাপ ২.১ শুরু হবে না।
- [ ] D3 (অগ্রিমের সীমা ও অনুমোদন) আর D10 (কাটার ক্রম) owner নিশ্চিত করেছেন।
- [ ] `main`-এ নেওয়ার জন্য owner-এর স্পষ্ট অনুমতি নেওয়া হয়েছে (যদি তিনি Phase 1 আলাদা করে চালু করতে চান)।

---

### Phase 2 — হিসাব ও কর্মীর খাতা

#### ধাপ ২.০ — "নগদ ছাড়া খরচ" পদ্ধতি (D11-এর ফল)

**লক্ষ্য:** অংশ ৮.৩-এর ফাঁদগুলো বন্ধ করা। এর পরেই অগ্রিম, খরচ আর কেনাকাটার কাটা নিরাপদে আসতে পারবে।

**আগে লাগবে:** Phase 1 gate।
**আটকানোর সিদ্ধান্ত:** D11।

**কাজ (সুপারিশ (ক) বাছাই হলে):**
- নতুন Voucher transaction_type `expense_reclass` + `applyAccountingEffect()`-এ শাখা: শুধু Expense বসাবে, কোনো Account বা Fund Source-এর balance বদলাবে না।
- নতুন ধরন `employee_advance` + `NON_EXPENSE_TRANSACTION_TYPES` + `applyAccountingEffect()`-এ `bookAccountLedger(..., 'out')`, আর credit হলে `'in'`।
- বিদ্যমান Voucher রিপোর্ট আর ড্যাশবোর্ডে এই দুই ধরন ঠিক জায়গায় দেখাচ্ছে কি না, তা যাচাই।

**ছুঁয়ে যাওয়া মডিউল:** Accounts/Finance। `docs/codebase-map/accounts-finance.md` আপডেট হবে।
Voucher প্ল্যান (`05_VOUCHER_FUND_CONTROL_MODULE_PLAN.md`) পড়ে তার সাথে মিলিয়ে নিতে হবে।

**টেস্ট:**
- `ExpenseReclassVoucherTest`: Expense বসে, নগদ বা ব্যাংকের balance বদলায় না।
- `EmployeeAdvanceVoucherTest`: নগদ কমে, Expense বসে না; credit হলে নগদ বাড়ে।
- বিদ্যমান সব Voucher টেস্ট আগের মতো সফল।

**শেষ হয়েছে কখন:** উপরের টেস্ট সফল, আর Voucher-এর বিদ্যমান কোনো আচরণ বদলায়নি।

---

#### ধাপ ২.১ — স্টাফের খাতা, অগ্রিম/লোন, payroll-এ অটো কাটা

**আগে লাগবে:** ধাপ ২.০।
**আটকানোর সিদ্ধান্ত:** D3 (সীমা, অনুমোদন), D10 (কাটার ক্রম)।

**Migrations:**
- `employee_ledger_entries`
- `employee_advances`
- `hr_settings`-এ অগ্রিম আর `staff_dues_max_deduction_percent`

**Services:**
- `App\Services\Hr\EmployeeLedger`: এন্ট্রি দেয়, উল্টো এন্ট্রি দেয়, বকেয়া হিসাব করে (query দিয়ে)।
- `EmployeeAdvanceService`: request → approve → issue (`employee_advance` Voucher) → `advance_given`।
- `PayrollCalculator`-এ "পাওনা আদায়" আর ৭.২-এর ক্রম যোগ হবে।
- `PayrollRunService::approve`-এ খাতায় আদায় (credit) বসবে; `reopen`-এ উল্টো এন্ট্রি।
- **Pay-এর সময় ফাঁদ ১-এর সমাধান:** "আটকে রাখা" আর "পাওনা আদায়"-এর মোটের জন্য একটা `expense_reclass` Voucher হবে, যাতে বেতনের খরচ = আয় − "আয় কমানো" হয়।

**Filament:**
- `EmployeeAdvanceResource`
- `StaffLedgerPage` (`hr.ledger.view`)
- `/employee`-এ "আমার হিসাব"

**টেস্ট:**
- `EmployeeAdvanceTest`
- `StaffDeductionPayrollTest`: সীমা, ক্রম, net ঋণাত্মক হয় না; approve-এ আদায় বসে, reopen-এ ফেরত যায়।
- `SalaryExpenseEqualsGrossTest`: অগ্রিম কাটার মাসে বেতনের মোট Expense = আয় − "আয় কমানো", আর নগদ কমে শুধু net।

**শেষ হয়েছে কখন:** একটা অগ্রিম দেওয়া থেকে তিন কিস্তিতে কাটা পর্যন্ত খাতা, Expense আর নগদ সব মেলে।

---

#### ধাপ ২.২ — কর্মীর পক্ষে অফিসের খরচ (সিদ্ধান্ত ৩০)

**আগে লাগবে:** ধাপ ২.১।
**আটকানোর সিদ্ধান্ত:** D6 (কোন খরচ, কে সিদ্ধান্ত দেবেন, ভাগ, আপত্তি, কিস্তি)। শুধু "আগে সিদ্ধান্ত, তারপর টাকা" পথ বানানো হবে।

**Migrations:** `employee_charges`, `hr_settings`-এ charge ঘর।

**Services:** `EmployeeChargeService`। কাজগুলো:
- `record`
- `decide`: কারণ বাধ্যতামূলক, নিজের নামের খরচে নিষেধ।
- `pay`: অফিসের অংশ `business_expense`, কর্মীর অংশ `employee_advance` আর খাতায় `charge_on_behalf`।
- `dispute`, `resolveDispute`।
- payroll-এ `staff_charge` লাইন।

**Filament:** `EmployeeChargeResource` (অমীমাংসিত ব্যাজসহ), `/employee`-এ আপত্তির বোতাম।

**টেস্ট (`StaffChargeTest`):** অংশ ১৩-এর তালিকা। "আগে টাকা, পরে সিদ্ধান্ত" পথ এখনো চালু করা যায় না — এটাও টেস্টে থাকবে।

---

#### ধাপ ২.৩ — স্টাফের কেনাকাটা (সিদ্ধান্ত ২৪, ২৫)

**আগে লাগবে:** ধাপ ২.১।
**আটকানোর সিদ্ধান্ত:** D5 (দামের ভিত্তি, মাসিক সীমা, কোন ধাপে বকেয়া বসবে, আংশিক নগদ)।

**প্রথম কাজ (কোড লেখার আগে):** `Order` আর `customer_id` যেখানে যেখানে গ্রাহকের হিসাবে ব্যবহার হয়, তার পূর্ণ তালিকা বানানো।
যেমন গ্রাহক তালিকা, due alert, customer risk, statement, Meta/বিপণন ইভেন্ট, রিপোর্ট, storefront API। তালিকাটা এই কার্ডে যোগ করে তারপর কোড শুরু হবে।
বিক্রয় মডিউলের কাজ শুরুর আগে `docs/codebase-map/sales-orders-couriers.md` পড়তে হবে।

**Migrations:** `orders.buyer_type` (default `customer`, পুরনো row-ও `customer`), `orders.employee_id`, `hr_settings`-এ কেনাকাটার ঘর।

**কাজ:**
- `OrderForm`-এ বাছাই আর server-side যাচাই (`hr.staff_sales`)।
- অর্ডারের status বদলের listener → খাতায় `purchase` বা `purchase_reversed` (দুইবার বসবে না)।
- তালিকার প্রতিটা গ্রাহক-query-তে `buyer_type = customer` শর্ত।
- payroll-এ `staff_purchase` লাইন আর `meta`-তে পণ্যের ছবি।
- payslip-এ "আপনার হিসাব" অংশ।

**টেস্ট:**
- `StaffPurchaseTest`
- `StaffOrderExcludedFromCustomerViewsTest`: তালিকার প্রতিটা জায়গার জন্য একটা assert।
- `StaffDeductionPayrollTest`-এ কেনাকাটার case।

**ঝুঁকি:** কোনো গ্রাহক-query বাদ পড়লে স্টাফের অর্ডার গ্রাহকের রিপোর্টে ঢুকে যাবে। তাই "প্রথম কাজ"-এর তালিকা আর টেস্ট বাধ্যতামূলক।
`docs/rules/nextjs-storefront.md`-এর দাম আর checkout নিয়মে হাত দেওয়া যাবে না।

---

#### ধাপ ২.৪ — ওভারটাইম, উৎসব বোনাস, TDS/PF

**আগে লাগবে:** ধাপ ২.১।
**আটকানোর সিদ্ধান্ত:** প্রতিটার হার owner দেবেন। TDS আর PF-এর দায় কোথায় বসবে, সেটা D11-এ ঠিক না হলে **TDS/PF-এর টগল চালু করা যাবে না** (সেটিং পাতায় ⓘ দিয়ে কারণ দেখাবে)।

**Migrations:** `attendance_records.overtime_minutes`, `employee_salary_structures.tds_fixed_amount`, `hr_settings`-এর ঘর।

**কাজ:**
- গ্রিডে OT-এর ঘর (টগল চালু থাকলে)।
- run তৈরির সময় বোনাসের নাম আর মাস বাছাই।
- `PayrollCalculator`-এ লাইন যোগ।

**টেস্ট:** প্রতিটার টগল বন্ধ থাকলে কোনো প্রভাব নেই; চালু থাকলে ঠিক অঙ্ক; বোনাসের যোগ্যতা (চাকরির মাস)।

---

#### ধাপ ২.৫ — চাকরি ছাড়া ও চূড়ান্ত হিসাব (C4), বেতন আটকে রাখা ও বকেয়া (O13)

**আগে লাগবে:** ধাপ ২.১–২.৩। চূড়ান্ত হিসাবে সব বকেয়া লাগে।
**আটকানোর সিদ্ধান্ত:** চূড়ান্ত হিসাবের নিয়ম (নোটিশ পিরিয়ড, ছুটি ভাঙানো ইত্যাদি) ম্যানেজমেন্ট দেবেন।

**কাজ:**
- `employee_exits` টেবিল আর exit wizard: কারণ, শেষ কর্মদিবস, চেকলিস্ট, চূড়ান্ত হিসাবের ছবি, Voucher দিয়ে প্রদান, User নিষ্ক্রিয়।
- `payroll_items.is_held`: আটকানো কর্মীর টাকা Voucher-এ যায় না। পরের run-এ `arrears` লাইনে ছেড়ে দেওয়া হয়।

**টেস্ট:**
- `EmployeeExitSettlementTest`
- `HeldSalaryTest`: আটকানো টাকা দুইবার দেওয়া হয় না।

---

#### ধাপ ২.৬ — অফিসের কাজে ভ্রমণ ও খরচ (সিদ্ধান্ত ২৯, O14, O3)

**আগে লাগবে:** ধাপ ২.০ আর ২.১।
**আটকানোর সিদ্ধান্ত:** D6-এর ভ্রমণ অংশ (অনুমোদনকারী, অগ্রিম, বিল, ভাতা, সীমা, কত দিন পরে কাটা)।

**Migrations:** `official_trips`, `trip_expense_items`, `trip_settlements`, `hr_per_diem_rates`, `attendance_records.work_mode`, `hr_settings`-এর ঘর।

**Services:** `OfficialTripService`। কাজগুলো:
- request, approve: হাজিরায় `field` বসে।
- issueAdvance: `employee_advance` Voucher।
- submitExpenses।
- reviewLines।
- settle: প্রতিটা খরচের ধরনে আলাদা Voucher; ব্যবহৃত অগ্রিমের জন্য `expense_reclass`; অগ্রিম বেশি হলে বাকিটা খাতায়।

**Command:** `hr:trips:overdue-advances`।

**Filament:** admin-এ `OfficialTripResource`, `/employee`-এ "আমার ভ্রমণ ও খরচ"।

**টেস্ট (`TripExpenseTest`):** অংশ ১৩-এর তালিকা, সাথে "অগ্রিম থেকে খরচে নগদ দুইবার কমে না"।

---

#### ধাপ ২.৭ — HR রিপোর্ট

**আগে লাগবে:** ধাপ ২.১–২.৬।
**কাজ:** বিদ্যমান `App\Filament\Pages\Reports`-এর প্যাটার্নে HR রিপোর্ট:
- হাজিরার সারাংশ
- বেতনের রেজিস্টার
- বিভাগভিত্তিক খরচ
- স্টাফের হিসাব
- অমীমাংসিত খরচ আর অগ্রিম
- ভ্রমণের খরচ

বেতনের রিপোর্টে `hr.salary.view` লাগবে।

**টেস্ট:** প্রতিটা রিপোর্টের মোট খাতা আর Expense-এর সাথে মেলে; অন্য কোম্পানির ডেটা আসে না।

#### ✅ Phase 2 gate

- [ ] Phase 2-এর সব চেকলিস্ট পূরণ হয়েছে, পুরো suite সফল।
- [ ] হিসাবরক্ষক একটা নমুনা মাস মিলিয়ে দেখেছেন: বেতনের Expense = আয় − "আয় কমানো"; নগদ কমেছে শুধু net আর অগ্রিম; খাতার বকেয়া = অগ্রিম + খরচ + কেনাকাটা − আদায়।
- [ ] owner Phase 3-এর কোন অপশন আগে চান, তার ক্রম দিয়েছেন।

---

### Phase 3 — বাকি সব অপশন (প্রতিটা টগল, ডিফল্ট বন্ধ)

Phase 3-এর প্রতিটা অপশন শুরুর আগে ওই অপশনের টেবিল আর ঘরের বিস্তারিত এই ফাইলে লেখা হবে।
সাথে থাকবে Phase 1-এর মতো একটা পূর্ণ কার্ড, আর owner-এর কাছ থেকে নেওয়া নিয়ম। নিচে শুধু ক্রম আর মূল নির্ভরতা দেওয়া হলো।

| ধাপ | অপশন | মূল নির্ভরতা / সতর্কতা |
|---|---|---|
| ৩.১ | O1 হাজিরা সংশোধনের আবেদন, O2 অর্ধদিন, O3 WFH, O4 comp-off, O5 ছুটি ভাঙানো, O6 অনুমোদিত ছুটি বাতিল, O7 বহুস্তর অনুমোদন | O7-এর বহুস্তর অনুমোদন ছুটি, ভ্রমণ আর খরচ — তিন জায়গাতেই বসবে, তাই আগে একটা সাধারণ `approval_steps` service। O5-এ টাকা যায়, তাই payroll লাইন |
| ৩.২ | O8 শাখা, O9 প্রবেশন, O10 চাকরির ইতিহাস ও বেতন বৃদ্ধি, O11 মেয়াদ শেষের সতর্কবার্তা, O12 সম্পদ, O16 প্রোফাইল বদলের অনুরোধ, O24 onboarding | O10-এ বেতন বৃদ্ধির অনুমোদন `employee_salary_structures`-এ নতুন row বসাবে, পুরনোটা বদলাবে না। O12-এর বাকি সম্পদ চূড়ান্ত হিসাবে (ধাপ ২.৫) যোগ হবে |
| ৩.৩ | O17 শৃঙ্খলা (আলাদা permission, গোপনীয়), O18 অভিযোগ, O19 নীতি, O20 নোটিশ বোর্ড, O21 চিঠি, O23 প্রশিক্ষণ | O21-এর টেমপ্লেট admin-এর, দুই ভাষায় (storefront-এর মতো admin-managed content) |
| ৩.৪ | O22 গ্র্যাচুইটি, বিক্রয় কমিশন (সিদ্ধান্ত ১৪) | দুটোর নিয়মই owner দেবেন। কমিশন Order ডেটা থেকে আসবে, আর স্টাফের নিজের কেনাকাটা (`buyer_type = staff`) কমিশনে গোনা হবে না |

#### ✅ Phase 3 gate
- [ ] প্রতিটা অপশন টগল বন্ধ অবস্থায় আগের কিছুই বদলায় না — এর regression টেস্ট আছে।

---

### Phase 4 — hardware ও জটিল নিয়ম (সিদ্ধান্ত ২৮, সবার শেষে)

| ধাপ | কাজ | এখনকার ডিজাইনে যা আগে থেকে রাখা আছে |
|---|---|---|
| ৪.১ | একাধিক শিফট ও রোস্টার (L4) | তখন `hr_shifts` আসবে। HR Settings-এর অফিস সময় হবে "ডিফল্ট শিফট", আর `attendance_records.hr_shift_id` যোগ হবে। late আর আগে বের হওয়ার হিসাব `AttendanceRecorder`-এর এক জায়গায় আছে, তাই শুধু সেখানে বদলাতে হবে |
| ৪.২ | বেতনের ভাগ (L5) | `employee_salary_structures.components` (json) যোগ হবে। `gross_amount` থাকবে। `payroll_item_lines` আগে থেকেই লাইনভিত্তিক |
| ৪.৩ | fingerprint / লোকেশন check-in (L3) | `attendance_records.source`-এ নতুন মান আসবে, কাঁচা লগ থাকবে `attendance_device_logs`-এ। **মেশিনের ব্র্যান্ড আর মডেল আগে জানতে হবে** |
| ৪.৪ | বার্ষিক আয়কর সনদ (L6) | payroll-এর `tds` লাইন থেকে তৈরি হবে। কর্মীর TIN তখন যোগ হবে |

### Phase 5, 6 — আলাদা বড় মডিউল

| ধাপ | কাজ | আগে যা লাগবে |
|---|---|---|
| ৫.১ | নিয়োগ মডিউল (L1) | আলাদা প্ল্যান ফাইল `14_HR_RECRUITMENT_MODULE_PLAN.md` লিখে owner-এর অনুমোদন। নির্বাচিত প্রার্থী থেকে Employee তৈরি হবে |
| ৬.১ | কর্মক্ষমতা মূল্যায়ন (L2) | আলাদা প্ল্যান ফাইল `15_HR_PERFORMANCE_MODULE_PLAN.md`। ফর্ম, রেটিং আর চক্রের নিয়ম ম্যানেজমেন্টকে আগে ঠিক করতে হবে |

---

## ১২. খোলা বিষয় — কোনটা কোন ধাপ আটকায়

| # | বিষয় | কে দেবেন | কোন ধাপ আটকায় | উত্তর না এলে কী হবে |
|---|---|---|---|---|
| D1 | **আবেদন ছাড়া বা অনুমোদনের আগে অনুপস্থিতি** (সিদ্ধান্ত ২২): কাটা হবে কি না, কতটা; পরে অনুমোদন হলে ছুটিতে বদলাবে কি না | ম্যানেজমেন্ট | কোনোটা না | `absent_deduction_enabled` বন্ধ থাকবে, payroll কিছু কাটবে না |
| D2 | **ছুটির কর্পোরেট নিয়মের সংখ্যা** (সিদ্ধান্ত ২১): ধরন, বছরে কত দিন, কত আগে আবেদন, কাগজ কখন লাগবে, sandwich নিয়ম | ম্যানেজমেন্ট | কোনোটা না | admin বসানো পর্যন্ত কোনো ছুটির ধরন থাকবে না, তাই আবেদনও হবে না |
| D3 | **অতিরিক্ত অগ্রিমের সীমা আর অনুমোদন** (সিদ্ধান্ত ১৭) | owner | ধাপ ২.১ | ধাপ ২.১ শুরু হবে না |
| D4 | **late আর আগে বের হওয়ার কাটার সংখ্যা** (সিদ্ধান্ত ১৮, ১৯) | ম্যানেজমেন্ট | কোনোটা না | চিহ্ন বসবে, কিন্তু কাটা হবে না |
| D5 | **স্টাফের কেনাকাটা:** দামের ভিত্তি, এক মাসে সর্বোচ্চ কাটা, কোন ধাপে বকেয়া বসবে, কেনার সময় কিছু নগদ দিলে বাকিটা বকেয়া কি না | owner | ধাপ ২.৩ | ধাপ ২.৩ শুরু হবে না |
| D6 | **ভ্রমণ আর কর্মীর পক্ষে খরচের নিয়ম:** অনুমোদনকারী, অগ্রিম, বিল, ভাতা ও হার, সীমা, কত দিন পরে কাটা; কোন কোন খরচ, কে সিদ্ধান্ত দেবেন, ভাগ, আপত্তি, কিস্তি | owner | ধাপ ২.২, ২.৬ | ওই ধাপ শুরু হবে না |
| D7 | **payslip কখন থেকে দেখা যাবে:** approved, নাকি paid | owner | ধাপ ১.৮ (আংশিক) | admin বাছাই না করা পর্যন্ত কর্মী payslip দেখবেন না |
| D8 | **কর্মী কোন panel-এ ঢুকবেন:** নতুন `/employee` (সুপারিশ), `/office`, নাকি অ্যাপ | owner | ধাপ ১.২ | ধাপ ১.২ শুরু হবে না |
| D9 | **ইমেইলহীন কর্মীর লগইন আর প্রথম পাসওয়ার্ড:** ভেতরের `.invalid` ঠিকানা (সুপারিশ), নাকি অন্য পথ; পাসওয়ার্ড admin হাতে দেবেন, নাকি SMS বা ইমেইলে reset লিংক | owner | ধাপ ১.২ | ধাপ ১.২ শুরু হবে না |
| D10 | **কাটার ক্রম** (অংশ ৭.২-এর প্রস্তাব) | owner | ধাপ ২.১ | ধাপ ২.১ শুরু হবে না |
| D11 | **হিসাবের তিন ফাঁদ** (অংশ ৮.৩): "নগদ ছাড়া খরচ"-এর পথ; TDS/PF-এর দায় কোথায় বসবে | owner + হিসাবরক্ষক | ধাপ ২.০ থেকে পুরো Phase 2 | Phase 2 শুরু হবে না |

---

## ১৩. টেস্ট পরিকল্পনা

সব টেস্ট `RefreshDatabase` দিয়ে নিজের ডেটা নিজে তৈরি করবে। চালানো হবে শুধু `php artisan test` দিয়ে, কোনো `--env` flag ছাড়া।
demo ডেটায় কখনো হাত দেওয়া হবে না।

| টেস্ট | ধাপ | কী যাচাই করে |
|---|:---:|---|
| `MultiCompanyIsolationTest` | প্রতিটা | প্রতিটা নতুন মডেল যোগ; কোম্পানি A-র ব্যবহারকারী কোম্পানি B-র কর্মী বা payroll দেখতে পান না |
| `HrSettingsServiceTest` | ১.১ | খালি সেটিং মানে বন্ধ; অন্য কোম্পানির সেটিং পড়া যায় না |
| `EmployeeModelTest` | ১.১ | কোম্পানিভিত্তিক code; encrypted ঘর; salary structure-এর ইতিহাস |
| `HrPermissionKeysTest`, `HrPermissionTest` | ১.১, ১.২+ | key আছে, কোনো role-এ আগে থেকে দেওয়া নেই; `hr.salary.view` ছাড়া বেতন দেখা যায় না |
| `EmployeeResourceTest` | ১.২ | মেনু আর ট্যাব দেখা যাওয়ার শর্ত; নাম টাইপ করে মোছা; টাকার রেকর্ড থাকলে মোছা যায় না |
| `EmployeeLoginTest`, `PanelAccessRegressionTest` | ১.২ | কর্মী শুধু `/employee`-এ ঢোকেন; আগের staff-এর প্রবেশে কোনো বদল নেই |
| `HrHolidayImportTest` | ১.৩ | CSV import, ডুপ্লিকেট বাদ, ভুল তারিখে পরিষ্কার error |
| `LeaveRequestTest`, `EmployeeLeaveSelfServiceTest`, `LeaveYearBoundaryTest`, `LeaveNonWorkingDaysTest`, `LeaveBalanceRolloverTest` | ১.৩ | অনুমোদনে হাজিরা আর ব্যালান্স একসাথে বদলায়; pending-এ কিছু বদলায় না; নিয়ম ভাঙলে আটকায়; নিজের আবেদন নিজে অনুমোদন করা যায় না; বছর পার হওয়া ছুটি; rollover |
| `EarlyLeaveTest`, `LateMarkTest`, `AttendanceLockTest`, `AttendanceGridPerformanceTest` | ১.৪ | টগল বন্ধে চিহ্ন নেই; grace-এর পরে চিহ্ন; একই দিনে দুটো আলাদা; approved মাস আটকানো; query-এর সংখ্যা স্থির |
| `PayrollCalculatorTest` | ১.৫+ | অংশ ১১-এর ধাপ ১.৫-এর তালিকা; Phase 2-এ ক্রম ও সীমা |
| `PayrollRunWorkflowTest`, `PayrollSnapshotTest` | ১.৬ | অবস্থা বদল; approved অবস্থায় হাজিরা বদলালে item বদলায় না; এক মাসে একটা সক্রিয় run; snapshot |
| `PayrollPaymentVoucherTest` | ১.৭ | প্রতি মাধ্যমে Voucher; Expense আর balance মেলে; দুইবার pay হয় না; reject হলে আবার pay করা যায় |
| `EmployeePayslipTest` | ১.৮ | শুধু নিজের payslip; প্রতিটায় শুধু ওই মাস; draft দেখা যায় না; `payslip_visible_from` |
| `AbsentNotDeductedByDefaultTest` | ১.৫ | `absent_deduction_enabled` বন্ধ থাকলে absent দিনে কিছু কাটে না |
| `ExpenseReclassVoucherTest`, `EmployeeAdvanceVoucherTest` | ২.০ | নগদ ছাড়া খরচ; অগ্রিমে নগদ কমে কিন্তু Expense বসে না |
| `EmployeeAdvanceTest`, `StaffDeductionPayrollTest`, `SalaryExpenseEqualsGrossTest` | ২.১ | কিস্তি; সীমা; ক্রম; approve-এ আদায় বসে, reopen-এ ফেরত যায়; খরচ = আয় − "আয় কমানো" |
| `StaffChargeTest` | ২.২ | অফিস বহন করলে Expense, কর্মী বহন করলে খাতায় বকেয়া ও `staff_charge`; ভাগ; pending অবস্থায় কিছু কাটে না; নিজের খরচে নিজে সিদ্ধান্ত নিষেধ; কারণ বাধ্যতামূলক; আপত্তি; সীমা; অন্য কোম্পানির খরচ দেখা যায় না |
| `StaffPurchaseTest`, `StaffOrderExcludedFromCustomerViewsTest` | ২.৩ | খাতায় বকেয়া; গ্রাহকের প্রতিটা তালিকা আর রিপোর্ট থেকে বাদ; `hr.staff_sales` ছাড়া বাছা যায় না; বাতিলে উল্টো এন্ট্রি; দুইবার বসে না; payslip-এর পণ্যের ছবি বদলায় না |
| `OvertimeBonusTdsPfTest` | ২.৪ | টগল আর হার; D11-এর আগে TDS/PF চালু করা যায় না |
| `EmployeeExitSettlementTest`, `HeldSalaryTest` | ২.৫ | চূড়ান্ত হিসাব; আটকানো টাকা দুইবার দেওয়া হয় না |
| `TripExpenseTest` | ২.৬ | অনুমোদনের আগে খরচ জমা চলে না; `field` চিহ্ন; অগ্রিম `employee_advance`; মিটানোর অঙ্ক = অনুমোদিত − অগ্রিম; প্রতি ধরনে Expense; নগদ দুইবার কমে না; বিলের নিয়ম; অন্য কোম্পানির ভ্রমণ দেখা যায় না |
| `HrReportsTest` | ২.৭ | রিপোর্টের মোট খাতা আর Expense-এর সাথে মেলে |
| `TranslationParityTest`, `InfoTipGuardTest`, `ModuleGuardTest`, `MigrationIdentifierLengthTest` | প্রতিটা | প্রজেক্টের সাধারণ নিয়ম |

---

## ১৪. ঝুঁকি ও সিদ্ধান্ত

| বিষয় | সিদ্ধান্ত / প্রস্তাব |
|---|---|
| Employee বনাম User | আলাদা মডেল। সবার লগইন থাকবে (সিদ্ধান্ত ২৩), কিন্তু "লগইন খুলুন"-এর আগে `user_id` খালি থাকতে পারে |
| কর্মী ভুল করে `/admin`-এ ঢোকা | `isEmployeeSelfServiceOnly()` + regression টেস্ট (ধাপ ১.২) |
| ইমেইলহীন কর্মী | `users.email` বাধ্যতামূলক। ভেতরের `.invalid` ঠিকানা সুপারিশ (D9) |
| বেতন বাড়ানো | নতুন `employee_salary_structures` row যোগ হয়। পুরনো payslip পুরনো কাঠামো দেখায় |
| Payroll-এর নিয়ম | সব কোম্পানিভিত্তিক সেটিং, ঐচ্ছিক ফিচারে টগল। খালি সেটিং মানে নিয়ম বন্ধ, কোনো ডিফল্ট নেই। approve-এর সময় settings snapshot রাখা হয় |
| বেতনের কাঠামো | শুধু মোট বেতন, শুধু মাসিক (owner)। পরে ভাগ লাগলে `payroll_item_lines` বদলাতে হবে না |
| হিসাবের সংযোগ | শুধু Voucher দিয়ে। Expense বা Ledger সরাসরি লেখা হবে না। নতুন দুই ধরন: `employee_advance`, `expense_reclass` |
| বেতনের খরচ কম দেখানো, নগদ দুইবার কমা | অংশ ৮.৩। Phase 2 শুরুর আগে হিসাবরক্ষকের সাথে মীমাংসা (D11) |
| দুইবার বেতন দেওয়া | `lockForUpdate` + pivot-এ unique (অংশ ৭.৪) |
| অনুমোদনের পরে হাজিরা সংশোধন | আটকানো। দরকার হলে reopen, audit log-সহ |
| সময় ও তারিখ | অ্যাপ UTC-তে চলে। HR সবসময় `HrClock` দিয়ে `Asia/Dhaka`-তে |
| স্টাফের অর্ডার গ্রাহকের রিপোর্টে ঢুকে পড়া | ধাপ ২.৩-এর প্রথম কাজ: সব গ্রাহক-query-এর তালিকা, আর প্রতিটার জন্য টেস্ট |
| বড় কোম্পানিতে গ্রিডের পারফরম্যান্স | এক মাসের জন্য এক query আর eager load। ৫০০+ কর্মী হলে বিভাগ অনুযায়ী ভাগ |
| আইনের বাধ্যবাধকতা | কোনো সংখ্যা কোডে নেই। মালিক বা হিসাবরক্ষক সেটিংয়ে দেবেন |

---

## পরিশিষ্ট ক — কর্পোরেট সুবিধার তালিকা (সিদ্ধান্ত ২৭)

Owner (২০২৬-১২-১৫): কর্পোরেট লেভেলে কর্মীদের জন্য যা যা থাকে, সব একবারে ভেবে নিয়ে পুরো প্ল্যান শেষ করতে চান, যাতে পরে কিছু ভুলে না যাই।
**বাছাই শেষ: নিচের সবকিছু লাগবে।** কোনটা কোন Phase-এ, তা অংশ ৪-এ। **এর কোনোটার নিয়মের সংখ্যা আমরা বসাব না।**
যেগুলো "অপশন", সেগুলো প্রতিটা কোম্পানির HR Settings-এ আলাদা টগল, **ডিফল্ট বন্ধ**। বন্ধ থাকলে ঘর, মেনু আর হিসাব কোথাও দেখা যাবে না।

### ক. মূলে থাকবে (C1–C3, C5 Phase 1-এ; C4 Phase 2-এ, কারণ চূড়ান্ত হিসাবে অগ্রিম আর স্টাফের হিসাব লাগে)

| # | সুবিধা | কেন দরকার |
|---|---|---|
| C1 | **রিপোর্টিং ম্যানেজার** (`employees.reports_to_employee_id`) | কার আবেদন কার কাছে যাবে, সেটা এই ঘর থেকে ঠিক হয়। `leave_approver_mode` দিয়ে ঠিক করা যায়: শুধু রিপোর্টিং ম্যানেজার অনুমোদন দেবেন, নাকি `hr.leave.approve` আছে এমন যে কেউ |
| C2 | **নোটিফিকেশন** | আবেদন জমা হলে ম্যানেজারকে, অনুমোদন বা বাতিল হলে কর্মীকে জানানো |
| C3 | **ছুটির ক্যালেন্ডার** | কে কবে ছুটিতে, এক পাতায় দেখা যায়। অনুমোদনের সময় ম্যানেজার দেখেন একই দিনে কতজন নেই |
| C4 | **চাকরি ছাড়ার প্রক্রিয়া ও চূড়ান্ত হিসাব** | কারণ, শেষ কর্মদিবস, চেকলিস্ট, আর বকেয়া বেতন ও বাকি অগ্রিমের হিসাব। প্রদান Voucher দিয়ে |
| C5 | **বেতন প্রদানের শিট** | নগদ, ব্যাংক আর মোবাইল ব্যাংকিংয়ের আলাদা তালিকা (CSV ও প্রিন্ট) |

### খ. অপশন (টগল, ডিফল্ট বন্ধ) — সবগুলো লাগবে। Phase 3-এ, তবে O13 আর O14 Phase 2-এ, O15 Phase 1-এ

| # | সুবিধা | কী করে |
|---|---|---|
| O1 | হাজিরা সংশোধনের আবেদন | কর্মী হাজিরা দিতে ভুলে গেলে বা সময় ভুল হলে নিজে আবেদন করেন, ম্যানেজার অনুমোদন দেন |
| O2 | অর্ধদিনের নিয়ম | নির্দিষ্ট সময়ের পরে ঢুকলে বা আগে বের হলে অর্ধদিন ধরা হয় (সংখ্যা ম্যানেজমেন্ট দেবেন) |
| O3 | বাইরে ডিউটি / ওয়ার্ক ফ্রম হোম | অফিসের বাইরে কাজ করলে `absent`-এর বদলে আলাদা চিহ্ন বসে |
| O4 | ছুটির দিনে কাজ | বদলে ক্ষতিপূরণ ছুটি (comp-off) বা অতিরিক্ত টাকা |
| O5 | ছুটি ভাঙানো (encashment) | অব্যবহৃত ছুটির বদলে টাকা (নিয়ম পেলে) |
| O6 | অনুমোদিত ছুটি বাতিলের আবেদন | অনুমোদনের পর কর্মী ছুটি বাতিল করতে চাইলে আবার অনুমোদন লাগে |
| O7 | বহুস্তর অনুমোদন | প্রথমে ম্যানেজার, তারপর HR বা মালিক |
| O8 | শাখা / কর্মস্থল | অফিস, গুদাম, কারখানা ইত্যাদি; সেই অনুযায়ী ফিল্টার আর রিপোর্ট |
| O9 | প্রবেশন (probation) | মেয়াদ শেষের আগে রিমাইন্ডার, তারপর চাকরি নিশ্চিত করা |
| O10 | চাকরির ইতিহাস | পদোন্নতি, বদলি আর বেতন বৃদ্ধির টাইমলাইন, অনুমোদনসহ |
| O11 | মেয়াদ শেষের সতর্কবার্তা | চুক্তি, পাসপোর্ট বা অন্য ডকুমেন্টের মেয়াদ শেষের আগে জানানো |
| O12 | কর্মীকে দেওয়া সম্পদ | ল্যাপটপ, ফোন, ইউনিফর্ম ইত্যাদির হিসাব, আর চাকরি ছাড়ার সময় ফেরত নেওয়া |
| O13 | বেতন আটকে রাখা, বকেয়া (arrears) | কোনো কর্মীর বেতন সাময়িক আটকানো, আর বকেয়া আলাদা লাইনে দেওয়া |
| O14 | ভ্রমণ ও খরচ দাবি (reimbursement) | সিদ্ধান্ত ২৯ (অংশ ৬.৬) |
| O15 | কর্মীর নিজের payslip ও হাজিরা দেখা | সবার লগইন থাকায় কর্মী নিজের তথ্য দেখতে পারেন |
| O16 | প্রোফাইল বদলের অনুরোধ | কর্মী ফোন নম্বর বা ঠিকানা বদলাতে অনুরোধ করেন, ম্যানেজার অনুমোদন দেন |
| O17 | শৃঙ্খলা রেকর্ড | সতর্কীকরণ আর কারণ দর্শাও নোটিশ। গোপনীয়, দেখতে আলাদা permission লাগে |
| O18 | অভিযোগ / মতামত বাক্স | কর্মী সরাসরি HR-কে লেখেন |
| O19 | HR নীতি / হ্যান্ডবুক | নীতি প্রকাশ করা, আর কর্মী "পড়েছি" বলে স্বীকার করেন |
| O20 | নোটিশ বোর্ড, জন্মদিন, কর্মবার্ষিকী | কর্মীদের জন্য ঘোষণা |
| O21 | চিঠি তৈরি | নিয়োগপত্র, অভিজ্ঞতা সনদ, বেতন সনদ। টেমপ্লেট admin বানাবেন, বাংলা আর ইংরেজিতে |
| O22 | গ্র্যাচুইটি | নিয়ম পেলে |
| O23 | প্রশিক্ষণ ও সনদের রেকর্ড | কে কোন প্রশিক্ষণ নিয়েছেন আর কোন সনদ পেয়েছেন |
| O24 | নতুন কর্মীর onboarding চেকলিস্ট | নতুন কর্মীকে প্রথম দিনে কী কী বুঝিয়ে দিতে হবে |

### গ. শেষ ধাপের কাজ (সিদ্ধান্ত ২৮)

| # | সুবিধা | Phase |
|---|---|:---:|
| L3 | fingerprint মেশিন, লোকেশন বা সেলফি দিয়ে check-in | 4 |
| L4 | একাধিক শিফট, রোস্টার | 4 |
| L5 | বেতনের ভাগ (basic, বাড়িভাড়া ইত্যাদি) | 4 |
| L6 | বার্ষিক আয়কর সনদ | 4 |
| L1 | নিয়োগ মডিউল (পদ, প্রার্থী, ইন্টারভিউ, অফার) | 5 |
| L2 | কর্মক্ষমতা মূল্যায়ন (KPI, appraisal) | 6 |

---

## পরিশিষ্ট খ — এই সংস্করণে ঠিক করা অসঙ্গতি

| আগে কী লেখা ছিল | এখন কী |
|---|---|
| স্ট্যাটাসের তারিখ ২০২৬-০৯-২৭ | ২০২৬-১২-১৮ |
| "প্রতিটা commit-এর আগে owner-এর অনুমোদন লাগবে" | নতুন CLAUDE.md অনুযায়ী feature branch-এ commit আর push অনুমতি ছাড়াই করা যায়। শুধু `main`-এ নেওয়ার আগে owner-এর স্পষ্ট অনুমতি লাগে |
| মূল নীতি ২ আর ঝুঁকির টেবিলে লেখা ছিল "সব কর্মী লগইন করে না" | সিদ্ধান্ত ২৩-এর সাথে মিলিয়ে বদলানো হয়েছে |
| সিদ্ধান্তের টেবিলে ২৩ নম্বর ২২-এর আগে ছিল | ক্রম ঠিক করা হয়েছে |
| `payroll_item_lines.code`-এ `staff_charge` আর ভ্রমণের অগ্রিম আদায় ছিল না | যোগ হয়েছে, আর প্রতিটা code-এর ধরন (আয় কমানো, আটকে রাখা, পাওনা আদায়) দেওয়া হয়েছে |
| ER চিত্রে কর্মীর পক্ষে খরচ আর ভ্রমণ ছিল না; খাতার source morph-এ `EmployeeCharge` আর `OfficialTrip` ছিল না | যোগ হয়েছে |
| net ঋণাত্মক হলে কোন কাটা আগে, তা বলা ছিল না | অংশ ৭.২-এ প্রস্তাব (D10) |
| approve-এর পরে সেটিং বদলালে কী হবে, তা বলা ছিল না | `settings_snapshot` |
| রাউন্ডিংয়ের নিয়ম ছিল না | অংশ ৮.২, `net_rounding` |
| দুইবার pay আটকানোর উপায় ছিল না | `lockForUpdate` আর unique pivot |
| "বাতিল run বাদে unique" MySQL-এ সরাসরি হয় না | `active_period_key` কলাম |
| বছর পার হওয়া ছুটি, ছুটির মাঝে ছুটির দিন, timezone | অংশ ৫.২ আর মূল নীতি ৭ |
| `employee_advance` ধরন যোগ করলেই চলবে ধরা হয়েছিল | `applyAccountingEffect()`-এ শাখাও লাগবে (অংশ ১০, তথ্য ১) |
| বেতনের Expense = net ধরা ছিল | ফাঁদ ১ (অংশ ৮.৩) |
| "আগে টাকা, পরে সিদ্ধান্ত"-এ নগদ দুইবার কমার ঝুঁকি "পরে দেখা হবে" বলা ছিল | ফাঁদ ২। "নগদ ছাড়া খরচ" পদ্ধতি তৈরি না হলে এই পথ বন্ধ থাকবে |
| কর্মীর panel "ধাপ ৩-এর শুরুতে" ঠিক হবে বলা ছিল | ধাপ ১.২-এর আগে লাগবে (D8), সুপারিশসহ |
| `employee_ledger_entries.balance_after` | বাদ। বকেয়া সবসময় query থেকে হিসাব হবে |
| অগ্রিম অনুমোদনের permission ছিল না | `hr.advances.manage` |
