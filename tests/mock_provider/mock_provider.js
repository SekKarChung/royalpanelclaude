#!/usr/bin/env node
/**
 * Mock SMM Provider Server
 * Simulates order status callbacks (Pending, Processing, In Progress, Completed)
 * for testing without touching real provider APIs.
 *
 * Usage: node tests/mock_provider/mock_provider.js
 * Runs on http://127.0.0.1:9199
 */

const http = require('http');
const url = require('url');

const ORDERS = new Map();
const PORT = 9199;

function generateId() {
  return 'MOCK' + Date.now().toString(36).toUpperCase() + Math.random().toString(36).substring(2, 6).toUpperCase();
}

function sendJson(res, statusCode, data) {
  res.writeHead(statusCode, { 'Content-Type': 'application/json', 'Access-Control-Allow-Origin': '*' });
  res.end(JSON.stringify(data));
}

function parseBody(req) {
  return new Promise((resolve) => {
    let body = '';
    req.on('data', (chunk) => (body += chunk));
    req.on('end', () => {
      try { resolve(JSON.parse(body)); }
      catch { resolve(null); }
    });
  });
}

const server = http.createServer(async (req, res) => {
  const parsed = url.parse(req.url, true);
  const path = parsed.pathname;

  // CORS
  res.setHeader('Access-Control-Allow-Origin', '*');
  res.setHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS');
  res.setHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization');

  if (req.method === 'OPTIONS') {
    res.writeHead(204);
    res.end();
    return;
  }

  // --- API: Add order (simulates placing an order to a provider) ---
  if (path === '/api/v2' && req.method === 'POST') {
    const body = await parseBody(req);
    if (!body || !body.key || !body.action) {
      sendJson(res, 400, { error: 'Missing required fields' });
      return;
    }

    const action = body.action;

    if (action === 'add') {
      const orderId = generateId();
      ORDERS.set(orderId, {
        id: orderId,
        service: body.service || 1,
        link: body.link || '',
        quantity: body.quantity || 0,
        status: 'Pending',
        charge: body.charge || '0.00',
        created_at: new Date().toISOString(),
      });
      sendJson(res, 200, { order: orderId });
      return;
    }

    if (action === 'status') {
      const orderId = body.orders;
      const order = ORDERS.get(orderId);
      if (!order) {
        sendJson(res, 200, { error: 'Incorrect order ID' });
        return;
      }
      // Simulate status progression
      const statuses = ['Pending', 'Processing', 'In progress', 'Completed'];
      const currentIdx = statuses.indexOf(order.status);
      if (currentIdx < statuses.length - 1) {
        order.status = statuses[currentIdx + 1];
      }
      sendJson(res, 200, {
        status: order.status.toLowerCase().replace(/\s+/g, ''),
        charge: order.charge,
        start_count: order.quantity,
        remains: Math.max(0, order.quantity - (currentIdx + 1) * Math.floor(order.quantity / 4)),
        currency: 'USD',
      });
      return;
    }

    if (action === 'multi_status') {
      const ids = Array.isArray(body.orders) ? body.orders : [body.orders];
      const results = {};
      for (const id of ids) {
        const order = ORDERS.get(id);
        if (order) {
          const statuses = ['Pending', 'Processing', 'In progress', 'Completed'];
          const currentIdx = statuses.indexOf(order.status);
          if (currentIdx < statuses.length - 1) {
            order.status = statuses[currentIdx + 1];
          }
          results[id] = {
            status: order.status.toLowerCase().replace(/\s+/g, ''),
            charge: order.charge,
            start_count: order.quantity,
            remains: Math.max(0, order.quantity - (currentIdx + 1) * Math.floor(order.quantity / 4)),
          };
        } else {
          results[id] = { error: 'Incorrect order ID' };
        }
      }
      sendJson(res, 200, results);
      return;
    }

    if (action === 'balance') {
      sendJson(res, 200, { balance: '99999.00', currency: 'USD' });
      return;
    }

    sendJson(res, 400, { error: 'Unknown action' });
    return;
  }

  // --- Health check ---
  if (path === '/health') {
    sendJson(res, 200, { status: 'ok', orders_count: ORDERS.size });
    return;
  }

  // --- Reset (for testing) ---
  if (path === '/reset' && req.method === 'POST') {
    ORDERS.clear();
    sendJson(res, 200, { status: 'reset', orders_cleared: true });
    return;
  }

  // --- Simulate status callback (for testing internal callback processing) ---
  if (path === '/callback/status' && req.method === 'POST') {
    const body = await parseBody(req);
    sendJson(res, 200, {
      received: true,
      order_id: body.order_id || 'unknown',
      simulated_status: ['pending', 'processing', 'inprogress', 'completed'][Math.floor(Math.random() * 4)],
    });
    return;
  }

  sendJson(res, 404, { error: 'Not found' });
});

server.listen(PORT, '127.0.0.1', () => {
  console.log(`Mock SMM Provider running on http://127.0.0.1:${PORT}`);
  console.log(`Endpoints:`);
  console.log(`  POST /api/v2    - SMM API (add/status/multi_status/balance)`);
  console.log(`  GET  /health    - Health check`);
  console.log(`  POST /reset     - Reset orders`);
  console.log(`  POST /callback/status - Simulated callback`);
});
