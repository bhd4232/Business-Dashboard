# AI tools update — plan and progress

Started 2026-12-29. Owner request: "finish every task one by one, restart after the
usage limit resets, do not ask each time."

- Branch: `claude/zealous-franklin-fdl70r`. **Never push or merge to `main`.**
- Resuming: take the first unchecked item. After each item: affected tests,
  `CHANGELOG.md` + `UPDATE_NOTES.md`, commit, push, then tick it here.
- Full suite: plain `php artisan test`. Baseline before this work: see `UPDATE_NOTES.md`.
- Nothing here may publish or spend money on its own. New automation is **off** until an
  admin turns it on.

## Verified facts (read 2026-12-29 from the providers' own documentation)

| Topic | Fact |
|---|---|
| OpenAI images | `gpt-image-1` shut down 2026-10-23. Current: `gpt-image-2.6-sunburst` / `-flare`, `gpt-image-2.5-sunburst` / `-flare`. Custom sizes: edges multiples of 16, at most 3840, ratio 1:3 to 3:1, 655,360 to 8,294,400 pixels. Always base64. Edits take `image[]`. `background: transparent` (2.6) needs `png` or `webp`. |
| OpenAI Chat | `max_tokens` is deprecated in favour of `max_completion_tokens` and is refused by o-series models. |
| OpenAI voice | `whisper-1` shuts down 2027-02-26. `gpt-transcribe` uses the same `/v1/audio/transcriptions` request (no `language` field). |
| Google images | Imagen shut down 2026-08-17. Current: `gemini-nano-banana-3` / `-2.1`, `gemini-3.1-flash-lite-image`, `gemini-3.1-flash-image`, `gemini-3-pro-image`. Interactions API (`POST /v1beta/interactions`, `Api-Revision: 2026-05-20`); image in `steps[type=model_output].content[type=image].data`; one image per call. Transparent background: `gemini-nano-banana-3` only, PNG. |
| Google video | Veo shut down (last on 2026-10-22). Current: `gemini-omni-1.2-flash`, same Interactions API, 16:9 or 9:16, 3s to 15s, `steps[..].content[type=video].data`. Background mode exists in the API but is not listed for Omni. |
| Stability | Every `/v2beta/stable-image` endpoint retired 2026-12-10 (answers 410). Stable Video discontinued 2025-07-24. |
| Meta Graph | Token in an `Authorization` header is not documented; keep the `access_token` parameter and redact it from errors. |

## Checklist

### Phase 1 — broken things
- [x] 1.1 Tool call with no arguments is echoed back as `[]` instead of `{}` (inbox auto reply, Meta Ads assistant)
- [x] 1.2 Meta access token appears in stored / shown errors; redact, and scrub what is stored
- [x] 1.3 Text AI: enough room for the answer (thinking models), clear message when cut off or refused, `max_completion_tokens` for OpenAI
- [x] 1.4 Landing page generator fails on long Bangla output
- [x] 1.5 Retired-model list, model presets, clear message for a retired model
- [x] 1.6 OpenAI images: current models, real aspect ratios, `image[]`
- [x] 1.7 Google images: rewrite for the Interactions API
- [x] 1.8 Stability (image + video) marked retired; background removal through OpenAI / Google
- [x] 1.9 Video: Google Gemini Omni provider
- [x] 1.10 Voice notes: `gpt-transcribe` replaces `whisper-1`

### Phase 2 — reliability
- [x] 2.1 A temporary error while polling a video marks it failed for good
- [x] 2.2 Custom video provider `status: failed` is ignored for 30 minutes
- [x] 2.3 Unreviewed or rejected AI images can be used for video (review gate bypass)
- [x] 2.4 Image job timeout leaves the row "processing"
- [x] 2.5 Meta create requests are retried automatically (duplicate campaigns / ads)
- [x] 2.6 Monthly image / video allowance can be exceeded by parallel requests
- [x] 2.7 Reviewer can approve their own generation (setting, current behaviour kept by default)
- [x] 2.8 English-only text on AI pages and notifications
- [x] 2.9 "Test" button for every AI provider, daily model check, Super Admin warning
- [x] 2.10 One AI usage and error log with a monthly budget
- [x] 2.11 Landing page and ad recommendation generation run in the background

### Phase 3 — automation
- [x] 3.1 Brand voice and ad copy language settings
- [x] 3.2 "Content Creation" tool (menu says "Coming soon" today)
- [x] 3.3 Product to marketing, one step at a time with approval (never publishes or spends)
- [x] 3.4 Weekly Meta Ads analysis with notification (off by default)
- [x] 3.5 Nightly draft images for products without a photo, into review (off by default)

### Wrap up
- [ ] 4.1 Codebase map, `PROJECT_GUIDE.md`, full test run, report to the owner, delete the resume task

## Decisions taken without asking

(Each one is listed in the final report so the owner can change it.)

- Content Creation is the AI text part of `14_AI_TOOL_MENU_CONTENT_CREATION_PLAN.md`, built before that
  plan's template ad studio. No built-in role but Super Admin may use it (that plan suggests Managers too);
  a custom role can be given "AI Tools: Content Creation". It has its own AI key and is off until set.
- The weekly review runs Sunday 09:15 and tells people who may create ads. Nightly draft pictures run at
  01:40, 5 products by default (at most 20); a product is left alone after 3 failures, and a rejected
  picture is not made again.
- A stored provider profile that names a retired model is not switched silently: it stops with a message
  naming the replacement, because price and output differ.
- Stability AI profiles are kept (with their keys) but cannot be used or newly chosen.
- The daily AI model check (07:40) is on without a switch: it only asks each provider's own address about a
  model (free, nothing is made) and tells Super Admins once a week at most. Custom addresses are skipped.
- The monthly budget is off (0) until a Super Admin sets one under Reports → AI usage, and it only warns
  unless "Stop AI calls" is switched on. Image and video profile costs are read as US dollars.
