# IMS App — 3D Illustration Prompts

> যেকোনো image model-এ (যেমন GPT image) দেওয়ার জন্য। প্রতিটা ছবির জন্য: **নিচের "Common style" অংশ + ওই ছবির "Subject"** একসাথে কপি করে দিন।
> রেফারেন্স হিসেবে `references/final-ceo-home-lime.webp` ছবিটাও সাথে দিলে রং আর লুক আরও মিলবে।

## কোথায় রাখবেন

1. Generate করা আসল ফাইলগুলো (PNG, যত বড়ই হোক) রাখুন এই ফোল্ডারে:
   **`docs/mobile-app/illustrations/source/`**
   নিচের টেবিলের **ঠিক ফাইলের নাম** দিন (যেমন `ill_investment_safe.png`)।
2. তারপর আমাকে বলুন। আমি প্রতিটাকে 512×512 **WebP** বানিয়ে (প্রতিটা ~৩০–৬০ KB) app-এ বসাব:
   `ims-app/app/src/main/res/drawable-nodpi/`
3. PNG কখনো সরাসরি app-এ যাবে না, তাই app ভারী হবে না। ১৪টা ছবি মিলিয়ে মোট ১ MB-এর কম।

## Common style (প্রতিটা prompt-এর শুরুতে দিন)

```
Premium 3D isometric icon illustration for a modern fintech mobile app.
Soft clay/plastic render with subtle glossy highlights, smooth rounded edges,
studio soft lighting from the top-left, gentle soft shadow under the object.
Color palette: charcoal / near-black (#111311) and cool metallic grey as the main body,
bright lime green (#B8F23A) as the ONLY accent color (glowing lime edges, lime screen,
lime trim), small touches of white. Optional warm gold only for coins.
Single object, centered, 3/4 isometric view, fills about 80% of the frame.
TRANSPARENT background (PNG with alpha), no floor, no backdrop, no text, no letters,
no numbers, no logos, no watermark. Square 1024x1024.
Clean, minimal, high-end, consistent style for a set of app icons.
```

## ছবির তালিকা

| # | ফাইলের নাম | কোথায় ব্যবহার | Subject (common style-এর পরে দিন) |
|---|---|---|---|
| 1 | `ill_investment_safe.png` | CEO Home → Investment tile | `Subject: a sturdy metal bank safe / vault with a round spoked dial on the door, a glowing lime light strip around the door edge, a small lime-gold handle.` |
| 2 | `ill_warehouse.png` | CEO Home → Warehouse tile | `Subject: a modern dark-grey warehouse building with a sloped roof, an open loading door showing cardboard boxes inside, glowing lime windows, and a small delivery truck with a lime cargo box parked beside it.` |
| 3 | `ill_website_store.png` | CEO Home → Website tile | `Subject: a desktop computer monitor showing an online shop: a lime-and-white striped awning on top of the screen, a white sneaker on a lime screen, a small mouse cursor arrow.` |
| 4 | `ill_office_room.png` | CEO Home → Office tile | `Subject: a small open glass-walled office cube with warm lime ceiling lights, a white desk, a black office chair, a computer monitor and two small green potted plants.` |
| 5 | `ill_investors_people.png` | Investment Center → ইনভেস্টর তালিকা | `Subject: a group of three stylized faceless business people (one in front in a dark suit with a lime tie, two behind), friendly, simple rounded shapes.` |
| 6 | `ill_profit_coins.png` | Investment Center → লাভ বণ্টন; Investor → লাভের হিসাব | `Subject: stacks of gold coins on a dark tray with one large coin in front showing the Bangladeshi Taka sign ৳ embossed, a lime upward arrow rising behind the stacks.` |
| 7 | `ill_documents.png` | ডকুমেন্ট ও চুক্তি (দুই অংশেই) | `Subject: a dark folder with a white contract paper sticking out, a signature line on the paper, and a round lime check-mark badge on the corner.` |
| 8 | `ill_approvals.png` | Office → অনুমোদন / To-do | `Subject: a dark clipboard with a white checklist; three lime check-marks on the list; a small lime pen leaning on it.` |
| 9 | `ill_investor_vault.png` | Investor Home বড় কার্ড | `Subject: a dark wallet with lime cards peeking out leaning against a small metal safe, a few gold coins in front, and short lime bar-chart columns with a rising lime arrow behind.` |
| 10 | `ill_my_projects.png` | Investor → আমার প্রজেক্ট | `Subject: a small modern shop building with a lime-and-white striped awning, warm glowing windows, dark grey walls.` |
| 11 | `ill_statement.png` | Investor → স্টেটমেন্ট | `Subject: a white paper statement sheet with lime chart lines and a dark calendar card beside it.` |
| 12 | `ill_notifications.png` | Notifications খালি থাকলে | `Subject: a dark rounded notification bell with a small glowing lime dot on top-right.` |
| 13 | `ill_login_hero.png` | Login / Register screen-এর উপরে | `Subject: a glowing round command button (white top, lime glowing ring around it) with a small lime crown floating above it.` |
| 14 | `ill_empty_box.png` | কোনো তালিকা খালি থাকলে | `Subject: an open empty dark cardboard box with a soft lime glow coming from inside.` |

