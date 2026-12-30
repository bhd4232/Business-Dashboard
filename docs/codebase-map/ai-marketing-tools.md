# AI & Marketing Tools
> Last checked: 2026-12-29, branch `claude/zealous-franklin-fdl70r` (AI tools update: image and video adapters, review gate, connection test, daily model check, usage log and monthly budget, background landing page and ad ideas, Content Creation and writing style, weekly ad review and draft pictures)
> Last checked: 2026-12-29, branch `claude/festive-babbage-3yeqwo` (redesign pages 98–109: page headings with ⓘ, Bangla numbers on the cards, `tests/Feature/MarketingPhoneTest.php`)
> Last checked: 2026-11-22, branch `feature/erp-pages-pilot` (Offers list/form/Trash use compact cards and phone cards; no pricing, collection/Next.js, AI, schedule or permission change)
> Last checked: 2026-11-06, branch `claude/upbeat-franklin-hy6fhr` (T7a: Meta ad accounts are soft-deleted); before it: 2026-11-01 (offers: soft deletes and Trash, T3); before it: 2026-10-20, commit 0e5316d

## What it does
The AI & Marketing Tools module provides a suite of generative AI and digital advertising capabilities designed for e-commerce growth. It features a unified Tool Menu accessing AI image and video generation engines across multiple third-party providers (Google Imagen, OpenAI DALL-E, Stability AI, OpenRouter, and custom endpoints) with mandatory content governance and approval workflows. It includes a prompt enhancement engine that enriches ad prompts with industry-specific e-commerce guides. For performance marketing, it integrates with the Meta Marketing API, featuring a live Meta Ads dashboard, automated campaign creation, an AI ad copy assistant, and audience synchronization. Additionally, it automates high-converting combo offer landing page generation with structured block content and promotional pricing.

## Where to start
- `app/Filament/Pages/ToolMenu.php` — Central launcher page organizing all generative AI tools and marketing utilities.
- `app/Services/ImageGeneration/ImageGenerationClient.php` — Core client managing image generation requests, provider dispatching, and error handling.
- `app/Services/VideoGeneration/VideoGenerationClient.php` — Asynchronous video synthesis client handling rendering submissions and polling.
- `app/Services/ImageGeneration/ImageGovernanceService.php` — Content moderation service enforcing brand safety, logging prompts, and managing review states.
- `app/Services/MetaMarketingApiClient.php` — Low-level HTTP client interfacing with Meta's Graph Marketing API for ads management.
- `app/Services/MetaAdsAiAssistantService.php` — Conversational assistant drafting Meta ad campaigns, target audiences, and ad copies.
- `app/Services/OfferLandingPageAiGenerator.php` — Generative engine building multi-section e-commerce landing pages from product specs.
- `app/Filament/Pages/ImageGeneration.php` — Filament interactive studio for generating and editing product promotional imagery.

## Files

### Models
| Path | What it does |
| --- | --- |
| `app/Models/AiContentDraft.php` | One AI-written post, description, ad text or SMS a person edits and approves (soft-deleted). |
| `app/Models/GeneratedImage.php` | Metadata record for synthesized images tracking prompt, provider, disk path, and governance status. |
| `app/Models/GeneratedVideo.php` | Metadata record for synthesized video assets tracking rendering status and Drive export links. |
| `app/Models/MetaAdAccount.php` | Connected Facebook/Meta ad accounts with currency, spending limits, and access tokens. |
| `app/Models/MetaAdCampaign.php` | Synced Meta ad campaigns tracking objective, daily budget, and delivery status. |
| `app/Models/MetaAdSet.php` | Synced Meta ad sets tracking audience targeting parameters, bid strategy, and optimization goals. |
| `app/Models/MetaAd.php` | Synced Meta ad creative records tracking spend, impressions, clicks, and ROAS. |
| `app/Models/MetaAdProposal.php` | AI-drafted ad campaign proposals awaiting staff approval before publishing to Meta. |
| `app/Models/Offer.php` | Promotional combo offers and marketing landing page configurations. |
| `app/Models/OfferItem.php` | Product and variant line items bundled inside a promotional combo offer. |

