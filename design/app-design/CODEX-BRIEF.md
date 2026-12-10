# Codex brief: 10 app screens in one isometric design

> Written 2026-12-10 for Codex (image generation). The owner reads the images and approves or rejects them.
> **Your job is images only.** Do not change any app code, do not edit other docs, do not commit or push.

## The owner's 4 rules (owner's own words, 2026-12-10, they beat everything else in this file)

1. **Clean.** Lots of empty space, few things per screen, nothing crowded.
2. **Non-technical and beginner friendly.** Every function stays exactly as the app works today (same jobs, same steps, same data). **Only the design changes**: do not invent new features, and do not drop existing ones. But the way it looks and reads must be so simple that a beginner who has never used a business app can use it.
3. **Modern and professional**, at the level of the owner's sample `references/isometric-sample-01.webp`: polished, premium, calm. Not playful, not cartoonish, not old-fashioned.
4. **Understandable at a glance.** A person looks at the screen and immediately knows **what is happening and what they have to do**. If a screen needs explaining, it is wrong.

## 0. Read this first: the two problems we are fixing

The app is **ZamZam International**, an Android app. The person using it is the **owner/CEO**: a busy B2B wholesale seller who is **not technical**. He opens the app many times a day for a few seconds. He wants to know what is happening and finish small jobs (approve money, check an import) with as little effort as possible. Every extra tap or confusing word costs him time.

1. **The isometric look is not a real isometric design.** Today only the Home page has 3D pictures: four separate 3D icons on white octagon tiles (`docs/mobile-app/references/final-ceo-home-lime.webp`). A real isometric design looks like the owner's sample `references/isometric-sample-01.webp`: **one connected isometric miniature world**, and the UI is frosted glass cards **floating over that world**, with thin lines that pin a card to the thing it talks about.
2. **Only Home looks good; the inner pages fall back to technical, old-fashioned lists.** Look at the current screenshots listed in each page file (`ims-app-testing/reports/shots/2026-12-10-ceo/`): white list rows, grey explanation paragraphs, codes like `PO-2026-041` as titles, words like "Settlement" and "Payout batch". The owner does not want that anywhere.

**The fix:** every one of the 10 screens is part of the same isometric world. Home shows the whole world. Each inner page zooms into **its own part** of the same world (same camera angle, same materials, same light) and puts its few important numbers on floating glass cards. Below the scene, the page is a short, calm list of glass cards with plain words and one clear action.

If a viewer puts all 10 images side by side, they must look like **one app made by one designer on one day**.

## 1. Files to read before you generate anything

| File | Why |
|---|---|
| `design/app-design/references/` (**every image in this folder**) | The owner's isometric samples. `isometric-sample-01.webp` is the main one. The owner may add more (`isometric-sample-02…`); use them all. Copy the **style**, never the content, names or logo ("Nexora", "Jeddah", "Tracking ID" are not ours). |
| `docs/mobile-app/references/final-ceo-home-lime.webp` | Our current Home and our brand colours (lime + charcoal). The 4 areas (Investment, Warehouse, Website, Office) stay. |
| `docs/mobile-app/references/cohesive-flow-samples/07-soft-lime-bento-minimalist.jpg` and `08-soft-lime-top-glow-minimalist.jpg` | The approved soft, calm card style: airy, white cards, pastel icon circles, floating glass bottom bar, **no heavy black blocks**. |
| `docs/mobile-app/references/warehouse-journey-approved.jpg` | The approved import-journey idea (the owner liked it). Page 08 grows from it. |
| `design/app-design/pages/01-…` to `10-…` | One file per screen: what it is for, what is on it (exact text and numbers), and the old screenshot to look at. |

## 2. The world: "ZamZam City"

One small isometric business campus. Every page shows a part of it.

| District | Used on | What is in it |
|---|---|---|
| **Vault Bank** (Investment) | Home, 04, 05, 06 | A small white bank building with a big round vault door (slightly open, soft lime glow inside), neat coin stacks, a little plaza. Projects are small "shop/plot" buildings around it, each with a glowing ring on the ground. |
| **Harbour & Warehouse** (Warehouse / imports) | Home, 07, 08 | A sea edge with one container ship, two port cranes, stacked containers, a road with small trucks, and two warehouse sheds with roller doors. A dashed sea route leaves the map edge (towards China). |
| **Storefront Plaza** (Website) | Home only | Two shop buildings side by side with striped awnings (wholesale shop and retail shop), a small delivery van. |
| **Office Tower** (Office / approvals) | Home, 02, 03, 10 | A low glass office with desks inside, a rooftop, a small "inbox" tray on the roof with paper cards waiting. |
| **Post House** (Mailbox) | Home, 09 | A small post office with a round mailbox, envelopes on a short conveyor. |

Roads connect all districts. Little trucks, containers and paper cards move along them (that is how money and goods "flow"). **No people, no faces, no text or logos on the buildings.**

### Render style of the world (copy from the owner's sample)

