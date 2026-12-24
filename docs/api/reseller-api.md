# Reseller panel API (`/api/v1/reseller/*`)

For the StorX reseller panel (`storx.cc`, a separate Next.js app). Its **server** calls this API; a browser never does. The same accounts, orders, prices and balances as the reseller portal (`/portal`): both can be used side by side.

## Turning it on

*Settings → Integrations → Website API → Generate API key → Key type: **Reseller panel (StorX)***. Without such a key nothing here answers; deleting it turns the API off. The company's reseller module must be on too. A website, blog or sync key does not open this API, and this key opens nothing else.

## Headers

| Header | When |
|---|---|
| `Authorization: Bearer <key>` | always |
| `X-Customer-Token: <token>` | everything except `login`, `apply` and `password/*` |
| `X-Locale: bn` or `en` | the language of messages |
| `Idempotency-Key: <uuid>` | `POST orders`, `POST withdrawals`, `POST apply` (required). The same key again within a day gets the first answer (200 instead of 201) and nothing is made twice |

## Who sees what

The reseller behind the token is worked out on every request (`Customer::actingReseller()`), so a rejected reseller or a switched-off staff login is out at once. A **staff** login may list and place orders, and gets `profit: null` on placed orders; the rows marked *owner* answer 403 `owner_only`.

## Endpoints

| Method and path | What | |
|---|---|---|
| `POST login` | `identifier` (phone or e-mail), `password`, `remember`, `device_token`, `client_ip`, `client_user_agent` → `token`, `expires_at`, `device_token` (send it back at the next login) | |
| `POST apply` | `name`, `phone`, `business_name`, `note`, `password` (8 or more), `code`, `client_ip`. See below | |
| `POST password/forgot` | `phone`, `client_ip` → 202 `expires_in_minutes`. The same answer whether or not a reseller has the phone; at most one SMS a minute per number | |
| `POST password/reset` | `phone`, `code`, `password`, `client_ip`, `client_user_agent` → a login as from `login`, or `{status: pending}` while the application waits. Ends every other login | |
| `POST logout` | ends this login only | |
| `GET me` | `name`, `store_name`, `store_url`, `role` (`owner`/`staff`) | |
| `GET dashboard` | balances, this year by month (sales, profit, expense), level, regular customers, latest 4 orders | owner |
| `GET products` | `q`, `category`, `show` (`all`/`mine`/`not_mine`), `page`; 24 a page, with `counts` and `categories` | owner |
| `PATCH products/{id}` | `in_store`, and `price` or `option_prices` (`{variation id: price}`); null = the suggested price | owner |
| `GET order-options` | products in the reseller's store, regular customers, where to send an advance | |
| `POST orders/quote` | `method` (`store`/`own`/`zero`), `address`, `items[]` (`product_id`, `variant_id`, `quantity`, `price`) → totals; saves nothing | |
| `POST orders` | the quote's fields plus `name`, `phone`, `address`, `note`; `own`: `courier_name`, `parcel_id`; `own`/`zero`: `payment_method_id` (or `balance` for `zero`), `sender`, `transaction_id`, `amount` → `number` | |
| `GET orders` | `stage`, `q`, `page`; 20 a page, with `counts` per stage | |
| `GET orders/{number}` | one order | |
| `GET money` | balances, saved accounts (numbers masked), latest 30 withdrawals and statement rows | owner |
| `POST withdrawals` | `amount`, and `account_id` or `method` + `account_details` + `save_account` | owner |

`stage` is a workflow stage or `draft` (new, the store has not confirmed it). Amounts are numbers in the company's currency, times are ISO 8601.

`cost` on a product is what the reseller pays the store. The company's purchase cost and wholesale tiers are never sent. **`cost` and `profit` must not reach the reseller's customers.**

## Applying

By the portal's own rules (`CustomerAccountService::applicationVerification()`). A new phone number: 201 `{status: pending}`. A number that already belongs to a customer: 202 `{status: code_sent, expires_in_minutes}`; send the whole form again with `code`, or without it for a new code (after a minute). `{status: approved}` means the owner of the number already was a reseller, and now has the new password. Staff approve applications in the ERP as before.

## Errors

`{"ok": false, "error": "<code>"}`: 401 `reseller_unauthenticated`; 403 `wrong_key_scope`, `reseller_module_disabled`, `application_pending`, `owner_only`; 422 `invalid_credentials`, `idempotency_key_required`, `code_invalid` (wrong, used or expired), `verification_unavailable` and `sms_unavailable` (no SMS gateway), `sms_failed`; 429 `too_many_attempts` (`retry_after`, seconds). Field problems are Laravel's 422 `errors`, keyed by the request's field (`items.0.price`, `amount`), in the language of `X-Locale`.

Limits: 3000 requests a minute per key, 240 per login, and the shared login limit.

## Not here yet

Order editing, online payment of an advance, expenses, staff, coupons.

## Code

`app/Http/Controllers/Api/V1/Reseller/*`, `app/Http/Middleware/AuthenticateResellerPortal.php`, `app/Services/ResellerCatalogService.php` (also used by the portal's Products page). Totals come from `ResellerOrderPlacementService`, balances from `ResellerCommissionService`. Applying: `ResellerApplicationService` (also the portal's form). Tests: `tests/Feature/ResellerApiTest.php`, `ResellerAccountApiTest.php`.

## Store setup (owner only)

The public store itself is in [store-api.md](store-api.md). `me` and `dashboard` carry `store_label` (null until a name is chosen).

| Call | What |
|---|---|
| `GET store` | `label, suggested_label, name, logo, brand, tagline, about, phone, whatsapp, facebook, email, address, missing[]` (`name`, `about`, `contact`, `address`). Every call below answers the same |
| `PATCH store` | Any of `brand` (`#rrggbb`), `tagline`, `about`, `phone`, `whatsapp`, `facebook`, `email`, `address`. What is not sent stays; null empties |
| `GET store/label?label=` | `free`, and `message` when it is not |
| `POST store/name` | `name`, `label`. Once only: later 409 `name_already_set` |
| `POST store/logo` | Multipart `logo`: JPEG, PNG or WebP, 2 MB, 4000 px. `DELETE store/logo` removes it |

A label is 3 to 40 of `a-z 0-9`, single dashes between, not a reserved word, and unique over all companies.
