/* Farm World v3 boot: loads the self-hosted three.js r187 bundle (ES module), exposes it as window.THREE for the
   classic modules, then loads them in order. No CDN, no build step; works on plain cPanel hosting. */
import * as T3 from '../vendor/three-r187.min.js';
window.THREE = Object.assign({}, T3);
const V = '3';
const files = ['core', 'i18n', 'tex', 'sky', 'build', 'life', 'avatar', 'ui', 'extras', 'main'];
const load = (f) => new Promise((ok, bad) => { const s = document.createElement('script'); s.src = 'js/' + f + '.js?v=' + V; s.onload = ok; s.onerror = () => bad(new Error('Could not load ' + f + '.js')); document.body.appendChild(s); });
(async () => { for (const f of files) await load(f); })().catch((e) => { const l = document.getElementById('loading'); if (l) l.querySelector('b').textContent = e.message; });