## খেয়াল রাখবেন

- **Background অবশ্যই transparent।** Model সাদা background দিলে আবার চেয়ে নিন: "transparent background PNG"।
- ছবিতে কোনো লেখা, সংখ্যা বা লোগো থাকবে না। লেখা app নিজে বসায়, যাতে বাংলা/English দুটোতেই ঠিক থাকে।
- **সব ছবি একই সেশনে বানালে স্টাইল মিলবে।** প্রথম ছবি পছন্দ হলে বাকিগুলোয় লিখুন: "same style as the previous image"।
- কোনো আসল মানুষের ছবি, ব্র্যান্ডের লোগো বা ট্রেডমার্ক থাকবে না।

## CEO Home-এর চারটা টাইলের নতুন ছবি — মালিকের চূড়ান্ত ছবির মতো (2026-12-10)

মালিকের ছবি `references/ceo-four-tiles-final.png`-এ চারটা 3D ছবি **হালকা রুপালি / ধূসর** (এখনকার ছবিগুলো কালো)। Layout, টাইল, pill, আইকন code-এ ছবির মতো করা হয়েছে (পাশাপাশি তুলনা: `references/ceo-four-tiles-compare-2026-12-10.png`); শুধু এই চারটা ছবি বদলানো বাকি। নিচের style + subject দিয়ে বানিয়ে **একই নামে** `illustrations/source/`-এ রাখুন, তারপর আমাকে বলুন — 512×512 WebP বানিয়ে বসাব; code বদলাতে হবে না। Model-কে `ceo-four-tiles-final.png`-টাও reference হিসেবে দিন।

```
Premium 3D render, soft studio light from the top-left, gentle soft shadow under the object.
Light, clean look: brushed silver / light cool-grey metal and white as the main colours,
bright lime green (#B8F23A) as the only accent (glowing lime edges, lime screen, lime truck box).
Single object, centered, 3/4 view, fills about 85% of the frame.
TRANSPARENT background (PNG with alpha), no floor, no text, no numbers, no logos. Square 1024x1024.
```

| ফাইল | Subject |
|---|---|
| `ill_investment_safe.png` | `Subject: a brushed-silver metal bank safe, rounded edges, a round silver spoked dial with a small lime-gold centre, a short gold handle, a thin glowing lime light strip around the door edge.` |
| `ill_warehouse.png` | `Subject: a dark slate-grey warehouse with a sloped metal roof, an open loading door with warm light and cardboard boxes inside, a glowing lime window strip on the front, warm lit windows on the side, and a small white delivery truck with a bright lime cargo box parked beside it. Wider than tall.` |
| `ill_website_store.png` | `Subject: a silver desktop monitor on a silver stand showing a lime online-shop screen: a lime-and-white striped awning on top, a white sneaker, two short white text lines, a small mouse cursor arrow.` |
| `ill_office_room.png` | `Subject: a bright open white office cube seen from a 3/4 angle with two glass walls, a warm ceiling light, a white desk with a computer monitor and a small lime desk light, a black office chair, and two green potted plants.` |

## Warehouse Center doors (মালিক, 2026-12-11)

যতদিন এই দুটো ফাইল app-এ না আসে, Stock-এ `ill_warehouse` আর Purchasing-এ `ill_documents` দেখায়। ফাইল এলে নিজে থেকেই নতুনটা দেখাবে।

| ফাইল | Subject |
|---|---|
| `ill_stock.png` | `Subject: a neat stack of three closed cardboard boxes on a dark wooden pallet, a lime tape strip across each box, a small dark shelf behind with lime edge light, and a round lime check badge on the front box.` |
| `ill_purchasing.png` | `Subject: a dark shopping cart carrying two cardboard boxes, a small white paper invoice tag with a lime stripe hanging from the handle, and a tiny dark cargo ship with a lime hull line beside the cart wheels.` |

## Sign-in পেজের দুটো ছবি — মালিকের Login / Register ছবির মতো (মালিক, 2026-12-13)

