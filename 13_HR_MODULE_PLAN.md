# HR Module — ডিজাইন ও ধাপে ধাপে ইমপ্লিমেন্টেশন প্ল্যান

> **স্ট্যাটাস (২০২৬-০৯-২৭):** শুধু ডিজাইন। এখনো কোনো কোড লেখা হয়নি।
> Owner ১৫টা প্রশ্নের উত্তর দিয়েছেন (নিচে **"Owner-এর সিদ্ধান্ত"**)। মূল কথা: বেতন, ছুটি, late, ওভারটাইম, বোনাস,
> অগ্রিম, TDS/PF আর কমিশনের সব নিয়ম Admin panel-এর কোম্পানিভিত্তিক **HR Settings** থেকে আসবে। কোডে কোনো মান
> hardcode থাকবে না, কোনো ডিফল্ট মানও বসানো হবে না। ঐচ্ছিক ফিচারগুলোর নিজস্ব চালু/বন্ধ টগল থাকবে।
> ২০২৬-১২-১২ তারিখে সিদ্ধান্ত ১৬–২২ যোগ হয়েছে (লাঞ্চ নিজ খরচে, আগে বের হওয়া, কর্মীর নিজের লগইনে ছুটির আবেদন,
> ছুটির কর্পোরেট নিয়ম, অনুমোদনহীন অনুপস্থিতি অমীমাংসিত)। সিদ্ধান্ত ২৩: লগইনহীন কর্মীদেরও লগইন খোলা হবে।
> ২০২৬-১২-১৬: সিদ্ধান্ত ২৯ যোগ হয়েছে (অফিসের কাজে ভ্রমণ ও খরচ অফিস বহন করে)।
> ২০২৬-১২-১৫: সিদ্ধান্ত ২৪–২৮ যোগ হয়েছে (স্টাফের কেনাকাটা বেতন থেকে কাটা, গ্রাহক ও স্টাফের আলাদা হিসাব, কর্মীর payslip, কর্পোরেট তালিকার সবকিছু লাগবে, শেষের কাজের ক্রম)।

---

## মডিউলের উদ্দেশ্য

প্রতিটা কোম্পানির কর্মীদের তথ্য, হাজিরা, ছুটি, বেতন আর অগ্রিম এক জায়গায় রাখা। আর বেতন দেওয়াটা বিদ্যমান
**Voucher → Fund Source → Expense** হিসাবের ভেতর দিয়ে যাবে, যাতে বেতনের খরচ আলাদা খাতায় না থেকে কোম্পানির
আসল হিসাবে ঢোকে।

```txt
Employee প্রোফাইল (কোম্পানিভিত্তিক)
→ হাজিরা (প্রতিদিন) + ছুটির আবেদন/অনুমোদন
→ মাস শেষে Payroll Run (draft) — হাজিরা, ছুটি, অগ্রিম, ওভারটাইম থেকে হিসাব
→ রিভিউ → অনুমোদন (lock)
→ বেতন প্রদান = Debit Voucher (business_expense) → Fund Source থেকে টাকা বের হয়
→ Expense (category: বেতন) + TransactionLedger — বিদ্যমান হিসাব অপরিবর্তিত থাকে
→ Payslip (PDF/প্রিন্ট, বাংলা + ইংরেজি)
```

**মূল নীতি:**

1. **বিদ্যমান হিসাব আবার লেখা হবে না।** বেতন প্রদান মানে নতুন একটা `Voucher`। Voucher-এর verify/approve flow,
   Fund Source-এর balance, Expense আর TransactionLedger যেভাবে এখন চলে সেভাবেই চলবে। Voucher প্ল্যানের Rule 2
   (salary = Expense) আর Rule 5 (কোনো financial record hard delete হবে না) এখানেও মানা হবে।
2. **Employee আর User আলাদা জিনিস।** সব কর্মী সফটওয়্যারে লগইন করে না (যেমন ডেলিভারি ম্যান, কারখানার
   শ্রমিক)। তাই `Employee` আলাদা মডেল। কারো লগইন থাকলে `user_id` দিয়ে তার `User`-এর সাথে লিংক হবে (nullable)।
3. **কোম্পানিভিত্তিক আলাদা ডেটা।** প্রতিটা নতুন মডেলে `company_id` + `BelongsToCompany` + `CompanyScope` থাকবে।
   প্রতিটা মডেল `MultiCompanyIsolationTest`-এ যোগ হবে। একজন মানুষ দুই কোম্পানিতে কাজ করলে দুই কোম্পানিতে তার
   দুইটা আলাদা Employee রেকর্ড থাকবে।
4. **সংবেদনশীল তথ্য এনক্রিপ্টেড থাকবে।** NID, ব্যাংক অ্যাকাউন্ট আর মোবাইল ব্যাংকিং নম্বর `encrypted` cast দিয়ে রাখা হবে।
   বেতনের অঙ্ক দেখতে আলাদা permission লাগবে।
5. **Bilingual.** সব UI string `__()` দিয়ে যাবে, আর `lang/en.json` ও `lang/bn.json` দুই ফাইলেই যোগ হবে।

---

## ✅ Owner-এর সিদ্ধান্ত (২০২৬-০৯-২৭)

| # | প্রশ্ন | সিদ্ধান্ত | ডিজাইনে প্রভাব |
|---|---|---|---|
| ১ | কোন কোম্পানিতে HR চালু | **কোম্পানিভিত্তিক টগল** | `companies.hr_module_enabled` (ডিফল্ট বন্ধ)। বন্ধ থাকলে HR cluster দেখা যাবে না |
| ২ | বেতনের কাঠামো | **শুধু মোট বেতন** | salary structure-এ শুধু `gross_amount`। Basic/বাড়িভাড়া ইত্যাদি ভাগ থাকবে না |
| ৩ | বেতনের ভিত্তি | **মাসিক** | শুধু মাসিক বেতন। দৈনিক/ঘণ্টাভিত্তিক বেতন প্রথম সংস্করণে থাকবে না |
| ৪ | শিফট | **একটাই শিফট। সময় আর সাপ্তাহিক ছুটি Admin সেটিং থেকে** | আলাদা shift টেবিল লাগবে না। অফিস শুরু-শেষ আর সাপ্তাহিক ছুটির দিন HR Settings-এ থাকবে |
| ৫ | Late | **Admin থেকে সেট করা যাবে** | late কখন ধরা হবে (grace মিনিট) আর বেতন কাটার নিয়ম সেটিংয়ে, টগলসহ |
| ৬ | ওভারটাইম | **সেটিং + চালু/বন্ধ টগল** | টগল বন্ধ থাকলে OT-এর ঘর আর হিসাব কোথাও দেখাবে না |
| ৭ | ছুটির ধরন | **Admin সেটিং থেকে** | `leave_types` admin-এ তৈরি হবে। কোনো ধরন seed করা হবে না |
| ৮ | সরকারি ছুটি | **সরকারি তালিকা + সম্পাদনা** | admin সরকারি ছুটির তালিকা (CSV) import করবেন, তারপর দরকারমতো বদলাবেন। কোডে কোনো তালিকা থাকবে না |
| ৯ | উৎসব বোনাস | **সেটিং + টগল** | বছরে কয়টা, কত, কত মাস চাকরি হলে — সব সেটিংয়ে |
| ১০ | অগ্রিম/লোন | **ক্ষেত্রবিশেষে দেওয়া হয় — অপশন থাকবে** | অগ্রিম ফিচার টগলসহ থাকবে। প্রতিটা অগ্রিমে ঠিক করা যাবে এককালীন কাটা হবে নাকি কিস্তিতে |
| ১১ | পেমেন্ট মাধ্যম | **নগদ, ব্যাংক, মোবাইল ব্যাংকিং** | তিনটাই থাকবে। প্রতিটা মাধ্যমের জন্য আলাদা Voucher/Fund Source |
| ১২ | হাজিরা | **Admin/Manager হাতে এন্ট্রি** | শুধু panel-এর মাসিক গ্রিড। মোবাইল check-in আর মেশিন এখন স্কোপে নেই |
| ১৩ | TDS / PF | **সেটিং + টগল** | দুটোর আলাদা টগল আর হার সেটিংয়ে |
| ১৪ | বিক্রয় কমিশন | **সেটিং + টগল** | Order ডেটা থেকে কমিশন, নিয়ম সেটিংয়ে (Phase 3) |
| ১৫ | অনুমোদন/প্রদান | **Role থেকে ঠিক হবে** | `hr.payroll.prepare/approve/pay` permission যেকোনো role-এ দেওয়া যাবে। কোনো role-এ আগে থেকে দেওয়া থাকবে না (Super Admin ছাড়া) |
| ১৬ | দুপুরের লাঞ্চ (২০২৬-১২-১২) | **কর্মী নিজের খরচে করবে** | লাঞ্চ ভাতা বা লাঞ্চ বাবদ কাটার কোনো লাইন বা সেটিং থাকবে না। লাঞ্চ বিরতিও আলাদাভাবে ট্র্যাক হবে না |
| ১৭ | অতিরিক্ত অগ্রিম (২০২৬-১২-১২) | **প্রয়োজনে নিতে পারবে, বেতন থেকে কাটা যাবে** | সিদ্ধান্ত ১০-এর অগ্রিম ফিচারই। সীমা আর অনুমোদন কীভাবে হবে, সেটা **Phase 2-তে** ঠিক হবে (owner) |
| ১৮ | অফিসে ঢোকা (২০২৬-১২-১২) | **নির্দিষ্ট সময়ের মধ্যে ঢুকতে হবে** | সিদ্ধান্ত ৫-এর late নিয়মই (grace মিনিট আর কাটার নিয়ম সেটিংয়ে) |
| ১৯ | অফিস ছাড়া (২০২৬-১২-১২) | **নির্দিষ্ট সময়ের আগে ছাড়া যাবে না। আগে বের হলে late-এর মতো আলাদা টার্ম ("আগে বের হওয়া", early leave) থাকবে** | late-এর মতোই আলাদা সেটিং, আলাদা গণনা আর আলাদা কাটার লাইন। নিচে "আগে বের হওয়া" অংশ দেখুন |
| ২০ | ছুটির আবেদন (২০২৬-১২-১২) | **কর্মী নিজে নিজের লগইন থেকে আবেদন করবেন। ম্যানেজমেন্ট অনুমোদন দিলেই ছুটি পাবেন** | কর্মীর নিজের লগইন আর একটা ছোট self-service অংশ লাগবে (আগের স্কোপ বদলেছে)। নিচে "ছুটির আবেদন (কর্মীর লগইন)" অংশ দেখুন |
| ২১ | ছুটির নিয়ম (২০২৬-১২-১২) | **কর্পোরেট লেভেলের ছুটির নিয়ম প্রযোজ্য হবে** | নিয়মের সংখ্যা (কত দিন, কত আগে আবেদন ইত্যাদি) আমরা বসাব না। ম্যানেজমেন্ট দেবেন, admin ছুটির ধরনের সেটিংয়ে বসাবেন। সেই সেটিংয়ের ঘর নিচে আছে |
| ২৩ | লগইনহীন কর্মী (২০২৬-১২-১২) | **লগইনহীন কর্মীদেরও লগইন খোলা হবে** | প্রতিটা কর্মীর একটা লগইন থাকবে, তাই ছুটির আবেদনে কেউ বাদ পড়বেন না। নিচের "কর্মীর লগইন" অংশ দেখুন |
| ২২ | আবেদন ছাড়া বা অনুমোদনের আগে অনুপস্থিতি (২০২৬-১২-১২) | **আলাদা করে রাখা হয়েছে। পরে ম্যানেজমেন্টের সাথে বসে ঠিক হবে** | অমীমাংসিত। নিচের "খোলা বিষয়" দেখুন। সিদ্ধান্ত না হওয়া পর্যন্ত এর জন্য সিস্টেম নিজে থেকে কিছু কাটবে না |
| ২৪ | স্টাফের কেনাকাটা (২০২৬-১২-১৫) | **স্টাফ অফিস থেকে কিছু (যেমন পণ্য) নিলে সেটা তার বেতন থেকে আপনা থেকে কাটা যাবে** | বিক্রয়ের ফর্মে "ক্রেতা: গ্রাহক / স্টাফ" বাছাই থাকবে। নিচের "স্টাফের কেনাকাটা ও স্টাফের হিসাব" অংশ দেখুন |
| ২৫ | গ্রাহক আর স্টাফের হিসাব (২০২৬-১২-১৫) | **গ্রাহকের হিসাব আলাদা, স্টাফের হিসাব আলাদা** | স্টাফ-ক্রেতা গ্রাহক তালিকা, ঝুঁকি স্কোর, বকেয়া সতর্কবার্তা আর গ্রাহকের রিপোর্টে আসবে না। স্টাফের নিজস্ব খাতা থাকবে |
| ২৬ | কর্মীর payslip (২০২৬-১২-১৫) | **কর্মী নিজের payslip দেখতে পারবেন। এক মাসের payslip-এ শুধু ওই মাসের হিসাব। আগের সব মাসের payslip-ও দেখা যাবে** | payslip-এ থাকবে: কত পেলেন, কত খরচ করলেন, অগ্রিম কত নিলেন ও কত কাটা হলো, কোন পণ্য নিলেন। আগের "payslip কর্মী দেখবেন না" লেখাটা বাতিল |
| ২৭ | কর্পোরেট তালিকা (২০২৬-১২-১৫) | **তালিকার সবকিছু লাগবে** (C1–C5, O1–O24, আর আগে "বাদ" লেখা ছয়টাও) | সব প্ল্যানে আছে। কোনটা কখন, সেটা "স্কোপ" আর "ধাপে ধাপে ইমপ্লিমেন্টেশন" অংশে |
| ২৮ | শেষের কাজ (২০২৬-১২-১৫) | **fingerprint check-in, একাধিক শিফট, বেতনের ভাগ, বার্ষিক আয়কর সনদ সবার শেষে। তারও পরে নিয়োগ মডিউল, তারপর কর্মক্ষমতা মূল্যায়ন** | Phase 4–6। এখনকার সিদ্ধান্ত ২, ৪, ১২ Phase 1–3-এর জন্য ঠিক থাকছে, তবে ডেটা মডেল এমনভাবে হবে যাতে পরে যোগ করতে আগেরটা ভাঙতে না হয় |
| ২৯ | অফিসের কাজে ভ্রমণ ও খরচ (২০২৬-১২-১৬) | **স্টাফকে অফিসের কাজে বিভিন্ন জায়গায় যেতে হলে তার খরচ অফিস বহন করে** | কর্মীর বেতনের অংশ নয়। আলাদা "ভ্রমণ ও খরচ" প্রবাহ: অনুরোধ → অনুমোদন → (ঐচ্ছিক অগ্রিম) → বিলসহ খরচ → অনুমোদন → Voucher দিয়ে মিটানো। নিচের "অফিসের কাজে ভ্রমণ ও খরচ" অংশ দেখুন |

