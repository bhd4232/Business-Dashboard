import makeWASocket, {
  BufferJSON,
  DisconnectReason,
  downloadMediaMessage,
  fetchLatestBaileysVersion,
  useMultiFileAuthState,
  WAMessageStatus,
} from '@whiskeysockets/baileys'
import { mkdir, readFile, rm, writeFile } from 'node:fs/promises'
import path from 'node:path'
import QRCode from 'qrcode'
import { chunk, isPersonalChat, lidPairsFromMessages, normalizeContact, normalizeLabel, normalizeLabelAssociation, normalizeMessage, phoneFromJid, splitLiveMessages } from './normalize.js'
import { Outbox, classifyResponse, sign } from './outbox.js'
import { SendQueue } from './sender.js'

const MESSAGE_BATCH = 200
const CONTACT_BATCH = 500
// Labels arrive one at a time, thousands at once when they are read again. They are
// gathered for a moment and sent together, so they never crowd out new messages.
const LABEL_BATCH = 200
const LABEL_GATHER_MS = 500
const QR_PHASE_TIMEOUT = 408
const REPORTED_STATUSES = ['qr', 'qr_expired', 'connected', 'logged_out', 'banned', 'replaced', 'error']
const SENT_CONTENT_KEPT = 500
// WhatsApp keeps labels and which chat carries them in this app state collection.
const LABEL_COLLECTION = 'regular'
// Bumped when the bridge learns to read something new about labels, so every
// already-linked device reads them again once.
const LABEL_READ_VERSION = 1
// Enough time after connecting for the device to have its app state keys.
const LABEL_READ_DELAY_MS = 20_000

/**
 * One linked WhatsApp Web device (one ERP channel). Logs in by QR like
 * web.whatsapp.com, asks WhatsApp for the full chat history, and streams
 * every 1:1 message, contact and media file to the ERP webhook through a
 * disk-backed outbox. It sends only what the ERP hands to the send queue
 * (see sender.js), which paces it and stops at the first sign of trouble.
 */
export class Session {
  constructor ({ id, dataDir, logger, maxMediaBytes, browser }) {
    this.id = id
    this.browser = browser
    this.dir = path.join(dataDir, id)
    this.logger = logger.child({ session: id })
    this.maxMediaBytes = maxMediaBytes
    this.config = null
    this.sock = null
    this.status = 'stopped'
    this.qr = null
    this.phone = null
    this.name = null
    this.lastError = null
    this.lastErrorCode = null
    this.historyProgress = null
    this.lidToPhone = new Map()
    this.stopping = false
    this.reconnectTimer = null
    this.labelTimer = null
    this.labelBuffer = { labels: [], chats: [] }
    this.labelGatherTimer = null

    this.events = new Outbox({
      dir: path.join(this.dir, 'outbox', 'events'),
      logger: this.logger,
      deliver: (entry) => this.post(entry),
    })
    this.media = new Outbox({
      dir: path.join(this.dir, 'outbox', 'media'),
      logger: this.logger,
      deliver: (entry) => this.uploadMedia(entry),
      maxAttempts: 8,
      independent: true,
    })
    // Kept so WhatsApp can ask for a sent message again when a phone could not read it.
    this.sentContent = new Map()
    this.sender = new SendQueue({
      dir: this.dir,
      logger: this.logger,
      isReady: () => this.status === 'connected' && this.sock !== null,
      transmit: (message) => this.transmit(message),
      report: (id, status, reason) => this.queueEvent('send_status', { id, status, reason }),
      onPause: (reason) => this.queueEvent('send_paused', { reason }),
    })
  }

  get authDir () {
    return path.join(this.dir, 'auth')
  }

  async loadConfig () {
    try {
      this.config = JSON.parse(await readFile(path.join(this.dir, 'config.json'), 'utf8'))
    } catch {
      this.config = null
    }

    if (this.config) {
      await this.sender.load()
    }

    return this.config
  }

