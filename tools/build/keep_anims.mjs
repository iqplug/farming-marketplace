// Keeps only the named animation clips in a GLB (Farm World has no combat: no death, punch or sword clips) and
// renames them to short names: Idle, Walk, Run, Sit, Clap. Usage: node keep_anims.mjs in.glb out.glb
import { NodeIO } from '@gltf-transform/core';
import { ALL_EXTENSIONS } from '@gltf-transform/extensions';
import { prune } from '@gltf-transform/functions';
const KEEP = { idle: 'Idle', walk: 'Walk', run: 'Run', sitting: 'Sit', clapping: 'Clap', eating: 'Eat', gallop: 'Run', idle_2: 'Idle2', walkslow: 'Walk' };
const [, , input, output] = process.argv;
const io = new NodeIO().registerExtensions(ALL_EXTENSIONS);
const doc = await io.read(input);
const seen = new Set();
for (const a of doc.getRoot().listAnimations()) {
  const raw = a.getName().split('|').pop().toLowerCase().replace(/^(man|woman|female|male)_/, '');
  const short = KEEP[raw];
  if (!short || seen.has(short)) { a.dispose(); continue; }
  seen.add(short); a.setName(short);
}
await doc.transform(prune());
await io.write(output, doc);
console.log(input.split('/').pop(), '→ clips:', [...seen].join(', ') || 'none');
