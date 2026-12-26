import { createHash } from 'node:crypto'
import { mkdir, readFile, rename, writeFile } from 'node:fs/promises'
import path from 'node:path'

/**
 * The only way a message leaves this bridge. The ERP may hand over several
 * messages at once (a staff member pressing Send quickly, an answer followed
 * by photos); they wait here in one line and go out one at a time:
 *
 *  - a pause between any two messages (longer between different chats);
 *  - a cap per hour, per day and per chat;
 *  - the same text to the same chat twice in a minute goes once;
 *  - a message that waited too long is failed, never sent late;
 *  - a warning from WhatsApp, a restriction, a ban or repeated failures stop
 *    sending until a person turns it on again. Nothing is retried by itself.
 *
 * None of this makes an unofficial client allowed by WhatsApp. It keeps the
 * number away from bursts and stops early when WhatsApp complains.
 */

const HOUR = 3_600_000
const DAY = 24 * HOUR

export const LIMITS = {
  gap_seconds: { min: 5, max: 120, fallback: 8 },
  per_hour: { min: 1, max: 120, fallback: 60 },
  per_day: { min: 1, max: 1000, fallback: 300 },
}

export const EXPIRY_MS = 30 * 60_000
export const DUPLICATE_MS = 60_000
export const PER_CHAT_PER_HOUR = 30
export const MAX_QUEUED = 200
export const MAX_FAILURES = 3
/** A photo link that does not open is the ERP's fault, not WhatsApp's: it never pauses the number. */
const PHOTO_UNREACHABLE = /failed to fetch stream/i
const MAX_REMEMBERED = 1000

/** Whatever the ERP asks for is held inside these bounds. */
export function clampLimits (input = {}) {
  return Object.fromEntries(Object.entries(LIMITS).map(([key, { min, max, fallback }]) => {
    const value = Math.trunc(Number(input?.[key]))

    return [key, Number.isFinite(value) && value > 0 ? Math.min(max, Math.max(min, value)) : fallback]
  }))
}

/** True when an error says WhatsApp itself is holding the account back. */
export function isRestriction (error) {
  const code = Number(error?.output?.statusCode ?? error?.statusCode ?? error?.data)

  return [403, 429, 463].includes(code) || /rate-overlimit|restricted|too many/i.test(String(error?.message ?? ''))
}

function contentHash (message) {
  return createHash('sha256').update(`${message.type}\n${message.text ?? ''}\n${message.media_url ?? ''}`).digest('hex')
}

export class SendQueue {
  constructor ({ dir, logger, transmit, isReady, report, onPause, now = Date.now, random = Math.random }) {
    this.dir = dir
    this.file = path.join(dir, 'send.json')
    this.logger = logger
    this.transmit = transmit
    this.isReady = isReady
    this.report = report
    this.onPause = onPause
    this.now = now
    this.random = random
    this.state = { queue: [], log: [], done: [], rejections: [], paused: null, failures: 0, limits: clampLimits() }
    this.loading = null
    this.saving = Promise.resolve()
    this.timer = null
    this.busy = false
    this.stopped = false
  }

  load () {
    this.loading ??= this.read()

    return this.loading
  }

  async read () {
    try {
      this.state = { ...this.state, ...JSON.parse(await readFile(this.file, 'utf8')) }
    } catch {
      return
    }

    // A message that was leaving when the process stopped may or may not have
    // gone. Sending it again could double it, so it is failed instead.
    const interrupted = this.state.queue.filter((message) => message.in_flight)
    this.state.queue = this.state.queue.filter((message) => !message.in_flight)
    interrupted.forEach((message) => this.finish(message.id, 'failed', 'interrupted'))

    if (interrupted.length > 0) {
      await this.save()
    }
  }

  save () {
    this.saving = this.saving.then(async () => {
      await mkdir(this.dir, { recursive: true })
      await writeFile(`${this.file}.tmp`, JSON.stringify(this.state), { mode: 0o600 })
      await rename(`${this.file}.tmp`, this.file)
    }).catch((error) => this.logger.error({ err: error }, 'could not save the send queue'))

    return this.saving
  }

  /** @returns {Promise<{ok: true, position: number}|{ok: false, reason: string}>} */
  async enqueue (message) {
    await this.load()

    if (this.state.paused) {
      return { ok: false, reason: 'paused' }
    }

    // The ERP repeating a request must not send a second copy.
    if (this.knows(message.id) || this.state.queue.some((queued) => queued.id === message.id)) {
      return { ok: true, position: 0 }
    }

    const hash = contentHash(message)
    const now = this.now()
    const repeated = this.state.queue.some((queued) => queued.to === message.to && queued.hash === hash) ||
      this.state.log.some((sent) => sent.to === message.to && sent.hash === hash && now - sent.at < DUPLICATE_MS)

    if (repeated) {
      return { ok: false, reason: 'duplicate' }
    }

    if (this.state.queue.length >= MAX_QUEUED) {
      return { ok: false, reason: 'queue_full' }
    }

    this.state.limits = clampLimits(message.limits)
    this.state.queue.push({
      id: message.id,
      to: message.to,
      type: message.type,
      text: message.text ?? '',
      media_url: message.media_url ?? null,
      hash,
      queued_at: now,
    })
    await this.save()
    this.kick()

    return { ok: true, position: this.state.queue.length }
  }

