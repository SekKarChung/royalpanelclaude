'use strict';
const http = require('http');
const base = process.argv[2] || 'http://127.0.0.1:8005';
const pages = (process.argv[3] || ',login,signup,terms,faq,blog,api,services').split(',');
const get = (u) => new Promise((res) => http.get(u, (r) => { let b = ''; r.on('data', (c) => (b += c)); r.on('end', () => res({ code: r.statusCode, body: b })); }).on('error', () => res({ code: 0, body: '' })));
(async () => {
  for (const p of pages) {
    const { code, body } = await get(base + '/' + p);
    const open = (body.match(/<div[\s>]/g) || []).length;
    const close = (body.match(/<\/div>/g) || []).length;
    let depth = 0, firstNeg = -1;
    const re = /<div[\s>]|<\/div>/g; let m;
    while ((m = re.exec(body))) {
      depth += m[0] === '</div>' ? -1 : 1;
      if (depth < 0 && firstNeg < 0) firstNeg = body.slice(0, m.index).split('\n').length;
    }
    console.log('/' + p, 'http=' + code, 'open=' + open, 'close=' + close, 'delta=' + (open - close), firstNeg > 0 ? 'first-negative-line=' + firstNeg : '');
  }
})();
