const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const source = fs.readFileSync('tests/load_testing/k6/common.js', 'utf8')
  .replace(/^import .*;\r?\n/gm, '').replace(/^export /gm, '');
function harness(postStatus, protectedStatus) {
  const failures = []; let posts = 0;
  const sandbox = {
    __ENV: {}, __VU: 2,
    open: () => JSON.stringify({users:[{username:'fixture-a',password:'synthetic'},{username:'fixture-b',password:'synthetic'}]}),
    SharedArray: function (_, load) { return load(); },
    Trend: function () {}, Rate: function () { this.add = value => failures.push(value); }, Counter: function () {},
    http: {
      get: url => url.endsWith('/auth/login') ? {status:200,body:'<input name="csrf_token" value="fixture">'} : {status:protectedStatus},
      post: () => { posts++; return {status:postStatus}; },
      cookieJar: () => ({cookiesForURL:()=>({PHPSESSID:['rotated-session']})}),
    },
    check:()=>true, Date, Map, JSON, Array, Object, String, Math, console,
  };
  vm.runInNewContext(source, sandbox);
  return {sandbox, failures, posts:()=>posts};
}
let h=harness(200,200);
assert.equal(h.sandbox.login('https://fixture.invalid','fixture','synthetic'),null,'HTML 200 login failure is rejected');
h=harness(302,302);
assert.equal(h.sandbox.login('https://fixture.invalid','fixture','synthetic'),null,'redirect without protected-page authentication is rejected');
h=harness(302,200);
assert.equal(h.sandbox.login('https://fixture.invalid','fixture','synthetic'),'PHPSESSID=rotated-session');
h.sandbox.login('https://fixture.invalid','fixture','synthetic');assert.equal(h.posts(),1,'verified session reused');
assert.equal(h.sandbox.getRandomUser().username,'fixture-b','virtual user retains stable fixture identity');
console.log('PASS: load helper rejects false logins and retains verified sessions');
