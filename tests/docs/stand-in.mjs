#!/usr/bin/env node
/**
 * Docs screenshots and CI only: answers like the Supertext AI file translation API v1 and
 * returns German, French and Italian for the demo's sample article (samples.json: real
 * Supertext output, keyed by target language's primary subtag).
 * Unknown text comes back as "[<target>] text". Like the real API, it accepts exactly Supertext's
 * language list (targets "de-CH", "es", "zh-Hans", …; bare sources) and answers anything else with
 * HTTP 404 INVALID_LANGUAGE_PAIR. Listens on :8765 (any API key).
 *
 * It stands in for Supertext's order API for professional translation too (SUPERTEXT_ORDER_URL=
 * http://127.0.0.1:8765/order/, any Basic credentials): translation types, upload, quote, order,
 * order status and the translated ("Final") file, which is the sample translation. A placed order is
 * "completed" right away: the stand-in calls the order's CallbackUrl a second later, like Supertext
 * does when the translators are done.
 *
 * It stands in for the Supertext Commando Center too (SUPERTEXT_REPORT_URL=http://127.0.0.1:8765/report),
 * so screenshots and CI never report to the live center: POST /report answers 202 and keeps the
 * report; GET /reports lists them (for tests/demo-check.sh).
 */
import http from 'node:http'
import { randomBytes } from 'node:crypto'
import { readFileSync } from 'node:fs'

const norm = (s) => s.replace(/\s+/g, ' ').replace(/> </g, '><').trim()
const decode = (s) => s.replace(/&quot;/g, '"').replace(/&#0?39;|&apos;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&')
const encode = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
const samples = Object.fromEntries(
  Object.entries(JSON.parse(readFileSync(new URL('samples.json', import.meta.url), 'utf8'))).map(([lang, pairs]) => [
    lang,
    new Map(Object.entries(pairs).map(([k, v]) => [norm(k), v])),
  ]),
)
const files = new Map()
const reports = []
const documents = new Map()
const orders = new Map()
let nextId = 5000
// Supertext's language list (GET features, October 2026; the SDK's Languages).
const TARGETS = new Set('bg cs da de-AT de-CH de-DE el en-GB en-US es fi fr-CH fr-FR gsw-u-sd-chbe gsw-u-sd-chzh hr hu it-CH it-IT ja ko nb nl pl pt-BR pt-PT rm ru sk sl sq sr-Cyrl sr-Latn sv tr zh-Hans zh-Hant'.split(' '))
const SOURCES = new Set('bg cs da de el en es fi fr gsw hr hu it ja ko nb nl pl pt rm ru sk sl sq sr sv tr zh'.split(' '))

http
  .createServer(async (req, res) => {
    const path = new URL(req.url, 'http://x').pathname.replace(/^\/v1/, '')
    const send = (status, body, type = 'application/json') => {
      res.writeHead(status, { 'Content-Type': type })
      res.end(type === 'application/json' ? JSON.stringify(body) : body)
    }
    if (req.method === 'POST' && path === '/report') {
      const chunks = []
      for await (const chunk of req) chunks.push(chunk)
      try { reports.push(JSON.parse(Buffer.concat(chunks).toString('utf8'))) } catch { return send(400, { ok: false, error: 'not JSON' }) }
      return send(202, { ok: true })
    }
    if (req.method === 'GET' && path === '/reports') return send(200, reports)
    const raw = new URL(req.url, 'http://x').pathname
    if (raw.startsWith('/order/')) return orderApi(req, res, raw.slice('/order'.length), send)
    if (!/^Supertext-Auth-Key \S+$/.test(req.headers.authorization || '')) return send(401, { detail: 'missing key' })
    if (path === '/features') return send(200, {})
    if (req.method === 'POST') {
      const chunks = []
      for await (const chunk of req) chunks.push(chunk)
      const form = await new Request('http://x', { method: 'POST', headers: req.headers, body: Buffer.concat(chunks) }).formData()
      const file = form.get('file')
      if (!file || file.type !== 'text/html') return send(415, { detail: 'FILETYPE_NOT_ALLOWED' })
      // Like the real API: only its own codes ("de" or "es-ES" as a target, "en-US" as a source are rejected).
      const target = String(form.get('target_lang') ?? '')
      const source = form.get('source_lang')
      if (!TARGETS.has(target) || (source !== null && !SOURCES.has(String(source)))) {
        return send(404, { error_code: 'INVALID_LANGUAGE_PAIR', source_lang: source, target_lang: target })
      }
      const id = randomBytes(6).toString('hex')
      files.set(id, { html: await file.text(), target })
      return send(200, { file_id: id })
    }
    const match = path.match(/file\/([a-f0-9]+)(\/status|\/translation)?$/)
    const file = match && files.get(match[1])
    if (!file) return send(404, {})
    if (req.method === 'DELETE') { files.delete(match[1]); return send(200, {}) }
    if (match[2] === '/status') return send(200, { status: 'done' })
    send(200, translate(file.html, file.target), 'text/html')
  })
  .listen(Number(process.env.PORT || 8765), '127.0.0.1', () => console.log(`Stand-in API on http://127.0.0.1:${process.env.PORT || 8765}/v1/`))

function translate(source, target) {
    const known = samples[target.split('-')[0]] ?? new Map()
    return source.replace(/(<div data-st-id="\d+">)([\s\S]*?)(<\/div>\n)/g, (all, open, inner, close) => {
      const hit = known.get(norm(inner)) ?? known.get(norm(decode(inner)))
      if (hit !== undefined) return open + (known.has(norm(inner)) ? hit : encode(hit)) + close
      // Texts with addresses that differ per demo (entry and asset reference tags, the site's URL):
      // samples.json writes them as @@0@@, @@1@@, … in order; the request's addresses are put back.
      const addresses = []
      const tokenized = inner.replace(/(href|src)="([^"]*)"/g, (m, name, value) => `${name}="@@${addresses.push(value) - 1}@@"`)
      const pattern = addresses.length ? known.get(norm(tokenized)) : undefined
      if (pattern !== undefined) return open + pattern.replace(/@@(\d+)@@/g, (m, i) => addresses[Number(i)] ?? m) + close
      return open + inner.replace(/>([^<]+)</g, (m, t) => (t.trim() ? `>[${target}] ${t}<` : m)).replace(/^([^<]+)/, `[${target}] $1`) + close
    })
}

