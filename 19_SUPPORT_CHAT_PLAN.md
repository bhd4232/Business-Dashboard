# 19 — Support chat on the website and every dashboard

> **বাংলা সারসংক্ষেপ:** ওয়েবসাইট, Reseller পোর্টাল, IMS (Office + Investor পোর্টাল) আর Trade পোর্টালে একই সাপোর্ট চ্যাট বট থাকবে। কাস্টমার "মানুষের সাথে কথা বলতে চাই" বললে বট কোম্পানির ফোন/WhatsApp নাম্বার দেবে। প্রতিটি ড্যাশবোর্ডের নিজস্ব নলেজ, নিয়ম, নাম্বার ও চ্যাট-লগ থাকবে; এক ড্যাশবোর্ডের তথ্য অন্যটিতে যাবে না, এক কোম্পানির তথ্য অন্য কোম্পানিতে যাবে না।

Status: **all four phases built 2026-11-02 on `feature/support-chat`, not committed** (see `UPDATE_NOTES.md`; open questions in §5 were answered with the defaults listed there). Owner request item 15. Answers from the owner: the bot uses the **existing AI agent** settings (key, model, budget, Practice mode); the hand-over number is a **separate setting per dashboard**.

## 1. Surfaces

"IMS" and "Trade dashboard" exist on `origin/main` only: `ImsOfficePanelProvider` (`/office`), `InvestorPanelProvider` (`/investor`, the IMS investor portal), `TradePortalPanelProvider` (`/trade`). Public guides for them are in `public/ai-guides/` (`ims-office.txt`, `ims-investor.txt`, `trade-portal.txt`).

| Surface key | Where | Who talks | Knowledge |
|---|---|---|---|
| `website` | Blade storefront + Next.js site (`/api/v1/storefront/chat`) | anonymous visitor | company FAQs + knowledge base + product/delivery lookups |
| `reseller` | Reseller portal (`/portal`) | signed-in reseller (guard `customer`) | reseller guide + company extra answers |
| `investor` | Investor portal (IMS) | investor / channel partner | `ims-investor.txt` + extra answers |
| `ims_office` | IMS Office (`/office`) | staff | `ims-office.txt` + extra answers |
| `trade` | Trade portal (`/trade`) | trade staff | `trade-portal.txt` + extra answers |

## 2. Isolation rules (hard)

1. The surface is decided **on the server** from the panel / route, never from client input.
2. Tables `support_chat_threads` and `support_chat_messages` carry `company_id` + `surface`; both use `BelongsToCompany` + `CompanyScope` and go into `MultiCompanyIsolationTest`.
3. A thread is readable only by its owner: website = hashed visitor token; dashboards = the signed-in user id. Every query filters on surface + company + owner.
4. Knowledge is chosen per surface; the bot never receives another surface's guide, FAQ extras or chat history, and never receives order, investor or ledger data. Money, KYC and payout facts are not answered; the bot points to the page.
5. Dashboard chats are **not** put into the sales Inbox (that would show investor/trade chats to CRM staff). Staff read them in a separate **Support chat log**, one permission per surface.

## 3. Behaviour

- Engine `SupportChatService`: (1) human-request words → reply with the surface's phone / WhatsApp (setting per company × surface, fallback to company phone / invoice WhatsApp), mark the thread "asked for a person"; (2) saved answers (website: `CompanyFaq`; all: extra answers); (3) knowledge passages of that surface only; (4) the AI (`AiLlmClient`, company AI key, same budget and **Practice mode** `ai_live`), with the surface's rules in the system prompt; no key or budget blocked → passages only, then the contact numbers.
- Human-request detection reuses the Inbox hand-over word lists (extract them from `AiReplyService` into a shared class so both stay in step).
- Replies in Bangla or English by the user's language. All widget text through `__()` in `lang/en.json` + `lang/bn.json`.

## 4. Phases

1. Core: migrations, models, surface registry, settings service (per company × surface: on/off, greeting, phone, WhatsApp, hours text, extra Q&A), `SupportChatService`, tests incl. cross-surface and cross-company isolation.
2. Website: public API with company API key + visitor token + throttle (`docs/api/storefront-api.md` section), Blade widget in the storefront layout, embed notes for the Next.js repo.
3. Dashboards: one Livewire widget through a panel render hook in the Reseller, Investor, IMS Office and Trade panels.
4. Settings page (one tab per surface) and the Support chat log (filter by surface, "asked for a person").

## 5. Open questions

- Reseller guide text: use the existing reseller guide page content, or write one for the bot?
- Alert staff (push) when a website visitor asks for a person, or the log only?
- Admin ERP panel: out of scope unless the owner asks.
