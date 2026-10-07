// Scenario: members browsing the directory (trigram search, filters, matches, profile views).
import { sleep } from 'k6';
import { login, get, pickUserIndex, thresholds, think } from './lib/common.js';

const TERMS = ['cacao', 'logist', 'solar', 'Mbarga', 'Fotso', 'agro', 'timber', 'coffee', 'fintech', 'Douala', 'textile', 'pharma'];
const SECTORS = ['technology-innovation', 'energy-natural-resources', 'finance-investments', 'infrastructure-transportation'];

export const options = {
  scenarios: {
    browse: {
      executor: 'ramping-vus',
      stages: [
        { target: Number(__ENV.VUS || 200), duration: '3m' },
        { target: Number(__ENV.VUS || 200), duration: '10m' },
        { target: 0, duration: '1m' },
      ],
    },
  },
  thresholds,
};

export default function () {
  if (__ITER === 0 && !login(pickUserIndex(__VU))) return;

  get('/network', 'GET /network');
  sleep(think());
  const q = TERMS[Math.floor(Math.random() * TERMS.length)];
  const res = get(`/network?q=${encodeURIComponent(q)}`, 'GET /network?q=');
  sleep(think());
  get(`/network?sector[]=${SECTORS[__ITER % SECTORS.length]}&open=1&page=${1 + (__ITER % 5)}`, 'GET /network?sector');
  sleep(think());
  get('/network?sort=match', 'GET /network?sort=match');
  sleep(think());
  get('/network/matches', 'GET /network/matches');
  sleep(think());
  const slug = (/href="[^"]*\/network\/(perf-member-\d+)"/.exec(res.body || '') || [])[1];
  if (slug) {
    get(`/network/${slug}`, 'GET /network/{slug}');
    sleep(think());
  }
  get('/account/connections', 'GET /account/connections');
  sleep(think(2, 6));
}
