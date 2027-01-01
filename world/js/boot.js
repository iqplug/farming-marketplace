/* Farm World v4 boot: loads the self-hosted three.js r187 bundle (ES module) and the GLTF/EXR loaders, exposes them as
   window.THREE for the classic modules, then loads them in order. No CDN, no build step; works on plain cPanel hosting.
   If the loader bundle fails, the world still starts with the v3 procedural models. */
import * as T3 from '../vendor/three-r187.min.js';
window.THREE = Object.assign({}, T3);
try {
  const X = await import('../vendor/gltf-r187.module.js');
  Object.assign(window.THREE, { GLTFLoader: X.GLTFLoader, SkeletonUtils: X.SkeletonUtils, MeshoptDecoder: X.MeshoptDecoder, EXRLoader: X.EXRLoader });
} catch (e) { console.warn('3D model loader unavailable, using built-in models', e); }
const V = '29';   // bump whenever world/js changes, so browsers and LiteSpeed fetch the new files (and in index.html's preloads)
const before = ['core', 'assets', 'i18n', 'tex', 'sky', 'bldg', 'build', 'stream', 'life', 'avatar', 'ui', 'extras', 'drive', 'cinema', 'live', 'look', 'trade', 'v13', 'homes', 'movers'], after = ['main', 'places', 'guide'];
// v15.30: these used to load one after another, a full round trip each (about 6 s on a phone network). async = false
// downloads them side by side and still runs them in this order.
const load = (f) => new Promise((ok, bad) => { const s = document.createElement('script'); s.async = false; s.src = 'js/' + f + '.js?v=' + V; s.onload = ok; s.onerror = () => bad(new Error('Could not load ' + f + '.js')); document.body.appendChild(s); });
for (const f of after) { const l = document.createElement('link'); l.rel = 'preload'; l.as = 'script'; l.href = 'js/' + f + '.js?v=' + V; document.head.appendChild(l); }
// the default city's map (the biggest file) starts now instead of after everything else
if (!location.hash || location.hash === '#ibadan') window.__fwTile = { slug: 'ibadan', p: fetch('tiles/ibadan.json', { cache: 'force-cache' }).then((x) => (x.ok ? x.json() : null)).catch(() => null) };
(async () => {
  await Promise.all(before.map(load));
  if (window.FW && window.FW.assets) await window.FW.assets.ready;   // models first (max 8 s), then the world
  await Promise.all(after.map(load));
})().catch((e) => { const l = document.getElementById('loading'); if (l) l.querySelector('b').textContent = e.message; });
