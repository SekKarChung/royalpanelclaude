const fs = require('fs');
const f = 'core/temp/client/Perfect/footer.twig';
const t = fs.readFileSync(f, 'utf8');
const re = /[ \t]*<li>\s*<a href="\{\{ site\['url'\] \}\}\/(?:track|bulk)"[\s\S]*?<\/li>[ \t]*\r?\n?/g;
const n = (t.match(re) || []).length;
if (n !== 2) { console.error('expected 2 matches, found ' + n); process.exit(1); }
fs.writeFileSync(f, t.replace(re, ''));
console.log('removed 2 dead footer links');