> **নিয়ম:** যে ফিচারের টগল বন্ধ বা সেটিং খালি, সেটা payroll হিসাবে কোনো প্রভাব ফেলবে না। টগল চালু থাকলেও কোনো
> প্রয়োজনীয় মান খালি থাকলে payroll run তৈরির সময় সতর্কবার্তা দেখাবে, আর ওই নিয়ম প্রয়োগ হবে না।
>
> Bangladesh Labour Act 2006 (সংশোধিত) অনুযায়ী ছুটি আর বোনাসের কিছু বাধ্যতামূলক নিয়ম থাকতে পারে। সঠিক মান
> owner বা তাঁর হিসাবরক্ষক সেটিংয়ে দেবেন।

### HR Settings — ফিল্ডের তালিকা (কোম্পানিভিত্তিক)

`hr_settings` (company_id unique) টেবিলে বা বিদ্যমান `CompanySettingsService`-এর প্যাটার্নে থাকবে। নিচের কোনো ফিল্ডের ডিফল্ট মান নেই।

```txt
অফিস সময়            office_start_time, office_end_time, weekly_off_days (json)
মাসের দিন গণনা        salary_day_basis: calendar_days | working_days | fixed_days (+ fixed_days_count)
                     → অনুপস্থিতি/বিনা বেতনে ছুটির জন্য এক দিনের বেতন = gross ÷ এই দিন
আনুপাতিক বেতন        prorate_joiners_leavers (bool) — মাসের মাঝে যোগ দিলে বা চলে গেলে
Late                late_enabled, late_grace_minutes, late_deduction_enabled,
                    late_count_per_day_deduction (যেমন "N-টা late = ১ দিনের বেতন")
আগে বের হওয়া         early_leave_enabled, early_leave_grace_minutes, early_leave_deduction_enabled,
                    early_leave_count_per_day_deduction (late-এর মতোই আলাদা সেটিং, আলাদা গণনা)
অনুপস্থিতি            absent_deduction_enabled — আবেদন ছাড়া/অনুমোদনের আগে অনুপস্থিতির কাটা (সিদ্ধান্ত ২২: বন্ধ থাকবে,
                    ম্যানেজমেন্ট ঠিক করলে চালু হবে)
ওভারটাইম             overtime_enabled, overtime_rate_type: per_hour_fixed | gross_multiplier,
                    overtime_rate_value, overtime_hour_divisor (gross ÷ ? = এক ঘণ্টার বেতন)
উৎসব বোনাস           bonus_enabled, bonus_percent_of_gross, bonus_min_service_months
                    (বোনাসের নাম আর মাস প্রতিবার payroll run-এ বাছাই হবে, যেমন "ঈদুল ফিতর")
অগ্রিম               advance_enabled, advance_max_amount (nullable), advance_max_installments (nullable)
TDS                 tds_enabled, tds_mode: fixed_per_employee | percent, tds_percent
PF                  pf_enabled, pf_employee_percent, pf_employer_percent
কমিশন               commission_enabled (নিয়মের বিস্তারিত Phase 3-এ owner-এর সাথে ঠিক হবে)
হিসাব                salary_expense_category_id, voucher_mode: pending_review | auto_approve
                    default_fund_source_cash_id, default_fund_source_bank_id, default_fund_source_mobile_id
স্টাফের কেনাকাটা      staff_purchase_enabled, staff_purchase_max_deduction_percent (nullable — এক মাসে বেতনের সর্বোচ্চ কত শতাংশ কাটা যাবে),
                    staff_purchase_recorded_at: order_created | order_confirmed | order_delivered,
                    staff_purchase_price_basis: selling_price | cost_price | discount_percent (+ staff_purchase_discount_percent)
ভ্রমণ ও খরচ          trip_module_enabled, trip_advance_enabled, trip_receipt_required (নেই | সব | নির্দিষ্ট অঙ্কের বেশি হলে) + trip_receipt_threshold,
                    per_diem_enabled (দৈনিক ভাতা; হার পদবিভিত্তিক সেটিংয়ে), mileage_enabled + mileage_rate_per_km,
                    expense_limit_per_day / per_trip (nullable, পদবিভিত্তিক), trip_unsettled_deduct_after_days (nullable)
payslip              payslip_visible_from: approved | paid
ছুটি                 allow_leave_beyond_balance (bool) — ব্যালান্সের বেশি হলে বিনা বেতনে ধরা নাকি আটকানো
```

> `salary_day_basis`, `prorate_joiners_leavers` আর `allow_leave_beyond_balance` নতুন প্রশ্ন। এগুলো owner এখনো বলেননি,
> তাই সেটিং হিসেবে থাকবে আর admin নিজে বেছে নেবেন।

---

## স্কোপ — কোন সংস্করণে কী থাকবে

| অংশ | Phase |
|---|---|
| `hr_module_enabled` টগল, HR Settings পেজ | 1 |
| বিভাগ, পদবি, Employee প্রোফাইল, ডকুমেন্ট, রিপোর্টিং ম্যানেজার (C1) | 1 |
| কর্মীর লগইন খোলা আর panel থেকে ঠিকঠাক আটকানো | 1 |
| হাজিরা — admin/manager-এর হাতে এন্ট্রি, মাসিক গ্রিড, late আর "আগে বের হওয়া" (টগল) | 1 |
| ছুটির ধরন, ব্যালান্স, কর্মীর নিজের লগইনে আবেদন, অনুমোদন, সরকারি ছুটি CSV import, ছুটির ক্যালেন্ডার (C3), নোটিফিকেশন (C2) | 1 |
| Payroll Run (draft → অনুমোদন → প্রদান), বেতন প্রদানের শিট (C5) | 1 |
| বেতন প্রদান → Voucher/Expense লিংক (নগদ/ব্যাংক/মোবাইল আলাদা) | 1 |
| **কর্মীর payslip দেখা** (মাসওয়ারি, আগের সব মাসসহ) | 1 |
| স্টাফের হিসাবের খাতা (ledger), অগ্রিম/লোন (এককালীন বা কিস্তি), **স্টাফের কেনাকাটা বেতন থেকে অটো কাটা** | 2 |
| ওভারটাইম, উৎসব বোনাস, TDS/PF (সব টগল) | 2 |
| চাকরি ছাড়া ও চূড়ান্ত হিসাব (C4), বেতন আটকে রাখা ও বকেয়া (O13) | 2 |
| **অফিসের কাজে ভ্রমণ ও খরচ:** ভ্রমণ অনুরোধ, অনুমোদন, ঐচ্ছিক অগ্রিম, বিলসহ খরচ দাবি, মিটানো (O14), বাইরে ডিউটির হাজিরা চিহ্ন (O3), দৈনিক ভাতা ও কিমি ভাতা (টগল) | 2 |
| HR রিপোর্ট (হাজিরা সারাংশ, বেতন রেজিস্টার, বিভাগভিত্তিক খরচ, স্টাফের হিসাব) | 2 |
| হাজিরা সংশোধন (O1), অর্ধদিনের নিয়ম (O2), ওয়ার্ক ফ্রম হোম (O3-এর বাকি অংশ), comp-off (O4), ছুটি ভাঙানো (O5), ছুটি বাতিলের আবেদন (O6), বহুস্তর অনুমোদন (O7) | 3 |
| শাখা (O8), প্রবেশন (O9), চাকরির ইতিহাস ও বেতন বৃদ্ধি (O10), মেয়াদ শেষের সতর্কবার্তা (O11), সম্পদ (O12) | 3 |
| প্রোফাইল বদলের অনুরোধ (O16), শৃঙ্খলা রেকর্ড (O17), অভিযোগ বাক্স (O18), HR নীতি ও স্বীকৃতি (O19), নোটিশ বোর্ড (O20) | 3 |
| চিঠি তৈরি (O21), গ্র্যাচুইটি (O22), প্রশিক্ষণ (O23), onboarding (O24), বিক্রয় কমিশন | 3 |
| fingerprint / লোকেশন check-in, একাধিক শিফট ও রোস্টার, বেতনের ভাগ, বার্ষিক আয়কর সনদ | 4 |
| নিয়োগ মডিউল (পদ, প্রার্থী, ইন্টারভিউ, অফার) — আলাদা প্ল্যান ফাইল হবে | 5 |
| কর্মক্ষমতা মূল্যায়ন (KPI, appraisal) — আলাদা প্ল্যান ফাইল হবে | 6 |

