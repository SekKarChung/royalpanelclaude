// RoyalPanel Stress Test Scenario
// Ramp up to 25 VUs, maintain steady load, then ramp down
// Simulates normal user browsing behavior
import http from 'k6/http';
import { sleep } from 'k6';
import { check } from 'k6';
import { SharedArray } from 'k6/data';
import { login, getRandomUser, recordMetrics } from './common.js';

export const options = {
  stages: [
    { target: 10, duration: '1m' },   // Ramp up to 10 VUs
    { target: 25, duration: '1m' },    // Ramp up to 25 VUs
    { target: 25, duration: '5m' },    // Stay at 25 VUs
    { target: 0, duration: '1m' },     // Ramp down to 0
  ],
  thresholds: {
    http_req_duration: ['p(95)<4000', 'p(99)<8000'],
    http_req_failed: ['rate<0.02'],
    http_reqs: ['rate>5'], // At least 5 req/s average
  },
  noVUConnectionReuse: true,
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8080';

export default function () {
  // Get a random test user and login
  const user = getRandomUser();
  const cookie = login(BASE, user.username, user.password);

  if (!cookie) {
    // If login fails, do an unauthenticated request to still generate traffic
    const resp = http.get(`${BASE}/auth/login`, { timeout: '10s' });
    recordMetrics(resp, { page: 'login_fallback' });
    sleep(1);
    return;
  }

  const params = {
    headers: { 'Cookie': cookie },
    timeout: '10s',
    tags: { vu_id: user.username },
  };

  // Browse dashboard
  let resp = http.get(`${BASE}/`, params);
  recordMetrics(resp, { page: 'dashboard' });
  sleep(Math.random() * 3 + 1);

  // Browse services
  resp = http.get(`${BASE}/services`, params);
  recordMetrics(resp, { page: 'services' });
  sleep(Math.random() * 2 + 1);

  // Browse new order page
  resp = http.get(`${BASE}/neworder`, params);
  recordMetrics(resp, { page: 'neworder' });
  sleep(Math.random() * 3 + 2);

  // Browse orders
  resp = http.get(`${BASE}/orders`, params);
  recordMetrics(resp, { page: 'orders' });
  sleep(Math.random() * 2 + 1);

  // Browse add funds
  resp = http.get(`${BASE}/addfunds`, params);
  recordMetrics(resp, { page: 'addfunds' });
  sleep(Math.random() * 2 + 1);

  // Browse tickets
  resp = http.get(`${BASE}/tickets`, params);
  recordMetrics(resp, { page: 'tickets' });
  sleep(Math.random() * 2 + 1);
}
