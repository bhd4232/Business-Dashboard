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
