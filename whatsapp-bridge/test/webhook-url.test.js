import test from 'node:test'
import assert from 'node:assert/strict'
import { parseAllowedHosts, validMediaUrl, validWebhookUrl } from '../src/webhook-url.js'

test('any http(s) url is accepted when no host list is set', () => {
  assert.equal(validWebhookUrl('https://app.example.com/webhooks/x'), true)
  assert.equal(validWebhookUrl('ftp://app.example.com/x'), false)
  assert.equal(validWebhookUrl('not a url'), false)
})

test('only listed hosts are accepted when a host list is set', () => {
  const hosts = parseAllowedHosts(' App.Example.com , erp.internal ')

  assert.deepEqual(hosts, ['app.example.com', 'erp.internal'])
  assert.equal(validWebhookUrl('https://app.example.com/webhooks/x', hosts), true)
  assert.equal(validWebhookUrl('http://169.254.169.254/latest/meta-data', hosts), false)
  assert.equal(validWebhookUrl('https://app.example.com.evil.test/x', hosts), false)
})

test('a photo to send must be https, or http from the listed ERP host', () => {
  assert.equal(validMediaUrl('https://cdn.example.com/box.jpg'), true)
  assert.equal(validMediaUrl('http://erp.internal/box.jpg', ['erp.internal']), true)
  assert.equal(validMediaUrl('http://169.254.169.254/latest', ['erp.internal']), false)
  assert.equal(validMediaUrl('file:///etc/passwd'), false)
})
