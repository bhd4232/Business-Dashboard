import assert from 'node:assert/strict'
import { mkdtemp, readFile, writeFile } from 'node:fs/promises'
import { tmpdir } from 'node:os'
import path from 'node:path'
import { test } from 'node:test'
import { EXPIRY_MS, PER_CHAT_PER_HOUR, SendQueue, clampLimits, isRestriction } from '../src/sender.js'

const silent = { error () {}, warn () {}, info () {} }
const A = '8801711000000@s.whatsapp.net'
const B = '8801711999999@s.whatsapp.net'

async function queue (options = {}) {
  const dir = options.dir ?? await mkdtemp(path.join(tmpdir(), 'send-'))
  const clock = { at: 1_000_000_000 }
  const sent = []
  const reports = []
  const pauses = []
  const sender = new SendQueue({
    dir,
    logger: silent,
    transmit: async (message) => {
      if (options.fail) {
        throw options.fail
      }

      sent.push(message)
    },
    isReady: () => options.ready ?? true,
    report: (id, status, reason) => reports.push([id, status, reason]),
    onPause: (reason) => pauses.push(reason),
    now: () => clock.at,
    random: () => 0.5,
  })
  // The tests drive step() themselves.
  sender.stopped = true

  return { sender, dir, clock, sent, reports, pauses }
}

const text = (id, to = A, body = id, extra = {}) => ({ id, to, type: 'text', text: body, ...extra })

test('limits from the ERP are held inside safe bounds', () => {
  assert.deepEqual(clampLimits(), { gap_seconds: 8, per_hour: 60, per_day: 300 })
  assert.deepEqual(clampLimits({ gap_seconds: 0, per_hour: 100000, per_day: -1 }), { gap_seconds: 8, per_hour: 120, per_day: 300 })
  assert.deepEqual(clampLimits({ gap_seconds: 1, per_hour: 5, per_day: 5000 }), { gap_seconds: 5, per_hour: 5, per_day: 1000 })
})

test('messages handed over together go out one at a time with a pause', async () => {
  const { sender, clock, sent } = await queue()
  await sender.enqueue(text('m1'))
  await sender.enqueue(text('m2'))
  await sender.enqueue(text('m3', B))

  assert.equal(await sender.step(), 0)
  assert.equal(sent.length, 1)
  // Same chat: between half the gap and the gap (8 s): 6 s.
  assert.equal(await sender.step(), 6000)
  assert.equal(sent.length, 1)
  clock.at += 6000
  await sender.step()
  assert.equal(sent.length, 2)
  // Another chat: between the gap and twice the gap: 12 s.
  assert.equal(await sender.step(), 12000)
  clock.at += 12000
  assert.equal(await sender.step(), null)
  assert.deepEqual(sent.map((message) => message.id), ['m1', 'm2', 'm3'])
})

test('the hourly and daily caps make messages wait', async () => {
  const { sender, clock, sent } = await queue()
  const limits = { gap_seconds: 5, per_hour: 2, per_day: 3 }

  for (const id of ['m1', 'm2', 'm3']) {
    await sender.enqueue(text(id, id === 'm2' ? B : A, id, { limits }))
  }

  await sender.step()
  clock.at += 60_000
  await sender.step()
  clock.at += 60_000
  assert.equal(await sender.step(), 3_600_000 - 120_000)
  assert.equal(sent.length, 2)
})

test('the same text to the same chat is not sent twice and a repeated request is harmless', async () => {
  const { sender, sent } = await queue()

  assert.equal((await sender.enqueue(text('m1', A, 'Hello'))).ok, true)
  assert.deepEqual(await sender.enqueue(text('m2', A, 'Hello')), { ok: false, reason: 'duplicate' })
  assert.equal((await sender.enqueue(text('m3', B, 'Hello'))).ok, true)
  await sender.step()
  assert.equal((await sender.enqueue(text('m1', A, 'Hello'))).ok, true)
  assert.deepEqual(await sender.enqueue(text('m4', A, 'Hello')), { ok: false, reason: 'duplicate' })
  assert.equal(sent.length, 1)
})

