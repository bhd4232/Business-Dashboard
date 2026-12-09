# IMS Android App — Design System

> Final reference: `references/final-ceo-home-lime.webp` (মালিক, 2026-12-06)।
> Code-এ টোকেন আছে `ims-app/app/src/main/java/com/zamzamint/ims/ui/theme/Theme.kt`-এ, আর component আছে `ui/components/Components.kt`-এ।

## ১. মূল ভাবনা

- **খুব আধুনিক আর আকর্ষণীয়, তবু খুব সহজ।** দেখলেই ছুঁতে ইচ্ছে করবে, আর কেউ শিখিয়ে না দিলেও বোঝা যাবে।
- প্রতিটা screen-এ **একটাই প্রধান কাজ**, আর সেটার জন্য একটাই কালো বোতাম।
- সংখ্যা বড় আর মোটা হবে, লেবেল ছোট ও ধূসর।
- লম্বা ব্যাখ্যা কখনো লেখা হিসেবে দেখানো হবে না, ⓘ icon চাপলে দেখা যাবে।

## ২. রং

| টোকেন | মান | কোথায় |
|---|---|---|
| Lime | `#B8F23A` | pill-এর ভেতর, glow, avatar, কালো বোতামের লেখা |
| LimeBright | `#CCFF4D` | gradient-এর উজ্জ্বল দিক |
| LimeSoft | `#E6FBB8` | হালকা পটভূমি (icon বৃত্ত, chip) |
| LimeDeep | `#5C8A00` | সাদার ওপর lime-ধরনের লেখা/icon (পড়া যায় এমন) |
| Ink | `#111311` | প্রধান লেখা, প্রধান বোতাম |
| Background | `#F5F6F2` | page-এর পটভূমি (কোণে হালকা lime আভা) |
| Surface | `#FFFFFF` | কার্ড ও tile |
| TextMuted | `#5E625C` | লেবেল, উপ-শিরোনাম |
| Outline | `#E3E5DE` | কার্ডের সরু বর্ডার |
| Amber / AmberSoft | `#F2B600` / `#FFF1B8` | "পথে আছে", "শেষ পরিশোধ", সতর্কতা |
| Red / RedSoft | `#E5484D` / `#FFE2E2` | বাকি, ভুল, বাতিল |

**নিয়ম:**
- সাদার ওপর lime **লেখা কখনো না**, কারণ পড়া যায় না।
- Lime-এর ওপর সবসময় কালো লেখা।
- কালোর ওপর lime লেখা চলবে।

## ৩. লেখা (Typography)

| স্টাইল | মাপ / ওজন | কোথায় |
|---|---|---|
| headlineLarge | 30sp ExtraBold | Login-এর শিরোনাম, বড় সংখ্যা |
| headlineSmall | 22sp ExtraBold | Screen-এর শিরোনাম |
| titleMedium | 17sp Bold | Tile-এর নাম |
| bodyLarge / bodyMedium | 16 / 14sp | সাধারণ লেখা |
| labelLarge | 16sp Bold | বোতাম |

- Font: **Plus Jakarta Sans** (2026-12-07, মালিকের অনুমতিতে; SIL Open Font License, `ims-app/licenses/PlusJakartaSans-OFL.txt`), একটা variable file `res/font/plus_jakarta_sans.ttf` (176 KB), সব ওজন। বাংলা অক্ষর ফোনের নিজের বাংলা font-এ আসে।
- 3D তল: প্রতিটা tile ও card `Plate3D` — সাদা উপরের তল, নিচে ধূসর পাশ (tile 9 dp, card 5 dp), উপরের কিনারায় উজ্জ্বল রেখা, নরম ছায়া। CEO home-এর tile-এ hub-এর দিকের কোণ বেশি কাটা (`CutOctagonShape`), hub তার মধ্যে বসে। Hub = চকচকে সাদা গম্বুজ, নিচে lime আলোর রিং, 3D মুকুট। Pill-এ উপরের অর্ধেকে চকচকে আলো।

