export default {
  extends: ['stylelint-config-standard-scss'],
  rules: {
    'length-zero-no-unit': [true, { ignore: ['custom-properties'], ignoreFunctions: ['var'] }],
    'media-feature-name-value-allowed-list': {
      width: [/^breakpoints\.\$[\w-]+$/],
      'min-width': [/^breakpoints\.\$[\w-]+$/],
      'max-width': [/^breakpoints\.\$[\w-]+$/],
    },
    'selector-class-pattern': '^[a-z][a-z0-9]*(?:-[a-z0-9]+)*(?:__[a-z0-9]+(?:-[a-z0-9]+)*)?(?:--[a-z0-9]+(?:-[a-z0-9]+)*)?$',
  },
};