---

## ডেটা মডেল

সব টেবিলে `company_id` (foreign key, cascadeOnDelete নয়, `restrictOnDelete`, কারণ কোম্পানি মুছে ফেলার কাজ
`CompanyDeletionService` দিয়ে হয়)। সব মডেলে `BelongsToCompany`। টাকার সব কলাম `decimal(14,2)`।

### ER সারসংক্ষেপ

```txt
Company ─┬─ HrSetting (কোম্পানিতে একটা)
         ├─ HrDepartment ──< Employee >── HrDesignation
         │                     │  └── user_id → User (nullable, লগইন থাকলে)
         │                     ├──< EmployeeDocument
         │                     ├──< EmployeeSalaryStructure (effective_from অনুযায়ী ইতিহাস)
         │                     ├──< AttendanceRecord (প্রতিদিন একটা)
         │                     ├──< LeaveRequest >── LeaveType
         │                     ├──< LeaveBalance (বছর × ছুটির ধরন)
         │                     ├──< EmployeeAdvance ──< (কিস্তি কাটা হয় PayrollItem-এ)
         │                     └──< EmployeeLedgerEntry (স্টাফের নিজস্ব খাতা: কেনাকাটা, অগ্রিম, আদায়) ── Order (buyer_type = staff)
         ├─ HrHoliday
         └─ PayrollRun ──< PayrollItem (প্রতি কর্মী একটা) ──< PayrollItemLine (আয়/কাটার প্রতিটা লাইন)
                  └──< payroll_run_vouchers >── Voucher (প্রতি payment method একটা)
```

### টেবিলগুলো

**`hr_departments`** — `id, company_id, name, is_active` · unique(company_id, name)

**`hr_designations`** — `id, company_id, name, is_active` · unique(company_id, name)

**`employees`**
```txt
id, company_id, employee_code (কোম্পানিভিত্তিক sequence — GeneratesSequentialNumber, যেমন EMP-0001)
user_id (nullable, unique per company)
name, phone, email (nullable), photo_path (nullable, CompanyStorageService)
hr_department_id, hr_designation_id
employment_type        enum: permanent, probation, contract, part_time
(pay_basis কলাম নেই — owner-এর সিদ্ধান্ত: শুধু মাসিক বেতন)
join_date, confirmation_date (nullable), exit_date (nullable), exit_reason (nullable)
status                 enum: active, on_leave, resigned, terminated
nid_number             encrypted
date_of_birth, gender, blood_group, present_address, permanent_address (nullable)
emergency_contact_name, emergency_contact_phone (nullable)
payment_method         enum: cash, bank, mobile_banking
bank_name, bank_account_number (encrypted), mobile_banking_provider, mobile_banking_number (encrypted)
notes, timestamps, softDeletes
```
> কর্মী চলে গেলে রেকর্ড মুছে ফেলা হবে না। `status` = resigned/terminated আর `exit_date` সেট হবে। পুরনো payroll-এর ইতিহাস ঠিক থাকবে।

**`employee_documents`** — `id, company_id, employee_id, type (nid, cv, appointment_letter, other), title, file_path (private disk), uploaded_by`

**`employee_salary_structures`** — বেতনের ইতিহাস রাখার জন্য (বেতন বাড়লে নতুন row যোগ হয়, পুরনোটা বদলায় না)
```txt
id, company_id, employee_id, effective_from, gross_amount   (owner: শুধু মোট বেতন, কোনো ভাগ নেই)
tds_fixed_amount (nullable — tds_mode = fixed_per_employee হলে)
created_by, note
```

**`hr_holidays`** — `id, company_id, date, name, is_paid, source (import, manual)` · unique(company_id, date)
> সরকারি ছুটির তালিকা admin CSV থেকে import করবেন (কলাম: date, name), তারপর তালিকায় যোগ/বাদ/সম্পাদনা করবেন।

**`attendance_records`**
```txt
id, company_id, employee_id, date, status enum: present, absent, half_day, leave, holiday, weekly_off
is_late (bool), late_minutes, is_early_leave (bool), early_leave_minutes   (late আর আগে বের হওয়া একই দিনে দুটোই হতে পারে, তাই আলাদা চিহ্ন, status-এ নয়)
check_in_at, check_out_at (nullable), worked_minutes, overtime_minutes (Phase 2)
source enum: manual              (owner: শুধু হাতে এন্ট্রি; পরে দরকার হলে নতুন মান যোগ হবে)
recorded_by, note
unique(employee_id, date)
```

**`leave_types`** — `id, company_id, name, annual_quota_days, is_paid, carry_forward (bool), max_carry_forward_days (nullable), is_active`
কর্পোরেট নিয়মের জন্য ঐচ্ছিক ঘর (সব nullable, কোনো ডিফল্ট নেই; খালি মানে ওই নিয়ম নেই): `min_notice_days` (কত দিন আগে আবেদন),
`max_consecutive_days` (একটানা সর্বোচ্চ), `allow_half_day`, `document_required_after_days` (কত দিনের বেশি হলে কাগজ/সনদ লাগবে),
`eligible_after_months` (চাকরির কত মাস পর থেকে পাবে)।
> কোনো ছুটির ধরন আগে থেকে seed করা হবে না। ধরন, বছরে কত দিন আর উপরের নিয়মগুলোর মান ম্যানেজমেন্ট দেবেন, admin panel থেকে এন্ট্রি হবে (সিদ্ধান্ত ৭ আর ২১)।
> Bangladesh Labour Act 2006 শুধু রেফারেন্স। এর কোনো সংখ্যা কোডে বা শুরুর মান হিসেবে বসানো হবে না।

**`leave_balances`** — `id, company_id, employee_id, leave_type_id, year, entitled_days, used_days, carried_forward_days` · unique(employee_id, leave_type_id, year)

**`leave_requests`**
```txt
id, company_id, employee_id, leave_type_id, from_date, to_date, days (decimal 4,1 — অর্ধদিন সাপোর্ট)
reason, status enum: pending, approved, rejected, cancelled
requested_by (কর্মীর নিজের User), reviewed_by, reviewed_at, review_note, attachment_path (nullable — কাগজ/সনদ লাগলে)
```
**নিয়ম:** `pending` অবস্থায় কিছুই বদলায় না, অর্থাৎ হাজিরা আর ব্যালান্স আগের মতো থাকে। শুধু `approved` হলেই ছুটি কার্যকর হয় (সিদ্ধান্ত ২০)।
কর্মী নিজের `pending` আবেদন বাতিল করতে পারবেন। কেউ নিজের আবেদন নিজে অনুমোদন করতে পারবেন না (এটা `allow_self_approval` টগলের আওতায় নেই, সবসময় নিষেধ)।
অনুমোদন হলে ওই দিনগুলোর `attendance_records` `leave` স্ট্যাটাসে বসবে, আর `leave_balances.used_days` বাড়বে। দুটো কাজ একই transaction-এ হবে।

**`employee_advances`** (Phase 2)
```txt
id, company_id, employee_id, advance_number, amount, issued_on,
recovery_mode enum: one_time, installments, installment_amount (nullable), start_recovery_month,
remaining_amount, status enum: active, settled, cancelled
voucher_id (অগ্রিম দেওয়ার Debit Voucher), note
> **Voucher-এর transaction_type:** বিদ্যমান তালিকায় (`Voucher::TRANSACTION_TYPES`) কর্মীকে অগ্রিমের কোনো ধরন নেই। অগ্রিম খরচ নয়, কর্মীর কাছে পাওনা (Voucher প্ল্যানের Rule 1–2)। তাই ধাপ ৯-এ নতুন ধরন `employee_advance` যোগ হবে এবং `NON_EXPENSE_TRANSACTION_TYPES`-এও থাকবে, যাতে অগ্রিম ভুলে খরচ না ধরা পড়ে। ভ্রমণের অগ্রিমও এটাই ব্যবহার করবে।
```

**`payroll_runs`**
```txt
id, company_id, payroll_number (PR-2026-09), period_year, period_month, period_start, period_end
status enum: draft, approved, paid, cancelled
total_gross, total_deductions, total_net
prepared_by, approved_by, approved_at, paid_at
(Voucher লিংক: payroll_run_vouchers pivot — প্রতি payment method একটা)
unique(company_id, period_year, period_month) — বাতিল run বাদে
```

**`payroll_items`** — প্রতি run-এ প্রতি কর্মীর একটা row
```txt
id, company_id, payroll_run_id, employee_id, salary_structure_id (যে কাঠামো থেকে হিসাব হয়েছে)
working_days, present_days, absent_days, leave_days_paid, leave_days_unpaid, late_count, early_leave_count, overtime_minutes
gross_amount, total_earnings, total_deductions, net_amount
payment_method, paid_at (nullable), note
```

**`payroll_item_lines`** — প্রতিটা আয় বা কাটা আলাদা লাইনে থাকে, তাই payslip-এ পুরো হিসাব দেখা যায়
```txt
id, company_id, payroll_item_id, type enum: earning, deduction
code (salary, overtime, bonus, commission, unpaid_absence, unpaid_leave, late, early_leave, advance_recovery, staff_purchase, tds, pf, adjustment)
label, amount, source_type/source_id (nullable morph — যেমন EmployeeAdvance)
```

**`employee_ledger_entries`** — স্টাফের নিজস্ব খাতা (গ্রাহকের খাতা থেকে সম্পূর্ণ আলাদা), Phase 2
```txt
id, company_id, employee_id, entry_date
kind enum: purchase, advance_given, advance_recovered, purchase_recovered, trip_advance_given, trip_advance_settled, adjustment
direction enum: debit (কর্মীর কাছে পাওনা বাড়ে), credit (কমে)
amount decimal(14,2), balance_after (nullable, দেখার সুবিধার জন্য)
source_type/source_id (morph — Order, EmployeeAdvance, PayrollItem)
payroll_run_id (nullable — কোন run-এ কাটা হয়েছে), note, created_by
```
হিসাবের নিয়ম: কখনো মুছে ফেলা বা বদলানো হয় না, ভুল হলে উল্টো এন্ট্রি (Voucher প্ল্যানের Rule 5)।

**`orders`-এ নতুন ঘর (বিদ্যমান টেবিল, Phase 2):** `buyer_type` (customer | staff), `employee_id` (nullable)।

**`payroll_item_lines`-এ নতুন ঘর:** `meta` (json, nullable) — payslip-এর পণ্যের তালিকা ইত্যাদির ছবি।

### পরের Phase-এর টেবিল (সংক্ষেপে, বিস্তারিত ওই Phase শুরুর আগে লেখা হবে)

