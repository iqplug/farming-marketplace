/* Builds world/models/human_man.glb and human_woman.glb from three CC0 packs by Quaternius:
     Modular Character Outfits - Fantasy [Standard]  (Male_Peasant / Female_Peasant: clothed body, hands, boots)
     Universal Base Characters [Standard]           (head + neck cut from the full body, eyes, brows, hair)
     Universal Animation Library [Standard]         (Idle, Walk, Run, Talk, Sit clips; same 65-bone skeleton)
   Run on a developer machine (Node 18+), never on the server:
     cd tools/models && npm i @gltf-transform/core @gltf-transform/extensions @gltf-transform/functions sharp meshoptimizer
     node build_humans.mjs <outfits glTF dir> <base characters glTF dir> <hair "Rigged to Head Bone" dir> <UAL1_Standard.glb> <out dir>
   Textures are resized for phones (colour 1024, the rest 512) and stored as WebP; geometry and clips are
   meshopt-compressed (EXT_meshopt_compression, decoded by the MeshoptDecoder bundled in world/vendor). */
import { NodeIO } from '@gltf-transform/core';
import { ALL_EXTENSIONS } from '@gltf-transform/extensions';
import { mergeDocuments, prune, dedup, resample, textureCompress, weld, compactPrimitive, meshopt } from '@gltf-transform/functions';
import { MeshoptEncoder } from 'meshoptimizer';
import sharp from 'sharp';
import path from 'node:path';

const [OUT_DIR_OUTFITS, BASE_DIR, HAIR_DIR, UAL, OUT] = process.argv.slice(2);
if (!OUT) { console.error('usage: node build_humans.mjs <outfits> <base> <hair> <UAL1_Standard.glb> <out>'); process.exit(2); }
const io = new NodeIO().registerExtensions(ALL_EXTENSIONS);

const CLIPS = { Idle_Loop: 'Idle', Walk_Loop: 'Walk', Jog_Fwd_Loop: 'Run', Idle_Talking_Loop: 'Talk', Sitting_Idle_Loop: 'Sit', Interact: 'Interact' };
const PEOPLE = [
  { out: 'human_man', outfit: 'Male_Peasant', base: 'Superhero_Male_FullBody', hair: ['Hair_Buzzed'] },   // the base body already has eyebrows
  { out: 'human_woman', outfit: 'Female_Peasant', base: 'Superhero_Female_FullBody', hair: ['Hair_Buns'] },
];

/** Moves every skinned mesh node of `src` (already merged into doc) onto `skin`, matching joints by name. */
function rebind(doc, nodes, skin) {
  const byName = new Map(skin.listJoints().map((j, i) => [j.getName(), i]));
  for (const n of nodes) {
    const old = n.getSkin(); if (!old) continue;
    const map = old.listJoints().map((j) => { const i = byName.get(j.getName()); if (i == null) throw new Error('no joint ' + j.getName()); return i; });
    for (const p of n.getMesh().listPrimitives()) {
      const J = p.getAttribute('JOINTS_0'); if (!J) continue;
      const out = J.getArray().slice(); for (let i = 0; i < out.length; i++) out[i] = map[out[i]];
      const acc = doc.createAccessor().setType('VEC4').setArray(new Uint16Array(out)).setBuffer(J.getBuffer());
      p.setAttribute('JOINTS_0', acc);
    }
    n.setSkin(skin);
  }
}

/** Keeps only the triangles of `prim` whose three corners mostly follow the head or neck bones. */
function keepHead(doc, prim, skin) {
  const names = skin.listJoints().map((j) => j.getName()), head = new Set(['Head', 'neck_01']);
  const J = prim.getAttribute('JOINTS_0'), W = prim.getAttribute('WEIGHTS_0'), I = prim.getIndices();
  const isHead = (v) => { let h = 0; const j = [], w = []; J.getElement(v, j); W.getElement(v, w); for (let k = 0; k < 4; k++) if (head.has(names[j[k]])) h += w[k]; return h > 0.5; };
  const idx = I.getArray(), keep = [];
  for (let t = 0; t < idx.length; t += 3) if (isHead(idx[t]) && isHead(idx[t + 1]) && isHead(idx[t + 2])) keep.push(idx[t], idx[t + 1], idx[t + 2]);
  prim.setIndices(doc.createAccessor().setType('SCALAR').setArray(new Uint32Array(keep)).setBuffer(I.getBuffer()));
  return keep.length / 3;
}

