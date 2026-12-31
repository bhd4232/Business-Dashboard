# StorX store API

The public store of one reseller at `{label}.storx.cc`. The StorX app's **server** calls it; a browser never does. Base: `/api/v1/stores/{label}`. Key: *Reseller panel (StorX)*, as in [reseller-api.md](reseller-api.md). `X-Locale: bn|en` picks the language.

Unknown label, reseller not approved, module off or another company's key: 404 `store_not_found`. The address a store was corrected away from (`storx_previous_label`, one step back only): 404 `store_moved` with `label`, the store's address now; StorX sends the visitor there with a permanent redirect.

**Never in an answer:** the reseller's cost, wholesale prices, stock numbers (except how many are left when a cart asks for more), the company's name or phone.

| Call | Answer |
|---|---|
| `GET /` | `label, name, tagline, about, brand, logo, banner, slides[{image, link}], phone, whatsapp, email, address, facebook, ready, cash_on_delivery, categories[{slug,name,image,count}], tracking{ga, meta, consent_required}, pages[{title,slug}]`. `tracking` holds ids only, each of its own shape or null; StorX writes the script, and waits for the visitor's yes when `consent_required`. `slides`: the reseller's own pictures for the top of the store, in order (2:1, cut by StorX when added); `link` null (all products) or `category:<slug>`, null again when the store no longer shows that category. `pages`: the reseller's own published pages. `ready` false: open, but keep it out of search engines |
| `GET products?q&category&page` | `data[card], total, page, pages`, 24 a page, newest first |
| `GET products/{slug}` | A card plus `images, summary, description_html` (sanitised), `specs[{label,value}], options[{id,name,price,in_stock,image}], own_text, related[card]` |
| `GET pages/{about,privacy,contact}` | `title, paragraphs[]` |
| `GET pages/{slug}` | One of the reseller's own published pages: `title, paragraphs[]` (plain text, show it as text), `own: true` |
| `GET sitemap` | `data[{slug, updated_at}]`: products in the reseller's own words (none yet), `pages[{slug, updated_at}]`: own published pages |
| `POST quote` | See below |
| `POST checkout` | See below |
| `POST payments/{payment}/finalize` | `ref, trx_id` from the return address. `{status: placed, number, token}`, or 422 `payment_not_completed`. Safe to repeat |
| `GET orders/{number}?token=` | The customer's own order |

Card: `slug, name, category{slug,name}, image, price, from, old_price, off_percent, has_options, in_stock, preorder, is_new, rating{average,count}`.

## Quote and checkout

`items[{slug, quantity, variant_id}]`, `address` and `coupon_code` (optional). The answer has `lines[{slug,variant_id,quantity,price,subtotal}]`, `issues[{slug,variant_id,code,quantity}]` (`unavailable`, `out_of_stock`, `quantity_adjusted`), `area, subtotal, vat, delivery, total, advance_note, methods[{value,type,name,number}]`. `delivery` and `total` are null without an address. The company's own offers do not apply: a reseller's price is a reseller's price.

A coupon is the reseller's own. `coupon` is `{code, discount}` or null, and `total` has the discount taken off; `coupon_problem` says, for the customer, why the given code does not work. The discount is never more than the reseller's profit on the order. At checkout a code that does not work is a 422 on `coupon_code`.

Checkout takes the same plus `name, phone, email, address, note, payment_method, coupon_code, sender_number, trx_id, expected_total` (the total the customer saw), `return_url, cancel_url, client_ip` and the header `Idempotency-Key`.

| Status | Meaning |
|---|---|
| 201 `{status: placed, number, token, repeated: false}` | Made; the same key again answers 200 with the same order |
| 200 `{status: placed, number, token, repeated: true}` | The customer already placed exactly this order in this store today (same phone, name, address, products and quantities): that order is answered and no second one is made. Say so on the page |
| 200 `{status: payment_required, payment_url, amount}` | Send the customer there. The order is made by `finalize` (or the gateway's own notice) |
| 409 `cart_changed`, `price_changed` | Nothing was made; `quote` has the new figures |
| 422 | Field `errors`, `order_refused` (order limits or blocks, without the reason), `idempotency_key_required` |

`return_url` and `cancel_url` must be on `https://{label}.{STORX_DOMAIN}` (`http://{label}.localhost` while developing). `payment` and `ref` are added to the return address.

Limits (`store-api`): 6,000 a minute per key; 60 a minute per `client_ip` for calls that are not GET.

## Own domains

Off unless the company turns on own domains for resellers (Reseller Settings, `reseller_custom_domains_enabled`). The reseller saves a domain in the StorX panel (`PATCH /api/v1/reseller/store/domain`, the portal's rules: `App\Support\ResellerOwnDomain::problem()`), points it at `target` (the server's `STORX_DOMAIN_TARGET`, else their StorX address; a CNAME, or an A record with the same IP address) and checks it (`POST store/domain/check`). It is the same field as the portal's own domain, so a domain serves whichever server it points at.

- `GET /` answers `domain`: the live own domain, or null. The panel then treats it as the store's main address.
- `GET /api/v1/storx/by-domain/{host}` (StorX key) → `label`, `domain` of the store whose live own domain `host` is (with or without `www.`), in that key's company. 404 `store_not_found` otherwise.
- `GET /api/v1/storx/tls-ask?domain=` (no key): 200 for a live own domain of a StorX store, 404 otherwise. For the server's on-demand certificates (Caddy `on_demand_tls { ask … }`).
- Checkout `return_url`/`cancel_url` may be on the live own domain too.
- It goes down at once when the company turns it off, the reseller is switched off or the domain is changed.

