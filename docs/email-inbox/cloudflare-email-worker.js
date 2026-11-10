// Cloudflare Email Worker for the ERP's Email inbox (docs/email-inbox-setup.md).
// It hands every message Email Routing receives to the ERP, which reads and files it.
//
// One Worker can serve many mailboxes. Variables of the Worker (Settings -> Variables and Secrets):
//
//   ROUTES     (secret, optional) JSON: one entry per receiving address, each with the mailbox's own forwarding address
//              copied from the ERP (Settings -> Email) and, if wanted, its own copy / fallback address:
//                {
//                  "admin@noorsolaren.com":   { "url": "https://.../webhooks/email/1/TOKEN1", "copy": "me@gmail.com" },
//                  "sales@noorsolaren.com":   { "url": "https://.../webhooks/email/2/TOKEN2", "copy": "sales@gmail.com", "fallback": "me@gmail.com" }
//                }
//   INBOX_URL  (secret)   the forwarding address of ONE mailbox, used for every address that is not in ROUTES
//   COPY_TO    (optional) a verified Email Routing address that gets a copy of EVERY message that has no "copy" of its own
//   FALLBACK   (optional) a verified Email Routing address that gets the message whenever the ERP cannot take it,
//                         so no mail is ever lost (an entry's own "fallback" wins)
//
// Addresses in "copy" and "fallback" must be Verified in Email Routing -> Destination addresses.
// No npm packages: this file can be pasted into the Cloudflare dashboard's Worker editor as it is.

const MAX_BYTES = 15 * 1024 * 1024; // the ERP takes messages up to 15 MB

export default {
  async email(message, env, ctx) {
    const target = targetFor(message, env);

    // Too big for the ERP: keep it safe in the fallback mailbox, else tell the sender.
    if (message.rawSize > MAX_BYTES) {
      await rescue(message, target, "Message too large");
      return;
    }

    try {
      if (!target.url) {
        throw new Error("No forwarding address for " + message.to + ": add it to ROUTES or set INBOX_URL in this Worker's Variables and Secrets");
      }

      const raw = await new Response(message.raw).arrayBuffer();
      // Log how big the message is and how much was handed over: a message that arrives without its text or files shows a smaller second number.
      console.log("ERP email inbox: " + message.to + " message " + message.rawSize + " bytes, sending " + raw.byteLength + " bytes");
      const response = await post(target.url, raw, message.from);

      if (response.ok) {
        await copy(message, target);
        return;
      }

      const detail = (await response.text().catch(() => "")).slice(0, 300);
      throw new Error("The ERP answered " + response.status + " for " + describe(target.url) + " " + detail);
    } catch (error) {
      // The sender only ever sees "Temporary problem"; the real cause is written to the Worker's logs (Workers & Pages -> the Worker -> Logs).
      console.error("ERP email inbox: " + (error && error.message ? error.message : String(error)));
      await rescue(message, target, "Temporary problem, please try again later");

      if (target.copy && target.copy !== target.fallback) {
        await copy(message, target);
      }
    }
  },
};

// The ERP address, copy address and fallback address for the address the message was sent to.
function targetFor(message, env) {
  let routes = {};

  if (env.ROUTES) {
    try {
      routes = JSON.parse(env.ROUTES);
    } catch (error) {
      console.error("ERP email inbox: ROUTES is not valid JSON: " + error.message);
    }
  }

  const own = {};
  for (const [address, entry] of Object.entries(routes)) {
    own[address.trim().toLowerCase()] = entry || {};
  }

  const entry = own[String(message.to || "").trim().toLowerCase()] || {};

  return {
    url: entry.url || env.INBOX_URL,
    copy: entry.copy || env.COPY_TO,
    fallback: entry.fallback || env.FALLBACK,
  };
}

// An extra copy for a person's own mailbox. It never decides whether the ERP got the mail.
async function copy(message, target) {
  if (!target.copy) {
    return;
  }

  try {
    await message.forward(target.copy);
    console.log("ERP email inbox: a copy was forwarded to " + target.copy);
  } catch (error) {
    console.error("ERP email inbox: the copy to " + target.copy + " failed: " + (error && error.message ? error.message : String(error)));
  }
}

async function rescue(message, target, reason) {
  if (target.fallback) {
    await message.forward(target.fallback);
    return;
  }

  // Without a fallback address the sender is told the message did not arrive, instead of it being lost quietly.
  message.setReject(reason);
}

// Which address was used, with the secret token hidden, so a wrong mailbox number or a stale token can be told apart in the log.
function describe(url) {
  try {
    const parts = new URL(url).pathname.split("/").filter(Boolean);
    return parts.length >= 4 ? "/" + parts.slice(0, 3).join("/") + "/" + "*".repeat(6) + " (token ends " + parts[3].slice(-4) + ")" : new URL(url).pathname;
  } catch (error) {
    return "an invalid address";
  }
}

// POST the message and follow redirects by hand: an automatic redirect turns the POST into a GET and the mail is lost.
async function post(url, raw, from) {
  for (let hop = 0; hop < 4; hop++) {
    const response = await fetch(url, {
      method: "POST",
      redirect: "manual",
      headers: {
        "Content-Type": "message/rfc822",
        "X-Envelope-From": from,
      },
      body: raw,
    });

    const location = response.headers.get("Location");
    if (response.status >= 300 && response.status < 400 && location) {
      url = new URL(location, url).toString();
      console.error("ERP email inbox: redirected (" + response.status + ") to " + new URL(url).origin + " - update the forwarding address to this one");
      continue;
    }

    return response;
  }

  throw new Error("Too many redirects from the forwarding address");
}