| Phase | টেবিল | কাজ |
|---|---|---|
| 2 | `employee_exits` | চাকরি ছাড়ার কারণ, শেষ কর্মদিবস, চেকলিস্ট, চূড়ান্ত হিসাবের ছবি (C4) |
| 2 | `official_trips`, `trip_expense_items`, `trip_settlements` | অফিসের কাজে ভ্রমণ, বিলসহ খরচ, মিটানো (O14, সিদ্ধান্ত ২৯) |
| 2 | `hr_per_diem_rates` | পদবিভিত্তিক দৈনিক ভাতা (টগল চালু থাকলে) |
| 2 | `payroll_items`-এ `is_held`, `held_reason` | বেতন আটকে রাখা, আর বকেয়ার লাইন (O13) |
| 3 | `attendance_corrections` | হাজিরা সংশোধনের আবেদন (O1) |
| 3 | `attendance_records.work_mode` (office, field, wfh) | বাইরে ডিউটি/WFH (O3) |
| 3 | `leave_comp_offs`, `leave_encashments`, `leave_cancel_requests` | O4, O5, O6 |
| 3 | `approval_steps` | বহুস্তর অনুমোদন (O7) |
| 3 | `hr_branches` + `employees.hr_branch_id` | শাখা/কর্মস্থল (O8) |
| 3 | `employee_history`, `salary_revisions` | পদোন্নতি, বদলি, বেতন বৃদ্ধি ও অনুমোদন (O10) |
| 3 | `employee_assets` | কর্মীকে দেওয়া সম্পদ ও ফেরত (O12) |
| 3 | `employee_profile_requests` | প্রোফাইল বদলের অনুরোধ (O16) |
| 3 | `disciplinary_records` | সতর্কীকরণ, কারণ দর্শাও (O17), আলাদা permission |
| 3 | `grievances` | অভিযোগ বাক্স (O18) |
| 3 | `hr_policies`, `hr_policy_acknowledgements` | নীতি আর "পড়েছি" স্বীকৃতি (O19) |
| 3 | `hr_notices` | নোটিশ বোর্ড (O20) |
| 3 | `hr_letter_templates`, `hr_letters` | চিঠির টেমপ্লেট (admin-এর) ও তৈরি চিঠি (O21) |
| 3 | `gratuity_settings`/লাইন | গ্র্যাচুইটি (O22), নিয়ম পেলে |
| 3 | `employee_trainings` | প্রশিক্ষণ ও সনদ (O23) |
| 3 | `onboarding_templates`, `onboarding_tasks` | নতুন কর্মীর চেকলিস্ট (O24) |
| 3 | `commission_rules`, `commission_entries` | বিক্রয় কমিশন (Order ডেটা থেকে) |
| 4 | `attendance_device_logs`, `hr_shifts`, `hr_rosters` | fingerprint, একাধিক শিফট |
| 5, 6 | নিয়োগ ও মূল্যায়ন | আলাদা প্ল্যান ফাইলে |

---

## আগে বের হওয়া (early leave) — late-এর মতো আলাদা টার্ম

- অফিসের শেষ সময় (`office_end_time`) আর `early_leave_grace_minutes`-এর আগে `check_out_at` হলে ওই দিনের হাজিরায় `is_early_leave` চিহ্ন বসে। কত মিনিট আগে, সেটা `early_leave_minutes`-এ থাকে।
- late আর আগে বের হওয়া সম্পূর্ণ আলাদা: আলাদা টগল (`early_leave_enabled`), আলাদা grace, আলাদা কাটার নিয়ম, payroll-এ আলাদা গণনা (`early_leave_count`) আর আলাদা লাইন (`early_leave`)।
- টগল বন্ধ থাকলে চিহ্নও বসে না, কাটাও হয় না।
- হাজিরা হাতে এন্ট্রি হয়, তাই Admin/Manager বের হওয়ার সময় দিলে চিহ্ন আপনা থেকে বসবে। সময় না দিলে বসবে না।
- আগে বের হলে কত কাটা হবে, সেই সংখ্যা ম্যানেজমেন্ট দেবেন। আমরা কোনো মান বসাব না।

## ছুটির আবেদন (কর্মীর লগইন)

- কর্মী নিজের লগইন থেকে ছুটির ধরন, তারিখ (অর্ধদিন, ধরনে অনুমতি থাকলে) আর কারণ দিয়ে আবেদন করেন, আর নিজের আবেদনের অবস্থা ও ছুটির ব্যালান্স দেখেন।
- ম্যানেজমেন্ট (`hr.leave.approve` আছে এমন ব্যবহারকারী) Approve বা Reject করেন, Reject-এ কারণ বাধ্যতামূলক। অনুমোদন পেলেই ছুটি কার্যকর হয়।
- আবেদনের সময় ছুটির ধরনের নিয়ম যাচাই হয়: `min_notice_days`, `max_consecutive_days`, `eligible_after_months`, কাগজ লাগলে সংযুক্তি, আর ব্যালান্স (`allow_leave_beyond_balance` অনুযায়ী)। যে নিয়মের মান খালি, সেটা যাচাই হয় না।
- **কর্মীর লগইন লাগবে:** `employees.user_id` ছাড়া কেউ আবেদন করতে পারবেন না। সিদ্ধান্ত ২৩ অনুযায়ী সবার লগইন খোলা হবে, "কর্মীর লগইন" অংশ দেখুন।
- **কোন panel-এ:** কর্মীর জন্য কোন panel ব্যবহার হবে (বিদ্যমান IMS Office `/office`, নাকি ছোট নতুন "Employee" panel), সেটা ধাপ ৩-এর শুরুতে ঠিক হবে। কর্মী শুধু নিজের আবেদন আর নিজের ব্যালান্স দেখবেন, অন্য কর্মীর কিছু নয়। নিজের payslip-ও এই panel-এই দেখবেন (সিদ্ধান্ত ২৬), অন্য কারো নয়।

## কর্মীর লগইন (সিদ্ধান্ত ২৩)

- Employee ফর্মে **"লগইন খুলুন"** action থাকবে (`hr.employees.manage` লাগবে)। এটা কর্মীর জন্য একটা `User` তৈরি করে `employees.user_id`-এ বসায়। তৈরির সময় কর্মীর নাম, কোম্পানি আর বিদ্যমান User-এর `username` ব্যবহার হবে।
  যাঁর ইমেইল নেই, তিনি `username` দিয়ে ঢুকবেন। লগইন ফর্ম সত্যিই username নেয় কি না, ধাপ ১-এ যাচাই করব।
- পাসওয়ার্ড: admin নিজে দেবেন (বা reset লিংক), প্রথম লগইনে বদলাতে হবে। পাসওয়ার্ড কোথাও দেখানো বা সংরক্ষণ করা হবে না। বিদ্যমান User পাসওয়ার্ড প্যাটার্ন ব্যবহার হবে।
- কর্মীর User-এর role হবে একটা **শুধু-self-service** অবস্থা: কোনো HR বা অন্য permission নেই। এটা একটা কাস্টম role হিসেবে admin বানাবেন, আমরা কোনো role আগে থেকে seed করব না।
- **গুরুত্বপূর্ণ ঝুঁকি:** এখন `User::canAccessPanel()` ERP admin-এ প্রতিটা সক্রিয় staff-কে ঢুকতে দেয় (শুধু Trade-only role বাদে)। permission ছাড়া একজন কর্মী তাহলে `/admin`-এ ঢুকে পড়তে পারত। তাই "শুধু-self-service কর্মী" শনাক্ত করে (employee আছে আর কোনো permission নেই) `admin`, `office` ও `trade` panel থেকে আটকাতে হবে, ঠিক `isTradePortalOnly()`-এর প্যাটার্নে। `MultiCompanyIsolationTest`-এর মতো এর জন্যও টেস্ট থাকবে।
- কর্মী চলে গেলে (`resigned`/`terminated`) তাঁর User `is_active = false` হবে। রেকর্ড মুছবে না।
- একজন মানুষ দুই কোম্পানিতে কাজ করলে দুটো Employee রেকর্ড থাকে। তাঁর একটাই User থাকবে কি না, সেটা ধাপ ১-এ বিদ্যমান `company_user` সম্পর্ক দেখে ঠিক হবে।

## খোলা বিষয় (owner/ম্যানেজমেন্টের সিদ্ধান্ত বাকি)

1. **আবেদন ছাড়া বা অনুমোদনের আগে অনুপস্থিতি** (সিদ্ধান্ত ২২): বেতন কাটা হবে কি না, কতটা, পরে অনুমোদন হলে ছুটিতে বদলাবে কি না। সিদ্ধান্ত না হওয়া পর্যন্ত হাজিরায় `absent` লেখা থাকবে, কিন্তু `absent_deduction_enabled` বন্ধ থাকায় payroll কিছু কাটবে না।
2. **ছুটির কর্পোরেট নিয়মের সংখ্যা** (সিদ্ধান্ত ২১): ধরনগুলো, বছরে কত দিন, কত দিন আগে আবেদন, কাগজ কখন লাগবে ইত্যাদি। ম্যানেজমেন্ট দিলে admin সেটিংয়ে বসাবেন।
3. **অতিরিক্ত অগ্রিমের সীমা আর অনুমোদন** (সিদ্ধান্ত ১৭): Phase 2-তে ঠিক হবে।
4. **আগে বের হলে বা late হলে কাটার সংখ্যা** (সিদ্ধান্ত ১৮, ১৯): ম্যানেজমেন্ট দেবেন।
5. **স্টাফের কেনাকাটার দাম** (সিদ্ধান্ত ২৪): বিক্রয় মূল্য, ক্রয় মূল্য, নাকি ছাড়ের শতাংশ? এক মাসে বেতনের সর্বোচ্চ কত শতাংশ কাটা যাবে? অর্ডারের কোন ধাপে খাতায় বকেয়া বসবে (তৈরি, confirm, নাকি ডেলিভারি)? কেনার সময় কিছু টাকা নগদ দিলে বাকিটা বকেয়া হবে কি না।
6. **ভ্রমণ ও খরচের নিয়ম** (সিদ্ধান্ত ২৯): কে অনুমোদন দেবেন; ভ্রমণে অগ্রিম দেওয়া হয় কি না; বিল কখন লাগবে; দৈনিক ভাতা বা কিমি ভাতা আছে কি না ও হার; পদবিভিত্তিক খরচের সীমা; অগ্রিম না মেটালে কত দিন পরে বেতন থেকে কাটা; থাকা-খাওয়ার ধরন কী কী।
7. **payslip কখন থেকে দেখা যাবে:** অনুমোদনের পর (approved), নাকি টাকা দেওয়ার পর (paid)।
8. **কর্মীর প্রথম পাসওয়ার্ড কীভাবে পৌঁছাবে:** admin মুখে বা হাতে দেবেন, নাকি reset লিংক (ইমেইল/SMS)। ইমেইলহীন কর্মীর জন্য কোন পথ, সেটা বলতে হবে।

---

## অফিসের কাজে ভ্রমণ ও খরচ (সিদ্ধান্ত ২৯)

**নীতি:** অফিসের কাজে গিয়ে করা খরচ **অফিসের খরচ**, কর্মীর বেতনের অংশ নয়, আর বেতন বা স্টাফের কেনাকাটার হিসাবের সাথে গুলিয়ে ফেলা হবে না। কর্মীর হাতে আগে টাকা দিতে পারে (অগ্রিম), অথবা কর্মী নিজের পকেট থেকে করে পরে ফেরত পায়। দুটোই চলবে।

