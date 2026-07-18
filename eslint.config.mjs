import js from '@eslint/js';
import globals from 'globals';

export default [
  {
    files: ['assets/js/builder/*.js'],
    languageOptions: {
      ecmaVersion: 2021,
      sourceType: 'script',
      globals: {
        ...globals.browser,
        grapesjs: 'readonly'
      }
    },
    rules: {
      ...js.configs.recommended.rules,
      'no-undef': 'error',
      'no-redeclare': 'error',
      'no-unreachable': 'error',
      'no-constant-condition': 'error',
      'no-empty': ['error', { allowEmptyCatch: true }],
      'no-unused-vars': [
        'warn',
        {
          args: 'none',
          caughtErrors: 'none'
        }
      ]
    }
  }
];
