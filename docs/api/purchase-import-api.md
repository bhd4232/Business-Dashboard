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

- `source` is `alibaba`, `1688` or `amazon`; `source_url` must be on that marketplace. Amazon accepts `amazon.com`, `amazon.ae`, `amazon.co.uk`, `amazon.de` and `amazon.in`.
- Up to 5 items, 15 images, 8 videos per item.
- Media URLs are checked again when downloaded; only the page/media hosts configured in `config/supplier_import.php` are accepted (Alibaba/1688 and Amazon media domains).
- The capture is stored as `supplier_imports` with `status = pending`; the admin reviews it in the ERP.

`201`

```json
{ "data": { "id": 42, "status": "pending" } }
```

Errors are JSON with `message`; invalid/used/expired pairing codes are `422`, a missing token is `401`.

## Upload media from the browser

`POST /media` with `Authorization: Bearer <token>` and `multipart/form-data`

| Field | Notes |
|---|---|
| `file` | Required. JPEG/PNG/WebP/AVIF/GIF up to 10 MB, or MP4/WebM/MOV up to 120 MB. |
| `kind` | `image` or `video`; must match the file. |
| `original_url` | The marketplace media URL it replaces (used to skip the CDN download). |
| `sort_order` | Optional order within the item. |

The media route has its own 130 MB Nginx/PHP body limit (a 120 MB video plus multipart overhead); every other request keeps the app's normal 16 MB limit. Coolify/Traefik must allow the same body size on deploy.

`201`

```json
{ "data": { "id": 7, "kind": "image", "size": 18342 } }
```

The extension uploads the files it can read from the owner's browser before it posts the capture. It sends the returned ids as `uploaded_images` / `uploaded_videos` on the item:

```json
{
  "images": ["https://cbu01.alicdn.com/..."],
  "uploaded_images": [7, 8],
  "videos": [],
  "uploaded_videos": []
}
```

Only ids belonging to the paired company and the matching kind are attached. The original URL arrays stay in the payload, so if an upload failed or is missing, `ImportSupplierMediaJob` still tries the marketplace CDN. When the capture is discarded, its private uploads are deleted; after a successful import the job copies the file into product media and deletes the private copy.
