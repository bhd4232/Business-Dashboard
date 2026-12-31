# Reseller panel API (`/api/v1/reseller/*`)

For the StorX reseller panel (`storx.cc`, a separate Next.js app). Its **server** calls this API; a browser never does. The same accounts, orders, prices and balances as the reseller portal (`/portal`): both can be used side by side.

## Turning it on

*Settings → Integrations → Website API → Generate API key → Key type: **Reseller panel (StorX)***. Without such a key nothing here answers; deleting it turns the API off. The company's reseller module must be on too. A website, blog or sync key does not open this API, and this key opens nothing else.

## Headers

| Header | When |
|---|---|
| `Authorization: Bearer <key>` | always |
| `X-Customer-Token: <token>` | everything except `login`, `staff-entry`, `apply` and `password/*` |
| `X-Locale: bn` or `en` | the language of messages |
| `Idempotency-Key: <uuid>` | `POST orders`, `PATCH orders/{number}`, `POST withdrawals`, `POST apply`, `POST expenses`, `POST team`, `POST coupons` (required). The same key again within a day gets the first answer (200 instead of 201) and nothing is made twice |

## Who sees what

The reseller behind the token is worked out on every request (`Customer::actingReseller()`), so a rejected reseller or a switched-off staff login is out at once. A **staff** login may list, place, change and print orders and check a phone at the couriers, and gets `profit: null` on placed orders and in quotes; `cost`, `least_store` and `least_advance` are still sent, because the form needs the lowest price allowed, so **the panel must not show a staff login the cost**. The rows marked *owner* answer 403 `owner_only`.

## Endpoints

