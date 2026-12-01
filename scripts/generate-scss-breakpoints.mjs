import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

const input = new URL('../plugins/mae-storm-design/breakpoints.json', import.meta.url);
const output = new URL('../dist/scss/', import.meta.url);
const breakpoints = JSON.parse(readFileSync(input, 'utf8'));

mkdirSync(output, { recursive: true });
writeFileSync(new URL('_breakpoints.generated.scss', output), [
  '// Generated from plugins/mae-storm-design/breakpoints.json.',
  ...Object.entries(breakpoints).map(([name, width]) => `$${name}: ${width};`),
  '',
].join('\n'));
