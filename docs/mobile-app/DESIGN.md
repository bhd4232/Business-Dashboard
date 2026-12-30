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

> মালিক 2026-12-30 (micro-interactions): আধুনিক, minimal, premium — corporate মানুষের জন্য। সব সময় এবং easing একটা জায়গা থেকে আসে: `ui/theme/Motion.kt`। নতুন কোডে কখনো নিজের `tween(…)` / `spring(…)` সংখ্যা লিখবেন না, `Motion.enter / exit / move / press` ব্যবহার করুন।

- **সময়:** চাপ / hover 100–150 ms (`Motion.Press`, `Motion.Quick`); menu, tab, ছোট বদল 150–250 ms (`Motion.Menu`, `Motion.Tab`); window আর page 250–350 ms (`Motion.Modal`, `Motion.Page`)।
- **Easing:** কিছু আসলে ease-out (`Motion.enter`), চলে গেলে ease-in (`Motion.exit`), এক জায়গা থেকে আরেক জায়গায় সরলে ease-in-out (`Motion.move`)। লাফানো (bounce) spring না। (Investor-এর project stack-এর spring §10-এর ছবির নিয়ম, ওটা থাকে।)
- **চাপ:** `Modifier.pressable` — প্রায় ৯৮% (`Motion.PressScale` = 0.97) ছোট হয়ে লাফ ছাড়া ফিরে আসে (আগে ৯৬% + spring ছিল)।
- **নিচের বার:** কালো active pill এক ট্যাব থেকে আরেক ট্যাবে সরে যায় (CEO, Staff, Soft Bento বার)। Investor বারে pill নেই (ছবির নিয়ম), সেখানে icon crossfade।
- **Page বদল:** নতুন পাতা ডান দিক থেকে একটু সরে fade হয়ে আসে; tab থেকে tab সাথে সাথে (INV-010)।
- **কাজ চলা বোতাম:** `InkButton(busy = true)` / `BlackPill(busy)` / `AuthSubmit` — লেখা লুকিয়ে spinner আসে, বোতামের মাপ বদলায় না (`BusyContent`)।
- **সংখ্যা:** বড় সংখ্যা (`BentoSummary`, `MetricTile`, Staff/Investor রূপ) শুধু **মান বদলালে** মসৃণভাবে বদলায় (`FigureText`); প্রথমবার দেখানোর সময় নড়ে না।
- **ছবি:** network থেকে আসা ছবি তার ধূসর জায়গায় ধীরে ফুটে ওঠে (`rememberReveal`); ফোনে আগে থেকে থাকা ছবি সাথে সাথে।
- **Toast:** ease-out এ আসে, ease-in এ যায়, TalkBack / VoiceOver পড়ে শোনায় (ভুল হলে সাথে সাথে)।
- **কম নড়াচড়া:** Android-এর "Remove animations" বা iPhone/browser-এর "Reduce Motion" চালু থাকলে `Motion.reduced` সত্য হয়: সব token সাথে সাথে শেষ অবস্থায় যায়, loading shimmer থেমে থাকে।
- ভারী বা অকারণ animation কখনো না। এক পাতায় একসাথে কয়েকটা effect প্রতিযোগিতা করবে না।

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
   - ~~হেডারের উপরের অংশে নরম প্যাস্টেল-লাইম রেডিয়াল আভা~~ — **বাতিল (মালিক, 2026-12-10):** CEO আর Staff-এর সব পেজের পটভূমি এখন একদম সাদা (`Ims.PageTop` → `Ims.PageBottom`), কোনো সবুজ আভা নয়; লাইম শুধু ছোট accent-এ। Investor অংশ নিজের আকাশ-রঙা লুকেই থাকবে (§১০)।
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

