// Shared helpers for the FECAPME k6 scenarios.
// Users and tokens come from `php artisan perf:seed` (see tests/load/k6/README.md).
import http from 'k6/http';
import { check, fail } from 'k6';
import { Rate, Trend } from 'k6/metrics';

export const BASE_URL = (__ENV.BASE_URL || 'http://localhost:8000').replace(/\/$/, '');
export const PASSWORD = __ENV.PERF_PASSWORD || 'password';
export const USERS = parseInt(__ENV.PERF_USERS || '200000', 10);
export const TOKEN_BASE = parseInt(__ENV.PERF_TOKEN_BASE || '1000', 10); // printed by perf:seed
export const TOKENS = parseInt(__ENV.PERF_TOKENS || '1000', 10);

export const readLatency = new Trend('fecapme_read_ms', true);
export const writeLatency = new Trend('fecapme_write_ms', true);
export const businessErrors = new Rate('fecapme_errors');

// p95 < 300ms reads, < 800ms writes, error rate < 0.5% (brief). Every scenario imports these.
export const thresholds = {
  'http_req_failed': ['rate<0.005'],
  'fecapme_errors': ['rate<0.005'],
  'fecapme_read_ms': ['p(95)<300'],
  'fecapme_write_ms': ['p(95)<800'],
  'http_req_duration{kind:read}': ['p(95)<300'],
  'http_req_duration{kind:write}': ['p(95)<800'],
};

// The seeder makes some users deliberately ineligible (unverified email, pending/rejected
// application, unapproved/expired identity). Skip those indices so failures are real failures.
export function eligible(i) {
  return i % 50 !== 0 && i % 25 !== 0 && i % 40 !== 0 && i % 17 !== 0 && i % 29 !== 0 && i % 31 !== 0;
}

export function pickUserIndex(seed) {
  let i = 1 + (Math.abs(seed * 7919 + Math.floor(Math.random() * USERS)) % USERS);
  while (!eligible(i)) i = 1 + (i % USERS);
  return i;
}

export function emailOf(i) {
  return `perf${i}@perf.fecapme.test`;
}

export function csrfFrom(body) {
  const m = /name="_token"\s+value="([^"]+)"/.exec(body || '') || /<meta name="csrf-token" content="([^"]+)"/.exec(body || '');
  return m ? m[1] : null;
}

export function get(path, name, extra = {}) {
  const res = http.get(`${BASE_URL}${path}`, Object.assign({ tags: { name, kind: 'read' } }, extra));
  readLatency.add(res.timings.duration);
  const ok = check(res, { [`${name} 2xx`]: (r) => r.status >= 200 && r.status < 300 });
  businessErrors.add(!ok);
  return res;
}

export function post(path, form, name, extra = {}) {
  const res = http.post(`${BASE_URL}${path}`, form, Object.assign({ tags: { name, kind: 'write' }, redirects: 0 }, extra));
  writeLatency.add(res.timings.duration);
  const ok = check(res, { [`${name} ok`]: (r) => r.status >= 200 && r.status < 400 });
  businessErrors.add(!ok);
  return res;
}

// Session login (web). Each VU keeps its own cookie jar, so call once per VU (setup-per-VU pattern).
export function login(i) {
  const page = get('/login', 'GET /login');
  const token = csrfFrom(page.body);
  if (!token) fail('no CSRF token on /login');
  const res = post('/login', { _token: token, email: emailOf(i), password: PASSWORD }, 'POST /login');
  if (res.status !== 302) {
    businessErrors.add(true);
    return false;
  }
  return true;
}

export function bearer(i) {
  let n = 1 + ((i - 1) % TOKENS);
  while (!eligible(n)) n = 1 + (n % TOKENS);
  return { headers: { Authorization: `Bearer ${TOKEN_BASE + n}|perf-token-${n}`, Accept: 'application/json' } };
}

export function think(min = 1, max = 4) {
  // Human think time; dominates the request rate per active user (see capacity model).
  return min + Math.random() * (max - min);
}