### Image & Video Generation Services
| Path | What it does |
| --- | --- |
| `app/Services/ImageGeneration/ImageGenerationClient.php` | Orchestrates image generation through resolved provider drivers. |
| `app/Services/ImageGeneration/ImageProviderResolver.php` | Factory resolving the adapter (OpenAI GPT Image, Google Gemini "Nano Banana" via the Interactions API, OpenRouter, Custom; Stability is switched off) and which operations a profile's model supports. |
| `app/Services/ImageGeneration/ImageProviderSettingsService.php` | Manages encrypted API credentials, model names, and resolution limits. |
| `app/Services/ImageGeneration/ImageGovernanceService.php` | Evaluates prompt safety, logs usage, and manages staff review status (`approved`, `flagged`). |
| `app/Services/ImageGeneration/GeneratedImageAttacher.php` | Attaches approved generated images to catalog products or storefront slides. |
| `app/Services/VideoGeneration/VideoGenerationClient.php` | Dispatches video synthesis requests and checks asynchronous task status. |
| `app/Services/VideoGeneration/VideoProviderResolver.php` | Resolves video adapters: Google Gemini Omni (Interactions API, `GoogleVideoProvider`), custom async endpoint; Stability is switched off. |
| `app/Services/VideoGeneration/VideoProviderSettingsService.php` | Video provider profiles with encrypted keys; switched-off formats (`RETIRED_FORMATS`) are kept but never used. |
| `app/Services/VideoGeneration/VideoGovernanceService.php` | Reviews synthesized video clips before permitting attachment to products. |
| `app/Services/VideoGeneration/GeneratedVideoAttacher.php` | Associates generated video files with products and storefront showcases. |
| `app/Services/VideoGeneration/VideoDriveExporter.php` | Exports heavy video files to Google Drive storage to conserve server disk space. |
| `app/Jobs/Concerns/KeepsRequesterLocale.php` | The image, video and Drive jobs write messages in the requester's language. |
| `app/Support/UnclearedAiMedia.php` | Output files still waiting for, or refused by, a reviewer; pickers and video starting images leave them out. |

### Content Creation and writing style
| Path | What it does |
| --- | --- |
| `app/Services/Ai/ContentWriter.php` | Writes content drafts from a product's real details and the person's notes. |
| `app/Services/Ai/AiWritingStyle.php` | Shop-wide language and brand voice for AI marketing text (`ai_tools.writing_style`). |
| `app/Services/Ai/ProductImageDrafter.php` | Queues one AI picture of a product under the allowance, budget and review rules; attaches nothing. |
| `app/Filament/Resources/AiContentDrafts/AiContentDraftResource.php` | AI Tools → Content Creation: write, approve, make a picture, create a paused ad; Trash page `Pages/TrashedAiContentDrafts.php`. |

### Connection checks
| Path | What it does |
| --- | --- |
| `app/Services/Ai/AiConnectionCheck.php` | Tries one AI connection (text, voice) or asks a provider about an image/video model for free. |
| `app/Services/Ai/AiModelCheck.php` | Every switched-on AI connection of a company, and what is wrong with it. |
| `app/Filament/Support/AiTestAction.php` | The "Test" button beside AI key fields. |

### Usage log and monthly budget
| Path | What it does |
| --- | --- |
| `app/Services/Ai/AiUsage.php` | Records every AI call (`ai_usage_logs`) and stops it when the month's budget is used up and blocking is on. |
| `app/Services/Ai/AiBudget.php` | Per-company monthly budget and default token prices (`ai_tools.budget`), cost estimates, 80% / 100% warnings. |
| `app/Services/Ai/AiBudgetExceeded.php` | Thrown before a call the budget stops. |
| `app/Models/AiUsageLog.php` | One logged call; pruned after 13 months. |
| `app/Filament/Pages/AiUsage.php` | Reports → AI usage: this month (`AiUsageOverview` widget), the calls, the budget action (Super Admin). |