### CEO Home-এর চারটা টাইল (মালিকের ছবি, 2026-12-10)
- রেফারেন্স: `references/ceo-four-tiles-final.png`; পাশাপাশি তুলনা: `references/ceo-four-tiles-compare-2026-12-10.png`।
- প্রতিটা টাইলের নিচে মোটা সাদা 3D স্ল্যাব (`Slab3D`); আকার `HubTileShape`: বাইরের কোণা কাটা (বাইরের নিচের কোণা বড় করে), hub-এর দিকে গোল খাঁজ, আর চ্যানেল যেখানে খাঁজে মেশে সেখানে গোল কোণা (fillet)। দুই চ্যানেল সমান সরু (12dp), একটা "+"।
- Business Command পুরো সাদা; সবুজ আলো (`HubGlow`) গম্বুজের নিচের অর্ধেক ঘিরে পাশের দুই নিচের টাইলের কিনারায় একটু গিয়ে মিলিয়ে যায়।
- উপরের সারিতে নাম স্ল্যাবের উপরে, ছবি অর্ধেক স্ল্যাব থেকে বেরিয়ে; pill ছবির নিচে মাঝখানে, স্ল্যাবের ভেতরে।

## ১০. Investor অংশের নিজস্ব লুক — Glass Fintech, মালিকের দেওয়া ছবি হুবহু (মালিক, 2026-12-10)

> **চূড়ান্ত সিদ্ধান্ত (মালিক, 2026-12-10):** মালিকের দেওয়া একটা ছবিই (`references/investor-glass-reference.png`, Home · Analytics · Cards তিনটা স্ক্রিন) investor অংশের **আসল ডিজাইন**, শুধু reference নয়। রং, icon, লেখা, layout, grid, animation সব এই ছবির মতো হবে। বদলাবে শুধু content আর concept: নাম "Zenvest"-এর বদলে **"ZamZam International"**, আর যা আমাদের সাইটে নেই (মুদ্রার পতাকা, কার্ড নম্বর, Visa, Apple Wallet, PIN) তা আমাদের তথ্য দিয়ে বদলানো। এটা 2026-12-09-এর সবুজ "Clean Minimal Fintech" লুক (`investor-fintech-*`) পুরো বাতিল করে। §৯-এর Soft Bento নিয়ম শুধু CEO আর Staff অংশের জন্য; investor পেজ আবার Soft Bento বা সবুজ লুকে বদলানো যাবে না।

- **সব investor পেজ:** Feed, Requests, Agreements, KYC, Support, My businesses, My details-এর মতো শেয়ার্ড অংশ দিয়ে বানানো পেজগুলো `LocalFinLook` চালু থাকলে এই glass লুকে আঁকা হয় (`ui/investor/FinLook.kt`)। নতুন শেয়ার্ড অংশ বানালে Staff guard-এর পাশে Fin guard দিতে হবে।
- Code: টোকেন `ui/theme/FinTheme.kt` (`Fin`, `Urbanist`), component `ui/investor/FinComponents.kt`, chart `ui/investor/FinCharts.kt`, screen `ui/investor/InvestorScreens.kt`। ছবি: `res/drawable-nodpi/inv_sky.webp` (আকাশ-মেঘ পটভূমি), `inv_petals.webp` (কার্ডের গোলাপি-কমলা পাপড়ি)। দুটোই এই repo-তে নিজে বানানো।
- **Font:** Urbanist (SIL OFL, `ims-app/licenses/Urbanist-OFL.txt`), `res/font/urbanist_*.ttf`।
- **Icon:** ছবির মতো পাতলা line icon — `ui/investor/FinIcons.kt` (24 grid, 1.5 stroke, গোল কোণ)। খোলা tab-এ একই icon-এর ভরাট কালো রূপ (`…Fill`, `Image` দিয়ে আঁকা)। Investor পেজে Material-এর মোটা icon ব্যবহার করা যাবে না; নতুন icon লাগলে `FinIcons`-এ একই ধাঁচে যোগ করতে হবে।

### রং

