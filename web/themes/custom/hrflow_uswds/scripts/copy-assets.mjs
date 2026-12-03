// Copies USWDS runtime assets (fonts, images, JS) into dist/.
import { cpSync, mkdirSync } from 'node:fs';

const src = 'node_modules/@uswds/uswds/dist';
for (const dir of ['fonts', 'img']) {
  cpSync(`${src}/${dir}`, `dist/${dir}`, { recursive: true });
}
mkdirSync('dist/js', { recursive: true });
for (const file of ['uswds.min.js', 'uswds-init.min.js']) {
  cpSync(`${src}/js/${file}`, `dist/js/${file}`);
}
console.log('USWDS assets copied to dist/');
