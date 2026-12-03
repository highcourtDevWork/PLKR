#!/usr/bin/env node
// Black-box contract tests: replays the same scenarios against the PHP and the Rust API and diffs the JSON.
// Usage: node contract-tests/run.mjs   (see contract-tests/README.md)
import { execFileSync } from 'node:child_process'
import { readFileSync } from 'node:fs'
import { isDeepStrictEqual } from 'node:util'

const servers = {
  php: process.env.PHP_URL ?? 'http://localhost:8002',
  rust: process.env.RS_URL ?? 'http://localhost:8001',
}
const only = process.env.ONLY // run a single server (php|rust) without comparing
const database = process.env.CONTRACT_DB ?? 'learnos_rs_test'
const mysql = process.env.MYSQL_BIN ?? 'C:/xampp/mysql/bin/mysql.exe'
const verbose = process.argv.includes('--verbose')

if (database === 'learnos') throw new Error('Refusing to load fixtures into the dev database.')

// The SPA's own origin: Sanctum only starts a session for requests from a stateful domain...
const ORIGIN = 'http://localhost:5173'

class Client {
  constructor(base) {
    this.base = base
    this.cookies = new Map()
  }

  async request(method, path, { body, csrf = true } = {}) {
    const headers = { Accept: 'application/json', Origin: ORIGIN, Referer: `${ORIGIN}/`, 'X-Requested-With': 'XMLHttpRequest' }
    if (body !== undefined) headers['Content-Type'] = 'application/json'
    if (csrf && !['GET', 'HEAD'].includes(method)) {
      if (!this.cookies.has('XSRF-TOKEN')) await this.request('GET', '/sanctum/csrf-cookie')
      headers['X-XSRF-TOKEN'] = decodeURIComponent(this.cookies.get('XSRF-TOKEN') ?? '')
    }
    if (this.cookies.size) headers.Cookie = [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; ')

    const response = await fetch(this.base + path, { method, headers, body: body === undefined ? undefined : JSON.stringify(body), redirect: 'manual' })
    for (const cookie of response.headers.getSetCookie()) {
      const [pair] = cookie.split(';')
      const index = pair.indexOf('=')
      const [name, value] = [pair.slice(0, index), pair.slice(index + 1)]
      if (/max-age=0|expires=thu, 01 jan 1970/i.test(cookie) || value === '' || value === 'deleted') this.cookies.delete(name)
      else this.cookies.set(name, value)
    }
    const text = await response.text()
    let json
    try {
      json = text ? JSON.parse(text) : null
    } catch {
      json = { __non_json__: true } // e.g. the HTML of a redirect; only the status is compared
    }
    if (response.status >= 300 && response.status < 400) json = { redirect: response.headers.get('location') }
    return { status: response.status, json }
  }
}

/** Server-specific noise: the origin in pagination URLs and debug-only keys on error bodies. */
function normalize(value, base) {
  if (typeof value === 'string') return value.split(base).join('{base}')
  if (Array.isArray(value)) return value.map((v) => normalize(v, base))
  if (value && typeof value === 'object') {
    const out = {}
    for (const key of Object.keys(value).sort()) {
      if (['exception', 'file', 'line', 'trace'].includes(key)) continue
      out[key] = normalize(value[key], base)
    }
    return out
  }
  return value
}

function diff(a, b, path = '') {
  if (isDeepStrictEqual(a, b)) return []
  if (a && b && typeof a === 'object' && typeof b === 'object' && Array.isArray(a) === Array.isArray(b)) {
    const keys = new Set([...Object.keys(a), ...Object.keys(b)])
    return [...keys].flatMap((k) => diff(a[k], b[k], `${path}.${k}`))
  }
  return [`${path || '(root)'}: php=${JSON.stringify(a)} rust=${JSON.stringify(b)}`]
}

// Fresh emails per run: the login throttle (5 attempts/min per email+IP) must start at zero on both servers...
const run = Date.now()
const LOGIN = { email: `ada-${run}@contract.test`, password: 'contract-pass' }
const THROTTLED = { email: `throttle-${run}@contract.test`, password: 'nope' }
const BOB = { email: `bob-${run}@contract.test`, password: 'contract-pass' }
const scenarios = [
  ['me as guest → 401', 'GET', '/api/v1/me'],
  ['learning paths as guest → 401', 'GET', '/api/v1/learning-paths'],
  ['login without CSRF token → 419', 'POST', '/api/v1/auth/login', { body: LOGIN, csrf: false }],
  ['login with empty body → 422', 'POST', '/api/v1/auth/login', { body: {} }],
  ['login with wrong password → 422', 'POST', '/api/v1/auth/login', { body: { ...LOGIN, password: 'nope' } }],
  ['login (mixed-case email) → 200', 'POST', '/api/v1/auth/login', { body: { ...LOGIN, email: LOGIN.email.replace('ada', 'Ada'), remember: true } }],
  ['me → 200', 'GET', '/api/v1/me'],
  ['login again while logged in', 'POST', '/api/v1/auth/login', { body: LOGIN }],
  ['list (default sort)', 'GET', '/api/v1/learning-paths'],
  ['list filter[is_system]=1', 'GET', '/api/v1/learning-paths?filter[is_system]=1'],
  ['list filter[is_system]=false', 'GET', '/api/v1/learning-paths?filter[is_system]=false'],
  ['list filter[title]=ZETA', 'GET', '/api/v1/learning-paths?filter[title]=ZETA'],
  ['list sort=-title', 'GET', '/api/v1/learning-paths?sort=-title'],
  ['list sort=-created_at,title', 'GET', '/api/v1/learning-paths?sort=-created_at,title'],
  ['list per_page=1', 'GET', '/api/v1/learning-paths?per_page=1'],
  ['list per_page=1&page=2&sort=title', 'GET', '/api/v1/learning-paths?per_page=1&page=2&sort=title'],
  ['list per_page=abc', 'GET', '/api/v1/learning-paths?per_page=abc'],
  ['list per_page=500', 'GET', '/api/v1/learning-paths?per_page=500'],
  ['list page past the end', 'GET', '/api/v1/learning-paths?page=9'],
  ['unknown filter → 400', 'GET', '/api/v1/learning-paths?filter[user_id]=1'],
  ['unknown sort → 400', 'GET', '/api/v1/learning-paths?sort=user_id'],
  ['show own path tree', 'GET', '/api/v1/learning-paths/900101'],
  ['show own path without modules', 'GET', '/api/v1/learning-paths/900102'],
  ['show system path', 'GET', '/api/v1/learning-paths/900104'],
  ["show another user's path → 404", 'GET', '/api/v1/learning-paths/900105'],
  ['show soft-deleted path → 404', 'GET', '/api/v1/learning-paths/900103'],
  ['show missing path → 404', 'GET', '/api/v1/learning-paths/99999999'],
  ['show non-numeric id → 404', 'GET', '/api/v1/learning-paths/abc'],
  ['unknown API route → 404', 'GET', '/api/v1/nope'],
  ['logout → 204', 'POST', '/api/v1/auth/logout'],
  ...[1, 2, 3, 4, 5].map((n) => [`failed login ${n} → 422`, 'POST', '/api/v1/auth/login', { body: THROTTLED }]),
  ['6th failed login → 429', 'POST', '/api/v1/auth/login', { body: THROTTLED }],
  ['me after logout → 401', 'GET', '/api/v1/me'],
  // Successful logins count toward the throttle too (login, logout, repeat)...
  ...[1, 2, 3, 4, 5].flatMap((n) => [
    [`bob login ${n} → 200`, 'POST', '/api/v1/auth/login', { body: BOB }],
    [`bob logout ${n} → 204`, 'POST', '/api/v1/auth/logout'],
  ]),
  ['bob 6th login → 429', 'POST', '/api/v1/auth/login', { body: BOB }],
  ['logout as guest → 401', 'POST', '/api/v1/auth/logout'],
]

const fixtures = readFileSync(new URL('./fixtures.sql', import.meta.url), 'utf8').replace('ada@contract.test', LOGIN.email)
  .replace('bob@contract.test', BOB.email)
execFileSync(mysql, ['-uroot', database], { input: fixtures })

const targets = only ? [only] : ['php', 'rust']
const clients = Object.fromEntries(targets.map((name) => [name, new Client(servers[name])]))
let failures = 0

for (const [name, method, path, options] of scenarios) {
  const results = {}
  for (const target of targets) {
    const { status, json } = await clients[target].request(method, path, options)
    results[target] = { status, json: normalize(json, servers[target]) }
  }

  if (only) {
    console.log(`${results[only].status}  ${name}`)
    if (verbose) console.log(JSON.stringify(results[only].json, null, 2))
    continue
  }

  const problems = diff(results.php, results.rust)
  if (problems.length) failures++
  console.log(`${problems.length ? 'DIFF' : 'SAME'}  ${results.php.status}/${results.rust.status}  ${name}`)
  for (const problem of problems.slice(0, 15)) console.log(`      ${problem}`)
  if (problems.length > 15) console.log(`      … ${problems.length - 15} more`)
  if (verbose) console.log(JSON.stringify(results.php.json, null, 2))
}

if (!only) {
  console.log(`\n${scenarios.length - failures}/${scenarios.length} scenarios identical`)
  process.exitCode = failures ? 1 : 0
}