মালিকের ছবিতে উপরে সবুজ পাতার ছবি আর পাশে একটা 3D পাতা ছিল। আমাদের app-এ এই দুটোর জায়গায় **app logo-র রং** (গাঢ় navy `#1B3263` + আকাশি নীল `#3D7BE0`) দিয়ে নিজেদের ছবি বসবে। রং কোনো একটা অংশের (CEO-র lime, Investor-এর আকাশ-glass) দিকে ঝুঁকবে না, কারণ এই পেজ তিন ধরনের user-ই দেখেন।

**2026-12-13: দুটো ছবিই এসে গেছে ও app-এ বসানো হয়েছে** (বন্দরের ছবি আর নীল globe + navy তীর; source PNG `illustrations/source/`-এ)। কোন ছবি কোথায়: `auth_hero` শুধু Log in পেজের উপরে; `auth_accent` (globe) সব sign-in পেজে — Log in, SMS code, পাসওয়ার্ড ভুলে গেলে, invite join। পরে বদলাতে চাইলে একই নামে নতুন ফাইল দিলেই হবে, code বদলাতে হয় না।

**ছবি কীভাবে আসবে (মালিক, 2026-12-13):** ছবি বানায় মালিকের নিজের কম্পিউটারের AI agent, যে এই code base দেখে না। তাই নিচের prompt দুটো একা একাই পূর্ণ। মালিক বানানো PNG দুটো হাতে upload করেন:

1. GitHub-এ এই branch-এর `docs/mobile-app/illustrations/source/` ফোল্ডারে **ঠিক এই নামে**: `auth_hero.png` আর `auth_accent.png` (অথবা chat-এ পাঠান)।
2. তারপর Claude-কে বলেন। Claude সেগুলো WebP বানিয়ে **একই নামে এই দুটো সাময়িক ফাইলের ওপরে বসায়**:
   - `ims-app/app/src/main/res/drawable-nodpi/auth_hero.webp` — 1080×900, quality ~80, 150 KB-এর কম।
   - `ims-app/app/src/main/res/drawable-nodpi/auth_accent.webp` — 512×512, transparent রেখে, 60 KB-এর কম।
3. Kotlin code বদলাতে হয় না (`ui/auth/AuthLook.kt` এই নামগুলোই পড়ে)।

### ১. `auth_hero.png` — Log in পেজের উপরের ছবি (পাতার ছবির জায়গায়)

ছবির নিচের অংশ app নিজে ঢেউ আকারে কাটে, আর **মাঝখানে app logo বসে** — তাই মাঝখানটা শান্ত রাখতে হবে।

```
Premium moody photograph for the top of a mobile app login screen.
Close-up, softly out-of-focus view of a modern container port at blue hour:
stacked shipping containers and a crane silhouette, shallow depth of field,
gentle bokeh lights. Colour grade: deep navy blue (#1B3263) in the shadows,
cool sky blue (#3D7BE0) highlights, a little soft white mist. Monochrome blue
palette only — no orange, no green, no red, no lime.
The centre of the frame is calm and darker (a logo will sit on it);
details stay towards the edges. Dark and rich, like the green leaf photo in a
nature login screen, but in navy and sky blue.
No people, no text, no letters, no numbers, no logos, no brand names on the
containers, no watermark. Landscape 1536x1280 (6:5), photo-realistic, high detail.
```

অন্য পছন্দ (port না চাইলে): `Subject: soft macro photograph of flowing translucent navy-and-sky-blue frosted glass waves with gentle light refractions, dark navy centre, same colour rules as above.`

### ২. `auth_accent.png` — শিরোনামের পাশের ছোট 3D জিনিস (3D পাতার জায়গায়)

Log in-এ "Welcome back"-এর ডানে ঢেউয়ের কিনারায়, আর অন্য পেজে (SMS code, পাসওয়ার্ড ভুলে গেলে, invite join) শিরোনামের উপরে ডান কোণে ছোট করে (64–76dp) বসে, একটু হেলানো।

```
Premium 3D render of a small decorative object for a mobile app login screen.
Subject: a small glossy frosted-glass globe in sky blue (#3D7BE0) with thin
white latitude/longitude lines, and a deep navy (#1B3263) curved arrow
orbiting around it and pointing up-right (like a growth arrow).
Soft studio light from the top-left, glossy highlights, gentle soft shadow
under the object only. Clean, minimal, high-end; same colours as a sky-blue
glass app icon with a navy "ZM" mark.
Single object, centered, 3/4 view, fills about 80% of the frame.
TRANSPARENT background (PNG with alpha), no floor, no backdrop, no text,
no letters, no numbers, no logos, no watermark. Square 1024x1024.
```

পুরনো `ill_login_hero.png` (#13) prompt আর ব্যবহার হয় না; `auth_backdrop.webp` (2026-12-11-এর ঝাপসা ছবি) app থেকে সরানো হয়েছে।
