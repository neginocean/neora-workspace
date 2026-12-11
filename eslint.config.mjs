import js from '@eslint/js';
import globals from 'globals';

export default [
  {
    ignores: ['**/dist/**', '**/node_modules/**', '**/vendor/**'],
  },
  js.configs.recommended,
  {
    files: ['themes/*/src/**/*.js'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'module',
      globals: {
        ...globals.browser,
      },
    },
    rules: {
      'no-var': 'error',
      'prefer-const': 'error',
      'no-restricted-properties': [
        'error',
        {
          property: 'innerHTML',
          message: 'Direct innerHTML assignment is forbidden; use textContent or safe DOM APIs.',
        },
        {
          property: 'outerHTML',
          message: 'Direct outerHTML assignment is forbidden; use safe DOM APIs.',
        },
      ],
      'no-restricted-syntax': [
        'error',
        {
          selector: "CallExpression[callee.property.name='insertAdjacentHTML']",
          message: 'insertAdjacentHTML is forbidden; construct elements via document.createElement.',
        },
      ],
    },
  },
  {
    files: ['vite.config.mjs', 'eslint.config.mjs', 'scripts/**/*.mjs', 'themes/*/tests/js/**/*.mjs'],
    languageOptions: {
      ecmaVersion: 2022,
      sourceType: 'module',
      globals: {
        ...globals.node,
      },
    },
  },
];