**প্রবাহ (ছয় ধাপ):**
1. **ভ্রমণ অনুরোধ** (`official_trips`): কর্মী (নিজের লগইনে) বা ম্যানেজার তাঁর হয়ে দেন: উদ্দেশ্য, কোথায় (এক বা একাধিক জায়গা), কত তারিখ থেকে কত তারিখ, যানবাহন, আনুমানিক খরচ। ঐচ্ছিকভাবে বিদ্যমান Lead, Customer, Order বা Purchase-এর সাথে জোড়া যায় (যেমন "এই গ্রাহকের কাছে যাওয়া"), যাতে ওই কাজের খরচ পরে দেখা যায়।
2. **অনুমোদন:** রিপোর্টিং ম্যানেজার (`hr.trips.approve`)। অনুমোদন হলে ওই তারিখগুলোর হাজিরা `বাইরে ডিউটি` চিহ্ন পায় (O3), `absent` হয় না, আর late/আগে বের হওয়ার নিয়ম ওই দিনে প্রযোজ্য হয় না।
3. **অগ্রিম (ঐচ্ছিক, `trip_advance_enabled`):** অনুমোদিত অঙ্কের পুরো বা অংশ আগে দেওয়া যায়। এটা বেতনের অগ্রিম থেকে আলাদা: খাতায় `trip_advance_given` হিসেবে বসে, Voucher হয় `employee_advance` ধরনের (খরচ ধরা হয় না)। বেতন থেকে এর কাটা **ডিফল্ট নেই**; শুধু `trip_unsettled_deduct_after_days` সেট থাকলে ওই দিনের পরেও না মেটালে বাকিটা বেতন থেকে কাটা হয়।
4. **খরচ জমা** (`trip_expense_items`): তারিখ, ধরন (বিদ্যমান Expense Category থেকে: যাতায়াত, থাকা, খাওয়া, জ্বালানি ইত্যাদি, কোম্পানি নিজে বানায়), অঙ্ক, কারণ, বা বিলের ছবি। বিল কখন বাধ্যতামূলক, তা `trip_receipt_required` ঠিক করে (নেই, সব, বা নির্দিষ্ট অঙ্কের বেশি হলে)। ফেরার পর কর্মী "খরচ জমা দিন" চাপেন।
5. **খরচ অনুমোদন:** ম্যানেজার প্রতিটা সারি আলাদাভাবে অনুমোদন, কমিয়ে অনুমোদন (কারণসহ) বা বাতিল করতে পারেন। সীমা সেটিং থাকলে (`expense_limit_*`) সীমা ছাড়ালে চিহ্ন পড়ে।
6. **মিটানো** (`trip_settlements`, `hr.trips.pay`): মিটানোর অঙ্ক = অনুমোদিত মোট খরচ − দেওয়া অগ্রিম।
   - **ইতিবাচক:** অফিস কর্মীকে ফেরত দেয়: Voucher (debit, `business_expense`), প্রতিটা খরচের ধরন অনুযায়ী Expense, বাছাই করা Fund Source থেকে। কর্মীর পছন্দের মাধ্যমে (নগদ, ব্যাংক, মোবাইল ব্যাংকিং)।
   - **নেতিবাচক (অগ্রিম বেশি ছিল):** কর্মী বাকি টাকা ফেরত দেন (খাতায় আদায়), বা সেটিং অনুযায়ী পরের বেতন থেকে কাটা হয়।
   - খরচ Expense-এ তখনই ঢোকে যখন অনুমোদিত হয়ে মিটানো হয়, অগ্রিম দেওয়ার সময় নয় (Voucher প্ল্যানের Rule 1–2)।

**ঐচ্ছিক ভাতা (টগল, ডিফল্ট বন্ধ, কোনো হার বসানো নেই):**
- **দৈনিক ভাতা (per diem)** (`per_diem_enabled`): ভ্রমণের প্রতি দিনের নির্দিষ্ট ভাতা, পদবিভিত্তিক হার `hr_per_diem_rates`-এ, admin বসাবেন। বিল ছাড়াই দাবি করা যায়।
- **কিমি ভাতা** (`mileage_enabled`): নিজের যানবাহনে গেলে কিমি × হার।

**কর্মী যা দেখেন ("আমার ভ্রমণ ও খরচ"):** নিজের সব অনুরোধ আর অবস্থা (জমা, অনুমোদিত, মিটানো), নেওয়া অগ্রিম, জমা দেওয়া খরচ, কত ফেরত পাবেন বা দেবেন। **payslip-এ** ভ্রমণ অগ্রিমের বাকি থাকলে "আপনার হিসাব" অংশে দেখায়। ভ্রমণের খরচ ফেরত নেট বেতনের অংশ নয়, তাই payslip-এ তথ্য হিসেবে আলাদা লাইনে (net-এ যোগ হয় না)।

**অফিসের দিক থেকে রিপোর্ট:** ভ্রমণভিত্তিক, কর্মীভিত্তিক, খরচের ধরনভিত্তিক খরচ; গ্রাহক বা অর্ডারের সাথে জোড়া খরচ; অমীমাংসিত অগ্রিম (কার কাছে কত দিন ধরে বাকি)।

## স্টাফের কেনাকাটা ও স্টাফের হিসাব (সিদ্ধান্ত ২৪, ২৫)

**লক্ষ্য:** স্টাফ অফিস থেকে পণ্য নিলে সেটা তার বেতন থেকে আপনা থেকে কাটা যাবে। গ্রাহকের হিসাব আর স্টাফের হিসাব পুরোপুরি আলাদা থাকবে।

**১. বিক্রয়ের ফর্মে "ক্রেতা" বাছাই** (বিদ্যমান Order form, `OrderForm`):
- একটা নতুন বাছাই: **ক্রেতার ধরন = গ্রাহক / স্টাফ**। `orders` টেবিলে `buyer_type` (`customer` | `staff`, বিদ্যমান সব অর্ডার `customer`) আর `employee_id` (nullable) যোগ হবে। এটা বিদ্যমান টেবিলের পরিবর্তন, তাই ধাপ ১০-এ আলাদা migration হবে।
- **স্টাফ** বাছলে গ্রাহক বাছাইয়ের জায়গায় কর্মী বাছাই আসে (শুধু সক্রিয় কর্মী, ওই কোম্পানির)। গ্রাহক-সংক্রান্ত অংশগুলো (courier fraud check, ঝুঁকি স্কোর, ঠিকানা কার্ড, শিপিং ফি) লুকানো বা এড়ানো থাকে।
- স্টাফ বাছাই করতে `hr.staff_sales` permission লাগবে। যাঁর নেই, তিনি শুধু "গ্রাহক" দেখবেন।
- পণ্যের দাম: সেটিং `staff_purchase_price_basis` অনুযায়ী (বিক্রয় মূল্য, ক্রয় মূল্য, বা ছাড়ের শতাংশ)। সেটিং খালি থাকলে বিদ্যমান ফর্মের মতো হাতে দাম বদলানো যাবে। ফর্মের বাকি অংশ (স্টক, ইনভয়েস) আগের মতোই।

**২. আলাদা খাতা:** `employee_ledger_entries` (নিচে ডেটা মডেল)। স্টাফের অর্ডার confirm হলে (`staff_purchase_recorded_at` অনুযায়ী) খাতায় **বকেয়া (debit)** বসে। অর্ডার বাতিল বা ফেরত হলে ওই এন্ট্রি উল্টে যায় (credit)। স্টাফের বকেয়া = debit − credit।
- স্টাফের অর্ডার **গ্রাহকের কোনো তালিকা বা হিসাবে ঢোকে না:** গ্রাহক তালিকা, গ্রাহকের বকেয়া ও due alert, customer risk, গ্রাহক স্টেটমেন্ট, Meta/বিপণন ইভেন্ট। এগুলোর query-তে `buyer_type = customer` ছাড়া কিছু ধরা হবে না।
- বিক্রয় রিপোর্টে স্টাফের বিক্রি আলাদা সারিতে দেখাবে (মোট বিক্রির ভেতরে, কিন্তু আলাদা করে চেনা যাবে)। স্টক কমা আর খরচের হিসাব বিদ্যমান অর্ডারের নিয়মেই।

**৩. বেতনে অটো কাটা:** payroll run তৈরির সময় প্রতিটা কর্মীর খাতার **অনাদায়ী বকেয়া** (স্টাফের কেনাকাটা + অগ্রিমের কিস্তি) নিজে থেকে কাটার লাইন হয়ে যায় (`staff_purchase`, `advance_recovery`)। হাতে কিছু করতে হয় না।
- `staff_purchase_max_deduction_percent` থাকলে এক মাসে এর বেশি কাটা হয় না, বাকিটা পরের মাসে যায়। খালি থাকলে পুরোটা কাটার চেষ্টা হয়, তবে net কখনো ঋণাত্মক হবে না (বাকিটা পরের মাসে)।
- payroll **approve** হলে খাতায় আদায় (credit) বসে, draft অবস্থায় বসে না।
- চাকরি ছাড়ার সময় অনাদায়ী বকেয়া চূড়ান্ত হিসাবে (C4) কাটা হয়।

**৪. payslip-এ দেখানো (সিদ্ধান্ত ২৬):** ওই মাসের payslip-এ আলাদা "আপনার হিসাব" অংশ: আগের বকেয়া · এই মাসে কেনা পণ্য (পণ্যের নাম, পরিমাণ, দাম, অর্ডার নম্বর) · এই মাসে পাওয়া অগ্রিম · এই মাসে কাটা · বাকি বকেয়া। পণ্যের তালিকা payslip তৈরির সময়ের ছবি (`payroll_item_lines.meta`) থেকে আসে, তাই পরে পণ্যের নাম বা দাম বদলালেও পুরনো payslip বদলায় না।

## কর্মীর payslip দেখা (সিদ্ধান্ত ২৬)

- কর্মী নিজের লগইনে **"আমার payslip"** পাতায় মাসের তালিকা দেখেন (সবচেয়ে নতুন আগে), একটায় ক্লিক করলে ওই মাসের payslip খোলে। জানুয়ারির payslip-এ শুধু জানুয়ারির হিসাব, ফেব্রুয়ারিরটায় শুধু ফেব্রুয়ারির। আগের সব মাস দেখা যায়।
- payslip-এ: মোট বেতন · সব আয় (বোনাস, ওভারটাইম) · সব কাটা (late, আগে বের হওয়া, অগ্রিমের কিস্তি, স্টাফের কেনাকাটা, TDS/PF) · হাতে পাওয়া টাকা (net) · কোন মাধ্যমে পেলেন · "আপনার হিসাব" অংশ (উপরে)।
- payslip কখন থেকে দেখা যাবে: `payslip_visible_from` (approved বা paid)। draft কখনো দেখা যাবে না।
- কর্মী শুধু নিজের payslip দেখেন। প্রিন্ট বা PDF ডাউনলোড করা যায়। দেখা বা ডাউনলোড audit log-এ থাকে।

## Payroll হিসাবের ধারা (নিয়মগুলো সেটিং থেকে আসবে)

`App\Services\Hr\PayrollCalculator` — এটা একটা pure service। ইনপুট: কর্মী, মাস, আর HR Settings।
আউটপুট: লাইনগুলোর তালিকা। এটা নিজে DB-তে কিছু লেখে না, তাই আলাদা করে unit test করা যায়।

```txt
১. মাসের শুরুতে যে Salary Structure কার্যকর ছিল তার gross নেওয়া
   (মাসের মাঝে বেতন বাড়লে: কার্যকর তারিখ থেকে দিনভিত্তিক ভাগ — salary_day_basis অনুযায়ী)
২. মাসের মাঝে যোগ দিলে বা চলে গেলে: prorate_joiners_leavers চালু থাকলে আনুপাতিক
৩. হাজিরা থেকে দিনের হিসাব: উপস্থিত / অনুপস্থিত / বেতনসহ ছুটি / বিনা বেতনে ছুটি / ছুটির দিন / সাপ্তাহিক ছুটি
৪. আয়ের লাইন: salary (gross) [+ overtime, bonus, commission — টগল চালু থাকলে]
৫. কাটার লাইন: অনুমোদিত বিনা বেতনের ছুটি (gross ÷ salary_day_basis × দিন)
   [+ অনুপস্থিতি — শুধু `absent_deduction_enabled` চালু থাকলে; এখন বন্ধ, সিদ্ধান্ত ২২]
   [+ late, আগে বের হওয়া, অগ্রিমের কিস্তি, স্টাফের কেনাকাটা, TDS, PF — প্রতিটা টগল চালু থাকলে]
৬. হাতে হাতে adjustment লাইন (কারণ লেখা বাধ্যতামূলক) — draft অবস্থায় শুধু hr.payroll.prepare থাকা ব্যবহারকারী দিতে পারবেন
৭. net = earnings − deductions (কখনো ঋণাত্মক হবে না; হলে সতর্কবার্তা, আর অগ্রিম কাটা পরের মাসে যাবে)
```