### Prompt Enhancement & Creative Services
| Path | What it does |
| --- | --- |
| `app/Services/PromptEnhancement/PromptEnhancementService.php` | Enriches basic user prompts with professional photography and e-commerce directives. |
| `app/Services/PromptEnhancement/PromptEnhancerConfigService.php` | Manages prompt enhancer temperature, system prompts, and model selection. |
| `app/Services/PromptEnhancement/PromptGuideRepository.php` | Loads category-specific prompt guides from `config/prompt_guides.php`. |
| `app/Services/AdCreative/TextRenderingCapability.php` | Checks whether active diffusion models support legible on-image text rendering. |

### Meta Ads & Landing Page Services
| Path | What it does |
| --- | --- |
| `app/Services/MetaMarketingApiClient.php` | Low-level client executing Meta Graph API calls for campaigns and audiences. |
| `app/Services/MetaAdsSyncService.php` | Synchronizes active campaigns, ad sets, and spend telemetry from Meta. |
| `app/Services/MetaAdsCreationService.php` | Publishes approved AI ad proposals to Meta as live draft campaigns. |
| `app/Services/MetaAdsAiAssistantService.php` | Conversational LLM generating marketing angles, targeting interests, and headlines. |
| `app/Services/MetaAudienceSyncService.php` | Pushes high-value customer phone numbers and emails to Meta Custom Audiences. |
| `app/Services/OfferLandingPageAiGenerator.php` | Uses AI to generate compelling landing page copy, FAQs, and USP sections. |
| `app/Services/OfferPricingService.php` | Calculates combo package savings, bundled discounts, and gross margins. |

### Filament Clusters, Resources & Pages
| Path | What it does |
| --- | --- |
| `app/Filament/Clusters/AiTools.php` | Navigation cluster grouping generative image, video, and prompt tools. |
| `app/Filament/Clusters/Ads.php` | Navigation cluster grouping Meta advertising management and audience sync. |
| `app/Filament/Pages/ToolMenu.php` | Central tool launcher card grid for marketing and AI utilities. |
| `app/Filament/Pages/ImageGeneration.php` | Creative studio for generating images with aspect ratio and style selectors. |
| `app/Filament/Pages/ImageLibrary.php` | Gallery of previously generated AI imagery with search and download filters. |
| `app/Filament/Pages/ImageGovernance.php` | Moderation queue for reviewing, approving, or discarding generated images. |
| `app/Filament/Pages/ImageProviderSettings.php` | Admin page for the image provider profiles (OpenAI, Google, OpenRouter, custom); warns about switched-off services and models. |
| `app/Filament/Pages/VideoGeneration.php` | Studio for generating short video clips from text or starter images. |
| `app/Filament/Pages/VideoLibrary.php` | Video gallery with embedded video player and Google Drive export buttons. |
| `app/Filament/Pages/VideoGovernance.php` | Moderation queue for staff review of synthesized videos. |
| `app/Filament/Pages/VideoProviderSettings.php` | Admin page for configuring video API provider credentials. |
| `app/Filament/Pages/PromptEnhancerSettings.php` | Admin settings for tuning the prompt enhancement assistant. |
| `app/Filament/Pages/MetaAdsDashboard.php` | Analytics dashboard displaying live Meta ad spend, impressions, CPC, and ROAS. |
| `app/Filament/Pages/CreateMetaAdCampaign.php` | Step-by-step wizard creating new campaigns on Facebook and Instagram. |
| `app/Filament/Pages/MetaAdsAiAssistant.php` | Interactive chat assistant drafting full advertising campaign structures. |
| `app/Filament/Pages/MetaEventsManager.php` | Health monitor for Meta Conversions API (CAPI) events and pixel match quality. |
| `app/Filament/Resources/MetaAdAccounts/MetaAdAccountResource.php` | Manages connected Meta advertising accounts and access tokens. Accounts are soft-deleted (T7a, Trash page `Pages/TrashedMetaAdAccounts.php`); one in Trash is skipped by `meta-ads:sync` and every account picker, and campaigns / audiences / proposals still show its name. |
| `app/Filament/Resources/Offers/OfferResource.php` | Manages combo product offers and AI-generated landing pages. Offers and collections are soft-deleted (T3, `Offer` model, Trash page `Pages/TrashedOffers.php`); a collection in Trash stops applying its deal prices and keeps its slug. |

