// Small authenticated smoke test for a disposable panel, before longer runs.
import http from 'k6/http';
import { sleep } from 'k6';
import { Counter } from 'k6/metrics';
import { login, getRandomUser, recordMetrics } from './common.js';

const base = __ENV.BASE_URL;
if (!base || !/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(base)) {
  throw new Error('Set BASE_URL to a loopback fixture origin');
}
const throttled = new Counter('throttled');
const pages = ['/orders', '/services', '/neworder', '/tickets', '/addfunds', '/account'];
export const options = {
  vus: 4, duration: '2m',
  thresholds: {
    login_failures: ['rate==0'],
    successful_requests: ['rate==1'],
    http_req_duration: ['p(95)<3000'],
    http_req_failed: ['rate==0'],
    throttled: ['count==0'],
    checks: ['rate==1'],
  },
};

export default function () {
  const user = getRandomUser();
  const cookie = login(base, user.username, user.password);
  if (!cookie) { sleep(10); return; }
  const path = pages[(__ITER + __VU - 1) % pages.length];
  const response = http.get(base + path, {
    headers: { Cookie: cookie }, redirects: 0, timeout: '10s',
  });
  throttled.add(response.status === 429 ? 1 : 0);
  recordMetrics(response, { page: path });
  sleep(3);
}