| টোকেন | মান | কোথায় |
|---|---|---|
| `Fin.Ink` | `#121212` | প্রধান লেখা, কালো pill, কালো গোল "+" বোতাম, বাছাই করা chip, chart-এর কালো বার আর tooltip |
| `Fin.Text` / `Fin.Muted` / `Fin.Faint` | `#1C1D1F` / `#8C9196` / `#B4B9BD` | লেখা / লেবেল / দশমিকের পরের অংশ, axis |
| `Fin.Page` | `#F3F6F6` | আকাশ-ছবির নিচের রং |
| `Fin.Glass` / `GlassStrong` / `GlassRim` | সাদা 55 % / 80 % / 85 % | frosted কার্ড, chip, গোল বোতাম আর তাদের উজ্জ্বল কিনারা |
| `Fin.White` / `Fin.Field` / `Fin.Line` | `#FFFFFF` / `#F2F4F5` / `#E9ECED` | সাদা sheet, সাদা pill / icon বৃত্ত / দাগ |
| `Fin.Income` | `#22B24C` | "টাকা এসেছে" ছোট লেখা (ছবির "Income") |
| `Fin.Transfer` | `#E5484D` | "টাকা গেছে" (ছবির "Transfer"), ঘণ্টার লাল বিন্দু |
| `Fin.Amber` | `#C08500` | "দেওয়া হবে" |

### গঠন (ছবির সাথে মিল)

- **Home (ছবির ১ম স্ক্রিন):** বাঁয়ে কালো "Z" + "ZamZam International", ডানে গোল glass ঘণ্টা (লাল বিন্দু) আর avatar। "Your Investment Overview" / বড় "Welcome to ZamZam International"। পাশে সরানো যায় এমন glass কার্ড (পাপড়ির আভা সহ, পরেরটা ডানে উঁকি দেয়): ১) আমার বিনিয়োগ — খাটছে এমন মূলধন, চোখ-বোতাম দিয়ে লুকানো যায়, নিচে চলমান প্রজেক্ট আর মোট বিনিয়োগ (ছবির Account Number / Valid Date-এর জায়গায়); ২) আমার লাভ। তার নিচে ছবির Send ↗ / Received ↙ / ⋮ / কালো "+"-এর জায়গায় Projects ↗ / Profit ↙ / ⋮ (More) / "+" (নতুন request)। তারপর নিচ থেকে ওঠা সাদা sheet "Transactions" (filter আর search বোতাম, দিনের শিরোনাম, সারি: গোল icon · নাম · প্রজেক্ট ⟳ তারিখ · ডানে টাকা আর সবুজ/লাল ধরন)।
- **Analytics (ছবির ২য় স্ক্রিন):** "My Income"-এর জায়গায় **পাওয়া লাভ** (প্রতিটা payout-এর জন্য পাতলা দাগের chart, বাছাই করা দাগ কালো মোটা বার আর কালো কাত-করা tooltip, চাপলে বদলায়); "My Expenses"-এর জায়গায় **বিনিয়োগ করা টাকা** (statement-এর সারি দিয়ে ঢেউ-রেখা, প্রথমটা মোটা কালো, খাড়া দাগে বিন্দু আর tooltip)। ছবির শতাংশের জায়গায় server-এর সংখ্যা (পাওনা লাভ, আপনাকে দেওয়া হয়েছে)। নিচে সাদা কার্ডে তিনটা সংখ্যা।
- **Projects (ছবির ৩য় "Cards" স্ক্রিন):** ডানে সাদা ছোট pill "New request" (ছবির "Order a card")। প্রজেক্টগুলো glass কার্ডের স্তূপ: সামনেরটায় কোম্পানি, অবস্থা, তারিখ, নাম, কোড (ছবির কার্ড নম্বর / VISA-র জায়গায়); পেছনেরগুলোর শুধু ওপরের লাইন দেখা যায়, চাপলে সামনে আসে (spring animation)। তিনটা গোল সাদা বোতাম Details / Profit / Documents (ছবির Show PIN / Card Details / Freeze Card), কালো pill "Open project" (ছবির Add to Apple Wallet), সাদা pill "Ask about this project" (ছবির Activate Card)।
- **Activity:** পুরো statement — glass search, chip (সব / টাকা এসেছে / টাকা গেছে), সাদা sheet-এ দিনভিত্তিক সারি।
- **Settings:** প্রোফাইল glass কার্ড, মেনু কার্ড, সেবা, ভাষা, পাসওয়ার্ড, সাইন আউট।
- **Home-এর Menu (মালিক, 2026-12-15):** quick-action সারির নিচে glass কার্ডে "মেনু" — চার কলামের grid, প্রতিটা ঘরে সাদা গোল icon আর নিচে নাম: লাভের হিসাব, কাগজপত্র, ফিড, সাপোর্ট, লেনদেন, অনুরোধ, চুক্তি, কেওয়াইসি (`HomeMenu`)।
- **নিচের bar (`FinBottomBar`):** সাদা bar, সমান পাঁচটা tab — Home · Analytics · **Feed** · Projects · More (মালিক 2026-12-15: Feed মাঝখানে; Activity bar থেকে সরে Menu / Transactions sheet / More থেকে খোলে, back বোতাম সহ)। বাছাই করা tab-এর icon ভরাট কালো আর লেখা কালো, বাকিগুলো outline ধূসর। Notifications এখন ঘণ্টা থেকে খোলে (back সহ)।
- **Animation:** কার্ড পাশে সরে, sheet নিচ থেকে fade করে ওঠে, chart-এর দাগ বড় হয় / রেখা আঁকা হয়, স্তূপের কার্ড spring-এ জায়গা বদলায়।
- **ⓘ:** ব্যাখ্যার লেখা পর্দায় সরাসরি থাকে না, `InfoTip` চাপলে দেখা যায়।
- **হিসাব:** app কোনো যোগ-বিয়োগ করে না। Chart-এর উচ্চতা শুধু server থেকে আসা প্রতিটা সারির নিজের সংখ্যা; বড় সংখ্যাগুলো সব server-এর। ভুয়া সংখ্যা বা ভুয়া শতাংশ দেখানো চলবে না।

