// Builds the marketplace front end: src/app/*.js (+ css) -> assets/app/app.<hash>.js|css, index.html from the template.
// Run on a developer machine:  cd tools/build && npm install && npm run build   (cPanel needs only the built files)
import { readFileSync, writeFileSync, readdirSync, mkdirSync, copyFileSync, unlinkSync, existsSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { transform } from 'esbuild';
const ROOT = new URL('../../', import.meta.url).pathname;
const SRC = ROOT + 'src/app/', OUT = ROOT + 'assets/app/', VEND = ROOT + 'assets/vendor/react/';
mkdirSync(OUT, { recursive: true }); mkdirSync(VEND, { recursive: true });
const hash = (s) => createHash('sha256').update(s).digest('hex').slice(0, 10);

const jsSrc = readdirSync(SRC).filter(f => /^\d\d-.*\.js$/.test(f)).sort().map(f => `// ${f}\n` + readFileSync(SRC + f, 'utf8')).join('\n');
const js = (await transform(jsSrc, { loader: 'js', minify: true, target: 'es2018', legalComments: 'none' })).code;
const cssFiles = ['tokens.css', 'page.css', 'motion.css'].filter(f => existsSync(SRC + f));
const css = (await transform(cssFiles.map(f => readFileSync(SRC + f, 'utf8')).join('\n'), { loader: 'css', minify: true })).code;

for (const f of readdirSync(OUT)) if (/^app\.[0-9a-f]{10}\.(js|css)$/.test(f)) unlinkSync(OUT + f);
const jsName = `app.${hash(js)}.js`, cssName = `app.${hash(css)}.css`;
writeFileSync(OUT + jsName, js); writeFileSync(OUT + cssName, css);
writeFileSync(OUT + 'manifest.json', JSON.stringify({ js: jsName, css: cssName, built: new Date().toISOString() }, null, 1));

const nm = new URL('./node_modules/', import.meta.url).pathname;
copyFileSync(nm + 'react/umd/react.production.min.js', VEND + 'react.production.min.js');
copyFileSync(nm + 'react-dom/umd/react-dom.production.min.js', VEND + 'react-dom.production.min.js');
// v12: QR codes for bag labels (MIT, Kazuhiko Arase); loaded only by the label printing screen
copyFileSync(nm + 'qrcode-generator/qrcode.js', ROOT + 'assets/vendor/qrcode-generator-1.4.4.js');
copyFileSync(nm + 'react/LICENSE', VEND + 'LICENSE.txt');

const html = readFileSync(SRC + 'index.template.html', 'utf8').replace('__APP__', jsName).replace('__CSS__', cssName);
writeFileSync(ROOT + 'index.html', html);
console.log(`built ${jsName} (${(js.length / 1024).toFixed(0)} KB), ${cssName} (${(css.length / 1024).toFixed(0)} KB)`);