### Jobs, Commands & Config
| Path | What it does |
| --- | --- |
| `app/Jobs/GenerateImageJob.php` | Queued job executing external API calls to generate images in the background. |
| `app/Jobs/GenerateVideoJob.php` | Submits and polls video generation; temporary provider errors (`TransientVideoException`) are retried until the deadline. |
| `app/Jobs/RunWeeklyAdReviewJob.php` | Weekly look at one ad account: last 7 days from Meta, new AI drafts, a notification. |
| `app/Console/Commands/SendWeeklyAdReviews.php` | `ads:weekly-review` (Sunday 09:15): queues the review for accounts that switched it on. |
| `app/Console/Commands/DraftProductImages.php` | `ai:draft-product-images` (01:40): review drafts for products without a photo, companies that switched it on. |
| `app/Jobs/SaveVideoToDriveJob.php` | Background job streaming finished video files to Google Drive cloud storage. |
| `app/Jobs/GenerateLandingPageJob.php` | Writes an offer's AI landing page off the web request; one run per offer at a time. |
| `app/Jobs/GenerateAdRecommendationsJob.php` | Runs the Meta Ads AI Assistant off the web request; one run per ad account at a time. |
| `app/Console/Commands/CheckAdCreativeRendering.php` | Artisan command validating ad creative text rendering capabilities. |
| `app/Console/Commands/SyncMetaAdsData.php` | Scheduled command synchronizing campaign metrics and spend data from Meta. |
| `app/Console/Commands/CheckAiModels.php` | `ai:check-models` (daily 07:40): tells Super Admins about a switched-off AI model or a refused key. |
| `config/prompt_guides.php` | Configuration array storing category-specific photography prompts and styles. |

### Views
| Path | What it does |
| --- | --- |
| `resources/views/filament/pages/tool-menu.blade.php` | Launcher card grid view for AI tools. |
| `resources/views/filament/pages/image-generation.blade.php` | Interactive image generation studio view. |
| `resources/views/filament/pages/image-library.blade.php` | Image gallery grid view. |
| `resources/views/filament/pages/image-governance.blade.php` | Moderation review view for generated images. |
| `resources/views/filament/pages/video-generation.blade.php` | Video synthesis studio view. |
| `resources/views/filament/pages/video-library.blade.php` | Video gallery view with playback controls. |
| `resources/views/filament/pages/video-governance.blade.php` | Video moderation review view. |
| `resources/views/filament/pages/meta-ads-dashboard.blade.php` | Meta advertising performance dashboard. |
| `resources/views/filament/pages/create-meta-ad-campaign.blade.php` | Ad campaign creation form layout. |
| `resources/views/filament/pages/meta-ads-ai-assistant.blade.php` | Interactive chat assistant interface for ad campaign planning. |
| `resources/views/filament/pages/meta-events-manager.blade.php` | CAPI event health monitoring dashboard. |

### Migrations (name pattern only)
- Find a table's migrations by searching `database/migrations/` for the table name: several tables are created together in one migration, so the file name does not always match the table.
- `database/migrations/*create_generated_images_table.php`
- `database/migrations/*create_generated_videos_table.php`
- `database/migrations/*create_ai_usage_logs_table.php`
- `database/migrations/*create_ai_content_drafts_table.php`
- `database/migrations/*create_meta_ad_accounts_table.php`
- `database/migrations/*create_meta_ad_campaigns_table.php`
- `database/migrations/*create_meta_ad_sets_table.php`
- `database/migrations/*create_meta_ads_table.php`
- `database/migrations/*create_meta_ad_proposals_table.php`
- `database/migrations/*create_offers_table.php`
- `database/migrations/*create_offer_items_table.php`