## ৪. আকার ও গভীরতা

- **Octagon tile:** কোণ কাটা অষ্টভুজ, কোণগুলো নরম গোল (`RoundedOctagonShape`, cut 34dp, round 14dp)। সাদা থেকে খুব হালকা ধূসর gradient, নরম ছায়া (18dp)।
- **কার্ড:** 28dp গোল কোণ, সাদা, 1dp বর্ডার, নরম ছায়া।
- **Pill:** পুরো গোল; lime pill-এ হালকা lime glow।
- **Hub:** গোল, সাদা, lime glow ring, মাঝে crown; ৪টা tile-এর সংযোগস্থলে lime আলোর রেখা।
- **ছায়া:** সবসময় নরম আর ছড়ানো। কড়া কালো ছায়া কখনো না।

## ৫. Component

| Component | বর্ণনা |
|---|---|
| `ScreenHeader` | lime avatar, সরু দাগ, শিরোনাম + উপ-শিরোনাম, ডানে settings |
| `CommandTile` | octagon tile: উপরে icon + নাম, মাঝে 3D ছবি, নিচে status pill |
| `CommandHub` | মাঝের গোল Business Command |
| `StatusPill` | Lime / Amber / Red / Neutral, চাইলে বিন্দু সহ |
| `SwitchPill` | কালো pill + lime switch (ONLINE) |
| `InkButton` | কালো pill, lime লেখা, ডানে তীর — প্রধান কাজ |
| `SoftCard` | সাদা গোল কার্ড |
| `IllustrationPuck` | 3D ছবি আসার আগ পর্যন্ত চকচকে কালো icon বাক্স |
| `SampleBadge` | "নমুনা ডেটা" (শুধু test build-এ) |

## ৬. নড়াচড়া (Motion)

- চাপলে tile আর বোতাম ৯৬% ছোট হয়ে spring দিয়ে ফিরে আসে।
- Screen বদলানোর সময় হালকা fade/slide হবে।
- সংখ্যা লোড হলে নিচ থেকে গুনে উঠে আসবে (ফেজ ১-এ যোগ হবে)।
- ভারী বা অকারণ animation কখনো না।

## ৭. 3D ছবি

- প্রতিটা tile-এ একটা 3D ছবি থাকবে। Prompt আর ফাইলের নাম আছে `IMAGE-PROMPTS.md`-এ।
- Format হবে WebP, transparent, 512×512, আর প্রতিটা ৬০ KB-এর কম।

## ৮. সহজ ব্যবহারের নিয়ম

- চাপার জায়গা কমপক্ষে 48dp।
- প্রতিটা screen-এ সর্বোচ্চ ৪–৬টা জিনিস।
- নিচের navigation-এ সর্বোচ্চ ৪টা বোতাম।
- ভুলের বার্তা সহজ ভাষায় দিতে হবে ("ইন্টারনেট দেখে আবার চেষ্টা করুন"), সাথে "আবার চেষ্টা" বোতাম।
- টাকা লেখা হবে ৳ চিহ্ন আর লাখ-কোটির কমা দিয়ে (`৳25,00,000`)। ছোট pill-এ `৳50L`, `৳8.5Cr`।
- বাংলা লেখা ইংরেজির চেয়ে লম্বা হয়। তাই প্রতিটা screen দুই ভাষাতেই দেখে নিতে হবে।

---

## ৯. সব পেজে একই Soft Minimalist + Bento Grid + Subtle Liquid Glass ডিজাইন-ফ্লো (মালিক চূড়ান্ত অনুমোদন করেছেন, 2026-12-08)