যে নিয়মের সেটিং খালি, সেই নিয়ম **বন্ধ** থাকবে। যেমন late-এর জন্য কাটার সেটিং না দিলে late-এর জন্য কিছু কাটা হবে না।
কোনো নিয়মের ডিফল্ট মান আমরা বসাব না।

---

## Payroll Run-এর ধাপ (state machine)

```txt
draft ──(Recalculate: যতবার খুশি)──> draft
draft ──approve [hr.payroll.approve]──> approved   (সব item lock; হাজিরা/ছুটি পরিবর্তনে আর প্রভাব পড়বে না)
approved ──pay [hr.payroll.pay + প্রতি মাধ্যমের Fund Source]──> paid
approved ──reopen [hr.payroll.approve]──> draft    (কারণ লেখা বাধ্যতামূলক, audit log)
draft/approved ──cancel──> cancelled               (paid হওয়ার পর cancel করা যাবে না — Voucher cancel-এর নিয়ম মানতে হবে)
```

**Pay ধাপে কী হয় (`PayrollPaymentService`, একটা DB transaction-এ):**

1. প্রতিটা payment method (নগদ/ব্যাংক/মোবাইল ব্যাংকিং)-এর মোট net-এর জন্য আলাদা `Voucher` তৈরি হয়: type=`debit`,
   transaction_type=`business_expense`, ওই মাধ্যমের `fund_source_id`, reference = payroll_number। প্রস্তাব: Voucher `pending` অবস্থায় তৈরি হবে, তারপর বিদ্যমান verify/approve flow দিয়ে যাবে।
   HR Settings-এ `voucher_mode = auto_approve` থাকলে Voucher সরাসরি approved হবে।
2. Voucher approve হলে বিদ্যমান flow অনুযায়ী Expense তৈরি হয়। category হবে **"বেতন ও ভাতা"**। এই category
   HR Settings-এ বাছাই করা থাকবে, কারণ কোম্পানি নিজেদের Expense Category নিজে তৈরি করে।
3. `payroll_run_vouchers`-এ লিংক সেভ হয়। সব Voucher approve হলে run `paid` হয় (observer/listener দিয়ে)।
4. অগ্রিমের কিস্তি কাটা হলে `employee_advances.remaining_amount` কমে (Phase 2)।

> **নিয়ম (owner-এর সিদ্ধান্ত ১১ অনুযায়ী):** নগদ, ব্যাংক আর মোবাইল ব্যাংকিং — প্রতিটা মাধ্যমের কর্মীদের মোট টাকার
> জন্য আলাদা Voucher তৈরি হবে, যার যার Fund Source থেকে। কারণ প্রতিটা Fund Source-এর balance আলাদা।
> তাই `payroll_runs.voucher_id`-এর বদলে একটা `payroll_run_vouchers` pivot থাকবে (payroll_run_id, voucher_id, payment_method, amount)।

---

## Permissions (নতুন keys — `docs/roles-and-permissions.md`-এ যোগ হবে)

```txt
hr.view                    — HR মেনু আর কর্মীর তালিকা দেখা (বেতন ছাড়া)
hr.employees.manage        — কর্মী যোগ/সম্পাদনা, ডকুমেন্ট
hr.salary.view             — বেতনের অঙ্ক, salary structure, payslip দেখা
hr.salary.manage           — salary structure পরিবর্তন
hr.attendance.manage       — হাজিরা এন্ট্রি/সংশোধন
hr.leave.approve           — ছুটি অনুমোদন/বাতিল (কর্মী নিজে নিজের আবেদন করতে বা দেখতে কোনো permission লাগে না, শুধু লগইন)
hr.payroll.prepare         — payroll run তৈরি, recalculate, adjustment
hr.payroll.approve         — run অনুমোদন / reopen
hr.payroll.pay             — প্রদান (Voucher তৈরি)
hr.trips.approve           — ভ্রমণ অনুরোধ ও খরচ অনুমোদন/বাতিল
hr.trips.pay               — ভ্রমণের অগ্রিম ও খরচ মিটানো (Voucher তৈরি)
hr.staff_sales            — বিক্রয়ের ফর্মে "স্টাফ" ক্রেতা বাছাই (সিদ্ধান্ত ২৪)
hr.ledger.view             — স্টাফের হিসাবের খাতা দেখা (কর্মী নিজের খাতা/payslip দেখতে permission লাগে না)
hr.settings.manage         — HR Settings, ছুটির ধরন, ছুটির দিন
```

Role mapping (owner-এর সিদ্ধান্ত ১৫): Super Admin (`*`) ছাড়া কোনো built-in role-এ HR permission আগে থেকে দেওয়া থাকবে না।
Owner role editor থেকে যেকোনো role-কে প্রস্তুত (`hr.payroll.prepare`), অনুমোদন (`hr.payroll.approve`) বা প্রদানের
(`hr.payroll.pay`) অধিকার দেবেন। একজন ব্যবহারকারী নিজের তৈরি run নিজে অনুমোদন করতে পারবেন কি না, সেটাও HR Settings-এ
একটা টগল হবে (`allow_self_approval`)।

`User`-এ বিদ্যমান প্যাটার্ন অনুযায়ী helper যোগ হবে: `canManageEmployees()`, `canViewSalaries()`, `canApprovePayroll()` ইত্যাদি।

---

## Filament UI

নতুন cluster: **`App\Filament\Clusters\Hr`** (label: "HR" / "মানবসম্পদ", icon `Heroicon::OutlinedUserGroup`, navigationSort Finance-এর পরে)।
কোম্পানিতে `hr_module_enabled` বন্ধ থাকলে cluster দেখা যাবে না।

| মেনু | ধরন | মূল বৈশিষ্ট্য |
|---|---|---|
| Employees | Resource | তালিকায় ফিল্টার: বিভাগ, স্ট্যাটাস, employment type · ফর্মে ট্যাব: ব্যক্তিগত / চাকরি / বেতন (`hr.salary.view` থাকলে) / পেমেন্ট / ডকুমেন্ট · RelationManager: salary history, হাজিরা, ছুটি, payslips |
| Attendance | Custom Page | **মাসিক গ্রিড** (সারি = কর্মী, কলাম = তারিখ) — দ্রুত এন্ট্রি; "আজকের হাজিরা" বাল্ক মোড (সবাইকে present ধরে ব্যতিক্রমগুলো বদলানো); late_enabled থাকলে check-in সময় দিলে late আপনা থেকে বসবে |
| Leave Requests | Resource | pending ব্যাজ, Approve/Reject action (কারণসহ), ব্যালান্স দেখা |
| Payroll | Resource | run তৈরি (মাস বাছাই) → item টেবিল (inline adjustment) → Approve → Pay (Fund Source বাছাই modal) · প্রতি item-এ "Payslip" action |
| Advances | Resource (Phase 2) | ইস্যু, কিস্তির ইতিহাস |
| Staff Ledger | Resource/Page (Phase 2, `hr.ledger.view`) | কর্মীভিত্তিক খাতা: কেনাকাটা, অগ্রিম, আদায়, বাকি বকেয়া |
| আমার payslip | কর্মীর panel (Phase 1) | মাসের তালিকা, একটা মাসের payslip, প্রিন্ট/PDF |
| HR Settings | Page | উপরের ফিল্ডের তালিকা, ভাগ করা section-এ: অফিস সময় · বেতনের হিসাব · Late · ওভারটাইম · বোনাস · অগ্রিম · TDS/PF · কমিশন · হিসাব/Voucher। প্রতিটা ঐচ্ছিক section-এর মাথায় চালু/বন্ধ টগল; বন্ধ থাকলে ফিল্ড লুকানো |
| Departments / Designations / Leave Types / Holidays | ছোট Resources | HR Settings-এর সাব-নেভিগেশন · Holidays-এ "CSV Import" action |

**ড্যাশবোর্ড উইজেট** (`hr.view`): আজ উপস্থিত/অনুপস্থিত/ছুটিতে · pending ছুটির আবেদন · এই মাসের payroll-এর অবস্থা।

**Payslip:** একটা Blade প্রিন্ট ভিউ, বিদ্যমান invoice branding (কোম্পানির লোগো/ঠিকানা) ব্যবহার করে। এতে লেবেল
`__()` দিয়ে যাবে, তাই ব্যবহারকারীর ভাষায় বাংলা বা ইংরেজি দেখাবে। PDF ডাউনলোডের জন্য বিদ্যমান PDF টুলিং থাকলে সেটা
ব্যবহার হবে। না থাকলে ব্রাউজার থেকে প্রিন্ট।

---

## Scheduled কাজ ও Jobs

| কমান্ড | কখন | কাজ |
|---|---|---|
| `hr:leave-balances:rollover` | বছরের প্রথম দিন | নতুন বছরের `leave_balances` তৈরি, carry-forward সেটিং অনুযায়ী |
| `hr:attendance:mark-defaults` (ঐচ্ছিক) | প্রতিদিন রাতে | ছুটির দিন আর সাপ্তাহিক ছুটির row তৈরি (হাতে এন্ট্রি কমাতে) |

নিয়ম (CLAUDE.md): scheduled command প্রতিটা কোম্পানির জন্য আলাদা করে loop করবে আর প্রতিবার `CompanyContext` সেট/clear করবে।
Queued job থাকলে (যেমন বাল্ক payslip PDF) job নিজে `CompanyContext` সেট করবে।

---

## Audit ও নিরাপত্তা

- `AuditLogService` দিয়ে লগ হবে: salary structure পরিবর্তন, payroll approve/reopen/pay/cancel, হাজিরা সংশোধন
  (approved run-এর মাসে সংশোধন করা যাবে না), ছুটি approve/reject।
- বেতনের কলামগুলো তালিকা, export আর API-তে `hr.salary.view` ছাড়া দেখা যাবে না।
- ডকুমেন্ট private disk-এ থাকবে (`CompanyStorageService`), signed URL দিয়ে খোলা যাবে।
- NID, ব্যাংক আর মোবাইল ব্যাংকিং নম্বর `encrypted` cast দিয়ে রাখা হবে। তালিকায় masked দেখাবে (শেষ ৪ ডিজিট)।
- Backup/restore (`CompanyDataMigrationService`) আর কোম্পানি মুছে ফেলার সময় (`CompanyDeletionService`) নতুন টেবিলগুলো
  তালিকায় যোগ করতে হবে।

---

## কর্পোরেট সুবিধার তালিকা (owner: সবকিছু লাগবে — সিদ্ধান্ত ২৭)