## ১১. Sign-in পেজের লুক — মালিকের Login / Register ছবি (মালিক, 2026-12-13, চূড়ান্ত; 2026-12-11-এর glass কার্ড লুকের বদলে)

সব sign-in পেজ মালিকের দেওয়া Login / Register ছবির মতো, সাদা পাতায়:

- **Log in পেজ (ছবির Login):** উপরে ছবি (`auth_hero.webp`) — নিচের কিনারা ঢেউ (বাঁয়ে নিচু, ডানে উঁচু), মাঝখানে সাদা "ZamZam One" logo (চূড়ান্ত নাম ও logo, মালিক 2026-12-13; `logo_zamzam_one_white.webp`), ডান কোণে ছোট "বাংলা / English" pill। তারপর মাঝখানে মোটা navy "Welcome back", নিচে ধূসর "Log in to your account", ডানে ঢেউয়ের কিনারায় ছোট 3D জিনিস (`auth_accent.webp`, ছবির পাতার জায়গায়)। হালকা ধূসর field (12dp কোণ, বাঁয়ে ধূসর icon, পাসওয়ার্ডে চোখ), ডানদিকে "Forgot password?", পুরো চওড়া navy pill বোতাম "Log in"। নিচে "Authorized access only…" লেখা আর underline করা "Sign in with an SMS code"। মালিকের 2026-12-09 সিদ্ধান্তে app-এ নিজে account খোলা নেই, তাই ছবির "Signup" লাইন আর "Or sign in with Google / Facebook" বসানো হয়নি।
- **বাকি পেজ (ছবির Register):** SMS code দিয়ে ঢোকা, পাসওয়ার্ড ভুলে গেলে, invite link দিয়ে join — উপরে বাঁয়ে গোল ধূসর back বোতাম, ডানে ভাষার pill; মাঝখানে শিরোনাম + ছোট লেখা, উপরে ডান কোণে একই 3D জিনিস; একই field আর বোতাম; নিচে underline করা "Back to sign in"।
- **রং:** app logo থেকে — navy `#1B3263` (শিরোনাম, বোতাম), আকাশি নীল `#3D7BE0`, field `#F1F3F7`, পাতা সাদা। CEO-র lime বা Investor-এর আকাশ-glass ইচ্ছে করে নেওয়া হয়নি, যাতে sign-in পেজ দেখে কোনো একটা অংশের লুক মনে না হয় — তিন ধরনের user-ই এই পেজ দেখেন। Font Urbanist।
- ছবি দুটোর prompt আর কোথায় রাখতে হবে: `IMAGE-PROMPTS.md` → "Sign-in পেজের দুটো ছবি"। Code: `ui/auth/AuthLook.kt` (`LocalAuthLook`, `AuthFrame(hero = …)`)।