### Tests
| Path | What it does |
| --- | --- |
| `tests/Feature/ImageGenerationPageTest.php` | Tests prompt submission, aspect ratio options, and provider resolution. |
| `tests/Feature/ImageGovernanceServiceTest.php` | Tests content moderation rules and approval status workflows. |
| `tests/Feature/VideoGenerationPageTest.php` | Tests video synthesis job dispatching and polling states. |
| `tests/Feature/VideoGovernanceServiceTest.php` | Tests video review approval and attachment to products. |
| `tests/Feature/PromptEnhancementServiceTest.php` | Tests prompt enrichment using prompt guide rules. |
| `tests/Feature/MetaAdsDashboardPageTest.php` | Tests metrics rendering and date filtering on the Meta ads dashboard. |
| `tests/Feature/MetaAdsCreationServiceTest.php` | Tests converting AI proposals into live Meta draft campaigns. |
| `tests/Feature/OfferLandingPageAiGeneratorTest.php` | Tests automated generation of landing page copy, blocks, and FAQs. |
| `tests/Feature/BackgroundAiGenerationTest.php` | The queued landing page and ad recommendation runs. |
| `tests/Feature/ContentCreationTest.php` | Drafts, approval, picture and ad steps, Trash and permission. |
| `tests/Feature/AiAutomationTest.php` | The weekly ad review and nightly draft pictures, off by default. |

## Routes and panels
- **Panels**:
  - `admin` panel:
    - AI Tools Cluster (`admin/ai-tools/*`): Tool Menu, Image Generation, Image Library, Image Governance, Image Provider Settings, Video Generation, Video Library, Video Governance, Video Provider Settings, Prompt Enhancer Settings.
    - Ads Cluster (`admin/ads/*`): Meta Ads Dashboard, Create Campaign, Meta Ads AI Assistant, Meta Events Manager, Meta Ad Accounts.
    - Storefront Cluster (`admin/storefront/*`): Promotional Combo Offers (`admin/storefront/offers`).
- **Storefront HTTP Routes**:
  - `GET|HEAD offers/{slug}` (name `storefront.offers.show`) -> `App\Http\Controllers\Storefront\OfferController@show`
  - `POST offers/{slug}/checkout` (name `storefront.offers.checkout`) -> `App\Http\Controllers\Storefront\OfferCheckoutController@store`
  - `GET|HEAD offers/{slug}/thank-you/{order}` (name `storefront.offers.thank-you`) -> `App\Http\Controllers\Storefront\OfferCheckoutController@thankYou`

## Data
- `generated_images`: Generated image assets. Key columns: `id`, `company_id`, `user_id`, `tool`, `context`, `original_prompt`, `prompt`, `provider_profile_id`, `provider_label`, `api_format`, `model`, `reference_image_path`, `aspect_ratio`, `variations_requested`, `output_paths` (JSON), `status`, `review_status`, `reviewed_by`, `reviewed_at`, `review_note`, `operation`, `created_at`, `updated_at`.
- `generated_videos`: Generated video clips. Key columns: `id`, `company_id`, `user_id`, `tool`, `operation`, `original_prompt`, `prompt`, `source_image_path`, `source_generated_image_id`, `provider_profile_id`, `provider_label`, `api_format`, `model`, `aspect_ratio`, `duration_preset`, `external_job_id`, `video_path`, `thumbnail_path`, `review_status`, `reviewed_by`, `status`, `drive_status`, `drive_file_id`, `drive_url`, `created_at`, `updated_at`.
- `ai_usage_logs`: One row per AI call. Key columns: `company_id`, `user_id`, `feature`, `provider`, `model`, `status`, `error`, `input_tokens`, `output_tokens`, `units`, `cost_usd`, `duration_ms`, `created_at`.
- `ai_content_drafts`: AI-written texts. Key columns: `company_id`, `user_id`, `product_id`, `type`, `language`, `brief`, `headline`, `content`, `status`, `approved_by`, `approved_at`, `generated_image_id`, `deleted_at`. `generated_images.for_product_id` records the product a picture was made for.
- `meta_ad_accounts`: Connected Meta ad accounts. Key columns: `id`, `company_id`, `name`, `credentials` (JSON), `currency`, `exchange_rate_to_company_currency`, `is_active`, `is_default`, `ai_weekly_review`, `token_expires_at`, `last_synced_at`, `created_at`, `updated_at`.
- `meta_ad_campaigns`: Ad campaigns. Key columns: `id`, `company_id`, `meta_ad_account_id`, `meta_id`, `name`, `objective`, `status`, `effective_status`, `daily_budget`, `lifetime_budget`, `buying_type`, `spend`, `impressions`, `clicks`, `reach`, `created_at`, `updated_at`.
- `meta_ad_sets`: Ad targeting sets. Key columns: `id`, `company_id`, `meta_ad_campaign_id`, `meta_id`, `name`, `status`, `effective_status`, `daily_budget`, `targeting` (JSON), `spend`, `impressions`, `clicks`, `reach`, `created_at`, `updated_at`.
- `meta_ads`: Live and draft ads. Key columns: `id`, `company_id`, `meta_ad_set_id`, `meta_id`, `name`, `status`, `effective_status`, `meta_creative_id`, `headline`, `primary_text`, `description_text`, `call_to_action`, `destination_url`, `image_hash`, `spend`, `impressions`, `clicks`, `created_at`, `updated_at`.
- `meta_ad_proposals`: AI campaign drafts. Key columns: `id`, `company_id`, `meta_ad_account_id`, `product_id`, `is_recommended`, `suggested_budget`, `headline`, `primary_text`, `description_text`, `call_to_action`, `targeting` (JSON), `reasoning_text`, `ai_provider`, `ai_model`, `status`, `meta_ad_campaign_id`, `created_at`, `updated_at`.
- `offers`: Combo offers. Key columns: `id`, `company_id`, `type`, `title`, `slug`, `status`, `short_description`, `price_mode`, `manual_price`, `discount_type`, `discount_value`, `blocks` (JSON), `is_ai_generated`, `meta_title`, `meta_description`, `cover_image`, `online_payment_required`, `video_path`, `collection_kind`, `starts_at`, `ends_at`, `created_at`, `updated_at`.
- `offer_items`: Combo line items. Key columns: `id`, `company_id`, `offer_id`, `product_id`, `product_variant_id`, `quantity`, `sort_order`, `deal_price`, `created_at`, `updated_at`.