for (const P of PEOPLE) {
  const doc = await io.read(path.join(OUT_DIR_OUTFITS, P.outfit + '.gltf'));
  const root = doc.getRoot(), skin = root.listSkins()[0], scene = root.listScenes()[0];
  const before = new Set(root.listNodes());
  // head, eyes and brows from the base character
  await mergeDocuments(doc, await io.read(path.join(BASE_DIR, P.base + '.gltf')));
  for (const f of P.hair) await mergeDocuments(doc, await io.read(path.join(HAIR_DIR, f + '.gltf')));
  const added = root.listNodes().filter((n) => !before.has(n));
  const meshes = added.filter((n) => n.getMesh() && n.getSkin());
  for (const n of meshes) {
    for (const p of n.getMesh().listPrimitives()) {
      const big = p.getAttribute('POSITION').getCount() > 5000;   // the full body: keep the head and neck only
      if (big) console.log(P.out, 'head triangles kept:', keepHead(doc, p, n.getSkin()));
    }
  }
  rebind(doc, meshes, skin);
  // Hang the new meshes under the outfit's scene; drop the duplicate skeletons and scenes that came with them.
  for (const n of meshes) scene.addChild(n);
  for (const s of root.listScenes()) if (s !== scene) s.dispose();
  for (const n of added) if (!meshes.includes(n)) n.dispose();
  for (const s of root.listSkins()) if (s !== skin) s.dispose();

  // clips: copy the chosen UAL animations onto this skeleton by bone name
  const ual = await io.read(UAL), joints = new Map(skin.listJoints().map((j) => [j.getName(), j]));
  const ualPelvis = ual.getRoot().listNodes().find((n) => n.getName() === 'pelvis').getTranslation();
  const myPelvis = joints.get('pelvis').getTranslation();
  const buf = root.listBuffers()[0];
  for (const a of ual.getRoot().listAnimations()) {
    const want = CLIPS[a.getName()]; if (!want) continue;
    const anim = doc.createAnimation(want);
    for (const ch of a.listChannels()) {
      const tgt = joints.get(ch.getTargetNode().getName()), pathName = ch.getTargetPath();
      if (!tgt || pathName === 'scale' || (pathName === 'translation' && tgt.getName() !== 'pelvis')) continue;
      const sm = ch.getSampler(), inp = sm.getInput().getArray().slice(), out = sm.getOutput().getArray().slice();
      if (pathName === 'translation') for (let i = 0; i < out.length; i += 3) for (let k = 0; k < 3; k++) out[i + k] += myPelvis[k] - ualPelvis[k];
      const s2 = doc.createAnimationSampler().setInterpolation(sm.getInterpolation())
        .setInput(doc.createAccessor().setType('SCALAR').setArray(new Float32Array(inp)).setBuffer(buf))
        .setOutput(doc.createAccessor().setType(sm.getOutput().getType()).setArray(new Float32Array(out)).setBuffer(buf));
      anim.addSampler(s2).addChannel(doc.createAnimationChannel().setTargetNode(tgt).setTargetPath(pathName).setSampler(s2));
    }
  }
  for (const b of root.listBuffers()) if (b !== buf) { for (const a of root.listAccessors()) if (a.getBuffer() === b) a.setBuffer(buf); b.dispose(); }

  // The full body kept only its head triangles: drop the vertices nothing refers to any more.
  // Vertex colours are unused by these materials (three.js would multiply them in), so they are dropped too.
  for (const m of root.listMeshes()) for (const p of m.listPrimitives()) { p.setAttribute('COLOR_0', null); compactPrimitive(p); }
  await MeshoptEncoder.ready; io.registerDependencies({ 'meshopt.encoder': MeshoptEncoder });
  await doc.transform(
    weld(), dedup(), resample(), prune(),
    textureCompress({ encoder: sharp, targetFormat: 'webp', quality: 80, resize: [1024, 1024], slots: /baseColor/ }),
    textureCompress({ encoder: sharp, targetFormat: 'webp', quality: 75, resize: [512, 512], slots: /^(?!baseColor)/ }),
    meshopt({ encoder: MeshoptEncoder, level: 'medium' }),
  );
  const file = path.join(OUT, P.out + '.glb');
  await io.write(file, doc);
  console.log('wrote', file);
}