| Method and path | What | |
|---|---|---|
| `POST login` | `identifier` (phone or e-mail), `password`, `remember`, `device_token`, `client_ip`, `client_user_agent` → `token`, `expires_at`, `device_token` (send it back at the next login) | |
| `GET apply/terms` | `code` (optional), `client_ip` → `reseller[{title, body}]` (the company's own terms, else the standard ones), `team_program` (the team leader program is on), `code_found`, `team[]` (the team terms, only for a leader's code). Codes are looked up at most 60 a minute per visitor | |
| `POST apply` | `name`, `phone`, `business_name`, `note`, `password` (8 or more), `code`, `terms` (must be accepted), `referral_code` (only read while the program is on; an unknown one is a 422 on `referral_code`), `client_ip`. See below | |
| `POST apply/again` | `identifier`, `password`, `business_name`, `note` → `{status: pending}`. A turned-down applicant applies again; anyone else gets 422 `invalid_credentials` (same lockout as sign-in) | |
| `POST password/forgot` | `phone`, `client_ip` → 202 `expires_in_minutes`. The same answer whether or not a reseller has the phone; at most one SMS a minute per number | |
| `POST password/reset` | `phone`, `code`, `password`, `client_ip`, `client_user_agent` → a login as from `login`, or `{status: pending}` while the application waits. Ends every other login | |
| `POST staff-entry` | `token` (from the dashboard's "Open portal as reseller" link, `https://app.<STORX_DOMAIN>/staff-entry/<token>`: 60 seconds, once, this company only), `client_user_agent` → a login as from `login` plus `staff_name`. The login is the reseller's (owner) but carries the staff member: what is recorded with it is theirs, it lasts as long as a staff session on the old portal (`session.lifetime`), and it stops at once when that staff member is switched off or loses the permission to edit customers. 422 `staff_link_expired` for any other token; 403 `application_pending` for a reseller who is not approved | |
| `POST logout` | ends this login only | |
| `GET me` | `name`, `store_name`, `store_url`, `role` (`owner`/`staff`), `unread` (notifications), `team` (the Referral team page has something for this owner), `opened_by` (the staff member's name when the login came from `staff-entry`, else null; the panel shows a strip that says so) | |
| `GET dashboard` | balances, this year by month (sales, profit, expense), level, regular customers, latest 4 orders | owner |
| `GET products` | `q`, `category`, `show` (`all`/`mine`/`not_mine`), `page`; 24 a page, with `counts` and `categories` | owner |
| `PATCH products/{id}` | `in_store`, and `price` or `option_prices` (`{variation id: price}`); null = the suggested price | owner |
| `GET order-options` | products in the reseller's store, regular customers, where to send an advance (`pay_to`), and `online`: the store's gateway name, or null | |
| `POST orders/quote` | `method` (`store`/`own`/`zero`), `address`, `items[]` (`product_id`, `variant_id`, `quantity`, `price`) → totals; saves nothing | |
| `POST orders` | the quote's fields plus `name`, `phone`, `address`, `note`; `own`: `courier_name`, `parcel_id`; `own`/`zero`: `payment_method_id` (or `balance` for `zero`, or `online` with `return_url`, see below), `sender`, `transaction_id`, `amount`; `separate_order` (see below) → `number`, and `payment_url` when paying online | |
| `POST orders/{number}/payment` | sends the advance again (after `rejected`, `short`, `paying`, `missing`): `payment_method_id` + `sender`, `transaction_id`, `amount`, or `online` + `return_url` → `number`, `payment_url`. 422 `nothing_to_pay` otherwise | |
| `POST orders/{number}/payment/finish` | back from the gateway: `payment`, `ref` (both from the return address), `trx_id` → `paid` (true/false). Safe to repeat | |
| `GET orders` | `stage`, `q`, `page`; 20 a page, with `counts` per stage | |
| `GET orders/{number}` | one order; `can_edit` says whether it may still be changed, `can_pay` whether the advance can be sent again, `to_send` what is still to be sent for it, `pay_url` the gateway's page of an online payment not finished | |
| `GET orders/{number}/edit` | the order for the edit form: method, buyer, courier, `items[]` with `item_id` and the lowest price per method (`least_store`, `least_advance`) | |
| `POST orders/{number}/quote` | as `orders/quote`, for the changed order; saves nothing. See below | |
| `PATCH orders/{number}` | the fields of `POST orders` without `note` → `number`. See below | |
| `GET orders/{number}/invoice` | `html`: the whole invoice page, in the reseller's name with their customer's prices | |
| `POST fraud-check` | `phone` → what the couriers know about it. See below | |
| `GET money` | balances, saved accounts (numbers masked), latest 30 withdrawals and statement rows | owner |
| `POST withdrawals` | `amount`, and `account_id` or `method` + `account_details` + `save_account` | owner |
| `GET alerts?page=` | the signed-in person's own notifications: `data[{id, event, title, text, date, read}]`, `unread`, `page`, `pages`. `event`: `approved`, `profit_payable`, `payout_paid`, `balance_taken`, `balance_returned`, `application_rejected`, `payout_rejected`, `order_returned`, `return_credited`, `order_cancelled`, `price_changed`, and those of the team program (`leader_…`, `team_member`). Show one you do not know by its `title` and `text`. They are sent to the owner, so staff have none | |
| `POST alerts/read` | marks all of them read | |
| `GET reports` | `data[]` for `this_month`, `last_month`, `last_30_days`: `from, to, orders, sales, profit, expenses, return_cost, net_profit, delivered, returned, return_rate` (percent, null while no order is finished). `return_cost` is what returned orders and extra parcels cost the reseller; `net_profit` is `profit` - `return_cost` - `expenses` | owner |
| `GET stock?page=` | the products in their store, lowest stock first, 20 a page: `id, name, image, stock, sold` (their own sales in 30 days), `days_left` (null when out of stock or nothing sold) | owner |
| `GET expenses?page=`, `POST expenses`, `DELETE expenses/{id}` | the reseller's own costs: `title`, `amount`, `date` (`Y-m-d`), `note` | owner |
| `GET team`, `POST team` | staff logins: `id, name, phone, email, is_active`. New: `name`, `phone`, `email`, `password` (8 or more). A phone or e-mail that has an account is refused on `phone` | owner |
| `PATCH team/{id}`, `POST team/{id}/password` | `is_active` (off ends the login at once); a new `password` ends that person's logins; refused on `password` once that person is a reseller themselves | owner |
| `GET referral-team?page=` | the portal's Referral team page: `stage` (`closed`, `counting`, `ready`, `pending`, `waiting`, `leader`, `blocked`), `member_of`, `progress{delivered, required}`, `application{status, reason, date}`, `block_reason`, `reapply_from`, `rules{version, text}` (only when `ready`). A leader also gets `code` (only while the program is on), `figures`, `funnel`, `members[]` (no phone) and `shares{data[], page, pages}`. 404 `team_off` while the program is off, except for a leader | owner |
| `POST referral-team/apply` | `accepted`, `version` (of the rules shown) → `stage`. Refused on `accepted` when it cannot be done now | owner |
| `GET store/domain`, `PATCH store/domain`, `POST store/domain/check` | the store's own domain: `enabled` (company setting), `domain`, `verified`, `live`, `target` (point it here); `PATCH` takes `domain` (null removes it); `check` adds `points`. 404 `domains_off` while the company has it off. See store-api.md "Own domains" | owner |
| `GET coupons`, `POST coupons` | `id, code, type` (`percent`, `fixed`)`, value, is_active, state` (`on`, `off`, `waiting`, `expired`, `used_up`)`, used, usage_limit, starts_at, expires_at`. New: `code`, `type`, `value` (percent: at most 100), `starts_on`, `expires_on` (whole days, `Y-m-d`), `usage_limit` | owner |
| `PATCH coupons/{id}`, `DELETE coupons/{id}` | `is_active`; delete | owner |

An id of another reseller answers 404.

`stage` is a workflow stage or `draft` (new, the store has not confirmed it). Amounts are numbers in the company's currency, times are ISO 8601.

`cost` on a product is what the reseller pays the store. The company's purchase cost and wholesale tiers are never sent. **`cost` and `profit` must not reach the reseller's customers.**

For a member of a team leader's team, `cost` already has the leader's share in it (`App\Support\ResellerBuyingRate`): it is what that member pays.

## Placing an order

- **The same customer again today.** When the customer already has an order from this reseller today with one of the same products, `POST orders` answers 422 on `separate_order` and names that order. The panel asks the reseller; "it is another order" sends the form again with `separate_order: true` (the same `Idempotency-Key` may be used, a refusal is not remembered).
- **A customer with an account keeps it.** When the phone belongs to someone who can sign in (a registered customer, a reseller, a reseller's staff), their own name and address are not changed; the name and address typed stay on this order, and couriers and the invoice use those. Any other customer's details are updated.

## Changing an order

By the portal's own rules (`ResellerOwnCourierService::canEdit()`): only orders placed in the reseller panel or portal, until the courier is booked (own courier: until packed), never when closed. Otherwise 409 `order_locked`.

- A line that stays carries its `item_id`; a new one carries `product_id` and `variant_id`. A line left out is removed. `least_store: null` means the line keeps its price.
- The quote answers `subtotal`, `discount`, `delivery`, `packaging`, `vat`, `total`, `sent` (paid before, as far as it goes towards the new total, including money still waiting to be checked), `deposit` (taken from the deposit), `to_send` (what is left to send), `credit` (verified money above the new total), `credit_earnings` (the part of `credit` that goes back to the earnings it was paid from; the rest goes to the deposit), `collect` and `profit`.
- Payment fields are needed only when `to_send` is above 0. Money still waiting when the total goes down is credited once the store verifies it.
- The buyer's details follow the same rule as a new order (above).

## Courier check

`fraud-check` answers `verdict` (`safe`, `risky`, `none` = nothing known), `threshold` and `ratio` (percent delivered), `total`, `delivered`, `cancelled`, `reports`, and `couriers[]`. It asks the couriers the company has connected, and keeps an answer for 24 hours. The company's own orders and blacklist are never in it. At most 20 new numbers a minute per reseller, then 429 `too_many_attempts`.

## Applying

By the portal's own rules (`CustomerAccountService::applicationVerification()`). The terms tick is required (`GET apply/terms` gives the terms to show). A leader's code joins that leader's team, once and for good (`ResellerReferralService`); while the program is off (the default) a code is ignored. A new phone number: 201 `{status: pending}`. A number that already belongs to a customer: 202 `{status: code_sent, expires_in_minutes}`; send the whole form again with `code`, or without it for a new code (after a minute). `{status: approved}` means the owner of the number already was a reseller, and now has the new password. A reseller staff switched off is refused on `phone`: applying does not switch them back on. Staff approve applications in the ERP as before.

## Errors

`{"ok": false, "error": "<code>"}`: 401 `reseller_unauthenticated`; 403 `wrong_key_scope`, `reseller_module_disabled`, `application_pending`, `application_rejected` (with `reason`, may be null; only after the right password), `account_switched_off`, `owner_only`; 409 `staff_is_reseller` (a staff password, once the person has their own reseller account); 422 `invalid_credentials`, `idempotency_key_required`, `code_invalid` (wrong, used or expired), `verification_unavailable` and `sms_unavailable` (no SMS gateway), `sms_failed`; 429 `too_many_attempts` (`retry_after`, seconds); 409 `order_locked`. Field problems are Laravel's 422 `errors`, keyed by the request's field (`items.0.price`, `amount`), in the language of `X-Locale`.

Limits: 3000 requests a minute per key, 240 per login, and the shared login limit.

## Customers, unfinished orders, reviews, help

| Call | What | Who |
|---|---|---|
| `GET customers` | `q`, `page`; 20 a page: `name`, `phone`, and counts of this reseller's own orders only (`orders`, `delivered`, `returned`, `cancelled`, `spent`, `last_order`) | any login |
| `GET incomplete-orders` | the reseller's own abandoned checkouts still open: `name`, `phone`, `address`, `pieces`, `amount`, `items[]` (`name`, `quantity`), `status`, `contacted_at` | any login |
| `POST incomplete-orders/{id}/contacted` | `contacted` (boolean) | any login |
| `POST incomplete-orders/{id}/order` | Idempotency-Key; one order through `ResellerIncompleteOrderService` (prices and stock checked again) → `number`; once made, 422 on `incomplete_order` | any login |
| `GET reviews` | pending and approved reviews of this reseller's orders | owner |
| `GET support-chat`, `POST support-chat/send` (`text`), `POST support-chat/reset` | The reseller portal's support chat (`SupportChatController`, surface `reseller`): the same thread as the portal for this login, 404 while the company has it off. `data{enabled, messages[], contact}`; `send` answers `messages` | any login |
| `GET help` | `training[]` (`title`, `url`; web addresses only) and `announcement`, from Reseller Settings | any login |

## Products: many at once, photos, CSV orders

| Call | What | Who |
|---|---|---|
| `POST products/prices` | `products[]` (ids, at most 200), `percent` (-100 to 1000) → `updated`, `skipped`: the suggested price + percent, never below cost (`ResellerCatalogService::setFromSuggested()`, also the portal's bulk action) | owner |
| `GET products` rows | also carry `slug`: the product's page on the reseller's store is `/product/{slug}` | owner |
| `GET products/{id}/photos` | the product's photos as a zip file (not JSON); 404 when none or not offered | owner |
| `GET orders/import/template` | the empty CSV template | any login |
| `POST orders/import` | multipart `file` (CSV, 256 KB), Idempotency-Key → `orders` (count). All or nothing: 422 `errors.file` lists the wrong rows (`ResellerOrderImportService`) | any login |

## Own account

| Call | What | Who |
|---|---|---|
| `GET profile` / `PATCH profile` | `name`, `business_name`, `email`, `sms` (SMS about orders and money); `phone` is the login and is never changed | owner |
| `POST password` | `current_password`, `password`; the login's own password (owner or staff). This token stays signed in, the login's other tokens end. Five wrong current passwords lock it for 15 minutes | any login |
| `GET payout-accounts`, `POST payout-accounts`, `PATCH payout-accounts/{id}`, `POST payout-accounts/{id}/default`, `DELETE payout-accounts/{id}` | `method`, `account_details`, `label`, `is_default`; the number always comes back masked. The first account becomes the default | owner |
| `GET vouchers` | 20 a page: `number`, `order`, `date`, `products`, `delivery`, `from_deposit`, `from_earnings`, `total` | owner |
| `GET vouchers/{id}/pdf` | the voucher as a PDF file (not JSON) | owner |
| `GET statement/file` | `format` (`csv`/`pdf`), `from`, `until` (`Y-m-d`), `part` (`deposit`/`earnings`): the balance statement as a file | owner |

The rules are the portal's own pages' (`ResellerProfileService`, `PayoutAccounts::store()/change()/makeDefault()`, `ResellerBalanceVoucherPdfController::pdf()`, `Statement::csv()/pdf()`). Another reseller's account or voucher is 404.

## Online advance

Owner decision 2026-10-14, as in the reseller portal (`ResellerOwnCourierService::startOnlinePayment()`): when the store has an online gateway switched on (`order-options` → `online`), an advance can be paid there. Send `payment_method_id: "online"` and `return_url`, the panel's own page: `https://app.<STORX_DOMAIN>/…` (while developing also `http://app.localhost/…`), with no query. Anything else is 422 on `return_url`.

- The answer has `payment_url`, the gateway's page. Nothing is paid until the gateway confirms it.
- The gateway sends the reseller to `return_url?order=…&payment=…&ref=…`. The panel then calls `POST orders/{order}/payment/finish` with `payment` and `ref`; the gateway itself is asked whether the money arrived, nothing on the address is trusted. The webhook enters it on its own as well, so a reseller who never comes back loses nothing.
- Another reseller's order or payment, or a wrong `ref`, is 404.

## Code

`app/Http/Controllers/Api/V1/Reseller/*`, `app/Http/Middleware/AuthenticateResellerPortal.php`, `app/Services/ResellerCatalogService.php` (also used by the portal's Products page). Totals come from `ResellerOrderPlacementService`, balances from `ResellerCommissionService`. Applying: `ResellerApplicationService` (also the portal's form). Reports, stock and staff: `ResellerShopReportService`, `ResellerStaffService` (also the portal's pages). Own account: `SelfServiceController`; customers and the rest: `CustomerController`; CSV: `OrderImportController`. Tests: `tests/Feature/ResellerApiTest.php`, `ResellerAccountApiTest.php`, `StorxResellerRulesApiTest.php`, `StorxSelfServiceApiTest.php`, `StorxCustomersApiTest.php`, `StorxProductToolsApiTest.php`, `StorxOrderImportApiTest.php`, `ResellerOrderEditApiTest.php`, `ResellerPanelToolsApiTest.php`, `StorxTeamPriceTest.php`.

## Store setup (owner only)

The public store itself is in [store-api.md](store-api.md). `me` and `dashboard` carry `store_label` (null until a name is chosen).

| Call | What |
|---|---|
| `GET store` | `label, suggested_label, name, logo, banner, brand, ga, meta_pixel, tagline, about, phone, whatsapp, facebook, email, address, missing[]` (`name`, `about`, `contact`, `address`). Every call below answers the same |
| `PATCH store` | Any of `brand` (`#rrggbb`), `ga` (`G-…`, shape `ResellerPixels::GA4`), `meta_pixel` (digits, `ResellerPixels::META`), `tagline`, `about`, `phone`, `whatsapp`, `facebook`, `email`, `address`. What is not sent stays; null empties |
| `GET store/label?label=` | `free`, and `message` when it is not |
| `POST store/name` | `name`, `label`. Once only: later 409 `name_already_set` |
| `POST store/logo` | Multipart `logo`: JPEG, PNG or WebP, 2 MB, 4000 px. `DELETE store/logo` removes it |
| `POST store/banner` | Multipart `banner`, the same rules. `DELETE store/banner` removes it |
| `GET store/pages` | The reseller's own pages: `id, title, slug, content, published, sort_order, updated_at` |
| `POST store/pages`, `PATCH store/pages/{id}` | `title`, `slug` (empty: from the title), `content` (plain text, paragraphs split by an empty line; never shown as HTML), `published`, `sort_order`. 422 on `slug` (or `title`) for an address of About, Privacy or Contact or one already used (`ResellerStorePage::slugProblem()`, also the portal's Store pages). Another reseller's page is 404 |
| `DELETE store/pages/{id}` | Removes it |

A label is 3 to 40 of `a-z 0-9`, single dashes between, not a reserved word, and unique over all companies.
