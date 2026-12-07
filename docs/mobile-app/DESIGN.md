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