**CEO More (2026-12-11):** উপরে profile কার্ড (ছবি, নাম, পদ), তারপর ধূসর ছোট শিরোনামসহ তিনটা সাদা group কার্ড — Account (Manage profile, Password & security, Notifications), Preferences (Language switch, Companies, View), Other (App version, Sign out) — প্রতিটা সারিতে pastel icon, ডানে মান আর তীর। কোণে চুপচাপ "Switch to Staff view" আগের মতোই।

## ১২. CEO-র line icon, চলন্ত নিচের বার আর More পেজ — মালিকের "More Options" ছবি (মালিক, 2026-12-14)

- **রেফারেন্স:** `references/ceo-more-options-reference.jpg` (বাঁয়ের ফোন)। শুধু Executive Command Center-এর জন্য; Staff, Manager আর Investor আগের মতো।
- **Icon:** ছবির বারের তিনটা icon-এর পরিবার — Hugeicons "stroke rounded" (বিনা মূল্যে, MIT; `ims-app/licenses/Hugeicons-MIT.txt`)। সরু (1.5) গোল কিনারার রেখা, 24-এর grid। CEO-র প্রতিটা পেজের প্রতিটা ছোট icon এই পরিবারের। Code: `ui/components/CeoLook.kt` (`LocalCeoLook`, `ceoIconSet`) আর generated `CeoIcons.kt` — `CeoLine.X` শুধু CEO-র জায়গায়, `CeoIcons.X` ভাগ করা পেজে (CEO-তে line icon, বাকিদের আগের icon)। নতুন icon: `ims-app/tools/ceo-icons.map`-এ এক লাইন, তারপর `node ims-app/tools/gen-ceo-icons.mjs`। হাতে `CeoIcons.kt` বদলানো যাবে না।
- **নিচের বার:** ছবির মতো ফ্রস্টেড tray-এর মধ্যে গোল সাদা বোতাম, active-টা গাঢ় (`Ims.Ink`) গোল, ভেতরে lime icon; বদলালে গাঢ় গোলটা গড়িয়ে নতুন ট্যাবে যায়। রং আমাদের।
- **More পেজ:** ছবির গঠন (বড় শিরোনাম + ডানে দুটো গোল বোতাম, বড় ছবিসহ profile কার্ড ও তথ্যের প্যানেল, ২-কলামের কার্ড), রং আমাদের (সাদা, ink, lime, pastel)। Settings-এর সারিগুলো icon সহ থাকে — দ্বিতীয় ফোনের শুধু-লেখার তালিকা নেওয়া হয়নি।
- CEO-র চারটা 3D টাইল, তাদের ছবি আর hub মালিকের আগের ছবি অনুযায়ী যেমন আছে তেমন (§৯)।

## ১৩. Pop-up, বার্তা আর ছোট উইন্ডো — সব এক লুকে (মালিক, 2026-12-14)

> মালিক: ছোট pop-up বার্তাকেও গুরুত্ব দিয়ে ডিজাইন করতে হবে — শুধু একটা section না, প্রতিটা section-এ (Warehouse, Purchasing, Stock, Investment …)। খুব সহজ, বন্ধুসুলভ, থিম অনুযায়ী সুন্দর।

