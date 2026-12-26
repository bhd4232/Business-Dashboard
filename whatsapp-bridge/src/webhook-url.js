// Where the bridge may deliver events (audit SEC-25). With ALLOWED_WEBHOOK_HOSTS
// set (comma-separated host names), a session can only point at one of those
// hosts, so a leaked API key cannot aim the bridge at an internal address.
// Unset keeps the old behaviour: any http(s) URL.

export function parseAllowedHosts (value) {
  return String(value ?? '')
    .split(',')
    .map((host) => host.trim().toLowerCase())
    .filter((host) => host !== '')
}

export function validWebhookUrl (value, allowedHosts = []) {
  try {
    const url = new URL(String(value))

    if (!['http:', 'https:'].includes(url.protocol)) {
      return false
    }

    return allowedHosts.length === 0 || allowedHosts.includes(url.hostname.toLowerCase())
  } catch {
    return false
  }
}

// A photo the bridge is asked to send: https from anywhere (product photos may
// sit on another host), plain http only from the ERP's own listed host.
export function validMediaUrl (value, allowedHosts = []) {
  try {
    const url = new URL(String(value))

    return url.protocol === 'https:' ||
      (url.protocol === 'http:' && [...allowedHosts, 'localhost', '127.0.0.1'].includes(url.hostname.toLowerCase()))
  } catch {
    return false
  }
}
