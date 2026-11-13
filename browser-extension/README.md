# Alibaba / 1688 purchase import extension

This extension reads the product page **you already have open** on Alibaba or 1688 and sends its title, description, price, images, videos and best-effort variations to the ERP. Nothing is scraped on the server.

## Install

### Chrome or Edge

1. Open `chrome://extensions` (or `edge://extensions`).
2. Turn on **Developer mode**.
3. **Load unpacked** and choose this `browser-extension` folder.
4. Pin the extension.

### Firefox

1. Copy `manifest.firefox.json` over `manifest.json` (keep a backup).
2. Open `about:debugging#/runtime/this-firefox`.
3. **Load Temporary Add-on** and choose `manifest.json`.
4. Firefox removes temporary add-ons when it closes; for a permanent install the file needs signing.

## Pair and capture

1. In the ERP open **Purchasing → Purchases → New purchase → Import from supplier link**.
2. Press **Pair browser extension**. Keep this modal open.
3. In the extension paste the ERP server address and the six-digit code; press **Pair**.
4. Open a product page on Alibaba or 1688, then press **Capture this page**.
5. The capture appears in **Supplier import** within 15 seconds. Press **Review & import**, set the selling price, quantity, supplier and warehouse, and import.

The capture creates a **Draft purchase** and an **Upcoming / pre-order** product. The product becomes normal and available only when the purchase reaches **Received** with stock. Product media is downloaded in the background; videos are compressed with FFmpeg when the ERP server has it.

## Where media comes from

The extension only accepts page and media hosts on Alibaba/1688 properties (`alibaba.com`, `1688.com`, `alicdn.com`, `taobao.com`, `tbcdn.cn`, `126.net`). Private/local URLs are not accepted by the server.

## Limits

- A capture can contain up to 5 products, 15 images and 8 videos. The review panel imports the first product.
- Variation detection is best-effort because Alibaba/1688 change their markup; review the product after import.
- The extension needs the product page reloaded after installation/update so its content script is present.

## Local development

The published manifests do not include `http://localhost/*` or `http://127.0.0.1/*` (audit SEC-22). To test against a local ERP, add those two entries to `host_permissions` in your own copy of the manifest; do not commit that change.
