module.exports = [
  {
    file: 'package.json',
    find: `"test:frontend": "php tests/frontend/frontend_contract_test.php",`,
    replace: `"test:frontend": "php tests/frontend/frontend_contract_test.php && node tests/frontend/round2_contract_test.js && node tests/frontend/round3_contract_test.js",`,
  },
];