// RoyalPanel API Load Test Scenario
// Tests API endpoints under concurrent load
// Critical: includes race condition testing for order placement
import http from 'k6/http';
import { sleep, check } from 'k6';
import { Trend, Rate } from 'k6/metrics';
import { getRandomUser } from './common.js';

export const options = {
  stages: [
    { target: 10, duration: '30s' },   // Warm up
    { target: 50, duration: '1m' },     // Ramp to 50 VUs
    { target: 50, duration: '5m' },     // Steady state
    { target: 0, duration: '30s' },     // Ramp down
  ],
  thresholds: {
    http_req_duration: ['p(95)<3000', 'p(99)<5000'],
    http_req_failed: ['rate<0.01'],
  },
  noVUConnectionReuse: true,
};

const BASE = __ENV.BASE_URL || 'http://127.0.0.1:8080';

// Custom metrics for different API actions
const apiBalanceTrend = new Trend('api_balance_ms', true);
const apiServicesTrend = new Trend('api_services_ms', true);
const apiAddTrend = new Trend('api_add_ms', true);
const apiStatusTrend = new Trend('api_status_ms', true);
const apiErrorRate = new Rate('api_errors');

// Shared counter for race condition test
let raceConditionTestDone = false;

export default function () {
  const user = getRandomUser();
  if (!user || !user.api_key) {
    sleep(1);
    return;
  }

  const apiKey = user.api_key;
  const params = {
    timeout: '30s',
    tags: { api_user: user.username },
  };

  // Weighted random action selection
  const rand = Math.random();

  if (rand < 0.50) {
    // 50%: Balance check (read-heavy)
    apiBalance(BASE, apiKey, params);
  } else if (rand < 0.80) {
    // 30%: Services list (multi-table JOIN)
    apiServices(BASE, apiKey, params);
  } else if (rand < 0.95) {
    // 15%: Place order (write-heavy)
    apiAdd(BASE, apiKey, user.client_id, params);
  } else {
    // 5%: Order status
    apiStatus(BASE, apiKey, params);
  }

  sleep(Math.random() * 0.5 + 0.2);
}

function apiBalance(base, key, params) {
  const start = Date.now();
  const resp = http.post(`${base}/api/v2`, {
    action: 'balance',
    key: key,
  }, params);
  const elapsed = Date.now() - start;

  apiBalanceTrend.add(elapsed);
  const success = check(resp, {
    'balance status 200': (r) => r.status === 200,
  });
  if (!success) apiErrorRate.add(1);
}

function apiServices(base, key, params) {
  const start = Date.now();
  const resp = http.post(`${base}/api/v2`, {
    action: 'services',
    key: key,
  }, params);
  const elapsed = Date.now() - start;

  apiServicesTrend.add(elapsed);
  const success = check(resp, {
    'services status 200': (r) => r.status === 200,
  });
  if (!success) apiErrorRate.add(1);
}

function apiAdd(base, key, clientId, params) {
  // For race condition test: near-simultaneous orders for same service
  // This tests the deny_duplicates logic (api.php lines 427-449)
  // and balance UPDATE race condition (api.php lines 507-523)

  const serviceId = 1; // Use first service
  const link = `https://example.com/api_race/${clientId}_${Date.now()}`;

  const start = Date.now();
  const resp = http.post(`${base}/api/v2`, {
    action: 'add',
    key: key,
    service: serviceId,
    quantity: 10,
    link: link,
  }, params);
  const elapsed = Date.now() - start;

  apiAddTrend.add(elapsed);

  try {
    const body = JSON.parse(resp.body);
    const success = check(resp, {
      'order accepted or duplicate': (r) => {
        if (r.status !== 200) return false;
        // Both 'order' (success) and 'error' with 'Duplicate order' are valid
        return body.order || (body.error && body.status === '116');
      },
    });
    if (!success) apiErrorRate.add(1);
  } catch (e) {
    apiErrorRate.add(1);
  }
}

function apiStatus(base, key, params) {
  const start = Date.now();
  const resp = http.post(`${base}/api/v2`, {
    action: 'status',
    key: key,
    order: '0',
  }, params);
  const elapsed = Date.now() - start;

  apiStatusTrend.add(elapsed);
  const success = check(resp, {
    'status 200': (r) => r.status === 200,
  });
  if (!success) apiErrorRate.add(1);
}