Owner (২০২৬-১২-১৫): কর্পোরেট লেভেলে কর্মীদের জন্য যা যা থাকে, সব একবারে ভেবে নিয়ে পুরো প্ল্যান শেষ করতে চান, যাতে পরে কিছু ভুলে না যাই।
**বাছাই শেষ: নিচের সবকিছু লাগবে।** কোনটা কোন Phase-এ, সেটা "স্কোপ" অংশে। **এর কোনোটার নিয়মের সংখ্যা আমরা বসাব না।**
যেগুলো "অপশন", সেগুলো প্রতিটা কোম্পানির HR Settings-এ আলাদা টগল, **ডিফল্ট বন্ধ**। বন্ধ থাকলে ঘর, মেনু আর হিসাব কোথাও দেখা যাবে না।

### ক. মূলে থাকবে (C1–C3, C5 Phase 1-এ; C4 Phase 2-এ, কারণ চূড়ান্ত হিসাবে অগ্রিম ও স্টাফের হিসাব লাগে)

| # | সুবিধা | কেন দরকার |
|---|---|---|
| C1 | **রিপোর্টিং ম্যানেজার** (`employees.reports_to_employee_id`) | আপনি বলেছেন ম্যানেজমেন্ট ছুটি অনুমোদন দেবে। কার আবেদন কার কাছে যাবে, সেটা এই ঘর থেকে ঠিক হবে। HR Settings-এ ঠিক করা যাবে: কেবল রিপোর্টিং ম্যানেজার অনুমোদন দিতে পারবেন, নাকি `hr.leave.approve` আছে এমন যে কেউ |
| C2 | **নোটিফিকেশন** | আবেদন জমা হলে ম্যানেজারকে, অনুমোদন/বাতিল হলে কর্মীকে। বিদ্যমান notification ও push ব্যবস্থা ব্যবহার হবে |
| C3 | **ছুটির ক্যালেন্ডার** | কে কবে ছুটিতে, এক পাতায়। অনুমোদনের সময় ম্যানেজার দেখবেন একই দিনে কতজন নেই |
| C4 | **চাকরি ছাড়ার প্রক্রিয়া ও চূড়ান্ত হিসাব (final settlement)** | কারণ, শেষ কর্মদিবস, চেকলিস্ট, আর বকেয়া বেতন, বাকি অগ্রিম ইত্যাদির হিসাব। নিয়ম ম্যানেজমেন্ট দেবে, প্রদান Voucher দিয়ে |
| C5 | **বেতন প্রদানের শিট** | নগদ, ব্যাংক ও মোবাইল ব্যাংকিং আলাদা তালিকা (CSV/প্রিন্ট), যাতে টাকা পাঠানোর সময় সহজ হয় |

### খ. অপশন (টগল, ডিফল্ট বন্ধ) — সবগুলো লাগবে, Phase 3-এ (O13, O14 Phase 2-এ, O15 Phase 1-এ)

| # | সুবিধা | কী করে | |
|---|---|---|---|
| O1 | হাজিরা সংশোধনের আবেদন | কর্মী ভুলে থাকলে (বা সময় ভুল হলে) নিজে আবেদন করেন, ম্যানেজার অনুমোদন দেন | |
| O2 | অর্ধদিনের নিয়ম | এত সময়ের পরে ঢুকলে বা আগে বের হলে অর্ধদিন ধরা (সংখ্যা ম্যানেজমেন্টের) | |
| O3 | বাইরে ডিউটি / ওয়ার্ক ফ্রম হোম | অফিসের বাইরে কাজ করলে `absent` না হয়ে আলাদা চিহ্ন (বিক্রয় বা ডেলিভারির কর্মীদের জন্য) | |
| O4 | ছুটির দিনে কাজ | বদলে ক্ষতিপূরণ ছুটি (comp-off) বা অতিরিক্ত টাকা | |
| O5 | ছুটি ভাঙানো (encashment) | বছর শেষে বা চাকরি ছাড়ার সময় অব্যবহৃত ছুটির টাকা (নিয়ম পেলে) | |
| O6 | অনুমোদিত ছুটি বাতিলের আবেদন | অনুমোদনের পর কর্মী বাতিল চাইলে আবার অনুমোদন লাগে | |
| O7 | বহুস্তর অনুমোদন | ম্যানেজার, তারপর HR/মালিক। স্তরের সংখ্যা সেটিংয়ে | |
| O8 | শাখা / কর্মস্থল | অফিস, গুদাম, কারখানা ইত্যাদি, আর সেই অনুযায়ী ফিল্টার ও রিপোর্ট | |
| O9 | প্রবেশন (probation) | শেষ হওয়ার আগে রিমাইন্ডার, তারপর নিশ্চিতকরণ | |
| O10 | চাকরির ইতিহাস | পদোন্নতি, বদলি, বেতন বৃদ্ধির টাইমলাইন, বেতন বৃদ্ধির অনুমোদনসহ | |
| O11 | মেয়াদ শেষের সতর্কবার্তা | চুক্তি, পাসপোর্ট, ডকুমেন্টের মেয়াদ শেষ হওয়ার আগে | |
| O12 | কর্মীকে দেওয়া সম্পদ | ল্যাপটপ, ফোন, ইউনিফর্ম ইত্যাদি, আর চাকরি ছাড়ার সময় ফেরত ধরা | |
| O13 | বেতন আটকে রাখা, বকেয়া (arrears) | কোনো কর্মীর বেতন সাময়িক আটকানো, বা বেতন বৃদ্ধির বকেয়া আলাদা লাইনে | |
| O14 | ভ্রমণ ও খরচ দাবি (reimbursement) | সিদ্ধান্ত ২৯: অফিসের কাজে গিয়ে করা খরচ, অনুমোদন, তারপর Voucher/Expense দিয়ে মিটানো। বিস্তারিত নিচে | |
| O15 | কর্মীর নিজের payslip ও হাজিরা দেখা | এখন সবার লগইন আছে, তাই কর্মী নিজের তথ্য দেখতে পারেন | |
| O16 | প্রোফাইল বদলের অনুরোধ | কর্মী ফোন/ঠিকানা বদলাতে অনুরোধ করেন, ম্যানেজার অনুমোদন দেন | |
| O17 | শৃঙ্খলা রেকর্ড | সতর্কীকরণ, কারণ দর্শাও নোটিশ। গোপনীয়, আলাদা permission | |
| O18 | অভিযোগ / মতামত বাক্স | কর্মী সরাসরি HR-কে লেখেন | |
| O19 | HR নীতি / হ্যান্ডবুক | প্রকাশ করা, আর কর্মী "পড়েছি" স্বীকার করেন | |
| O20 | নোটিশ বোর্ড, জন্মদিন, কর্মবার্ষিকী | কর্মীদের জন্য ঘোষণা | |
| O21 | চিঠি তৈরি | নিয়োগপত্র, অভিজ্ঞতা সনদ, বেতন সনদ। টেমপ্লেট admin-এর, বাংলা ও ইংরেজি | |
| O22 | গ্র্যাচুইটি | নিয়ম পেলে | |
| O23 | প্রশিক্ষণ ও সনদের রেকর্ড | | |
| O24 | নতুন কর্মীর onboarding চেকলিস্ট | প্রথম দিনে কী কী বুঝিয়ে দিতে হবে | |

### গ. শেষ ধাপের কাজ (সিদ্ধান্ত ২৮)

| # | সুবিধা | Phase | কেন শেষে / এখন কী রাখা হবে যাতে পরে ভাঙতে না হয় |
|---|---|:---:|---|
| L3 | fingerprint মেশিন, লোকেশন/সেলফি check-in | 4 | `attendance_records.source`-এ নতুন মান যোগ হবে, মেশিনের কাঁচা লগ আলাদা টেবিলে। মেশিনের ব্র্যান্ড/মডেল জানা লাগবে |
| L4 | একাধিক শিফট, রোস্টার | 4 | তখন `hr_shifts` টেবিল আসবে, আর HR Settings-এর অফিস সময় হবে "ডিফল্ট শিফট"। `attendance_records.hr_shift_id` তখন যোগ হবে |
| L5 | বেতনের ভাগ (basic, বাড়িভাড়া ইত্যাদি) | 4 | `employee_salary_structures`-এ তখন `components` (json) যোগ হবে। `gross_amount` থাকবে, আর `payroll_item_lines` এখনই লাইনভিত্তিক, তাই payslip বদলাতে হবে না |
| L6 | বার্ষিক আয়কর সনদ | 4 | payroll-এর TDS লাইন থেকে তৈরি হবে। কর্মীর TIN তখন যোগ হবে |
| L1 | নিয়োগ মডিউল (পদ, প্রার্থী, ইন্টারভিউ, অফার) | 5 | আলাদা বড় মডিউল, নিজস্ব প্ল্যান ফাইল (`14_HR_RECRUITMENT_MODULE_PLAN.md`) HR-এর পরে লেখা হবে। নির্বাচিত প্রার্থী থেকে Employee তৈরি হবে |
| L2 | কর্মক্ষমতা মূল্যায়ন (KPI, appraisal) | 6 | আলাদা বড় মডিউল, নিজস্ব প্ল্যান ফাইল (`15_HR_PERFORMANCE_MODULE_PLAN.md`)। ফর্ম, রেটিং আর চক্রের নিয়ম ম্যানেজমেন্টকে আগে ঠিক করতে হবে |

> **এটা প্ল্যানের কোথায় বসেছে:** স্কোপ অংশে Phase অনুযায়ী, আর ধাপে ধাপে ইমপ্লিমেন্টেশনে। O আর L আইটেমের টেবিলগুলো ডেটা মডেলের শেষে "পরের Phase-এর টেবিল" তালিকায়।

---

## ধাপে ধাপে ইমপ্লিমেন্টেশন

প্রতিটা ধাপ আলাদা commit হবে, আর প্রতিটার সাথে CHANGELOG এন্ট্রি থাকবে। প্রতিটা commit-এর আগে owner-এর অনুমোদন লাগবে।

