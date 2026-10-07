// Scenario: login burst (e.g. AGM opening, 08:00 peak). Session + CSRF flow.
import { sleep } from 'k6';
import { login, get, pickUserIndex, thresholds, think } from './lib/common.js';

export const options = {
  scenarios: {
    login: {
      executor: 'ramping-arrival-rate',
      startRate: 5, timeUnit: '1s', preAllocatedVUs: 200, maxVUs: 2000,
      stages: [
        { target: Number(__ENV.LOGIN_RPS || 50), duration: '2m' },
        { target: Number(__ENV.LOGIN_RPS || 50), duration: '5m' },
        { target: 0, duration: '1m' },
      ],
    },
  },
  thresholds,
};

export default function () {
  const i = pickUserIndex(__VU * 100000 + __ITER);
  if (login(i)) {
    get('/account', 'GET /account (landing)');
  }
  sleep(think(0.5, 1.5));
}
