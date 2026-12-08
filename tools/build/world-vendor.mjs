// Builds world/vendor/gltf-r187.module.js: GLTFLoader + SkeletonUtils + meshopt decoder + EXRLoader from three@0.187.0,
// importing three from the self-hosted ./three-r187.min.js (no CDN). Run: node world-vendor.mjs
import { build } from 'esbuild';
import { readFileSync, writeFileSync, copyFileSync } from 'fs';
const out = '../../world/vendor/gltf-r187.module.js';
await build({
  stdin: { contents: `export { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
export * as SkeletonUtils from 'three/examples/jsm/utils/SkeletonUtils.js';
export { MeshoptDecoder } from 'three/examples/jsm/libs/meshopt_decoder.module.js';
export { EXRLoader } from 'three/examples/jsm/loaders/EXRLoader.js';`, resolveDir: '.', loader: 'js' },
  bundle: true, format: 'esm', minify: true, target: 'es2019', outfile: out, legalComments: 'none',
  plugins: [{ name: 'three-global', setup(b) { b.onResolve({ filter: /^three$/ }, () => ({ path: './three-r187.min.js', external: true })); } }],
});
let s = readFileSync(out, 'utf8');
writeFileSync(out, '/* three.js r187 GLTFLoader, SkeletonUtils, meshopt decoder (MIT, see three.LICENSE.txt) */\n' + s);
console.log('wrote', out, s.length, 'bytes');
