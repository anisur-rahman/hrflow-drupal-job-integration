// Copies only the USWDS runtime assets this theme actually uses into dist/:
// JavaScript, plus every font and image referenced by the compiled CSS
// (run after build:css) and the icons used directly by templates.
import { cpSync, existsSync, mkdirSync, readFileSync, rmSync } from 'node:fs';
import { dirname } from 'node:path';

const src = 'node_modules/@uswds/uswds/dist';
mkdirSync('dist/js', { recursive: true });
for (const file of ['uswds.min.js', 'uswds-init.min.js']) {
  cpSync(`${src}/js/${file}`, `dist/js/${file}`);
}

const css = existsSync('dist/css/styles.css') ? readFileSync('dist/css/styles.css', 'utf8') : '';
const referenced = new Set(['img/usa-icons/close.svg']);
for (const match of css.matchAll(/url\(["']?\.\.\/((?:img|fonts)\/[^)"'?#]+)/g)) {
  referenced.add(match[1]);
}
rmSync('dist/img', { recursive: true, force: true });
rmSync('dist/fonts', { recursive: true, force: true });
let copied = 0;
for (const file of referenced) {
  if (existsSync(`${src}/${file}`)) {
    mkdirSync(dirname(`dist/${file}`), { recursive: true });
    cpSync(`${src}/${file}`, `dist/${file}`);
    copied++;
  }
}
console.log(`Copied USWDS JavaScript and ${copied} referenced font/image files to dist/`);
