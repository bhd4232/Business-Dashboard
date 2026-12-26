import assert from 'node:assert/strict'
import { mkdtemp, readFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import path from 'node:path'
import { test } from 'node:test'
import pino from 'pino'
import { Session } from '../src/session.js'

const ID = '3EB0AAAAAAAAAAAAAAAAAA'
const CHAT = '8801711000000@s.whatsapp.net'

/** A session with a fake socket. Nothing here connects to WhatsApp or to an ERP. */
async function session () {
  const calls = []
  const made = new Session({
    id: 'web-test',
    dataDir: await mkdtemp(path.join(tmpdir(), 'session-')),
    logger: pino({ level: 'silent' }),
    maxMediaBytes: 1024,
    browser: ['Ubuntu', 'Desktop', '22'],
  })
  made.config = { webhook_url: 'http://127.0.0.1:1/hook', webhook_secret: 'x'.repeat(32) }
  made.events.stopped = true
  made.sender.stopped = true
  made.sock = {
    ev: { removeAllListeners () {} },
    end () {},
    sendMessage: async (to, content, options) => {
      calls.push([to, content, options])

      return { message: { conversation: content.text ?? content.caption } }
    },
  }

  const events = async () => {
    // Events are written to disk in the background.
    await new Promise((resolve) => setTimeout(resolve, 100))

    return Promise.all((await made.events.pending())
      .map(async (name) => JSON.parse(await readFile(path.join(made.events.dir, name), 'utf8')).entry))
  }

  return { made, calls, events }
}

test('a text and a photo are sent with the id the ERP chose and kept for re-reading', async () => {
  const { made, calls } = await session()

  await made.transmit({ id: ID, to: CHAT, type: 'text', text: 'Hello' })
  await made.transmit({ id: `${ID}B`, to: CHAT, type: 'image', text: 'Gift Box', media_url: 'https://cdn.example.com/box.jpg' })

  assert.deepEqual(calls[0], [CHAT, { text: 'Hello' }, { messageId: ID }])
  assert.deepEqual(calls[1][1], { image: { url: 'https://cdn.example.com/box.jpg' }, caption: 'Gift Box' })
  assert.deepEqual(made.sentContent.get(ID), { conversation: 'Hello' })
})

test('a warning from WhatsApp stops sending and tells the ERP', async () => {
  const { made, events } = await session()

  await made.onMessageCapping({ capping_status: 'NONE' })
  assert.equal(made.sender.snapshot().paused, null)
  await made.onMessageCapping({ capping_status: 'FIRST_WARNING' })

  assert.equal(made.sender.snapshot().paused, 'warning')
  assert.deepEqual((await events()).map((entry) => [entry.type, entry.data.reason]), [['send_paused', 'warning']])
})

test('a restriction on the account or a ban stops sending', async () => {
  const first = await session()
  await first.made.onConnectionUpdate(first.made.sock, { reachoutTimeLock: { isActive: true } })
  assert.equal(first.made.sender.snapshot().paused, 'restricted')

  const second = await session()
  await second.made.onConnectionUpdate(second.made.sock, { connection: 'close', lastDisconnect: { error: { output: { statusCode: 403 } } } })
  assert.equal(second.made.status, 'banned')
  assert.equal(second.made.sender.snapshot().paused, 'banned')
})

test('a message WhatsApp refuses is reported, and error 463 stops sending', async () => {
  const { made, events } = await session()
  made.sender.state.done.push(ID)

  await made.onMessageUpdates([
    { key: { fromMe: true, id: 'SOMEONE-ELSES' }, update: { status: 0, messageStubParameters: ['463'] } },
    { key: { fromMe: true, id: ID }, update: { status: 0, messageStubParameters: ['463'] } },
  ])

  assert.equal(made.sender.snapshot().paused, 'restricted')
  assert.deepEqual((await events()).map((entry) => [entry.type, entry.data.reason]), [['send_status', 'restricted'], ['send_paused', 'restricted']])
})
