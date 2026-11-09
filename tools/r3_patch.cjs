'use strict';
const fs = require('fs');
const path = require('path');

const specPath = process.argv[2];
const dry = process.argv.includes('--dry');
if (!specPath) {
  console.error('usage: node tools/r3_patch.cjs <spec.cjs> [--dry]');
  process.exit(2);
}
const specs = require(path.resolve(specPath));
const buffers = new Map();
let failed = false;

for (const s of specs) {
  if (!buffers.has(s.file)) {
    if (!fs.existsSync(s.file)) {
      console.error('FAIL missing file: ' + s.file);
      failed = true;
      continue;
    }
    buffers.set(s.file, fs.readFileSync(s.file, 'utf8'));
  }
  let text = buffers.get(s.file);
  const eol = text.includes('\r\n') ? '\r\n' : '\n';
  const expected = s.count || 1;
  const found = text.split(s.find).length - 1;
  if (found !== expected) {
    console.error('FAIL ' + s.file + ': expected ' + expected + ' match(es) of ' +
      JSON.stringify(s.find.slice(0, 80)) + ', found ' + found);
    failed = true;
    continue;
  }
  text = text.split(s.find).join(s.replace.replace(/\r?\n/g, eol));
  buffers.set(s.file, text);
  console.log('OK   ' + s.file + ' :: ' + JSON.stringify(s.find.slice(0, 60)));
}

if (failed) {
  console.error('ABORTED: nothing was written.');
  process.exit(1);
}
if (!dry) {
  for (const [file, text] of buffers) fs.writeFileSync(file, text);
  console.log('WROTE ' + buffers.size + ' file(s).');
} else {
  console.log('DRY RUN: nothing written.');
}
