import assert from 'node:assert/strict'
import { mkdir, mkdtemp, readFile, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import path from 'node:path'
import { test } from 'node:test'
import pino from 'pino'
import { normalizeLabel, normalizeLabelAssociation } from '../src/normalize.js'
import { Session } from '../src/session.js'

const CHAT = '8801711000000@s.whatsapp.net'

const association = (chatId, type = 'add', kind = 'label_jid') => ({ type, association: { type: kind, chatId, labelId: '4' } })

/** A session with a fake socket. Nothing here connects to WhatsApp or to an ERP. */
async function session () {
  const made = new Session({
    id: 'web-test',
    dataDir: await mkdtemp(path.join(tmpdir(), 'labels-')),
    logger: pino({ level: 'silent' }),
    maxMediaBytes: 1024,
    browser: ['Ubuntu', 'Desktop', '22'],
  })
  made.config = { webhook_url: 'http://127.0.0.1:1/hook', webhook_secret: 'x'.repeat(32) }
  made.events.stopped = true
  made.sender.stopped = true
  await mkdir(made.dir, { recursive: true })

  const calls = []
  made.sock = {
    ev: { removeAllListeners () {} },
    end () {},
    authState: { keys: { set: async (data) => calls.push(['set', data]) } },
    resyncAppState: async (collections, initial) => calls.push(['resync', collections, initial]),
  }

  const events = async () => {
    await new Promise((resolve) => setTimeout(resolve, 100))

    return Promise.all((await made.events.pending())
      .map(async (name) => JSON.parse(await readFile(path.join(made.events.dir, name), 'utf8')).entry))
  }

  return { made, calls, events }
}

test('a label keeps its id, name, colour and whether the phone deleted it', () => {
  assert.deepEqual(normalizeLabel({ id: '4', name: ' Wholesale ', color: 3, deleted: false }), { id: '4', name: 'Wholesale', color: 3, deleted: false, predefined_id: null })
  assert.deepEqual(normalizeLabel({ id: '2', name: '', deleted: true, predefinedId: '2' }), { id: '2', name: '', color: null, deleted: true, predefined_id: '2' })
  assert.equal(normalizeLabel({ name: 'No id' }), null)
})

test('only labels on customer chats are kept, with the phone when it is known', () => {
  assert.deepEqual(normalizeLabelAssociation(association(CHAT)), { label_id: '4', chat_jid: CHAT, chat_phone: '8801711000000', labeled: true })
  assert.equal(normalizeLabelAssociation(association(CHAT, 'remove')).labeled, false)
  assert.equal(normalizeLabelAssociation(association('5551@lid'), new Map([['5551@lid', '8801711000000']])).chat_phone, '8801711000000')
  assert.equal(normalizeLabelAssociation(association('5551@lid')).chat_phone, null)
  assert.equal(normalizeLabelAssociation(association('12036300000@g.us')), null)
  assert.equal(normalizeLabelAssociation(association(CHAT, 'add', 'label_message')), null)
})

test('label changes are handed to the ERP outbox', async () => {
  const { made, events } = await session()

  await made.onLabel({ id: '4', name: 'Wholesale', color: 3, deleted: false })
  await made.onLabelAssociation(association(CHAT))
  await made.flushLabels()

  const sent = await events()

  assert.deepEqual(sent.map((entry) => entry.type), ['labels', 'label_chats'])
  assert.equal(sent[0].data.labels[0].name, 'Wholesale')
  assert.equal(sent[1].data.chats[0].chat_phone, '8801711000000')
})

test('many labelled chats go together, not one request each', async () => {
  const { made, events } = await session()

  for (let i = 0; i < 450; i++) {
    await made.onLabelAssociation(association(`88017110${String(i).padStart(5, '0')}@s.whatsapp.net`))
  }

  // The last fifty leave by themselves a moment later.
  await new Promise((resolve) => setTimeout(resolve, 700))

  const sent = await events()

  assert.deepEqual(sent.map((entry) => entry.data.chats.length).sort((a, b) => b - a), [200, 200, 50])
})

test('reading the labels again asks WhatsApp for the whole collection and changes nothing on it', async () => {
  const { made, calls } = await session()

  assert.equal(await made.readLabels(), false, 'not connected yet')

  made.status = 'connected'
  assert.equal(await made.readLabels(), true)
  assert.deepEqual(calls, [
    ['set', { 'app-state-sync-version': { regular: null } }],
    ['resync', ['regular'], false],
  ])
})

test('the automatic read happens once', async () => {
  const { made, calls } = await session()
  made.status = 'connected'

  await made.readLabelsOnce()
  await made.readLabelsOnce()

  assert.equal(calls.filter(([name]) => name === 'resync').length, 1)

  await writeFile(path.join(made.dir, 'labels.json'), JSON.stringify({ version: 0 }))
  await made.readLabelsOnce()

  assert.equal(calls.filter(([name]) => name === 'resync').length, 2)
})
