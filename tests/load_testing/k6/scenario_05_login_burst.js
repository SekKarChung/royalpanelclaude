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
    login_success: ['rate>0.97'],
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

  // Step 2: POST login
  const postStart = Date.now();
  const loginResp = http.post(`${BASE}/auth/login`, {
    username: user.username,
    password: user.password,
    csrf_token: csrfToken,
  }, {
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
    },
    timeout: '10s',
    redirects: 0,
  });
  const postElapsed = Date.now() - postStart;
  loginLatency.add(postElapsed);

  // An HTML 200 login form can carry an error; it is never proof of authentication.
  let authenticated = false;
  if (loginResp.status === 302 || loginResp.status === 303) {
    authenticated = http.get(`${BASE}/orders`, { redirects: 0, timeout: '5s' }).status === 200;
  }
  const success = check(authenticated, { 'login authenticated': (value) => value === true });
  loginSuccessRate.add(success);

  // Think time between login attempts (users don't login continuously)
  sleep(Math.random() * 3 + 1);
}