> **কেন এই নিয়ম (মালিকের চূড়ান্ত সিদ্ধান্ত, 2026-12-08):**
> ১. শুধু Homepage সুন্দর করে ভেতরের পেজগুলো (Approvals, Notifications, Profile, More, ERP ও Investor পেজ) খালি বা সাদামাটা সাদা বাক্স রাখা চলবে না।
> ২. একই সাথে **ভারী/কড়া কালো ব্লক বা brutalist ডিজাইন করা যাবে না** (মালিক ওটা বাতিল করেছেন)।
> ৩. চূড়ান্ত অনুমোদিত দিকনির্দেশনা হলো: **Minimalist (প্রথম ফোকাস) + Soft Bento Grid + হালকা Liquid Glass / Glassmorphism**, যা বর্তমান CEO Home (`references/final-ceo-home-lime.webp`)-এর সাথে পুরোপুরি মিলে একদম শেষ পেজ পর্যন্ত নরম ও ধারাবাহিক ফ্লো তৈরি করবে।
>
> **সকল agent (Cursor, Claude Code, Codex, Antigravity, Cloud agent) যে রেফারেন্স ছবিগুলো দেখে কাজ করবে:**
> - হোমপেজের মূল রেফারেন্স: `docs/mobile-app/references/final-ceo-home-lime.webp`
> - **ভেতরের পেজের মূল সফট রেফারেন্স (অবশ্যপাঠ্য):**
>   - `docs/mobile-app/references/cohesive-flow-samples/07-soft-lime-bento-minimalist.jpg` — Soft Minimalist Bento Grid (অ্যাসিমেট্রিক ২-কলাম প্রোফাইল/স্ট্যাট কার্ড, ৩-কলাম মিনি KPI সারি, সফট প্যাস্টেল-লাইম হাইলাইট ব্যানারের ভেতর সাদা পিল বাটন, প্যাস্টেল আইকন ব্যাজ, আর নিচে ভাসমান ফ্রস্টেড লিকুইড-গ্লাস বটম বার যেখানে শুধু active ট্যাবে নরম গাঢ় পিল)।
>   - `docs/mobile-app/references/cohesive-flow-samples/08-soft-lime-top-glow-minimalist.jpg` — হেডারের পেছনে নরম প্যাস্টেল-লাইম রেডিয়াল ওয়াশ, সাদা গোল আইকন বাটন, নরম পিল ট্যাব, হালকা রিং চার্ট ও আরামদায়ক সাদা কার্ড।
> - **মালিকের দেওয়া চূড়ান্ত ভেতরের পেজের ছবি (2026-12-08):** `docs/mobile-app/references/final-inner-pages-soft-bento.webp` — Approvals, Notifications, Profile & More, Orders & Sales একসাথে।
> - ফ্লো-এর ধারাবাহিকতা বোঝার সহায়ক কিট: `docs/mobile-app/references/cohesive-flow-samples/01`–`06`।

### প্রতিটা ভেতরের পেজে যে ৫টি নিয়ম বাধ্যতামূলক থাকবে
1. **Minimalist First (ভারী বা কড়া কিছু নয়):**
   - নরম মুক্তা-সাদা পটভূমি (`#F5F7F5` / `#F6F8F3`), খোলামেলা শ্বাস নেওয়ার জায়গা, কোনো ভারী/কড়া কালো ব্যানার বা মোটা বর্ডার নয়।
   - হেডারের উপরের অংশে নরম প্যাস্টেল-লাইম রেডিয়াল আভা (top mist glow) ধীরে ধীরে পটভূমির সাথে মিশে যাবে।
2. **Soft Bento Grid কাঠামো (প্রতিটা পেজ সাজানো ও প্রাণবন্ত):**
   - প্রতিটা ভেতরের পেজের উপরের অংশে থাকবে মৃদু **Bento Grid** — যেমন বামপাশে একটা **সফট প্যাস্টেল-লাইম হাইলাইট Bento কার্ড** (ভেতরে সাদা পিল বাটন) আর ডানপাশে ২টি ছোট সাদা KPI Bento কার্ড, অথবা ৩-কলামের মিনি KPI সারি (বড় পরিষ্কার সংখ্যা + নরম প্যাস্টেল গোল আইকন)।
   - তালিকার প্রতিটা কার্ড হবে নরম সাদা (`24dp` গোল কোণ, পালকের মতো হালকা ছায়া), বাঁদিকে হালকা প্যাস্টেল (mint, sky, lavender, peach, soft-lime) গোল/স্কোয়ার আইকন ব্যাজ, আর ডানপাশে মৃদু স্ট্যাটাস পিল ও `↗` বা শেভরন তীর।