```txt
ধাপ ০  ✅ Owner-এর সিদ্ধান্ত নেওয়া হয়েছে (২০২৬-০৯-২৭, ২০২৬-১২-১২, ২০২৬-১২-১৫)

── Phase 1 (মূল) ──────────────────────────────────────────────
ধাপ ১  Migrations + Models (HrSetting, Department, Designation, Employee [reports_to সহ], EmployeeDocument,
       EmployeeSalaryStructure) + companies.hr_module_enabled + MultiCompanyIsolationTest + permission keys
       + কর্মীর লগইন (username যাচাই, "লগইন খুলুন", শুধু-self-service কর্মীকে admin/office/trade panel থেকে আটকানো)
ধাপ ২  Hr cluster + Employees resource + সেটআপ resources + HR Settings পেজ (টগলসহ)
ধাপ ৩  Holidays (CSV import + সম্পাদনা), LeaveType (কর্পোরেট নিয়মের ঘরসহ), LeaveBalance, LeaveRequest + অনুমোদনের flow
       + কর্মীর self-service (আবেদন, অবস্থা, ব্যালান্স) + ছুটির ক্যালেন্ডার + নোটিফিকেশন — আগে panel বাছাই
ধাপ ৪  AttendanceRecord + মাসিক গ্রিড পেজ + late ও আগে বের হওয়ার চিহ্ন + ছুটির সাথে sync
ধাপ ৫  PayrollCalculator (pure service + unit tests) — gross, বিনা বেতনের ছুটি, late, আগে বের হওয়া
ধাপ ৬  PayrollRun/Item/Line + state machine + Filament Payroll resource + Payslip ভিউ
ধাপ ৭  PayrollPaymentService → payment method অনুযায়ী Voucher/Expense + বেতন প্রদানের শিট + ড্যাশবোর্ড উইজেট
ধাপ ৮  কর্মীর "আমার payslip" (মাসের তালিকা, আগের সব মাস, প্রিন্ট/PDF)           ← Phase 1 শেষ

── Phase 2 (হিসাব ও কর্মীর খাতা) ──────────────────────────────
ধাপ ৯   employee_ledger_entries + অগ্রিম/লোন (এককালীন বা কিস্তি) + payroll-এ অটো কাটা
ধাপ ১০  orders.buyer_type/employee_id + বিক্রয় ফর্মে "গ্রাহক / স্টাফ" বাছাই + স্টাফের অর্ডার গ্রাহকের সব হিসাব
       থেকে আলাদা রাখা + খাতায় বকেয়া + payroll-এ অটো কাটা + payslip-এর "আপনার হিসাব" অংশ
ধাপ ১১  ওভারটাইম, উৎসব বোনাস, TDS/PF (প্রতিটা টগলসহ)
ধাপ ১২  চাকরি ছাড়া ও চূড়ান্ত হিসাব (C4), বেতন আটকে রাখা ও বকেয়া (O13)
ধাপ ১২ক অফিসের কাজে ভ্রমণ ও খরচ (O14, O3): অনুরোধ, অনুমোদন, অগ্রিম, বিলসহ খরচ, মিটানো, Voucher/Expense
ধাপ ১৩  HR রিপোর্ট (বিদ্যমান Reports পেজে) — স্টাফের হিসাবসহ

── Phase 3 (বাকি সব অপশন) ─────────────────────────────────────
ধাপ ১৪  হাজিরা ও ছুটির অপশন: O1, O2, O4–O7
ধাপ ১৫  কর্মী ও সংগঠন: O8–O12, O16, O24
ধাপ ১৬  নীতি, শৃঙ্খলা ও যোগাযোগ: O17–O21, O23
ধাপ ১৭  গ্র্যাচুইটি (O22), বিক্রয় কমিশন (নিয়ম owner-এর সাথে ঠিক করে)

── Phase 4 (hardware ও জটিল নিয়ম — সবার শেষে) ────────────────
ধাপ ১৮  একাধিক শিফট ও রোস্টার
ধাপ ১৯  বেতনের ভাগ (components)
ধাপ ২০  fingerprint / লোকেশন check-in (মেশিন জানা লাগবে)
ধাপ ২১  বার্ষিক আয়কর সনদ

── Phase 5, 6 (আলাদা বড় মডিউল) ───────────────────────────────
ধাপ ২২  নিয়োগ মডিউল — আগে `14_HR_RECRUITMENT_MODULE_PLAN.md` লেখা হবে
ধাপ ২৩  কর্মক্ষমতা মূল্যায়ন — আগে `15_HR_PERFORMANCE_MODULE_PLAN.md` লেখা হবে
```

---

## বাস্তবায়নের সময় প্রজেক্টের নিয়ম (CLAUDE.md থেকে, প্রতিটা ধাপে প্রযোজ্য)

- **Filament-এর ডিফল্ট UI** ছাড়া কিছু নয়। কাস্টম প্রয়োজন হলেও Filament-এর ডিফল্ট উপাদান দিয়ে বানাতে হবে।
- **নির্দেশনার লেখা ⓘ আইকনে:** `->infoTip()`, `InfoTip::heading()/note()`। `helperText()/description()/hint()` নয়। `InfoTipGuardTest` মানতে হবে।
- **মুছলে আগে নাম টাইপ, তারপর Trash:** Employee, বিভাগ, পদবি ইত্যাদির delete `DeleteAction` দিয়ে, `SoftDeletes` আর Trash পাতাসহ। যে রেকর্ডের ওপর অন্য মডিউল বা টাকার হিসাব নির্ভর করে (বেতন, payroll, খাতা), সেটা মোছা যাবে না (`GuardedDelete`, `LinkedRecordsGuard`)। কে মুছতে পারবে, তা Gate ঠিক করবে।
- **Error isolation:** HR-এর sidebar badge `HasGuardedNavigationBadge` দিয়ে, উইজেট `GuardsWidgetRendering` দিয়ে, যাতে HR-এর ভুলে পুরো অ্যাপ না পড়ে।
- **Bilingual:** প্রতিটা নতুন লেখা `__()` দিয়ে, `lang/en.json` ও `lang/bn.json` দুটোতেই। অনিশ্চিত বাংলা `UPDATE_NOTES.md`-এ "Needs Bangla review" তালিকায়।
- **Multi-company:** প্রতিটা নতুন মডেল `BelongsToCompany` + `CompanyScope`, আর `MultiCompanyIsolationTest`-এ যোগ। নতুন job-এ `CompanyContext` নিজে set/clear। scheduled command প্রতি কোম্পানির জন্য loop।
- **Migration** MySQL 8.4-এও চলতে হবে: লম্বা index-এর নাম হাতে দেওয়া (৬৪ অক্ষরের সীমা), `MigrationIdentifierLengthTest`।
- **Code map:** মডেল, সার্ভিস, পাতা, route, job, কমান্ড বা টেবিল যোগ হলে `docs/codebase-map/`-এর মিলিয়ে দেওয়া ফাইল আর `CODEBASE_MAP.md` একই commit-এ আপডেট। `PROJECT_GUIDE.md`-ও।
- **টেস্ট:** শুধু `php artisan test` (কোনো `--env` ছাড়া), demo ডেটায় কখনো হাত নয়।

---

## টেস্ট পরিকল্পনা

সব টেস্ট `RefreshDatabase` দিয়ে নিজের ডেটা নিজে তৈরি করবে। চালানো হবে শুধু `php artisan test` দিয়ে (কোনো `--env` flag ছাড়া)।

- `MultiCompanyIsolationTest` — প্রতিটা নতুন মডেল যোগ হবে। কোম্পানি A-র ব্যবহারকারী কোম্পানি B-র কর্মী/payroll দেখতে পারবে না।
- `PayrollCalculatorTest` (unit) — পুরো মাস, মাসের মাঝে যোগ দেওয়া, বিনা বেতনে ছুটি, তিনটা salary_day_basis,
  প্রতিটা টগল বন্ধ থাকলে ওই লাইন আসে না, খালি সেটিং মানে নিয়ম বন্ধ, net কখনো ঋণাত্মক নয়।
- `HrHolidayImportTest` — CSV import, ডুপ্লিকেট তারিখ বাদ, ভুল তারিখে পরিষ্কার error।
- `PayrollRunWorkflowTest` — draft → approve → pay। approved অবস্থায় হাজিরা বদলালে item বদলায় না। paid run cancel করা যায় না।
- `PayrollPaymentVoucherTest` — pay করলে প্রতিটা payment method-এর জন্য আলাদা Voucher, সঠিক অঙ্ক, Fund Source আর transaction_type দিয়ে তৈরি হয়। approve হলে
  Expense-এ বেতনের category বসে। Fund Source-এর balance মেলে।
- `EarlyLeaveTest` — টগল বন্ধ থাকলে চিহ্ন বা কাটা নেই; চালু থাকলে grace-এর পরে চিহ্ন; late আর আগে বের হওয়া একই দিনে আলাদা গণনা।
- `TripExpenseTest` — অনুমোদনের আগে খরচ জমা চলে না; অনুমোদিত দিনে হাজিরায় `বাইরে ডিউটি`; অগ্রিম দিলে Voucher `employee_advance` হয় আর Expense বসে না; মিটানোর অঙ্ক = অনুমোদিত − অগ্রিম; অনুমোদিত খরচ ধরন অনুযায়ী Expense হয়; বেশি অগ্রিম হলে খাতায় বাকি থাকে; বিল-বাধ্যতা সেটিং মানে; অন্য কোম্পানির কর্মীর ভ্রমণ দেখা যায় না।
- `StaffPurchaseTest` — "স্টাফ" ক্রেতায় অর্ডার খাতায় বকেয়া বসায়; গ্রাহক তালিকা, ঝুঁকি, বকেয়া সতর্কবার্তা ও গ্রাহকের রিপোর্টে আসে না; `hr.staff_sales` ছাড়া "স্টাফ" বাছা যায় না; বাতিল/ফেরতে এন্ট্রি উল্টে যায়; অন্য কোম্পানির কর্মী বাছা যায় না।
- `StaffDeductionPayrollTest` — payroll-এ বকেয়া নিজে কাটা হয়; সর্বোচ্চ শতাংশ মানা হয়; net ঋণাত্মক হয় না, বাকিটা পরের মাসে যায়; approve-এ খাতায় আদায় বসে, draft-এ নয়; payslip-এ পণ্যের ছবি পরে দাম বদলালেও একই থাকে।
- `EmployeePayslipTest` — কর্মী শুধু নিজের payslip দেখেন, আগের সব মাসসহ; প্রতিটা payslip শুধু ওই মাসের হিসাব; draft দেখা যায় না; `payslip_visible_from` মানা হয়।
- `EmployeeLoginTest` — "লগইন খুলুন" একটা User বানিয়ে employee-র সাথে লিংক করে; সেই কর্মী `/admin`, `/office`, `/trade`-এ ঢুকতে পারেন না; চলে গেলে User নিষ্ক্রিয় হয়; আরেক কোম্পানির কর্মীর User দেখা যায় না।
- `EmployeeLeaveSelfServiceTest` — কর্মী শুধু নিজের আবেদন/ব্যালান্স দেখেন; pending অবস্থায় হাজিরা-ব্যালান্স বদলায় না; নিয়ম ভাঙলে (notice, একটানা সীমা, কাগজ) আটকায়; কেউ নিজের আবেদন নিজে অনুমোদন করতে পারে না।
- `AbsentNotDeductedByDefaultTest` — `absent_deduction_enabled` বন্ধ থাকলে absent দিনে payroll কিছু কাটে না।
- `LeaveRequestTest` — approve করলে হাজিরা আর ব্যালান্স একসাথে আপডেট হয়। ব্যালান্সের বেশি ছুটি চাইলে সতর্কবার্তা বা আটকানো
  (কোনটা হবে, সেটা সেটিং অনুযায়ী)।
- `HrPermissionTest` — `hr.salary.view` ছাড়া বেতনের কলাম/পেজ দেখা যায় না।
- `TranslationParityTest` — নতুন সব key দুই ভাষার ফাইলেই আছে।

---

## ঝুঁকি ও সিদ্ধান্ত

| বিষয় | সিদ্ধান্ত / প্রস্তাব |
|---|---|
| Employee বনাম User | আলাদা মডেল, nullable লিংক। সব কর্মী লগইন করে না |
| বেতন বাড়ানো | নতুন `employee_salary_structures` row। পুরনো payslip পুরনো কাঠামো দেখায় |
| Payroll হিসাবের নিয়ম | সব কোম্পানিভিত্তিক সেটিং, ঐচ্ছিক ফিচারে টগল। খালি থাকলে নিয়ম বন্ধ, কোনো ডিফল্ট নেই |
| বেতনের কাঠামো | শুধু মোট বেতন, শুধু মাসিক (owner)। পরে ভাগ লাগলে `payroll_item_lines` কাঠামো বদলাতে হবে না |
| হিসাবের সংযোগ | শুধু Voucher দিয়ে। Expense/Ledger আলাদাভাবে সরাসরি লেখা হবে না |
| অনুমোদনের পর হাজিরা সংশোধন | আটকানো থাকবে। দরকার হলে reopen করতে হবে (audit log সহ) |
| বড় কোম্পানিতে গ্রিডের পারফরম্যান্স | এক মাসের জন্য এক query + eager load। ৫০০+ কর্মী হলে বিভাগ অনুযায়ী pagination |
