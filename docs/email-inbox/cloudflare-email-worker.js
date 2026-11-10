// Cloudflare Email Worker for the ERP's Email inbox (docs/email-inbox-setup.md).
// It hands every message Email Routing receives to the ERP, which reads and files it.
//
// Variables of the Worker (Settings -> Variables and Secrets):
//   INBOX_URL  (secret)   the forwarding address of the mailbox, copied from the ERP (Settings -> Email)
//   FALLBACK   (optional) a verified Email Routing address (for example a Gmail) that gets the message
//                         whenever the ERP cannot take it, so no mail is ever lost
//   COPY_TO    (optional) a verified Email Routing address (for example a Gmail) that gets a copy of EVERY
//                         message, as well as the ERP. A failed copy never stops the ERP from getting the mail.
//
// No npm packages: this file can be pasted into the Cloudflare dashboard's Worker editor as it is.

const MAX_BYTES = 15 * 1024 * 1024; // the ERP takes messages up to 15 MB

export default {
  async email(message, env, ctx) {
    // Too big for the ERP: keep it safe in the fallback mailbox, else tell the sender.
    if (message.rawSize > MAX_BYTES) {
      await rescue(message, env, "Message too large");
      return;
    }

    try {
      if (!env.INBOX_URL) {
        throw new Error("INBOX_URL is not set in this Worker's Variables and Secrets");
      }

      const raw = await new Response(message.raw).arrayBuffer();
      // Log how big the message is and how much was handed over: a message that arrives without its text or files shows a smaller second number.
      console.log("ERP email inbox: message " + message.rawSize + " bytes, sending " + raw.byteLength + " bytes");
      const response = await post(env.INBOX_URL, raw, message.from);

      if (response.ok) {
        await copy(message, env);
        return;
      }

      const detail = (await response.text().catch(() => "")).slice(0, 300);
      throw new Error("The ERP answered " + response.status + " " + detail);
    } catch (error) {
      // The sender only ever sees "Temporary problem"; the real cause is written to the Worker's logs (Workers & Pages -> the Worker -> Logs).
      console.error("ERP email inbox: " + (error && error.message ? error.message : String(error)));
      await rescue(message, env, "Temporary problem, please try again later");

      if (env.COPY_TO && env.COPY_TO !== env.FALLBACK) {
        await copy(message, env);
      }
    }
  },
};

// An extra copy for a person's own mailbox. It never decides whether the ERP got the mail.
async function copy(message, env) {
  if (!env.COPY_TO) {
    return;
  }

  try {
    await message.forward(env.COPY_TO);
  } catch (error) {
    console.error("ERP email inbox: the copy to COPY_TO failed: " + (error && error.message ? error.message : String(error)));
  }
}

async function rescue(message, env, reason) {
  if (env.FALLBACK) {
    await message.forward(env.FALLBACK);
    return;
  }

  // Without a fallback address the sender is told the message did not arrive, instead of it being lost quietly.
  message.setReject(reason);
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
      console.error("ERP email inbox: redirected (" + response.status + ") to " + new URL(url).origin + " - update INBOX_URL to this address");
      continue;
    }

    return response;
  }

  throw new Error("Too many redirects from INBOX_URL");
}
