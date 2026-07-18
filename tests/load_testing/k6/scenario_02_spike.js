// RoyalPanel Spike Test Scenario
// Simulates sudden traffic bursts (e.g., promotion, social media post)
// Focuses on key pages: /neworder, /orders, /services
import http from 'k6/http';
import { sleep } from 'k6';
import { login, getRandomUser, recordMetrics } from './common.js';

export const options = {
  stages: [
    { target: 5, duration: '2m' },      // Baseline: 5 VUs
    { target: 100, duration: '30s' },    // SPIKE: 5 -> 100 in 30s
    { target: 100, duration: '2m' },     // Sustain spike
    { target: 5, duration: '30s' },      // Recovery
    { target: 5, duration: '1m' },       // Post-spike baseline
  ],
  thresholds: {
    http_req_duration: ['p(95)<8000'],    // Lenient for spike
    http_req_failed: ['rate<0.05'],       // Allow more failures during spike
  },
  noVUConnectionReuse: true,
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8080';

export default function () {
  const user = getRandomUser();
  const cookie = login(BASE, user.username, user.password);

  if (!cookie) {
    const resp = http.get(`${BASE}/auth/login`, { timeout: '10s' });
    recordMetrics(resp, { page: 'login_fallback' });
    sleep(1);
    return;
  }

  const params = {
    headers: { 'Cookie': cookie },
    timeout: '15s',
  };

  // The key spike pages - simulate order placement intent
  const pages = ['/neworder', '/orders', '/services', '/'];
  const page = pages[Math.floor(Math.random() * pages.length)];

  const resp = http.get(`${BASE}${page}`, params);
  recordMetrics(resp, { page: page.replace('/', '') || 'home' });

  // Minimal think time during spike - users are impatient
  sleep(Math.random() * 0.5 + 0.1);
}
