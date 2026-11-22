# Email inbox: receiving mail through Cloudflare (setup)

How mail sent to `info@yourdomain` gets into the ERP's Email inbox. Plan and decisions: `docs/email-inbox-plan.md`.
The ERP side of the connection (the mailbox, its forwarding address, the test mail, the signature and how the inbox
behaves) is **CRM → Emails → Email inbox settings**. The same six steps are also written on that page, with the Worker code and a Copy
button, under **Show setup steps**.

## How it works

```
sender --> Cloudflare Email Routing --> Email Worker --POST raw message--> ERP  webhooks/email/{mailbox}/{token}
```

- Cloudflare Email Routing receives the mail for your domain (it needs the domain's DNS on Cloudflare; turning
  it on replaces the domain's MX records, so do not turn it on for a domain whose mailboxes still live elsewhere).
- The Worker (`docs/email-inbox/cloudflare-email-worker.js`, about 40 lines, no npm packages) posts the **raw
  message** to the mailbox's forwarding address and nothing else.
- The ERP reads the message (names, Bangla text, attachments), joins it to its conversation, matches the sender to a
  customer, and shows it in Email.
- Sending is separate: replies go out through the site's SMTP account (Integrations → Email Setup), for example
  Cloudflare Email Sending, Brevo or Amazon SES.

## Steps in the ERP (once per address)

1. **CRM → Emails → Email inbox settings → Add mailbox**: a name, the address (for example `info@yourdomain.com`) and, when the
   company has several sites, which site's email account sends the replies (Integrations → Email Setup must be filled
   in for that site: Cloudflare Email Sending, Brevo, Amazon SES or any SMTP service).
2. The page shows the mailbox's **forwarding address once**. Copy it now: only a hash is kept, and anyone who has the
   address can put mail into the mailbox. **New token** makes another one and stops the old one at once.

## Steps on Cloudflare (once per domain)

1. **Email → Email Routing** of the domain: turn it on and let Cloudflare add its MX and SPF records. A domain that
   already receives mail somewhere else: stop here, do not switch it.
2. **Add a fallback destination** under Destination addresses (for example the owner's Gmail) and verify it from
   the mail Cloudflare sends there. It is where a message goes if the ERP cannot take it, so no mail is lost.
3. **Workers & Pages → Create → Worker.** Name it `erp-email-inbox`, press **Edit code**, replace the code with
   the contents of `docs/email-inbox/cloudflare-email-worker.js`, **Deploy**.
4. In the Worker's **Settings → Variables and Secrets** add:
   - `INBOX_URL` as a **Secret**: the forwarding address of the mailbox, copied from the ERP (CRM → Emails → Email inbox settings).
   - `FALLBACK` as a **Text** variable: the verified fallback address from step 2.
5. **Email Routing → Routing rules → Custom addresses → Create address:** `info` → action **Send to a Worker** →
   `erp-email-inbox`. Repeat for each address (`sales`, `support`...), or use a catch-all rule.
6. In the ERP press **Send a test mail to this address** (CRM → Emails → Email inbox settings), or write to the address from another
   account. The mail appears in **CRM → Email** within a few seconds, and the status on the Connection card changes from
   "Waiting for the first email" to "Receiving, last mail …".

`COPY_TO` (optional, a **Text** variable, a verified Email Routing address such as a Gmail): every message goes to the ERP **and** a copy goes to this address, so one Worker serves both the ERP inbox and a Gmail. It is separate from `FALLBACK`, which is only used when the ERP cannot take the mail (the same address may be used for both). The Worker logs `a copy was forwarded to …` when the copy left. Gmail hides a copy of a mail you sent from the very same Gmail account, so test with a different sender, and look in Spam too.

**Several mailboxes, one Worker (`ROUTES`).** Every mailbox in the ERP has its own forwarding address and token, so each needs its own entry. Add one **Secret** variable `ROUTES` with JSON that names each receiving address, its mailbox's forwarding address and, if wanted, its own copy and fallback address:

```json
{
  "admin@example.com": { "url": "https://erp.example.com/webhooks/email/1/TOKEN1", "copy": "me@gmail.com" },
  "sales@example.com": { "url": "https://erp.example.com/webhooks/email/2/TOKEN2", "copy": "sales@gmail.com" }
}
```

An address that is not in `ROUTES` uses `INBOX_URL`, `COPY_TO` and `FALLBACK`. Point every address's routing rule (step 5) to this same Worker. **New token** on a mailbox changes its address, so update that entry too.

Without `FALLBACK` the Worker tells the sender the message did not arrive when the ERP is down, instead of losing
it quietly. With it, the message lands in the fallback mailbox and nobody is told anything went wrong.

## When the sender gets "Temporary problem, please try again later"

That sentence is the Worker's own answer (`555 5.7.1 Temporary problem...` in the sender's bounce): the Worker ran, but
it could not hand the message to the ERP, and there is no `FALLBACK`. The Worker writes the real cause to its log:
**Workers & Pages → `erp-email-inbox` → Logs** (turn on **Real-time Logs**, send a mail again, read the line that starts
with `ERP email inbox:`). What the line means:

| Log line | Cause and fix |
|---|---|
| `INBOX_URL is not set...` | The variable is missing or has another name. Add `INBOX_URL` as a Secret, then **Deploy** again. |
| `Invalid URL` / `Failed to parse URL` | `INBOX_URL` is not the whole address. Copy it again from the ERP (CRM → Emails → Email inbox settings → Connection). |
| `The ERP answered 404` | Wrong token or mailbox (also after **New token**: the old address is dead). Copy the new address into `INBOX_URL`. |
| `The ERP answered 409 ... mailbox_not_receiving` | The mailbox is switched off or set to "only sends". Turn receiving on in the ERP. |
| `The ERP answered 403` (an HTML page) | Cloudflare's own protection on the ERP's domain (Bot Fight Mode, a WAF rule) blocked the Worker. Add a skip rule for the path `/webhooks/email/` on the ERP's domain. |
| `The ERP answered 500` / `502` / `503` | The ERP itself failed or is down or being deployed: look in the ERP's Deploy Error Logs; try again in a minute. |
| `fetch failed` / `Network connection lost` | The ERP's address does not answer from Cloudflare (DNS, certificate, server down). Open the address in a browser: a `404` or `405` page is fine, a timeout is not. |

Set `FALLBACK` (step 4) so a message is never refused while you fix it.

## What the ERP accepts (the contract)

`POST /webhooks/email/{mailbox}/{token}`

| | |
|---|---|
| Body | the raw message (`message/rfc822`), up to **15 MB** (the web server's request limit is 16 MB) |
| Header `X-Envelope-From` | optional; used only when the message has no From header |
| `200 {"ok":true,"duplicate":false}` | kept |
| `200 {"ok":true,"duplicate":true}` | already held (the same Message-ID): nothing changed |
| `404` | unknown mailbox or wrong token (the same answer for both) |
| `409 mailbox_not_receiving` | the token is right but the mailbox is switched off or send-only |
| `413 message_too_large` | over 15 MB |
| `422 unreadable_message` | not a readable email message |

The token is a secret in the address: anyone who has the address can put mail into that mailbox, so treat it like a
password. A new token (CRM → Emails → Email inbox settings → New token) stops the old address at once. Only a hash of it is stored.

## Limits and notes

- The Worker script was run against stand-in messages (success, ERP error with and without fallback, too large)
  but not against Cloudflare itself: check step 6 above after deploying.
- Plain mail and mail with files up to 15 MB are kept. `<style>` blocks in HTML mail are removed (inline styles
  stay), so some newsletters look plainer than in Gmail.
- No read tracking, no auto-reply and no pictures loaded from other servers unless the mailbox allows it.

## Who may open which mailbox

By default everyone with CRM access (`crm.view`) opens every mailbox of the company. To keep a person to some mailboxes
only (for example a sales admin to `sales@`): **Users → edit the person → Company Access → Email mailboxes this person
can open**, choose the mailboxes, save. Only a Super Admin sees this field enabled. Empty means all mailboxes again.

A limited person does not see the other mailboxes anywhere: not in the mailbox switcher, not through a changed address,
not in the list, search, the Inbox number or an opened conversation, not for file downloads, not as someone a
conversation can be given to, and no bell or phone alert for their new mail. The limit is per company. A person limited
to mailboxes that were later deleted sees "No mailbox for you", never everything. Mailbox settings (Settings → Email
inbox) need Settings access and are not limited by this.


## Importing the old mailboxes (IMAP)

To bring the mail of an existing mail account (for example Hostinger) into a mailbox here: open **CRM → Emails → Email inbox settings**, pick the ERP mailbox (make one first with **Add mailbox**), press **Import mail**, and enter the old account's email address and password. The server is `imap.hostinger.com`, port `993` for Hostinger (another provider: the IMAP server name it gives). Do one mailbox at a time; the old address and the ERP mailbox should be the same address.

- It reads the **Inbox** and the **Sent** folder (Spam, Trash and Drafts are left out). It only reads: nothing on the old server is changed, moved or deleted, and its "unread" marks stay as they were.
- The mail keeps its own date, is already marked read, and sends no staff alert, no rule and no AI answer. Sent mail shows under **Sent**.
- The **Import** card on the settings page shows the progress and refreshes itself. A big mailbox takes a while; it runs on the queue in rounds of about 45 seconds, so the queue worker must be running (production uses Redis with a supervised worker).
- Starting it again is safe: a mail already held (same Message-ID) is skipped. If it stopped with an error, starting it again carries on.
- The password is kept encrypted only while the import runs and is removed when it ends or stops. The queue carries only the import's number.
- A reply you sent can end up as its own conversation when the mail it answered is not in the same import. Messages from different mailboxes are never mixed.