  async saveConfig (config) {
    await mkdir(this.dir, { recursive: true })
    this.config = { webhook_url: config.webhook_url, webhook_secret: config.webhook_secret }
    await writeFile(path.join(this.dir, 'config.json'), JSON.stringify(this.config), { mode: 0o600 })
  }

  snapshot () {
    return {
      id: this.id,
      status: this.status,
      qr: this.status === 'qr' ? this.qr : null,
      phone: this.phone,
      name: this.name,
      history_progress: this.historyProgress,
      last_error: this.lastError,
      last_error_code: this.lastErrorCode,
      sending: this.sender.snapshot(),
    }
  }

  async start () {
    if (!this.config) {
      throw new Error('Session has no webhook configuration.')
    }

    this.stopping = false
    clearTimeout(this.reconnectTimer)
    this.closeSocket()
    this.events.stopped = false
    this.media.stopped = false
    this.sender.stopped = false
    await this.sender.load()
    this.events.kick()
    this.media.kick()

    await mkdir(this.authDir, { recursive: true })
    const { state, saveCreds } = await useMultiFileAuthState(this.authDir)
    const { version } = await fetchLatestBaileysVersion().catch(() => ({ version: undefined }))

    this.setStatus(state.creds?.registered ? 'connecting' : 'starting')

    const sock = makeWASocket({
      auth: state,
      version,
      logger: this.logger.child({ module: 'baileys' }, { level: 'warn' }),
      // A "Desktop" identity plus accepting every history sync type is what
      // makes WhatsApp send the FULL chat history, not just ~3 months. The
      // identity comes from BRIDGE_BROWSER (see browser.js).
      browser: this.browser,
      syncFullHistory: true,
      shouldSyncHistoryMessage: () => true,
      markOnlineOnConnect: false,
      generateHighQualityLinkPreview: false,
      getMessage: async (key) => this.sentContent.get(key?.id),
    })
    this.sock = sock

    sock.ev.on('creds.update', saveCreds)
    sock.ev.on('connection.update', (update) => this.onConnectionUpdate(sock, update))
    sock.ev.on('lid-mapping.update', (mapping) => this.rememberLid(mapping?.lid, mapping?.pn))
    sock.ev.on('messaging-history.set', (data) => this.guard(() => this.onHistory(data)))
    sock.ev.on('messages.upsert', ({ messages, type }) => this.guard(async () => {
      const { live, old } = splitLiveMessages(messages, type)

      if (live.length > 0) {
        await this.archiveMessages(live, false)
      }

      if (old.length > 0) {
        await this.archiveMessages(old, true)
      }
    }))
    sock.ev.on('contacts.upsert', (contacts) => this.guard(() => this.archiveContacts(contacts)))
    sock.ev.on('contacts.update', (contacts) => this.guard(() => this.archiveContacts(contacts)))
    sock.ev.on('messages.update', (updates) => this.guard(() => this.onMessageUpdates(updates)))
    sock.ev.on('message-capping.update', (info) => this.guard(() => this.onMessageCapping(info)))
    // WhatsApp Business labels are only ever read; the bridge never changes them.
    sock.ev.on('labels.edit', (label) => this.guard(() => this.onLabel(label)))
    sock.ev.on('labels.association', (event) => this.guard(() => this.onLabelAssociation(event)))
  }

  async onLabel (label) {
    const item = normalizeLabel(label)

    if (item) {
      await this.gatherLabel('labels', item)
    }
  }

  async onLabelAssociation (event) {
    const jid = event?.association?.chatId

    if (isPersonalChat(jid)) {
      await this.resolveLids([jid])
    }

    const item = normalizeLabelAssociation(event, this.lidToPhone)

    if (item) {
      await this.gatherLabel('chats', item)
    }
  }

  async gatherLabel (kind, item) {
    this.labelBuffer[kind].push(item)

    if (this.labelBuffer[kind].length >= LABEL_BATCH) {
      await this.flushLabels()

      return
    }

    this.labelGatherTimer ??= setTimeout(() => this.guard(() => this.flushLabels()), LABEL_GATHER_MS)
  }