- **সব উইন্ডো `ImsAlertDialog`** (`ui/components/ImsDialog.kt`): সাদা ৩০dp গোল কার্ড, পালকের মতো হালকা ছায়া, কোণে খুব হালকা lime আভা (investor-এ গোলাপি-কমলা পাপড়ি), ডানে গোল ✕, বড় পরিষ্কার শিরোনাম।
- **উপরের গোল icon (`tone`)** বলে দেয় উইন্ডোটা কী নিয়ে: `Error` লাল, `Danger` (মুছে ফেলা / চিরতরে বাতিল) লাল সতর্কতা, `Info` (ⓘ) নীল, `Success` lime। সাধারণ ফর্মে icon নেই।
- **নিচে দুইটা সমান বড় pill বোতাম** (৫০dp): প্রধান কাজ lime pill (investor-এ কালো pill, সাদা লেখা), বাতিল নরম ধূসর pill, মুছে ফেলার কাজ নরম লাল pill (`TextButton(danger = true)`)। বোতামের লেখায় নিজে রং দেবেন না, pill নিজেই রং ঠিক করে।
- **বিস্তারিত তথ্যের টেবিল (`DetailTable`, মালিক 2026-12-17):** অফিসের Excel sheet-এর মতো — বাঁয়ে হালকা ধূসর লেবেলের কলাম, ডানে মান, সারির মাঝে আর দুই কলামের মাঝে চুলের মতো সরু রেখা, মান সারির মাঝখানে; ফোনের সারিতে ছোট গোল Call (সবুজ-ধূসর) / SMS (নীল) / WhatsApp (WhatsApp-সবুজ) বোতাম। প্রথম ব্যবহার: investor পাতা।
- **অ্যাপের আপডেট (`AppUpdateHost`, মালিক 2026-12-17):** নতুন সংস্করণ এলে একই `ImsAlertDialog` — উপরে গোল download icon (CEO-তে line icon), "আপডেট করুন" / "পরে"; ডাউনলোডের সময় পাতলা গোল bar আর ডানে শতাংশ (CEO / Staff-এ lime, investor-এ কালো)।
- **ছোট বার্তা `AppToast`**: Android-এর ধূসর Toast নয়; নিচের বারের উপরে ভাসমান সাদা pill, বাঁয়ে রঙিন গোল icon (সবুজ টিক, নীল তথ্য, লাল ভুল)। `AppToast.show(...)` / `.info(...)` / `.error(...)`।
- ভুলের বার্তা সবসময় সহজ ভাষায় (`errorText`), কখনো program-এর ভেতরের নাম বা HTML নয়।
- Bottom sheet: সাদা, উপরে ৩২dp গোল, নরম ধূসর হাতল (`ImsSheetShape`, `ImsSheetHandle`)। ক্যালেন্ডারও একই সাদা গোল লুকে।
- **নিয়ম:** screen-এ `androidx.compose.material3.AlertDialog` বা `android.widget.Toast` সরাসরি import করা যাবে না; `import com.zamzamint.ims.ui.components.ImsAlertDialog as AlertDialog` আর `… ImsTextButton as TextButton` ব্যবহার করুন।
- **কোম্পানির লোগো (`CompanyLogo`)**: কোম্পানি বদলানোর জায়গায় নামের অক্ষরের বদলে কোম্পানির নিজের লোগো, ERP থেকে (Companies → Branding and Contact; না থাকলে storefront-এর লোগো, তাও না থাকলে নামের অক্ষর)। সাদা গোল-কোণা বাক্সে।

## ১৪. Stock কার্ড, E-mail-এর কোম্পানি সুইচ ও Gmail বার, Feed-এর "Create post" (মালিক, 2026-12-15)

- **Stock কার্ড** (মালিকের দেওয়া product-card ছবির মতো): সাদা ২৬dp কার্ড; বাঁয়ে ওয়েবসাইটের ছবি (`RemoteImage`, ২০dp গোল কোণা) — ছবি না থাকলে ছবির জায়গাই থাকে না; ডানে নাম, ওয়েবসাইটের short description-এর এক লাইন, রঙিন stock pill (সবুজ "In stock: 40", হলুদ-কমলা "Low stock: 10", লাল "Out of stock"), নিচে বড় দাম আর গোল বোতাম (move, adjust, open — শেষেরটা কালো গোল, lime icon)।
- **E-mail**: উপরে Website সুইচের মতো সাদা কোম্পানি কার্ড (লোগো, নাম, মেইলবক্সের ঠিকানা, নরম "Change" pill → লোগোসহ কোম্পানির তালিকা, unread সংখ্যা, শেষে "All companies")। একই কার্ডে নিচে **New-mail alerts** on/off সুইচ (ⓘ-তে ব্যাখ্যা)। পেজের নিচে Gmail-এর মতো সাদা বার: Inbox (লাল unread ব্যাজ) · Sent · মাঝে উঁচু গোল lime **Compose** · Archive · Trash; বেছে নেওয়া ট্যাবের পেছনে নরম lime pill। Staff-এ একই বার: Inbox · Sent · Compose · SMS।
- **Feed**: নিচে মাঝখানে গোল lime "+" (সাদা বর্ডার, নরম ছায়া)। চাপলে পুরো পেজ "Create post": উপরে ✕ · শিরোনাম · lime "Post" pill; কোম্পানির লোগো ও নাম (চাপলে কোম্পানি বদলানোর sheet) আর Post / News / Link chip; বড় "What's on your mind?" লেখা (ছোট লেখায় বড় অক্ষর, Facebook-এর মতো); ছবির টাইল ✕ সহ; কীবোর্ডের ঠিক উপরে tool সারি — gallery, camera, emoji, bold, italic, list, link, ⓘ। Bold `**…**`, italic `_…_`, তালিকা "• " — লেখার সময় চিহ্ন হালকা ধূসর আর শব্দ সঙ্গে সঙ্গে bold/italic; পড়ার সময় চিহ্ন দেখা যায় না (অ্যাপে `feedText`, ওয়েবসাইটে `FeedPost::bodyHtml()`)।