## Rules that matter
- **Multi-Provider Resolution & Encrypted Secrets**: Provider credentials (OpenAI, Google Gemini, OpenRouter, custom endpoints) are managed via `ImageProviderSettingsService` and stored encrypted in `app_settings`. Generation drivers resolve dynamically through `ImageProviderResolver` and `VideoProviderResolver`. Enforced by `app/Services/ImageGeneration/ImageProviderResolver.php` and `app/Services/VideoGeneration/VideoProviderResolver.php`.
- **Mandatory Content Governance Gate**: All generated images and videos start in `governance_status = 'pending'`. Media cannot be published to storefront product carousels or attached to live ads until staff with the `ai_tools.image_generation.review` permission explicitly reviews and approves the asset via `ImageGovernanceService`. Enforced by `app/Services/ImageGeneration/ImageGovernanceService.php`.
- **Asynchronous Video Synthesis & Drive Archival**: Video generation is asynchronous; submission stores a `task_id` and queues `GenerateVideoJob` to poll external APIs until rendering completes. Heavy video files can be offloaded to Google Drive via `SaveVideoToDriveJob` and `VideoDriveExporter` to keep local disk usage low. Enforced by `app/Jobs/GenerateVideoJob.php` and `app/Services/VideoGeneration/VideoDriveExporter.php`.
- **Prompt Enhancement Rules**: Basic prompts submitted by users are automatically expanded with professional lighting, composition, and e-commerce keywords loaded from `config/prompt_guides.php` before being sent to generation APIs. Enforced by `app/Services/PromptEnhancement/PromptEnhancementService.php` and `config/prompt_guides.php`.
- **Approval Gate for Meta Ad Campaigns**: Automated ad proposals generated by `MetaAdsAiAssistantService` cannot directly alter external Meta advertising accounts; they remain in `meta_ad_proposals` in `draft` state until an authorized manager clicks **Approve & Publish**, which dispatches `MetaAdsCreationService`. Enforced by `app/Services/MetaAdsCreationService.php`.
- **Offer Landing Page Generation Invariant**: When an AI landing page is generated for an `Offer`, all referenced products must belong to the active company, and promotional pricing must satisfy minimum margin thresholds calculated by `OfferPricingService`. Enforced by `app/Services/OfferLandingPageAiGenerator.php` and `app/Services/OfferPricingService.php`.