  async flushLabels () {
    clearTimeout(this.labelGatherTimer)
    this.labelGatherTimer = null

    const { labels, chats } = this.labelBuffer
    this.labelBuffer = { labels: [], chats: [] }

    if (labels.length > 0) {
      await this.queueEvent('labels', { labels })
    }

    if (chats.length > 0) {
      await this.queueEvent('label_chats', { chats })
    }
  }

  /**
   * Asks WhatsApp for every label and labelled chat again. A device linked
   * before the bridge read labels would otherwise never hear of the old ones.
   * Returns false while the device is not connected.
   */
  async readLabels () {
    const sock = this.sock

    if (this.status !== 'connected' || !sock?.resyncAppState) {
      return false
    }

    // Without its saved version the collection is sent whole, so every label is told again.
    await sock.authState.keys.set({ 'app-state-sync-version': { [LABEL_COLLECTION]: null } })
    await sock.resyncAppState([LABEL_COLLECTION], false)
    await writeFile(path.join(this.dir, 'labels.json'), JSON.stringify({ version: LABEL_READ_VERSION }))

    return true
  }

  /** The one automatic read after an upgrade (or a fresh link). */
  async readLabelsOnce () {
    try {
      const { version } = JSON.parse(await readFile(path.join(this.dir, 'labels.json'), 'utf8'))

      if (version >= LABEL_READ_VERSION) {
        return
      }
    } catch {
      // Never read yet.
    }

    await this.readLabels()
  }

  async transmit ({ id, to, type, text, media_url: mediaUrl }) {
    const content = type === 'image'
      ? { image: { url: mediaUrl }, ...(text ? { caption: text } : {}) }
      : { text }
    const sent = await this.sock.sendMessage(to, content, { messageId: id })

    this.sentContent.set(id, sent?.message)

    while (this.sentContent.size > SENT_CONTENT_KEPT) {
      this.sentContent.delete(this.sentContent.keys().next().value)
    }
  }

  /** WhatsApp refusing one of our messages (error 463 means the account is restricted). */
  async onMessageUpdates (updates) {
    for (const { key, update } of updates ?? []) {
      if (!key?.fromMe || update?.status !== WAMessageStatus.ERROR || !this.sender.knows(key.id)) {
        continue
      }

      const restricted = (update.messageStubParameters ?? []).some((value) => value === '463' || /restricted/i.test(value))
      await this.queueEvent('send_status', { id: key.id, status: 'failed', reason: restricted ? 'restricted' : 'rejected' })
      await this.sender.rejected(restricted)
    }
  }

  /** WhatsApp's own warning that the account is messaging too much. */
  async onMessageCapping (info) {
    if (info?.capping_status && info.capping_status !== 'NONE') {
      await this.sender.pause('warning')
    }
  }

  guard (task) {
    Promise.resolve().then(task).catch((error) => this.logger.error({ err: error }, 'event handling failed'))
  }

  closeSocket () {
    clearTimeout(this.labelTimer)
    this.guard(() => this.flushLabels())

    if (this.sock) {
      this.sock.ev.removeAllListeners()
      this.sock.end(undefined)
      this.sock = null
    }
  }