## ১৫. ক্যালেন্ডার, প্রজেক্ট আপডেট আর লোডিং (মালিক, 2026-12-17)

- **ক্যালেন্ডার** (`platform/DatePicker.kt`, `ui/components/DateFields.kt`): হাতে টাইপ করা কোনো তারিখ নেই। সাদা ৩০dp কার্ড, উপরে-ডানে হালকা lime আভা; উপরে ক্যালেন্ডার ব্যাজ, ছোট শিরোনাম (ফিল্ডের নাম) আর বেছে নেওয়া দিন বড় করে ("17 December 2026"), ডানে ✕। নিচে দ্রুত চিপ: Today, Yesterday, Tomorrow, In a week, In a month — যেগুলো অনুমোদিত শুধু সেগুলো। বেছে নেওয়া দিন lime গোল, আজকের দিন lime বর্ডার, অনুমতি নেই এমন দিন ধূসর। নিচে Cancel (ধূসর পিল) আর Choose (lime পিল)। Investor দিকে একই উইন্ডো কালো accent-এ। ফর্মের ফিল্ড শুধু পড়ার জন্য, ডানে ক্যালেন্ডার আইকন; ঐচ্ছিক তারিখে নিচে "Clear date"। রিপোর্টে শেষ চিপ "Pick dates" → প্রথম দিন, তারপর শেষ দিন; বাছাইয়ের পর চিপে "1 Dec – 17 Dec" দেখায় আর চিপের সারি সেটাকে সামনে আনে।
- **প্রজেক্ট আপডেট** (`ui/pages/ProjectUpdateScreens.kt`): Facebook-এর মতো। উপরে সাদা কার্ডে অক্ষর-অবতার + "What's new on a project?" পিল + ছবির বোতাম; ফিল্টার চিপ (All · Shown · Not shown yet, সংখ্যাসহ)। প্রতিটি আপডেট সাদা ২৪dp পোস্ট কার্ড: প্রজেক্টের অক্ষর-অবতার, প্রজেক্ট, গ্রুপ, সময়, ডানে অবস্থার পিল; শিরোনাম, লেখা (৫ লাইন, তারপর "See more"), ছবির গ্রিড (১/২/৩/৪+ "+N"), নিচে পাতলা দাগ আর View · Publish · Delete। লেখার পেজ পুরো পর্দা: ✕, "Write an update", lime Post পিল; লেখকের নাম আর প্রজেক্ট চিপ (চাপলে নিচ থেকে sheet), "N investors will be told", শিরোনাম, বড় লেখার জায়গা, ছবি, "Show to investors now" সুইচ, নিচে টুলের সারি (gallery, camera, emoji, B, I, list, video, ⓘ)। Delete-এ শিরোনাম লিখতে হয়।
- **লোডিং** (`ui/components/Loading.kt`): খালি পেজে spinner নয় — পেজের আকারের ঝিকমিক করা নরম ধূসর রূপরেখা (সারাংশ কার্ড, তিনটি টাইল, চিপ, সারি), তারপর আসল পেজ ৩২০ms-এ ফুটে ওঠে। পেজ বদলালে হালকা slide + fade (Back উল্টো দিকে); নিচের ট্যাবে slide নেই। শুরুর পর্দায় lime ঘুরন্ত আর্ক আর তিনটি শ্বাস নেওয়া বিন্দু।

