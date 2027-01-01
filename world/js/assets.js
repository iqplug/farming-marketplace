/* Farm World v4 — CC0 3D models (world/models/*.glb, see manifest.json and LICENSES/).
   FW.assets.get(name) returns a ready-to-place copy (scaled, facing +x, resting on y=0) or null; callers then use the
   v3 procedural model, so the world always works even if a model file is missing or blocked.
   Low tier loads only models marked "low"; Medium/High load all. Nothing here counts or represents real activity. */
(() => {
'use strict';
const FW = window.FW, S = FW.S;
const DIR = FW.BASE + 'world/models/';
/** Target size per model: h = height in metres, len = length along the direction of travel. */
const SIZE = {
  human_man: { h: 1.78 }, human_woman: { h: 1.68 },
  man_casual: { h: 1.75 }, woman_casual: { h: 1.68 }, man_shirt: { h: 1.78 }, woman_dress: { h: 1.66 },
  car: { len: 4.3 }, taxi: { len: 4.3 }, bus: { len: 5.6, flip: true }, bicycle: { len: 1.75 },
  cone: { h: 0.7 }, streetlight: { h: 6.5 }, tree1: { h: 7 }, tree2: { h: 8 }, tree3: { h: 6 }, bush: { h: 1.2 },
  crate: { h: 0.6 }, cow: { len: 2.3 }, sheep: { len: 1.2 }, silo: { h: 9 }, well: { h: 2.4 }, watertower: { h: 10 },
};
const A = (FW.assets = { manifest: null, cache: new Map(), failed: new Set(), hold: new Set(), ready: null, stats: { loaded: 0, failed: 0, bytes: 0 } });

/** Device tier for preloading, before main.js sets S.tier: the saved choice, else a cautious guess. */
function preTier() {
  let q = null; try { q = localStorage.getItem('fw.q'); } catch (_) {}
  if (q && q !== 'auto') return q;
  const weak = (navigator.deviceMemory && navigator.deviceMemory <= 2) || (navigator.hardwareConcurrency && navigator.hardwareConcurrency <= 2);
  const saver = navigator.connection && (navigator.connection.saveData || /2g/.test(navigator.connection.effectiveType || ''));
  return weak || saver ? 'low' : 'medium';
}

function normalise(name, gltf) {
  const root = gltf.scene, want = SIZE[name] || {};
  root.updateMatrixWorld(true);
  let box = new THREE.Box3().setFromObject(root);
  const size = box.getSize(new THREE.Vector3());
  // Vehicles and animals travel along +x in Farm World: turn a model whose long side is z.
  if (want.len && size.z > size.x * 1.15) { root.rotation.y = Math.PI / 2; root.updateMatrixWorld(true); box = new THREE.Box3().setFromObject(root); box.getSize(size); }
  if (want.flip) { root.rotation.y += Math.PI; root.updateMatrixWorld(true); box = new THREE.Box3().setFromObject(root); box.getSize(size); }   // model faces -x
  const k = want.h ? want.h / Math.max(1e-3, size.y) : want.len ? want.len / Math.max(1e-3, size.x) : 1;
  const wrap = new THREE.Group(); wrap.add(root); root.scale.multiplyScalar(k); root.updateMatrixWorld(true);
  box = new THREE.Box3().setFromObject(root); const c = box.getCenter(new THREE.Vector3());
  root.position.x -= c.x; root.position.z -= c.z; root.position.y -= box.min.y;     // centred, standing on the ground
  let skinned = false;
  root.traverse((o) => {
    if (o.isSkinnedMesh) skinned = true;
    if (o.isMesh) { o.castShadow = true; o.receiveShadow = true; if (o.material) { o.material.userData.keep = true; if (o.material.metalness > 0.5) o.material.metalness = 0.3; } }
  });
  return { wrap, clips: gltf.animations || [], skinned, len: want.len || null, h: want.h || null };
}

function loader() {
  if (!THREE.GLTFLoader) return null;
  const l = new THREE.GLTFLoader();
  if (THREE.MeshoptDecoder) l.setMeshoptDecoder(THREE.MeshoptDecoder);
  return l;
}

/** Loads one model by manifest name. Resolves to the normalised entry, or null if it could not be loaded. */
A.load = function load(name) {
  if (A.cache.has(name)) return A.cache.get(name);
  const L = loader();
  const p = !L ? Promise.resolve(null) : new Promise((ok) => {
    L.load(DIR + name + '.glb', (g) => { try { const e = normalise(name, g); A.stats.loaded++; ok(e); } catch (err) { console.warn('model', name, err); A.failed.add(name); A.stats.failed++; ok(null); } },
      undefined, () => { A.failed.add(name); A.stats.failed++; ok(null); });
  }).then((e) => { A.cache.set(name, Promise.resolve(e)); A.done = A.done || {}; A.done[name] = e; return e; });
  A.cache.set(name, p);
  return p;
};

/** A new placeable copy of a loaded model (skinned models are cloned with their skeleton), or null. */
A.get = function get(name) {
  const e = A.done && A.done[name];
  if (!e || A.hold.has(name)) return null;
  const obj = e.skinned && THREE.SkeletonUtils ? THREE.SkeletonUtils.clone(e.wrap) : e.wrap.clone(true);
  obj.userData.model = name; obj.userData.clips = e.clips; obj.userData.len = e.len;
  return obj;
};
A.has = (name) => !!(A.done && A.done[name]) && !A.hold.has(name);

/** Animation mixer with named actions (Idle, Walk, Run, Sit, Clap) for a skinned copy from get(). */
A.animate = function animate(obj) {
  const clips = obj.userData.clips || [];
  if (!clips.length) return null;
  const mixer = new THREE.AnimationMixer(obj), acts = {};
  for (const c of clips) acts[c.name] = mixer.clipAction(c);
  let cur = null;
  const play = (n, fade = 0.25) => { const a = acts[n] || acts.Idle; if (!a || a === cur) return; a.reset().setEffectiveWeight(1).fadeIn(fade).play(); if (cur) cur.fadeOut(fade); cur = a; };
  play('Idle', 0);
  return { mixer, acts, play, get current() { return cur ? cur.getClip().name : null; } };
};

/** Loads the set for a tier: "low" = models marked low; otherwise everything except the Low-only people. Never rejects. */
A.preload = function preload(tier) {
  const man = A.manifest ? A.manifest.models : [];
  // only_low: the small v4 people, used on Low instead of the v14.9 lifelike ones (which Medium/High load instead).
  const want = man.filter((m) => m.file.endsWith('.glb') && (tier !== 'low' ? !m.only_low : m.tier === 'low'));
  const one = (m) => A.load(m.name).then((e) => { if (e) A.stats.bytes += m.bytes; });
  // v15.30: the two lifelike people are 1.3 MB, two thirds of all models. The city opens without them (simple figures
  // stand in) and they step in when they have arrived.
  const big = want.filter((m) => /^human_/.test(m.name)), rest = want.filter((m) => !big.includes(m));
  return Promise.all(rest.map(one)).then(() => { big.forEach((m) => A.hold.add(m.name));
    A.people = Promise.all(big.map(one)).then(async () => {   // materials first, in the background, so nobody's arrival makes the picture jump
      for (let k = 0; k < 100 && !(FW.scene && FW.scene.environment !== undefined && FW.hooks && FW.hooks.warm && S.city && !S.pause); k++) await new Promise((r) => setTimeout(r, 200));
      for (const m of big) { const e = A.done && A.done[m.name]; if (e && FW.hooks && FW.hooks.warm) await Promise.race([FW.hooks.warm(e.wrap), new Promise((r) => setTimeout(r, 4000))]).catch(() => {}); A.hold.delete(m.name); }
      if (big.length && FW.hooks && FW.hooks.rebuildMe) FW.hooks.rebuildMe(); }); });
};

A.ready = (async () => {
  try {
    const r = await fetch(DIR + 'manifest.json?v=149', { cache: 'force-cache' });   // change ?v= when the model list changes
    A.manifest = r.ok ? await r.json() : { models: [] };
  } catch (_) { A.manifest = { models: [] }; }
  const t = preTier(); A.tier = t;
  // Do not hold the world back for long on a slow connection: whatever is not loaded in 8 s stays procedural.
  await Promise.race([A.preload(t), new Promise((ok) => setTimeout(ok, 8000))]);
  return A;
})();
})();