  async onConnectionUpdate (sock, update) {
    if (sock !== this.sock) {
      return
    }

    if (update.reachoutTimeLock?.isActive) {
      await this.sender.pause('restricted')
    }

    if (update.qr) {
      this.qr = await QRCode.toDataURL(update.qr, { margin: 1, width: 320 })
      this.setStatus('qr')
    }

    if (update.connection === 'connecting' && this.status !== 'qr') {
      this.setStatus('connecting')
    }

    if (update.connection === 'open') {
      this.qr = null
      this.lastError = null
      this.lastErrorCode = null
      this.phone = phoneFromJid(sock.user?.id?.replace(/:\d+@/, '@')) ?? this.phone
      this.name = sock.user?.name ?? sock.user?.verifiedName ?? this.name
      this.setStatus('connected')
      this.labelTimer = setTimeout(() => this.guard(() => this.readLabelsOnce()), LABEL_READ_DELAY_MS)
      this.labelTimer.unref?.()

      if (this.sender.used) {
        // Ask WhatsApp whether the account is restricted; the answer arrives as a connection update.
        sock.fetchAccountReachoutTimelock?.().catch((error) => this.logger.warn({ err: error }, 'could not check account standing'))
        this.sender.kick()
      }
    }

    if (update.connection === 'close') {
      const code = update.lastDisconnect?.error?.output?.statusCode
      this.lastError = update.lastDisconnect?.error?.message ?? null
      this.lastErrorCode = code ?? null
      this.logger.warn({ code, reason: this.lastError, status: this.status }, 'connection closed')
      this.closeSocket()

      if (this.stopping) {
        return
      }

      if (code === DisconnectReason.loggedOut) {
        // Unlinked from the phone (or WhatsApp logged the device out). The
        // ERP keeps everything already archived; a new QR scan is needed.
        await this.forgetDevice()
        this.setStatus('logged_out')
        await this.sender.pause('logged_out')

        return
      }

      if (code === DisconnectReason.forbidden) {
        this.setStatus('banned')
        await this.sender.pause('banned')

        return
      }

      if (code === DisconnectReason.connectionReplaced) {
        this.setStatus('replaced')
        await this.sender.pause('replaced')

        return
      }

      if (code === QR_PHASE_TIMEOUT && this.status === 'qr') {
        this.qr = null
        this.setStatus('qr_expired')

        return
      }

      this.setStatus('reconnecting')
      this.reconnectTimer = setTimeout(() => {
        this.start().catch((error) => {
          this.lastError = error.message
          this.setStatus('error')
        })
      }, code === DisconnectReason.restartRequired ? 500 : 5000)
    }
  }

  setStatus (status) {
    if (this.status === status) {
      return
    }

    this.status = status
    this.logger.info({ status }, 'session status changed')

    // Transient states (starting/connecting/reconnecting) stay local; the
    // ERP only needs to hear about states an admin may have to act on.
    if (!REPORTED_STATUSES.includes(status)) {
      return
    }

    this.queueEvent('connection', {
      status,
      phone: this.phone,
      name: this.name,
      error: ['logged_out', 'banned', 'replaced', 'error'].includes(status) ? this.lastError : null,
    })
  }

  queueEvent (type, data) {
    if (!this.config) {
      return Promise.resolve()
    }

    return this.events.push({ type, session_id: this.id, sent_at: Math.trunc(Date.now() / 1000), data })
      .catch((error) => this.logger.error({ err: error }, 'could not queue event'))
  }

  rememberLid (lid, pn) {
    const phone = phoneFromJid(pn)

    if (lid && phone) {
      this.lidToPhone.set(lid, phone)
    }
  }

  async resolveLids (jids) {
    const lookup = this.sock?.signalRepository?.lidMapping

    for (const jid of jids) {
      if (!jid?.endsWith('@lid') || this.lidToPhone.has(jid) || !lookup) {
        continue
      }

      try {
        this.rememberLid(jid, await lookup.getPNForLID(jid))
      } catch {
        // Unknown LID: archived under the LID until WhatsApp shares the number.
      }
    }
  }

  /** Learns LID -> phone pairs from message keys, before any contact is normalized. */
  learnLids (messages) {
    lidPairsFromMessages(messages).forEach(([lid, pn]) => this.rememberLid(lid, pn))
  }

  async onHistory ({ contacts = [], messages = [], lidPnMappings = [], progress, isLatest }) {
    lidPnMappings.forEach((mapping) => this.rememberLid(mapping?.lid, mapping?.pn))
    contacts.forEach((contact) => this.rememberLid(contact.lid ?? (contact.id?.endsWith('@lid') ? contact.id : null), contact.phoneNumber))
    this.learnLids(messages)

    await this.archiveContacts(contacts)
    await this.archiveMessages(messages, true)

    this.historyProgress = progress ?? this.historyProgress

    await this.queueEvent('history', { progress: progress ?? null, is_latest: Boolean(isLatest), messages: messages.length })
  }

