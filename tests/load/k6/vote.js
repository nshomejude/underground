// Scenario: AGM vote window. Members open the votes list, read an open motion, cast (or change) a vote.
import { sleep } from 'k6';
import { login, get, post, pickUserIndex, csrfFrom, thresholds, think } from './lib/common.js';

const CHOICES = ['For', 'Against', 'Abstain'];

export const options = {
  scenarios: {
    agm: {
      executor: 'ramping-arrival-rate',
      startRate: 5, timeUnit: '1s', preAllocatedVUs: 300, maxVUs: 3000,
      stages: [
        { target: Number(__ENV.VOTE_RPS || 100), duration: '2m' },
        { target: Number(__ENV.VOTE_RPS || 100), duration: '8m' },
        { target: 0, duration: '1m' },
      ],
    },
  },
  thresholds,
};

export default function () {
  if (__ITER === 0 || Math.random() < 0.02) {
    if (!login(pickUserIndex(__VU + 100000 + __ITER))) return;
  }
  const list = get('/account/votes', 'GET /account/votes');
  const ids = [...new Set([...(list.body || '').matchAll(/\/account\/votes\/(\d+)"/g)].map((m) => m[1]))];
  if (ids.length === 0) return;
  const id = ids[Math.floor(Math.random() * ids.length)];
  sleep(think(1, 3));
  const page = get(`/account/votes/${id}`, 'GET /account/votes/{id}');
  const token = csrfFrom(page.body);
  sleep(think(3, 10));
  if (token && /\/cast"/.test(page.body || '')) {
    post(`/account/votes/${id}/cast`, { _token: token, choice: CHOICES[Math.floor(Math.random() * 3)] }, 'POST /account/votes/{id}/cast');
    get(`/account/votes/${id}`, 'GET /account/votes/{id} (after vote)');
  }
}
