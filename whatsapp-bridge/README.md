# WhatsApp Web bridge

A small Node.js service that links the **WhatsApp Business app** to the ERP
the same way **web.whatsapp.com** does — by scanning a QR code — and archives
every 1:1 chat into the ERP Inbox:

- the full chat history the phone shares when the device is linked, then every
  new message (sent from the phone or received from customers);
- photos, videos, voice notes, documents and stickers (stored privately per company);
- the WhatsApp contact list (saved in the `whatsapp_contacts` table and linked
  to the matching Customer/Lead by phone).

The ERP keeps its own copy. Logging out, deleting the channel or the number
being banned never deletes archived chats, messages or contacts, and a
"delete for everyone" only marks the archived message as deleted.

It is built on [Baileys](https://github.com/WhiskeySockets/Baileys), an
unofficial WhatsApp Web client — not a Meta API — so WhatsApp can unlink,
restrict or ban a number that uses it. Use it only on your own number.

**Sending.** The bridge sends only what the ERP hands to it, and the ERP sends
nothing until a super admin turns replies on for a number and accepts the risk
(see `docs/whatsapp-web-rules.md`). See [Sending](#sending) for how it paces.

Groups, status updates and channels are skipped; only 1:1 chats are archived.

## Run it

Needs Node.js 20+ and a persistent folder for the linked-device credentials
and the undelivered-event outbox.

```bash
cd whatsapp-bridge
npm ci --omit=dev
BRIDGE_API_KEY="<random 32+ characters>" DATA_DIR=/var/lib/wa-bridge npm start
```

Or with Docker (e.g. a separate Coolify application using this folder's
`Dockerfile`):

```bash
docker build -t wa-bridge whatsapp-bridge
docker run -d --restart unless-stopped -p 3100:3100 \
  -e BRIDGE_API_KEY="<random 32+ characters>" \
  -v wa-bridge-data:/data wa-bridge
```

| Variable         | Default  | Meaning                                                         |
|------------------|----------|-----------------------------------------------------------------|
| `BRIDGE_API_KEY` | required | Shared key the ERP uses to call the bridge (24+ characters).    |
| `DATA_DIR`       | `./data` | Credentials + outbox. **Must be persistent** or every redeploy needs a new QR scan. |
| `PORT`           | `3100`   | HTTP port.                                                      |
| `MAX_MEDIA_MB`   | `64`     | Larger attachments are archived as messages without the file.   |
| `ALLOWED_WEBHOOK_HOSTS` | empty | Comma-separated ERP host names a session may deliver to (e.g. `app.zamzamint.com`). Empty allows any host. |
| `BRIDGE_BROWSER` | `ubuntu:Desktop` | Device identity shown in WhatsApp's Linked devices, as `<system>:<browser>` (systems: `ubuntu`, `macos`, `windows`, `baileys`). Change it and restart; it applies the next time a QR code is scanned. See below. |
| `LOG_LEVEL`      | `info`   | pino log level.                                                 |

**Device identity (`BRIDGE_BROWSER`).** The default `ubuntu:Desktop` asks the
phone for the full chat history. WhatsApp closes "Desktop" logins that claim
to be Mac OS or Windows right after the handshake (checked 2026-10-19: no QR
code, error 428 "Connection Terminated"), so do not use `macos:Desktop` or
`windows:Desktop`. If the phone says "Couldn't link device", try
`ubuntu:Chrome` or `baileys:Desktop`; with a non-Desktop identity the phone may
share only the recent chats instead of the whole history. The start-up log line shows
the identity in use.

**Why a connection fails.** Every time the WhatsApp connection closes, the
bridge logs `connection closed` with the code and reason, and the ERP page
shows the last error under the status. Codes: 401 logged out from the phone,
403 banned, 408 QR not scanned in time, 428 WhatsApp closed the connection,
440 replaced by another login with the same credentials, 515 restart needed
(normal right after scanning).

Run **one** bridge instance per data folder. The bridge must be able to reach
the ERP's public URL (`APP_URL`), and the ERP must be able to reach the bridge.
Keep the bridge off the public internet where possible (private network or
firewall); every API call needs the API key either way.

PHP's `post_max_size` / `upload_max_filesize` and the web server's body limit
on the ERP must allow the largest media you want archived.

## Link a number

1. ERP → CRM → **WhatsApp Web Login**: enter the bridge URL and the same API key, save.
2. Enter a name and click **Show QR code**.
3. On the phone: WhatsApp Business → Settings → **Linked devices** → **Link a device**, scan.
4. The page shows the history sync progress and the number of chats,
   messages and contacts saved. Chats appear in the CRM Inbox.

## Sending

Messages wait in one queue per number (kept on disk in `DATA_DIR/<session>/send.json`)
and leave one at a time:

| Rule | Value |
|---|---|
| Pause between two messages | 8 s default (5–120 s); between different chats up to twice that |
| Per hour / per day | 60 / 300 default (never above 120 / 1000) |
| One chat | at most 30 an hour |
| Same text to the same chat | once a minute |
| Waiting longer than 30 minutes | failed, never sent late |

The ERP may lower or raise the pause and the hourly and daily numbers inside the
bounds above; it cannot switch them off.

Sending **stops by itself** when WhatsApp warns that the account is messaging
too much, restricts it (error 463, 429 or 403), refuses three messages in an
hour, when three sends in a row fail, or when the number is logged out, banned
or opened elsewhere. It stays stopped until a person resumes it on the ERP page.
Nothing is retried by itself, and a message that was leaving when the bridge
restarted is failed rather than sent twice.

None of this makes an unofficial client allowed by WhatsApp. It keeps the
number away from bursts and stops early.

## WhatsApp Business labels

The bridge reads the labels of the linked phone and which customer chats carry
them, and passes them to the ERP. It never adds, renames or removes a label on
WhatsApp. Changes made on the phone arrive as they happen. A number linked
before the bridge read labels reads them once, about 20 seconds after it
connects; the ERP can ask for them again at any time. Group chats and labels on
single messages are left out. Changes are gathered for half a second and sent
together, up to 200 in one event, so reading thousands of them does not hold up
new messages.

## How it talks to the ERP

- ERP → bridge (`Authorization: Bearer <BRIDGE_API_KEY>`):
  `PUT /sessions/{id}` (start, body `webhook_url` + `webhook_secret`),
  `GET /sessions/{id}` (status + QR as a data URL), `DELETE /sessions/{id}` (log out).
  `POST /sessions/{id}/messages` (`id`, `to`, `type` text or image, `text`,
  `media_url`, `limits`; answers 202 queued or 409 with a reason),
  `POST /sessions/{id}/resume` (after sending stopped itself),
  `POST /sessions/{id}/labels` (read the phone's labels again; 202, or 409 while
  not connected).
  `GET /health` needs no key and answers only `{"ok": true}`.
- Bridge → ERP: `POST /webhooks/whatsapp-web/{channel}` JSON events
  (`connection`, `messages`, `contacts`, `history`, `send_status`,
  `send_paused`, `labels`, `label_chats`) and
  `POST /webhooks/whatsapp-web/{channel}/media` raw bytes, all signed with
  `X-Bridge-Signature: sha256=<HMAC-SHA256>` using the channel's secret.
- Every event is written to `DATA_DIR/<session>/outbox` before sending and
  only removed after the ERP answers 2xx, so an ERP outage or bridge restart
  does not lose messages; delivery retries with back-off.

## Tests

```bash
npm test
```
