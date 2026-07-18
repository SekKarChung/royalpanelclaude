// RoyalPanel Endurance/Soak Test Scenario
// Runs moderate load for 30 minutes to detect memory leaks,
// response time degradation, and resource exhaustion
import http from 'k6/http';
import { sleep } from 'k6';
import { login, getRandomUser, recordMetrics, keepAlive } from './common.js';

export const options = {
  stages: [
    { target: 5, duration: '2m' },     // Warm up
    { target: 15, duration: '3m' },    // Ramp to 15 VUs
    { target: 15, duration: '30m' },   // Soak for 30 minutes
    { target: 0, duration: '2m' },     // Ramp down
  ],
  thresholds: {
    http_req_duration: ['p(95)<3000', 'p(99)<6000'],
    http_req_failed: ['rate<0.01'],
  },
  noVUConnectionReuse: true,
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8080';

// Track response times over time to detect degradation
const responseTimes = [];

export default function () {
  const user = getRandomUser();
  const cookie = login(BASE, user.username, user.password);

  if (!cookie) {
    sleep(5);
    return;
  }

  const params = {
    headers: { 'Cookie': cookie },
    timeout: '15s',
  };

  // Cycle through pages to simulate real usage
  const pageCycle = [
    { path: '/', label: 'dashboard' },
    { path: '/services', label: 'services' },
    { path: '/neworder', label: 'neworder' },
    { path: '/orders', label: 'orders' },
    { path: '/addfunds', label: 'addfunds' },
    { path: '/account', label: 'account' },
  ];

  for (const { path, label } of pageCycle) {
    const start = Date.now();
    const resp = http.get(`${BASE}${path}`, params);
    const elapsed = Date.now() - start;

    recordMetrics(resp, { page: label, test: 'endurance' });

    // Log response time for degradation detection
    if (resp.status === 200) {
      responseTimes.push({
        time: elapsed,
        timestamp: Date.now(),
        page: label,
      });
    }

    // Variable think time (2-6 seconds)
    sleep(Math.random() * 4 + 2);
  }

  // Keep session alive between full cycles
  keepAlive(BASE, cookie);
}
