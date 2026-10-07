// Scenario: partner/API-key traffic (Sanctum bearer keys seeded by perf:seed). Exercises api.key, throttle:api-tier,
// api.meter (api_usage inserts) and api.etag on the hottest read endpoints.
import { sleep } from 'k6';
import { get, bearer, pickUserIndex, thresholds } from './lib/common.js';

export const options = {
  scenarios: {
    api: {
      executor: 'constant-arrival-rate',
      rate: Number(__ENV.API_RPS || 200), timeUnit: '1s', duration: __ENV.DURATION || '10m',
      preAllocatedVUs: 200, maxVUs: 2000,
    },
  },
  thresholds,
};

const PATHS = [
  ['/api/v1/directory?q=cacao', 'API directory search'],
  ['/api/v1/directory', 'API directory'],
  ['/api/v1/directory/matches', 'API matches'],
  ['/api/v1/connections', 'API connections'],
  ['/api/v1/conversations', 'API conversations'],
  ['/api/v1/motions', 'API motions'],
  ['/api/v1/dues', 'API dues'],
];

export default function () {
  const i = pickUserIndex(__VU + __ITER);
  const [path, name] = PATHS[__ITER % PATHS.length];
  get(path, name, bearer(i));
  sleep(0.1);
}
