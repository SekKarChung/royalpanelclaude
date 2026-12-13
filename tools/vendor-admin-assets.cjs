'use strict';
// Rebuild/check pinned browser dependencies from package-lock.json.
const fs = require('node:fs');
const path = require('node:path');
const repositoryRoot = path.resolve(__dirname, '..');
const nestedApp = path.join(repositoryRoot, 'RoyalPanel_1462026');
const root = fs.existsSync(path.join(nestedApp, 'package.json')) ? nestedApp : repositoryRoot;
const docsRoot = fs.existsSync(path.join(nestedApp, 'package.json')) ? repositoryRoot : root;
const check = process.argv.includes('--check');
const files = {
  'bootstrap.bundle.min.js': 'bootstrap/dist/js/bootstrap.bundle.min.js',
  'jquery.min.js': 'jquery/dist/jquery.min.js',
  'jquery-ui.min.js': 'jquery-ui-dist/jquery-ui.min.js',
  'moment.min.js': 'moment/min/moment.min.js',
  'sweetalert.min.js': 'sweetalert/dist/sweetalert.min.js',
  'purify.min.js': 'dompurify/dist/purify.min.js',
  'chart.min.js': 'chart.js/dist/Chart.min.js',
  'bootstrap-toggle.min.js': 'bootstrap-toggle/js/bootstrap-toggle.min.js',
  'bootstrap-toggle.min.css': 'bootstrap-toggle/css/bootstrap-toggle.min.css',
  'summernote.min.js': 'summernote/dist/summernote.min.js',
  'summernote.min.css': 'summernote/dist/summernote.min.css',
  ...Object.fromEntries(['eot','ttf','woff','woff2'].map(ext => [`font/summernote.${ext}`, `summernote/dist/font/summernote.${ext}`])),
};
let errors = 0;
for (const [target, source] of Object.entries(files)) {
  const data = fs.readFileSync(path.join(root, 'node_modules', source));
  for (const base of ['assets/third-party/admin', 'public/assets/third-party/admin']) {
    const dest = path.join(root, base, target);
    if (check) {
      if (!fs.existsSync(dest) || !data.equals(fs.readFileSync(dest))) { console.error(`Outdated vendor asset: ${dest}`); errors++; }
    } else {
      fs.mkdirSync(path.dirname(dest), {recursive: true});
      fs.writeFileSync(dest, data);
    }
  }
}
const licenses = {
  'bootstrap.txt': 'bootstrap/LICENSE',
  'popper.js.txt': 'popper.js/dist/popper.js',
  'jquery.txt': 'jquery/LICENSE.txt',
  'jquery-ui.txt': 'jquery-ui-dist/LICENSE.txt',
  'moment.txt': 'moment/LICENSE',
  'sweetalert.txt': 'sweetalert/LICENSE.md',
  'bootstrap-toggle.txt': 'bootstrap-toggle/LICENSE',
  'summernote.txt': 'summernote/LICENSE',
  'chart.js.txt': 'chart.js/LICENSE.md',
  'dompurify-apache.txt': 'dompurify/LICENSE',
  'dompurify-mpl.txt': 'dompurify/LICENSE-MPL',
};
for (const [target, source] of Object.entries(licenses)) {
  // License text is stored as LF in Git and may be checked out as CRLF.
  let data = fs.readFileSync(path.join(root, 'node_modules', source), 'utf8').replace(/\r\n/g, '\n');
  // Popper 1.x ships its license in the leading comment of the distribution.
  if (target === 'popper.js.txt') {
    const header = data.match(/^\/\*\*![\s\S]*?\*\//);
    if (!header || !header[0].includes('@license')) throw new Error('Missing Popper license');
    data = header[0] + '\n';
  }
  const dest = path.join(docsRoot, 'docs/licenses/vendor-admin', target);
  if (check) {
    if (!fs.existsSync(dest) || data !== fs.readFileSync(dest, 'utf8').replace(/\r\n/g, '\n')) { console.error(`Outdated vendor license: ${dest}`); errors++; }
  } else {
    fs.mkdirSync(path.dirname(dest), {recursive: true});
    fs.writeFileSync(dest, data);
  }
}
if (errors) process.exit(1);
console.log(`${check ? 'Checked' : 'Built'} ${Object.keys(files).length} pinned admin vendor assets`);
