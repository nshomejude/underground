// Scenario: pay dues through the FakeGateway. Staging MUST run PAYMENTS_GATEWAY=fake (never real providers).
import { sleep } from 'k6';
import { login, get, post, pickUserIndex, csrfFrom, thresholds, think } from './lib/common.js';

export const options = {
  scenarios: {
    dues: {
      executor: 'constant-arrival-rate',
      rate: Number(__ENV.PAY_RPS || 10), timeUnit: '1s', duration: __ENV.DURATION || '10m',
      preAllocatedVUs: 100, maxVUs: 1000,
    },
  },
  thresholds,
};

export default function () {
  // Odd user ids carry an unpaid 2026 invoice in the perf seed; pick across the whole range.
  const i = pickUserIndex(__VU * 7 + __ITER * 13);
  if (!login(i)) return;
  const page = get('/account/dues', 'GET /account/dues');
  const m = /action="[^"]*\/account\/dues\/(\d+)\/pay"/.exec(page.body || '');
  const token = csrfFrom(page.body);
  if (!m || !token) return; // nothing left to pay for this member
  sleep(think(2, 5));
  const msisdn = `67${String(i % 10000000).padStart(7, '0')}`;
  const res = post(`/account/dues/${m[1]}/pay`, { _token: token, msisdn, channel: 'mtn_momo' }, 'POST /account/dues/{id}/pay');
  const loc = res.headers.Location || res.headers.location || '';
  const intent = (/\/payments\/([^/?#]+)/.exec(loc) || [])[1];
  if (!intent) return;
  get(`/payments/${intent}`, 'GET /payments/{intent}');
  for (let n = 0; n < 5; n++) {
    sleep(2);
    const p = get(`/payments/${intent}/poll`, 'GET /payments/{intent}/poll', { headers: { Accept: 'application/json' } });
    if (/succeeded|failed|expired/.test(p.body || '')) break;
  }
}