  async archiveContacts (contacts) {
    // Push names and address-book names are keyed by LID; ask WhatsApp for the
    // phone behind every LID we still do not know, so the name finds its chat.
    await this.resolveLids([...new Set(contacts.flatMap((contact) => [contact?.id, contact?.lid]).filter((jid) => typeof jid === 'string' && jid.endsWith('@lid')))])

    const normalized = contacts.map((contact) => normalizeContact(contact, this.lidToPhone)).filter(Boolean)

    for (const batch of chunk(normalized, CONTACT_BATCH)) {
      await this.queueEvent('contacts', { contacts: batch })
    }
  }

  async archiveMessages (messages, history) {
    this.learnLids(messages)
    await this.resolveLids([...new Set(messages.map((msg) => msg?.key?.remoteJid).filter((jid) => isPersonalChat(jid) && !msgAlt(messages, jid)))])

    const normalized = []

    for (const msg of messages) {
      const item = normalizeMessage(msg, this.lidToPhone)

      if (!item) {
        continue
      }

      normalized.push(item)

      if (item.kind === 'message' && item.media) {
        if (item.media.size && item.media.size > this.maxMediaBytes) {
          continue
        }

        await this.media.push({
          message_id: item.id,
          mime: item.media.mime,
          file_name: item.media.file_name,
          raw: JSON.stringify(msg, BufferJSON.replacer),
        })
      }
    }

    for (const batch of chunk(normalized, MESSAGE_BATCH)) {
      await this.queueEvent('messages', { history, messages: batch })
    }
  }

  async post (entry) {
    if (!this.config) {
      return 'retry'
    }

    const body = JSON.stringify(entry)
    const response = await fetch(this.config.webhook_url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-Bridge-Event': entry.type,
        'X-Bridge-Signature': sign(this.config.webhook_secret, body),
      },
      body,
      signal: AbortSignal.timeout(30_000),
    })

    return classifyResponse(response.status)
  }

  async uploadMedia ({ message_id: messageId, mime, file_name: fileName, raw }) {
    if (!this.config) {
      return 'retry'
    }

    const msg = JSON.parse(raw, BufferJSON.reviver)
    let buffer

    try {
      buffer = await downloadMediaMessage(msg, 'buffer', {}, {
        logger: this.logger,
        reuploadRequest: this.sock ? this.sock.updateMediaMessage : async (message) => message,
      })
    } catch (error) {
      this.logger.warn({ err: error, messageId }, 'media download failed')

      return 'retry'
    }

    if (buffer.length > this.maxMediaBytes) {
      return 'drop'
    }

    const response = await fetch(`${this.config.webhook_url.replace(/\/+$/, '')}/media`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/octet-stream',
        'X-Message-Id': messageId,
        'X-Media-Mime': mime ?? 'application/octet-stream',
        'X-File-Name': encodeURIComponent(fileName ?? ''),
        'X-Bridge-Signature': sign(this.config.webhook_secret, messageId, '\n', buffer),
      },
      body: buffer,
      signal: AbortSignal.timeout(120_000),
    })

    return classifyResponse(response.status)
  }

  /** Removes the linked device's login; its labels are read again after the next scan. */
  async forgetDevice () {
    await rm(this.authDir, { recursive: true, force: true })
    await rm(path.join(this.dir, 'labels.json'), { force: true })
  }

  /** Unlinks the device from the phone. Already-archived ERP data is untouched. */
  async logout () {
    this.stopping = true
    clearTimeout(this.reconnectTimer)

    try {
      await this.sock?.logout()
    } catch {
      // Already disconnected - removing the credentials below is enough.
    }

    this.closeSocket()
    await this.forgetDevice()
    this.qr = null
    this.setStatus('logged_out')
    await this.sender.pause('logged_out')
  }
}

function msgAlt (messages, jid) {
  return messages.some((msg) => msg?.key?.remoteJid === jid && phoneFromJid(msg.key.remoteJidAlt))
}