/** Supertext's order API (professional translation), under /order/. */
async function orderApi(req, res, path, send) {
  if (!/^Basic \S+$/.test(req.headers.authorization || '')) return send(401, { Message: 'Unauthorized' })
  const body = async () => {
    const chunks = []
    for await (const chunk of req) chunks.push(chunk)
    return Buffer.concat(chunks)
  }
  if (req.method === 'GET' && path === '/api/v1/translation/accountcheck') return send(200, true)
  if (req.method === 'PUT' && /^\/api\/v1\/order\/status\/\d+\/\d+$/.test(path)) return send(200, {})
  if (req.method === 'GET' && /^\/api\/v1\/util\/ordertype\/\d+$/.test(path)) {
    return send(200, [
      { OrderTypeConfigurationId: 166, OrderTypeId: 54, Name: 'Translation BASIC', ShortDescription: 'For general texts with a limited reach' },
      { OrderTypeConfigurationId: 167, OrderTypeId: 55, Name: 'Translation PREMIUM', ShortDescription: 'For demanding content where every word counts' },
      { OrderTypeConfigurationId: 168, OrderTypeId: 56, Name: 'Translation CREATIVE', ShortDescription: 'For creative content, newsletters, campaigns, etc.' },
    ])
  }
  if (req.method === 'POST' && path === '/api/v1/files/files') {
    const form = await new Request('http://x', { method: 'POST', headers: req.headers, body: await body() }).formData()
    const file = form.get('file')
    if (!file) return send(400, { Message: 'No file' })
    const id = nextId++
    documents.set(id, { name: file.name, html: await file.text() })
    return send(200, [{ Id: id, Name: file.name }])
  }
  if (req.method === 'POST' && path === '/api/v1/translation/quote') {
    const quote = JSON.parse((await body()).toString('utf8'))
    const words = (quote.Files ?? []).reduce((n, f) => n + (documents.get(f.Id)?.html.replace(/<[^>]+>/g, ' ').split(/\s+/).filter(Boolean).length ?? 0), 0)
    const day = (n) => new Date(Date.UTC(2026, 11, 1 + n, 16)).toISOString().slice(0, 19)
    const rate = { 166: 0.18, 167: 0.24, 168: 0.32 }[quote.OrderTypeConfigurationId] ?? 0.2
    return send(200, {
      Currency: 'CHF', CurrencySymbol: 'CHF', WordCount: words, AccountValid: true,
      Options: [{ DeliveryOptions: [
        { DeliveryId: 1, Name: 'Express', Price: Math.round(words * rate * 180) / 100, DeliveryDate: day(0) },
        { DeliveryId: 3, Name: '48 hours', Price: Math.round(words * rate * 120) / 100, DeliveryDate: day(2), IsDefaultDeliveryOption: true },
        { DeliveryId: 5, Name: '1 week', Price: Math.round(words * rate * 100) / 100, DeliveryDate: day(7) },
      ] }],
    })
  }
  if (req.method === 'POST' && path === '/api/v1.1/translation/order') {
    const order = JSON.parse((await body()).toString('utf8'))
    const id = nextId++
    const target = order.TargetLanguages?.[0] ?? 'de-CH'
    const files = (order.Files ?? []).flatMap((f) => {
      const doc = documents.get(f.Id)
      if (!doc) return []
      const finalId = nextId++
      documents.set(finalId, { name: doc.name, html: translate(doc.html, target) })
      return [{ Id: f.Id, Name: doc.name, DocumentType: 'Original' }, { Id: finalId, Name: doc.name, DocumentType: 'Final' }]
    })
    orders.set(id, { Id: id, Status: 'Completed', ReferenceData: order.ReferenceData, Files: files })
    if (order.CallbackUrl) {
      setTimeout(() => {
        fetch(order.CallbackUrl, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(orders.get(id)) }).catch(() => {})
      }, 1000)
    }
    return send(200, [{ Id: id, Status: 'New' }])
  }
  let m = path.match(/^\/api\/v1\/order\/(\d+)$/)
  if (req.method === 'GET' && m) return orders.has(Number(m[1])) ? send(200, orders.get(Number(m[1]))) : send(404, { Message: 'Not found' })
  m = path.match(/^\/storage\/file\/(\d+)\//)
  if (req.method === 'GET' && m && documents.has(Number(m[1]))) return send(200, documents.get(Number(m[1])).html, 'text/html')
  return send(404, { Message: 'Not found' })
}