## Links to other modules
- **core-platform.md**: Multi-tenant isolation is enforced on generated media and ad accounts via `BelongsToCompany` and `CompanyScope`.
- **catalog-inventory.md**: Approved images and videos attach directly to catalog records in `Product` via `GeneratedImageAttacher`.
- **sales-orders-couriers.md**: Standalone combo landing pages take orders via `OfferCheckoutController`, flowing directly into `Order`.
- **crm-messaging.md**: Chat agents send product cards and promotional images generated by AI tools to customers.
- **storefront-blade.md**: The Blade storefront renders standalone combo landing pages (`/offers/{slug}`) with AI-generated sections.

## Related docs
- `11_AI_TOOL_MENU_IMAGE_GENERATION_PLAN.md` — Original architecture plan for the AI Tool Menu and image generation.
- `12_AI_TOOL_MENU_VIDEO_GENERATION_PLAN.md` — Video generation provider architecture and Google Drive export rules.
- `14_AI_TOOL_MENU_CONTENT_CREATION_PLAN.md` — Ad creative generation and prompt enhancement architecture.
- `07_OFFERS_COMBO_LANDING_PAGE_PLAN.md` — Architecture for combo promotional offers and AI-generated landing pages.


## Meta Ad Accounts pilot (2026-11-18)

- `app/Filament/Resources/MetaAdAccounts/MetaAdAccountResource.php` — compact account list, Edit primary, Test Connection under `⋯`; create/edit open-card folds.
- `resources/views/filament/meta-ad-accounts/list-card.blade.php` and shared list/trash layers; encrypted credential handling and default-account/sync/AI rules unchanged.


## Meta Ads Dashboard pilot (2026-11-18)

- `app/Filament/Pages/MetaAdsDashboard.php` adds the `zz-meta-ads-page` page class and bilingual labels; the dedicated view remains free of page-local CSS.
- The dashboard form uses a two-column schema so Ad Account and Sync Window stay in one row on phones and desktop.
- Phone stat/card styling in `resources/css/filament/admin/theme.css`; Campaigns/Ad Sets/Ads render as cards on phones while the desktop table remains compact. Account/drill/sync/write-back/permission rules unchanged.


## Meta Ads AI Assistant pilot (2026-11-18)

- `app/Filament/Pages/MetaAdsAiAssistant.php` adds the page class/title/status labels; phone cards in `resources/views/filament/meta-ads-ai-assistant/row-card.blade.php` with card CSS in the shared theme.
- Review & Launch primary, Reasoning/Dismiss under `⋯`; generation, guardrails, PAUSED-on-create handoff and permissions unchanged.


## Meta Events Manager pilot (2026-11-18)

- `app/Filament/Pages/MetaEventsManager.php` adds page title/classes and translated labels; phone audience cards in `resources/views/filament/meta-events-manager/row-card.blade.php`; Pixel Health card and responsive table/card CSS in the shared theme.
- `sendLogRows()` now returns an Eloquent collection when no Pixel is selected; the always-visible Pixel Health empty state no longer throws.
- Sync, New Audience, delete (Meta-first), permissions and the two never-merged Pixel Health sources are unchanged. One existing `callAction('newAudience')` test hits the qroot/libc crash locally; code path unchanged.


## Create Meta Ad Campaign pilot (2026-11-18)

- `app/Filament/Pages/CreateMetaAdCampaign.php` adds page title/classes, translated labels and section card classes; `resources/views/filament/pages/create-meta-ad-campaign.blade.php` adds the AI prefill note and phone footer.
- Phone footer CSS is scoped to `zz-mac-page`; desktop retains the header action. Account/product eligibility, validation, PAUSED Meta writes, proposal handoff and permissions are unchanged.


## Ads landing pilot (2026-11-18)

- `app/Filament/Clusters/Ads.php` now renders a real `/admin/ads` view (no-op mount, translated title/breadcrumb, empty subnavigation, page class).
- `resources/views/filament/clusters/ads.blade.php` is a permission-gated card launcher for Dashboard, Ad Accounts, AI Assistant, Events Manager and New Campaign; CSS is scoped to `zz-ads-landing-page`.
- Destinations, URLs, permissions, data and sync behaviour are unchanged; the page adds no counts or KPIs.