3. **Subtle Liquid Glass / Glassmorphism ছোঁয়া:**
   - **Floating Liquid-Glass Bottom Navigation Bar:** নিচের বার হবে ভাসমান অর্ধ-স্বচ্ছ ফ্রস্টেড সাদা কাঁচের ক্যাপসুল (১px উজ্জ্বল সাদা রিম + নরম ছায়া), যেখানে **শুধু অ্যাক্টিভ ট্যাবটিতে** নরম গাঢ় পিল (আইকন + নাম) থাকবে।
   - সার্চ বার, ফিল্টার চিপ ও ছোট ট্যাগগুলোতে হালকা ফ্রস্টেড সাদা/লাইম-টিন্ট গ্লাস ফিনিশ থাকবে।
4. **ট্যাকটাইল পিল বাটন (খালি লেখা নয়, কড়া ব্লকও নয়):**
   - কার্ডের অ্যাকশন (`Approve`, `Reject`, `Adjust`, `Transfer`, `Sync`, `Stage`, `Payment`) সাধারণ খালি লেখা হয়ে ভাসবে না; এগুলো হবে নরম প্যাস্টেল-টিন্টেড বা সাদা/লাইম **পিল বাটন**। প্রধান CTA-তে থাকবে সফট লাইম পিল অথবা প্রয়োজনে একটাই স্লিক কমপ্যাক্ট গাঢ় পিল।
5. **খালি অবস্থাতেও (Empty State) পেজ সম্পূর্ণ দেখাবে + ফোনে যাচাই:**
   - তালিকায় ০টা আইটেম থাকলেও উপরে Bento Summary থাকবে এবং নিচে নরম আইকন/ইলাস্ট্রেশনসহ সাজানো Empty Bento কার্ড থাকবে।
   - প্রতিটা পেজ বানানো বা বদলানোর পর ফোনের screenshot নিয়ে `final-ceo-home-lime.webp` এবং `07-soft-lime-bento-minimalist.jpg` / `08-soft-lime-top-glow-minimalist.jpg`-এর পাশে রেখে মেলাতে হবে।

### Code-এ কোথায় আছে (2026-12-08, ধাপ ১)
- সব শেয়ার্ড অংশ `ims-app/.../ui/components/SoftBento.kt`-এ: `SoftBackground` (উপরে লাইম আভা), `BentoCard` (সাদা ২৪dp), `LimeHighlightCard` + `WhitePillButton`, `TintPillButton` (Approve / Stage / Payment ধরনের নরম পিল), `PastelBadge` (`Pastel.Lime/Mint/Sky/Lavender/Peach/Rose/Amber/Neutral`), `MetricTile` (২-কলাম `inline = true`, ৩-কলাম `inline = false`), `GlassChip`, `SoftListRow`, `CountBubble`, `SoftSection`, `EmptyBento`, `LimeAvatar`, `GlassBottomBar`।
- প্রতিটা ভেতরের পেজ `Pages.kt`-এর `PageFrame` দিয়ে শুরু হয় (মাঝখানে শিরোনাম, বাঁয়ে ফ্রস্টেড গোল back বোতাম, ডানে `action` বা ছোট ছবি)। তালিকা `CardList` দিয়ে, যা শেষে `pageBottom()` জায়গা রাখে যেন ভাসমান বারের নিচে কিছু না ঢাকে।
- নিচের বার: সব ট্যাব সমান চওড়া; শুধু active ট্যাবে নরম গাঢ় পিল (লাইম আইকন, নিচে নাম), বাকিগুলো শান্ত আইকন + ছোট নাম। বারটা অস্বচ্ছ ফ্রস্টেড সাদা (পেছনের লেখা যেন না দেখা যায় — ফোনে দেখে ঠিক করা)।
- ধাপ ২ (2026-12-08) শেষ: সব ভেতরের পেজে পুরোনো `SoftCard`-এর বদলে `SoftPanel`/`SoftSurface`; ERP-র প্রতিটা তালিকা পেজের ওপরে `BentoSummary` (লাইম হাইলাইট কার্ড + ছোট pastel টাইল); সার্চ `SoftSearchField`, চিপ `SoftChip`, নতুন-বোতাম `NewPill`, বড় বোতাম `LimeActionButton`। টাকার যোগফল কখনো কোম্পানি মিলিয়ে নয় — প্রতি কোম্পানির আলাদা। CEO Home-এর 3D tile যেমন আছে তেমনই থাকবে।

