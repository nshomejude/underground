// Scenario: users with a conversation open. The thread page polls every POLL_SECONDS (route throttle: 30/min/user).
// This is the dominant steady-state request source at 50k concurrent users (see docs/performance/capacity-model.md).
import { sleep } from 'k6';
import { login, get, post, pickUserIndex, csrfFrom, thresholds, think } from './lib/common.js';

const POLL = Number(__ENV.POLL_SECONDS || 5);

export const options = {
  scenarios: {
    inbox: {
      executor: 'ramping-vus',
      stages: [
        { target: Number(__ENV.VUS || 500), duration: '3m' },
        { target: Number(__ENV.VUS || 500), duration: '10m' },
        { target: 0, duration: '1m' },
      ],
    },
  },
  thresholds,
};

export default function () {
  if (__ITER === 0 && !login(pickUserIndex(__VU + 50000))) return;

  const inbox = get('/account/messages', 'GET /account/messages');
  const ids = [...(inbox.body || '').matchAll(/\/account\/messages\/(\d+)/g)].map((m) => m[1]);
  if (ids.length === 0) { sleep(think(5, 10)); return; }
  const id = ids[Math.floor(Math.random() * Math.min(ids.length, 5))];

  const thread = get(`/account/messages/${id}`, 'GET /account/messages/{id}');
  const token = csrfFrom(thread.body);
  let after = Math.max(0, ...[...(thread.body || '').matchAll(/data-message-id="(\d+)"/g)].map((m) => Number(m[1])));

  // ~1 minute on the thread: 12 polls at 5s, one reply in four visits.
  for (let n = 0; n < Math.ceil(60 / POLL); n++) {
    sleep(POLL);
    const r = get(`/account/messages/${id}/poll?after=${after}`, 'GET /account/messages/{id}/poll', { headers: { Accept: 'application/json' } });
    try {
      for (const m of (r.json().messages || [])) after = Math.max(after, Number(m.id));
    } catch (e) { /* non-JSON is already counted by check() */ }
    if (n === 3 && token && Math.random() < 0.25) {
      post(`/account/messages/${id}`, { _token: token, body: `k6 reply ${__VU}-${__ITER}` }, 'POST /account/messages/{id}');
    }
  }
}
