const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const net = require('node:net');
const path = require('node:path');
const { spawn } = require('node:child_process');

const repositoryRoot = path.resolve(__dirname, '../..');
const applicationRoot = path.join(repositoryRoot, 'RoyalPanel_1462026');
const root = fs.existsSync(path.join(applicationRoot, 'dev_router.php')) ? applicationRoot : repositoryRoot;
const id = `route-test-${crypto.randomBytes(8).toString('hex')}`;
const dirs = ['builder', 'category-icons', 'tickets'];
const files = [];

async function freePort() {
  return new Promise((resolve, reject) => {
    const server = net.createServer().listen(0, '127.0.0.1', () => {
      const port = server.address().port;
      server.close(() => resolve(port));
    });
    server.on('error', reject);
  });
}

(async () => {
  let server;
  try {
    for (const dir of dirs) {
      const folder = path.join(root, 'uploads', dir);
      fs.mkdirSync(folder, { recursive: true });
      const file = path.join(folder, `${id}.png`);
      fs.writeFileSync(file, `fixture-${dir}`, { flag: 'wx' });
      files.push(file);
    }
    for (const ext of ['phtml', 'phps', 'inc', 'bak', 'pem', 'key']) {
      const file = path.join(root, `${id}.${ext}`);
      fs.writeFileSync(file, 'private fixture', { flag: 'wx' });
      files.push(file);
    }
    const port = await freePort();
    server = spawn('php', ['-S', `127.0.0.1:${port}`, 'dev_router.php'], { cwd: root, stdio: 'ignore' });
    const base = `http://127.0.0.1:${port}`;
    let response;
    for (let i = 0; i < 40; i++) {
      try { response = await fetch(`${base}/uploads/builder/${id}.png`); break; }
      catch { await new Promise(resolve => setTimeout(resolve, 100)); }
    }
    assert.ok(response, 'PHP development server did not start');
    assert.equal(response.status, 200);
    assert.equal(response.headers.get('content-type'), 'image/png');
    assert.equal(response.headers.get('x-content-type-options'), 'nosniff');
    assert.equal(await response.text(), 'fixture-builder');
    response = await fetch(`${base}/uploads/category-icons/${id}.png`);
    assert.equal(response.status, 200);
    assert.equal(await response.text(), 'fixture-category-icons');
    for (const url of [`/uploads/tickets/${id}.png`, `/UPLOADS/tickets/${id}.png`, `/uploads/builder/${id}.php`, `/uploads/builder/subdir/${id}.png`, `/uploads/private/${id}.png`, '/CORE/MODULE/client/payment.php', '/INT/config.php', '/dev_router.php', '/prune_orphan_client_links.php']) {
      response = await fetch(base + url);
      assert.equal(response.status, 403, url);
    }
    for (const ext of ['phtml', 'phps', 'inc', 'bak', 'pem', 'key']) {
      response = await fetch(`${base}/${id}.${ext}`);
      assert.equal(response.status, 403, ext);
    }
    response = await fetch(`${base}/uploads/builder/${id}-missing.png`);
    assert.equal(response.status, 404);
    console.log('Upload routing tests passed');
  } finally {
    if (server) server.kill();
    for (const file of files) fs.unlinkSync(file);
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