- **True isometric** (about 30°, 2:1), **the same camera angle on every page**. Inner pages are the same angle, just closer.
- **Soft clay / matte plastic render**, rounded edges, soft daylight from the top-left, gentle ambient occlusion, very soft long shadows.
- World colours: **white and pale cool grey-blue** (around `#EEF2F6`, `#DCE3EB`, shadows `#C9D3DE`), like the sample. Calm and quiet. The world is mostly monochrome.
- **One accent colour shows what is alive:** lime `#B8F23A` (glowing windows, the cargo on moving trucks, the active route line, the vault glow, a pin dot). Amber `#F2B600` only for "waiting". Red `#E5484D` only for "late / problem". Nothing else is coloured.
- The world fades softly into the page background at its edges (light fog), so cards can float on top.

## 3. The UI layer (same on every screen)

- **Frame:** show **one modern phone, straight-on, centred, on a very soft light background**, exactly like the framing of `final-ceo-home-lime.webp`. Portrait image, the tallest portrait size your tool supports (for example 1024×1536). No hands, no desk, no tilted phone.
- **Font:** Plus Jakarta Sans (or the closest clean geometric sans). Big, bold numbers; small grey labels. Text colour charcoal `#111311`; labels `#5E625C`.
- **Glass cards:** white at about 75–85 % opacity with background blur, 24–28 px rounded corners, a 1 px bright white rim, a very soft wide shadow. They float over the world.
- **Pin lines:** a thin charcoal line from a floating card down to a small lime dot on the object it describes (like the sample's "Active Shipments" card pointing at the conveyor). Max 3 pinned cards per scene.
- **Icons:** thin line icons (1.5 px), inside soft pastel circles (lime, mint, sky, lavender, peach). Never thick filled Material icons.
- **Status pills:** small round pills with a coloured dot and a word: "On time" (lime), "Waiting" (amber), "Late" (red). **Never colour alone; always a word.**
- **Buttons:** the one main action is a **lime pill with charcoal text** (or a slim charcoal pill with lime text). Secondary actions are white pills. **No big black slabs or black banners** (the owner rejected them).
- **Bottom bar** (Home and tab pages): a floating frosted-glass capsule with 4 equal tabs, **Home · Approvals · Notifications · More (the same 4 tabs as today)**. Only the active tab has a soft dark pill with a lime icon. It must never cover content: leave space above it.
- **Inner (non-tab) pages:** a round glass back button on the left, the page title in the middle (1–3 plain words), at most one round glass icon button on the right. No bottom bar; if the page has a main action, it sits in a floating lime pill at the bottom with free space above it.
- Money: `৳` with short lakh/crore on big cards (`৳6.2 Cr`, `৳45.2 L`), full figure only in details (`৳45,20,000`).

## 4. The page recipe (every screen follows it, in this order)

1. **Header** – one short title, at most one icon on each side.
2. **Scene** (top 35–45 % of the screen) – this page's part of ZamZam City, with 1–3 pinned glass cards showing the page's key numbers.
3. **"Needs you" card** – the single most important thing to do now, in one sentence, with **one** action pill. If nothing is waiting: a calm "All clear" card with a small lime check.
4. **Short list** – 3 to 5 glass cards. Each card: pastel icon · plain title · one short status line · on the right a status pill or amount · chevron.
5. **Bottom bar** (tab pages) or **floating action pill** (inner pages).

That is all. **Not allowed on any screen:** grey paragraphs of instructions (help hides behind a small ⓘ), forms, tables with more than 3 columns, codes as main titles, more than 6 things in a list, more than one main button, dense small text.

## 5. Words: plain, not technical

Use these words in the images (English; the app also has Bangla, but image models misspell Bangla, so **write all on-screen text in English**, short and spelled correctly).

| Do not write | Write |
|---|---|
| Capital at work | Money working now |
| Settlement / Draft settlement | Final profit share |
| Payout batch | Send profit |
| Profit proposal | Profit to approve |
| KYC review | ID check |
| Money to confirm (investments waiting) | Money arrived? |
| Investor request | Investor asks |
| In transit / At port | On the way / At the port |
| Landed cost | Total cost in BD |
| PI / CI / PL | Papers |
| PO-2026-041 (as a title) | Machines from Ningbo (code small and grey under it) |
| Open LC | Bank LC open |

## 6. One sample data set (use the SAME numbers on all 10 screens)

The current app shows different totals on different screens and the owner noticed. In the mockups every number must match this table. These are example numbers for the pictures only.

| What | Value |
|---|---|
| Money working now (all investment) | ৳6.2 Cr · Total ever invested ৳8.5 Cr |
| Money received this month | ৳15 L |
| Profit sent this month | ৳12 L |
| Profit due within 7 days | ৳8 L · 4 investors |
| Investors | 48 · Running groups 2 · Running projects 2 |
| Waiting for you (approvals) | **8** = Money arrived? 2 · ID check 1 · Profit to approve 2 · Investor asks 1 · Support 2 |
| Imports on the way | 4 · ৳1.18 Cr in imports |
| Import 1 | "Machines from Ningbo" · PO-2026-041 · Noor Solar · At the port, Chattogram · free days 3 of 4 used · **Waiting** · ৳45.2 L · step 4 of 8 |
| Import 2 | "Solar parts from Shenzhen" · PO-2026-042 · Noor Solar · On the ship · arrives 14 Dec · **On time** · ৳21.8 L · step 3 of 8 |
| Import 3 | "Textile parts from Guangzhou" · PO-2026-043 · Tasnim Net Industry · Truck to warehouse · **On time** · ৳33 L · step 6 of 8 |
| Import 4 | "Gift items from Yiwu" · PO-2026-044 · ZamZam International · Factory pickup · **Late 5 days** · ৳18 L · step 2 of 8 |
| Bank LC open | 2 |
| In stock | 142 products |
| Websites | 2 online (wholesale zamzamint.com, retail zamzamgadgetbd.com) · 37 orders today |
| Unread mail | 5 |
| Business health | **1 thing needs you** (Imports: 1 late). Investment, Stock, Approvals: OK |
| Companies | Noor Solar · Tasnim Net Industry · ZamZam International · ZamZam Gadget |
| Investor names for examples | Rahim Uddin, Karim Ahmed, Nusrat Jahan, Faruk Hossain |
| Groups / projects | G1 "Solar Import Group" (running, ৳1.8 Cr) · P-001 "Solar panel import" (running, ৳40 L, 6 investors, 52 days left) |

## 7. What to make

1. Read section 1's files. Look at every image in `design/app-design/references/`.
2. Generate **01-home first**. Check it against the checklist in section 8. Regenerate until it passes. It sets the style.
3. Generate 02 to 10 **in the same session**, each time saying "same world, same camera angle, same style as 01-home". Use 01-home as an image reference for each.
4. Also make **01-home-variant-orange.png**: the same Home, but with the owner's sample palette (orange `#FF6A1A` accent instead of lime) so the owner can compare the two accents. Only this one image gets the orange variant.
5. Save everything in `design/app-design/output/` with exactly these names:
   `01-home.png`, `01-home-variant-orange.png`, `02-approvals.png`, `03-money-arrived.png`, `04-investment.png`, `05-project.png`, `06-profit-sharing.png`, `07-warehouse.png`, `08-import-journey.png`, `09-mailbox.png`, `10-notifications.png`.
   If your tool saves images somewhere else, copy them here.
6. Make `design/app-design/output/index.html`: a simple page that shows all 11 images in a grid with the page name under each, so the owner can open one file and see everything side by side.
7. Write `design/app-design/output/NOTES.md`: which images you made, how many tries each took, and anything you could not follow (be honest; for example "Bangla not used", "pin line missing on 07").

## 8. Checklist (check every image before saving it)

- [ ] It is clearly the same isometric world, same camera angle and same materials as 01-home.
- [ ] The scene is a real connected isometric world, not separate icons on tiles.
- [ ] A 5-second look answers: what is happening, and what needs me now? A beginner would know what to tap.
- [ ] Clean: lots of space, nothing crowded. Modern and professional like the owner's sample.
- [ ] Every action shown is one the page file lists (today's functions). Nothing new invented, nothing listed left out.
- [ ] Exactly one main action pill. No black slabs or black banners.
- [ ] No grey instruction paragraphs, no forms, no codes as titles, no jargon from section 5's left column.
- [ ] Numbers match section 6 exactly.
- [ ] All text is readable English with no spelling mistakes and no invented gibberish letters.
- [ ] Nothing from the sample's content (Nexora, Jeddah, Istanbul, New York, Tracking ID) appears.
- [ ] The bottom bar or floating pill does not cover content.
- [ ] Status always has a word next to its colour.

## 9. After these 10 (for later agents who build the remaining pages)

These 10 screens are the **templates**. Every other page of the CEO side must copy one of them, never fall back to a plain list:

| Template | Copy it for |
|---|---|
| 02 Approvals (queue) | Profit to approve, ID check list, Investor asks, Support messages, New applications |
| 03 Money arrived? (one decision) | ID check detail, one profit to approve, one investor ask, capital return to pay |
| 04 Investment (district overview) | All companies, Website |
| 05 Project (one thing in detail) | Group detail, Investor detail, LC file detail |
| 06 Profit sharing (steps as a flow) | Final profit share, Send profit, Capital returns |
| 07 Warehouse (district + list) | Imports list, Shipments, Stock, Suppliers, LC files |
| 08 Import journey (timeline) | Any step-by-step process |
| 09 Mailbox | Feed, Investor invites, Project updates |
| 10 Notifications | More, Profile, Settings, any simple list of messages |
| Forms (new purchase, new LC, add investor) | A bottom sheet with **one question per step**, a big "Next" pill, over the dimmed scene of its district |