## AI Tools menu pilot (2026-11-18)

- `ToolMenu` adds the page class/title/nav and translated card labels/descriptions; `AiTools` supplies the translated cluster label and breadcrumb.
- `resources/views/filament/pages/tool-menu.blade.php` renders available and coming-soon cards with scoped CSS under `zz-ai-tools-page`.
- Permissions, cluster redirect, governance links and provider pages are unchanged.


## Image Generation pilot (2026-11-18)

- `ImageGeneration` adds page title/subheading/classes/nav, translated form options and compact reference-preview behaviour; `resources/views/filament/pages/image-generation.blade.php` uses the approved Option A workspace.
- The form/card styling, FilePond reference-preview row and result thumbnail/icon-action styling live under `zz-image-gen-page` in the shared theme. The header actions remain available to Filament/tests but are hidden in favour of the Generate button in the composer.
- Provider resolution, generation jobs, caps, review gating, attach/regenerate/remove-background actions and permissions are unchanged.


## Video Generation pilot (2026-11-18)

- `VideoGeneration` adds page title/subheading/classes/nav, translated form labels/options and compact starting-image preview styling.
- `resources/views/filament/pages/video-generation.blade.php` uses the compact composer/history workspace with poster-style result rows and icon actions; CSS is scoped to `zz-video-gen-page`.
- Shared `SelectFromMediaHub` labels are translated. Provider resolution, async generation/polling, caps, review gating, attachment, Drive actions and permissions are unchanged.


## Video Library gallery pilot (2026-11-18)

- `VideoLibrary` adds custom search/status/context/filter query state and a `library_card` ViewColumn; the existing table still provides records, pagination, filters and actions.
- `filament.pages.video-library` renders the compact toolbar; `filament/video-library/card.blade.php` renders poster cards and invokes Play/Reuse/favourite/Drive/review table actions. Table chrome is hidden by scoped CSS.
- Filters, Play, Reuse, Download, Google Drive, reviewer actions and permissions are unchanged.


## Video Governance pilot (2026-11-18)

- `VideoGovernance` adds page classes/subheading and translated role labels; `video-governance.blade.php` organises caps, approval roles and usage into compact cards.
- Scoped `zz-video-governance-page` CSS adds the desktop split, usage KPIs/tables and the phone Save footer. Cap/review saves, usage calculations and super-admin access are unchanged.


## Image Library gallery pilot (2026-11-18)

- `ImageLibrary` adds custom search/status/context/kind/favourites/video-reference/review/attached/user query state and a `library_card` ViewColumn; the existing table still supplies records, filters and actions.
- `filament.pages.image-library` renders the compact toolbar and `filament/image-library/card.blade.php` renders image cards that invoke existing Reuse/favourite/video-reference/review actions.
- Generation/review rules, storage and permissions are unchanged.


## Image Governance pilot (2026-11-18)

- `ImageGovernance` adds page title/subheading/classes, translated role labels and compact cap/approval cards; `image-governance.blade.php` adds the usage summary and phone Save footer.
- Scoped `zz-image-governance-page` CSS mirrors the Video Governance layout. Cap/review saves, usage calculations and super-admin access are unchanged.

## Offers pilot (2026-11-22)

- `OfferResource`, `ListOffers`, `TrashedOffers` — shared list layer, pinned New offer, Type/Status filters, compact offer rows and phone cards; Restore primary and permanent delete under the menu in Trash.
- `OffersTable` — offer/type/company identity, status, price, product count, optional collection end, Edit primary and Preview/Open under the menu; phone `ViewColumn`.
- `OfferForm` — Offer, Components, Pricing, Landing page and SEO cards with responsive columns and translated labels/options; existing fields, dynamic visibility and pricing preview.
- `CreateOffer`/`EditOffer` — shared sticky save action; Preview, Open Page and AI generation actions unchanged.
- `resources/views/filament/offers/list-card.blade.php` and scoped `zz-offer-*` CSS. No model, service, route, pricing, collection/Next.js, AI, schedule, checkout, delete/restore or permission change.