  /** Sends at most one message. Returns how long to wait before the next step, or null when there is nothing to do. */
  async step () {
    await this.load()
    const head = this.state.queue[0]

    if (!head || this.state.paused) {
      return null
    }

    const now = this.now()

    if (now - head.queued_at > EXPIRY_MS) {
      return this.drop(head, 'expired')
    }

    this.state.log = this.state.log.filter((sent) => sent.at > now - DAY)

    if (this.state.log.filter((sent) => sent.to === head.to && sent.at > now - HOUR).length >= PER_CHAT_PER_HOUR) {
      return this.drop(head, 'chat_limit')
    }

    if (!this.isReady()) {
      return 5000
    }

    const wait = this.waitFor(head, now)

    if (wait > 0) {
      return wait
    }

    head.in_flight = true
    await this.save()

    let failure = null

    try {
      await this.transmit(head)
    } catch (error) {
      this.logger.warn({ err: error, id: head.id }, 'message was not sent')

      if (PHOTO_UNREACHABLE.test(String(error?.message ?? ''))) {
        failure = 'photo'
      } else {
        failure = isRestriction(error) ? 'restricted' : 'send_error'
      }
    }

    this.state.queue = this.state.queue.filter((queued) => queued.id !== head.id)

    if (failure === null) {
      this.state.log.push({ at: this.now(), to: head.to, hash: head.hash })
      this.state.failures = 0
      this.finish(head.id, 'sent', null)
    } else if (failure === 'photo') {
      this.finish(head.id, 'failed', failure)
    } else {
      this.state.failures += 1
      this.finish(head.id, 'failed', failure)

      if (failure === 'restricted' || this.state.failures >= MAX_FAILURES) {
        await this.pause(failure)
      }
    }

    await this.save()

    return this.state.queue.length > 0 ? 0 : null
  }

  async drop (message, reason) {
    this.state.queue = this.state.queue.filter((queued) => queued.id !== message.id)
    this.finish(message.id, 'failed', reason)
    await this.save()

    return this.state.queue.length > 0 ? 0 : null
  }

  waitFor (head, now) {
    const { gap_seconds: gap, per_hour: perHour, per_day: perDay } = this.state.limits
    const last = this.state.log.at(-1)
    let earliest = now

    if (last) {
      // Drawn once per message: a shorter pause inside one chat (text, then its photos), longer between chats.
      const [low, high] = last.to === head.to ? [Math.max(3, gap / 2), gap] : [gap, gap * 2]
      head.delay ??= low + this.random() * (high - low)
      earliest = last.at + head.delay * 1000
    }

    for (const [span, cap] of [[HOUR, perHour], [DAY, perDay]]) {
      const inWindow = this.state.log.filter((sent) => sent.at > now - span)

      if (inWindow.length >= cap) {
        earliest = Math.max(earliest, inWindow[inWindow.length - cap].at + span)
      }
    }

    return Math.max(0, Math.ceil(earliest - now))
  }

  finish (id, status, reason) {
    this.state.done.push(id)
    this.state.done = this.state.done.slice(-MAX_REMEMBERED)
    this.report(id, status, reason)
  }

  knows (id) {
    return this.state.done.includes(id)
  }

  /** WhatsApp refused a message after it left. Three in an hour, or one restriction, stops sending. */
  async rejected (restricted) {
    await this.load()
    const now = this.now()
    this.state.rejections = [...this.state.rejections.filter((at) => at > now - HOUR), now]

    if (restricted || this.state.rejections.length >= MAX_FAILURES) {
      await this.pause(restricted ? 'restricted' : 'send_error')
    }

    await this.save()
  }

  /** Stops sending and fails everything still waiting. */
  async pause (reason) {
    await this.load()

    if (this.state.paused?.reason === reason) {
      return
    }

    this.state.paused = { reason, at: this.now() }
    const waiting = this.state.queue.filter((message) => !message.in_flight)
    this.state.queue = this.state.queue.filter((message) => message.in_flight)
    waiting.forEach((message) => this.finish(message.id, 'failed', reason))
    await this.save()
    this.onPause(reason)
  }

  async resume () {
    await this.load()
    this.state.paused = null
    this.state.failures = 0
    this.state.rejections = []
    await this.save()
    this.kick()
  }

  kick (delayMs = 0) {
    if (this.stopped || this.busy || this.timer) {
      return
    }

    this.timer = setTimeout(async () => {
      this.timer = null
      this.busy = true
      let wait = null

      try {
        wait = await this.step()
      } catch (error) {
        this.logger.error({ err: error }, 'send queue failed')
        wait = 5000
      } finally {
        this.busy = false
      }

      // A message handed over while the step was finishing would otherwise sit unnoticed.
      if (wait === null && this.state.queue.length > 0 && !this.state.paused) {
        wait = 0
      }

      if (wait !== null) {
        // Looked at again at least once a minute, so an old message expires on time.
        this.kick(Math.min(wait, 60_000))
      }
    }, delayMs)
  }

  stop () {
    this.stopped = true
    clearTimeout(this.timer)
    this.timer = null
  }

  /** True once the ERP has ever asked this session to send. */
  get used () {
    return this.state.queue.length > 0 || this.state.done.length > 0
  }

  snapshot () {
    const now = this.now()

    return {
      paused: this.state.paused?.reason ?? null,
      queued: this.state.queue.length,
      sent_last_hour: this.state.log.filter((sent) => sent.at > now - HOUR).length,
      sent_last_day: this.state.log.filter((sent) => sent.at > now - DAY).length,
    }
  }
}