test('one chat cannot be flooded', async () => {
  const { sender, clock, sent, reports } = await queue()
  const limits = { gap_seconds: 5, per_hour: 120, per_day: 1000 }

  for (let i = 0; i <= PER_CHAT_PER_HOUR; i++) {
    await sender.enqueue(text(`m${i}`, A, `text ${i}`, { limits }))
    await sender.step()
    clock.at += 20_000
  }

  assert.equal(sent.length, PER_CHAT_PER_HOUR)
  assert.deepEqual(reports.at(-1), [`m${PER_CHAT_PER_HOUR}`, 'failed', 'chat_limit'])
})

test('a message that waited too long is failed, not sent late', async () => {
  const { sender, clock, sent, reports } = await queue({ ready: false })
  await sender.enqueue(text('m1'))

  assert.equal(await sender.step(), 5000)
  clock.at += EXPIRY_MS + 1
  assert.equal(await sender.step(), null)
  assert.equal(sent.length, 0)
  assert.deepEqual(reports, [['m1', 'failed', 'expired']])
})

test('repeated failures stop sending until a person resumes it', async () => {
  const { sender, clock, reports, pauses } = await queue({ fail: new Error('timed out') })

  for (const id of ['m1', 'm2', 'm3', 'm4']) {
    await sender.enqueue(text(id))
  }

  for (let i = 0; i < 3; i++) {
    await sender.step()
    clock.at += 60_000
  }

  assert.deepEqual(pauses, ['send_error'])
  assert.deepEqual(reports.at(-1), ['m4', 'failed', 'send_error'])
  assert.deepEqual(await sender.enqueue(text('m5')), { ok: false, reason: 'paused' })
  await sender.resume()
  assert.equal((await sender.enqueue(text('m5'))).ok, true)
})

test('one restriction from WhatsApp stops sending at once', async () => {
  const error = Object.assign(new Error('rate-overlimit'), { data: 429 })
  assert.equal(isRestriction(error), true)
  assert.equal(isRestriction(new Error('timed out')), false)

  const { sender, pauses, reports } = await queue({ fail: error })
  await sender.enqueue(text('m1'))
  await sender.enqueue(text('m2', B))
  await sender.step()

  assert.deepEqual(pauses, ['restricted'])
  assert.deepEqual(reports, [['m1', 'failed', 'restricted'], ['m2', 'failed', 'restricted']])
})

test('refused acknowledgements also stop sending', async () => {
  const { sender, pauses } = await queue()

  await sender.rejected(false)
  await sender.rejected(false)
  assert.deepEqual(pauses, [])
  await sender.rejected(false)
  assert.deepEqual(pauses, ['send_error'])
})

test('a message that was leaving when the process stopped is not sent again', async () => {
  const first = await queue()
  await first.sender.enqueue(text('m1'))
  await first.sender.enqueue(text('m2', B))
  const state = JSON.parse(await readFile(path.join(first.dir, 'send.json'), 'utf8'))
  state.queue[0].in_flight = true
  await writeFile(path.join(first.dir, 'send.json'), JSON.stringify(state))

  const second = await queue({ dir: first.dir })
  await second.sender.step()

  assert.deepEqual(second.reports[0], ['m1', 'failed', 'interrupted'])
  assert.deepEqual(second.sent.map((message) => message.id), ['m2'])
})

test('a queued message leaves by itself, without anyone calling step', async () => {
  const { sender, sent } = await queue()
  sender.stopped = false

  await sender.enqueue(text('m1'))
  await new Promise((resolve) => setTimeout(resolve, 100))
  sender.stop()

  assert.deepEqual(sent.map((message) => message.id), ['m1'])
})

test('a photo link that does not open fails that photo only, even with a 403', async () => {
  const error = Object.assign(new Error('Failed to fetch stream from https://cdn.example.com/x.jpg'), { output: { statusCode: 403 } })
  const { sender, clock, pauses, reports } = await queue({ fail: error })

  for (const id of ['m1', 'm2', 'm3', 'm4']) {
    await sender.enqueue(text(id))
    await sender.step()
    clock.at += 60_000
  }

  assert.deepEqual(pauses, [])
  assert.deepEqual(reports.map(([id, status, reason]) => [id, status, reason]), ['m1', 'm2', 'm3', 'm4'].map((id) => [id, 'failed', 'photo']))
})
