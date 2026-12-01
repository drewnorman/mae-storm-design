import js from '@eslint/js';
import globals from 'globals';

export default [
  js.configs.recommended,
  {
    files: ['themes/*/assets/src/**/*.js', 'plugins/*/src/**/*.js'],
    languageOptions: {
      globals: globals.browser,
      parserOptions: { ecmaFeatures: { jsx: true } },
    },
  },
  {
    files: ['*.config.mjs', 'scripts/**/*.mjs'],
    languageOptions: { globals: globals.node },
  },
];
