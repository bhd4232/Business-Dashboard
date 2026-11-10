# Purchase import API (browser extension)

The Alibaba/1688 extension is the only client. It pairs once with a six-digit code from **Purchasing → Purchases → New purchase → Import from supplier link → Pair browser extension**, then posts pages the user opens. The ERP does not scrape marketplaces.

Base path: `/api/v1/purchase-import`

## Pair

`POST /pair` (public, throttled 10/min/IP)

```json
{ "code": "123456", "label": "Chrome on Windows" }
```

`200`

```json
{ "data": { "token": "long-random-token", "company": "ZamZam International", "paired_at": "..." } }
```

The code is one-time and expires after 10 minutes. The token is shown once; the server stores only its SHA-256 hash.

## Capture a page

`POST /items` with `Authorization: Bearer <token>`

```json
{
  "source": "alibaba",
  "source_url": "https://www.alibaba.com/product-detail/...",
  "title": "Wireless Earbuds",
  "items": [{
    "title": "Wireless Earbuds",
    "price": 8.5,
    "currency": "USD",
    "moq": 20,
    "description": "Bluetooth earbuds …",
    "images": ["https://cbu01.alicdn.com/..."],
    "videos": ["https://.../video.mp4"],
    "variants": [
      { "options": { "Color": "Black" }, "price": 8.5, "moq": 1 }
    ]
  }]
}
```

- `source` is `alibaba` or `1688`; `source_url` must be on that marketplace.
- Up to 5 items, 15 images, 8 videos per item.
- Media URLs are checked again when downloaded; only Alibaba/1688 property hosts are accepted.
- The capture is stored as `supplier_imports` with `status = pending`; the admin reviews it in the ERP.

`201`

```json
{ "data": { "id": 42, "status": "pending" } }
```

Errors are JSON with `message`; invalid/used/expired pairing codes are `422`, a missing token is `401`.
