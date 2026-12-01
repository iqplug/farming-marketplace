// Gives a converted model its colours back (Quaternius kept them in Blender, not in the FBX):
//   --texture <png>  palette texture for every material (Basic Car pack)
//   --colors Name:RRGGBB,...  colour per material name (Public Transport pack)
// Usage: node post_model.mjs in.glb out.glb [--texture file.png] [--colors Top:F2B705,Windows:1E2A33]
import { NodeIO } from '@gltf-transform/core';
import { ALL_EXTENSIONS } from '@gltf-transform/extensions';
import { readFileSync } from 'fs';
const a = process.argv.slice(2), input = a[0], output = a[1];
const opt = (k) => { const i = a.indexOf(k); return i > 0 ? a[i + 1] : null; };
const io = new NodeIO().registerExtensions(ALL_EXTENSIONS);
const doc = await io.read(input);
const tex = opt('--texture'), cols = opt('--colors');
if (tex) {
  const t = doc.createTexture('palette').setImage(readFileSync(tex)).setMimeType('image/png');
  for (const m of doc.getRoot().listMaterials()) {
    m.setBaseColorTexture(t).setBaseColorFactor([1, 1, 1, 1]);
    m.getBaseColorTextureInfo().setMagFilter(9728).setMinFilter(9728);   // NEAREST: crisp palette colours
  }
}
if (cols) {
  const map = Object.fromEntries(cols.split(',').map((p) => p.split(':')));
  for (const m of doc.getRoot().listMaterials()) {
    const hex = map[m.getName()] || map['*'];
    if (!hex) continue;
    const n = parseInt(hex, 16), lin = (c) => { c /= 255; return c <= 0.04045 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    m.setBaseColorFactor([lin((n >> 16) & 255), lin((n >> 8) & 255), lin(n & 255), 1]);
    if (/light/i.test(m.getName())) m.setEmissiveFactor([0.6, 0.55, 0.4]);
  }
}
await io.write(output, doc);
