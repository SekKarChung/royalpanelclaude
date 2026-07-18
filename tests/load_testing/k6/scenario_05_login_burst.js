// RoyalPanel Login Burst Test Scenario
// Tests session creation and CSRF token handling under concurrent login attempts
import http from 'k6/http';
import { sleep, check } from 'k6';
import { Trend, Rate } from 'k6/metrics';
import { getRandomUser } from './common.js';

export const options = {
  stages: [
    { target: 10, duration: '10s' },   // Quick ramp
    { target: 30, duration: '5s' },     // Ramp to 30 VUs
    { target: 30, duration: '1m' },     // Sustained login burst
    { target: 0, duration: '10s' },     // Drop off
  ],
  thresholds: {
    http_req_duration: ['p(95)<5000'],  // Login can be slower
    http_req_failed: ['rate<0.03'],
  },
  noVUConnectionReuse: true,
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8080';

const loginLatency = new Trend('login_latency_ms', true);
const csrfExtractLatency = new Trend('csrf_extract_ms', true);
const loginSuccessRate = new Rate('login_success');

export default function () {
  const user = getRandomUser();

  // Step 1: GET login page (measure CSRF token extraction)
  const getStart = Date.now();
  const loginPageResp = http.get(`${BASE}/auth/login`, { timeout: '10s' });
  const getElapsed = Date.now() - getStart;
  csrfExtractLatency.add(getElapsed);

  if (loginPageResp.status !== 200) {
    loginSuccessRate.add(false);
    sleep(1);
    return;
  }

  // Extract CSRF token
  const csrfMatch = loginPageResp.body.match(/name="csrf_token" value="([^"]+)"/);
  if (!csrfMatch) {
    loginSuccessRate.add(false);
    sleep(1);
    return;
  }
  const csrfToken = csrfMatch[1];
  const setCookieHeaders = loginPageResp.headers['Set-Cookie'] || '';
  const sessionCookie = setCookieHeaders.split(';')[0];

  // Step 2: POST login
  const postStart = Date.now();
  const loginResp = http.post(`${BASE}/auth/login`, {
    username: user.username,
    password: user.password,
    csrf_token: csrfToken,
  }, {
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
      'Cookie': sessionCookie,
    },
    timeout: '10s',
  });
  const postElapsed = Date.now() - postStart;
  loginLatency.add(postElapsed);

  // Check if login succeeded (302 redirect = success)
  const success = check(loginResp, {
    'login accepted': (r) => r.status === 302 || r.status === 200,
  });

  loginSuccessRate.add(success);

  // If login succeeded, briefly visit dashboard
  if (success && loginResp.headers['Set-Cookie']) {
    const authCookie = loginResp.headers['Set-Cookie'].split(';')[0] || sessionCookie;
    http.get(`${BASE}/`, {
      headers: { 'Cookie': authCookie },
      timeout: '5s',
    });
  }

  // Think time between login attempts (users don't login continuously)
  sleep(Math.random() * 3 + 1);
}
