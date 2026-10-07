// Steady-state mix approximating the capacity model (use this one for sizing sign-off).
// SCALE=1 is ~1,000 concurrent users; proportions follow docs/performance/capacity-model.md
// (inbox polling dominates, then browsing, then votes / payments / API).
import { thresholds } from './lib/common.js';
import browseFn from './browse_directory.js';
import pollFn from './poll_messages.js';
import voteFn from './vote.js';
import payFn from './pay_dues.js';
import apiFn from './api_traffic.js';

const S = Number(__ENV.SCALE || 1);
const D = __ENV.DURATION || '15m';

export const options = {
  scenarios: {
    inbox: { executor: 'constant-vus', exec: 'pollExec', vus: Math.round(400 * S), duration: D },
    browse: { executor: 'constant-vus', exec: 'browseExec', vus: Math.round(500 * S), duration: D },
    vote: { executor: 'constant-arrival-rate', exec: 'voteExec', rate: Math.max(1, Math.round(2 * S)), timeUnit: '1s', duration: D, preAllocatedVUs: Math.round(50 * S), maxVUs: Math.round(300 * S) },
    pay: { executor: 'constant-arrival-rate', exec: 'payExec', rate: Math.max(1, Math.round(2 * S)), timeUnit: '10s', duration: D, preAllocatedVUs: Math.round(20 * S), maxVUs: Math.round(100 * S) },
    api: { executor: 'constant-arrival-rate', exec: 'apiExec', rate: Math.max(1, Math.round(5 * S)), timeUnit: '1s', duration: D, preAllocatedVUs: Math.round(20 * S), maxVUs: Math.round(200 * S) },
  },
  thresholds,
};

export function pollExec() { pollFn(); }
export function browseExec() { browseFn(); }
export function voteExec() { voteFn(); }
export function payExec() { payFn(); }
export function apiExec() { apiFn(); }