## ১০. Investor অংশের নিজস্ব লুক — Clean Minimal Fintech (মালিক, 2026-12-09)

> **চূড়ান্ত সিদ্ধান্ত (মালিক, 2026-12-09):** §৯-এর Soft Bento নিয়ম ("কালো বড় কার্ড নয়") শুধু CEO আর Staff অংশের জন্য। Investor অংশের সব পেজ এই §১০-এর লুকে থাকবে; কালো project-ring কার্ড আর কালো pill ইচ্ছা করেই রাখা। অন্য agent investor পেজ আবার Soft Bento-তে বদলাবে না।

- **সব investor পেজ (2026-12-09):** Feed, Requests, Agreements, KYC, Support, My businesses, My details-এর মতো যে পেজগুলো শেয়ার্ড Soft Bento অংশ দিয়ে বানানো, সেগুলোও `LocalFinLook` চালু থাকলে এই লুকে আঁকা হয় (`ui/investor/FinLook.kt`)। প্রতিটা শেয়ার্ড অংশের শুরুতে Staff guard-এর পাশে এক লাইনের Fin guard আছে। নতুন শেয়ার্ড অংশ বানালে দুটো guard-ই দিতে হবে।

> Reference: `references/investor-fintech-1.png` আর `references/investor-fintech-2.webp`।
> Code-এ টোকেন আছে `ui/theme/FinTheme.kt`-এ (`Fin`), component আছে `ui/investor/FinComponents.kt`-এ, screen আছে `ui/investor/InvestorScreens.kt`-এ।
> **CEO / Office অংশ আগের মতোই থাকবে** (Executive Command Center, ওপরের ১–৮)। দুই অংশের component কখনো মেশানো যাবে না।

এই ধরনের স্টাইলকে বলে **"Clean Minimal Fintech UI"** বা **Soft UI**। এর বৈশিষ্ট্য: bento-grid কার্ড, তিন রঙের palette, pill chip, বিশাল hero সংখ্যা, আর মাঝখানে গোল বোতামসহ নিচের bar।

### রং

| টোকেন | মান | কোথায় |
|---|---|---|
| `Fin.Green` | `#5ED21C` | বোতাম, বাছাই করা chip, badge, ring, টাকা-আসার avatar। এর ওপর সবসময় কালো লেখা থাকবে |
| `Fin.GreenSoft` | `#E8F8DD` | হালকা পটভূমি (hero-র নিচের pill, icon বৃত্ত) |
| `Fin.GreenText` | `#2B7F0C` | সাদার ওপর সবুজ লেখা (+টাকা, "Paid")। এটা পড়া যায় |
| `Fin.Ink` | `#111411` | প্রধান লেখা, কালো কার্ড, টাকা-যাওয়ার avatar |
| `Fin.White` | `#FFFFFF` | কার্ড, নিচের bar |
| `Fin.Background` | `#F2F4F1` | page, ডান-উপরের কোণে হালকা সবুজ আভা |
| `Fin.Muted` / `Fin.Line` / `Fin.Field` | `#6B7068` / `#E6E9E3` / `#F0F2EE` | লেবেল / দাগ / chip-বোতামের ভরাট |
| `Fin.Amber` / `Fin.Red` | `#B77900` / `#D93A3F` | "দেওয়া হবে" / সাইন আউট |

**নিয়ম:** `#5ED21C` রঙটা সাদার ওপর লেখা হিসেবে কখনো ব্যবহার করা যাবে না। সাদার ওপর সবুজ লেখা লাগলে শুধু `Fin.GreenText` চলবে।

### গঠন

- **Page frame (`FinFrame`):** বাঁয়ে গোল সাদা back বোতাম (tab-এ থাকে না), মাঝে শিরোনাম, আর দরকার হলে ডানে গোল বোতাম (যেমন খোঁজার জন্য)।
- **Home:**
  - "Dashboard / আবার স্বাগতম, নাম" লেখা, আর ডানে ঘণ্টা (না-পড়া নোটিফিকেশনের সংখ্যা সবুজ badge-এ)।
  - Hero কার্ডে খাটছে এমন মূলধন বিশাল সংখ্যায়, তার নিচে "+৳… লাভ পেয়েছেন" pill, তারপর ৪টা গোল quick-action বোতাম: প্রজেক্ট, লাভ, স্টেটমেন্ট, ডকুমেন্ট।
  - এরপর ২×২ bento কার্ড: মোট বিনিয়োগ, পাওয়া লাভ, পাওনা লাভ, আপনাকে দেওয়া হয়েছে।
  - তারপর কালো কার্ড, যেখানে সবুজ ring দেখায় চলমান প্রজেক্ট (সব প্রজেক্টের মধ্যে কয়টা)।
  - সবশেষে "সাম্প্রতিক লেনদেন"-এর তালিকা, পাশে "সব দেখুন"।
- **তালিকা (লেনদেন, লাভের হিসাব, ডকুমেন্ট, নোটিফিকেশন):**
  - একেকটা দিন "আজ / গতকাল / তারিখ ——" শিরোনামের নিচে একটা সাদা কার্ডে দেখানো হয়।
  - প্রতিটা সারির বাঁয়ে গোল avatar। টাকা এলে সবুজ, গেলে কালো।
  - Avatar-এর ডানে নাম আর তার নিচে ছোট লেখা। সারির ডানে টাকার অঙ্ক, তার নিচে ধরন।
  - ওপরে filter chip থাকে: সব / টাকা এসেছে / টাকা গেছে, বা সব / দেওয়া হয়েছে / দেওয়া হবে।
- **প্রজেক্ট বিস্তারিত:** মাঝখানে hero ("আমার টাকা" বড় সংখ্যায়, অবস্থা, তারিখ)। তার নিচে ২×২ ছোট কার্ড: আমার অংশ, নিট লাভ, বিক্রি, ধাপ ক/খ। এরপর ধাপগুলোর তালিকা (সবুজ টিক দেওয়া বৃত্ত) আর আপডেট।
- **নিচের bar (`FinBottomBar`):**
  - সাদা bar, ওপরের কোণ গোল।
  - বাঁয়ে Home · প্রজেক্ট, মাঝে বড় গোল সবুজ বোতাম (লেনদেন), ডানে Notifications (সংখ্যা সহ) · More।
  - বাছাই করা tab কালো রঙে মোটা লেখায় দেখায়, বাকিগুলো ধূসর।
- **ⓘ:** ব্যাখ্যার লেখা পর্দায় সরাসরি থাকে না, `InfoTip` চাপলে dialog-এ দেখা যায় (Profile: তথ্য বদলানোর নিয়ম, পাসওয়ার্ডের নিয়ম)।
- **হিসাব:** app কোনো যোগ-বিয়োগ করে না। Ring-এ শুধু server-এর দুটো সংখ্যা (চলমান / মোট প্রজেক্ট) দেখানো হয়। কোনো বানানো chart বা ভুয়া সংখ্যা দেখানো চলবে না।
- **Font:** সিস্টেম font, আগের মতোই।
