/* Farm World v4 — look: image-based light per time of day (CC0 pmndrs light maps, Medium/High), wet roads after real
   rain (from the live weather), CC0 street lights, trees and bushes with wind sway, and photo mode. */
(() => {
'use strict';
const FW = window.FW, S = FW.S;
const LK = (FW.look = { env: null, envName: '', wet: 0, roads: [], sway: [], t: 0 });

/* ── image-based light: one small EXR at a time; Low tier keeps the plain sky light ── */
const pickEnv = (h) => (h >= 5 && h < 7.5 ? 'dawn' : h >= 7.5 && h < 17 ? 'sky' : h >= 17 && h < 19.5 ? 'sunset' : 'night');
let pmrem = null, loading = false;
function setEnv(name) {
  if (loading || LK.envName === name || !THREE.EXRLoader || !FW.renderer) return;
  loading = true; let got; LK.envReady = new Promise((ok) => (got = ok));   // v15.30: main.js waits for it before preparing the materials
  new THREE.EXRLoader().load(FW.BASE + 'world/env/' + name + '.exr', (tex) => {
    pmrem = pmrem || new THREE.PMREMGenerator(FW.renderer);
    const rt = pmrem.fromEquirectangular(tex); tex.dispose();
    if (LK.env) LK.env.dispose();
    LK.env = rt; LK.envName = name; FW.scene.environment = rt.texture; loading = false; got();
  }, undefined, () => { loading = false; LK.envName = name; got(); });   // missing file: keep the plain light, do not retry
}
function clearEnv() { if (LK.env) { LK.env.dispose(); LK.env = null; } FW.scene.environment = null; LK.envName = ''; }

/* ── wind sway for CC0 leaves: a few lines in the vertex shader, one shared time uniform ── */
const WIND = { value: 0 };
function sway(mat) {
  if (mat.userData.sway) return; mat.userData.sway = true;
  mat.onBeforeCompile = (sh) => {
    sh.uniforms.uWind = WIND;
    sh.vertexShader = 'uniform float uWind;\n' + sh.vertexShader.replace('#include <begin_vertex>',
      `#include <begin_vertex>
       #ifdef USE_INSTANCING
         vec3 wp = (instanceMatrix * vec4(0.0, 0.0, 0.0, 1.0)).xyz;
       #else
         vec3 wp = vec3(0.0);
       #endif
       float k = max(0.0, position.y) * 0.035;
       transformed.x += sin(uWind * 1.7 + wp.x * 0.13 + wp.z * 0.07) * k;
       transformed.z += cos(uWind * 1.3 + wp.z * 0.11) * k * 0.6;`);
  };
  mat.needsUpdate = true;
}

/** Instanced copies of a CC0 model (one InstancedMesh per part). Returns null when the model is not loaded. */
function instanced(name, list) {
  const src = FW.assets && FW.assets.get(name); if (!src || !list.length) return null;
  src.updateMatrixWorld(true);
  const g = new THREE.Group(), M = new THREE.Matrix4(), Q = new THREE.Quaternion(), E = new THREE.Euler(), V = new THREE.Vector3(), SC = new THREE.Vector3();
  src.traverse((o) => {
    if (!o.isMesh) return;
    const im = new THREE.InstancedMesh(o.geometry, o.material, list.length); im.castShadow = true; im.receiveShadow = true;
    list.forEach((p, i) => { E.set(0, p.ry || 0, 0); Q.setFromEuler(E); M.compose(V.set(p.x, 0, p.z), Q, SC.setScalar(p.s || 1)); im.setMatrixAt(i, M.multiply(o.matrixWorld)); });
    if (/leaf|leaves|bush|foliage/i.test(o.material.name || '') || name === 'bush') sway(o.material);
    im.userData.dynamic = true; g.add(im);
  });
  g.userData.dynamic = true; g.userData.cc0 = name;
  return g;
}

/** Free ground: not on solids, not in the market core, not on the main road or its sidewalks. */
function free(x, z, r, verge) {
  const c = FW.build.core; if (c && x > c.x0 - 4 && x < c.x1 + 4 && z > c.z0 - 4 && z < c.z1 + 4) return false; if (FW.build.inGrand && FW.build.inGrand(x, z, 4)) return false;
  if (!verge && Math.abs(z - 20) < 14) return false;
  for (const s of S.solids) {
    if (s.cx !== undefined) { if (Math.hypot(x - s.cx, z - s.cz) < s.r + r) return false; }
    else if (x > s.x0 - r && x < s.x1 + r && z > s.z0 - r && z < s.z1 + r) return false;
  }
  return true;
}

/** After a city is built: CC0 street lights along the main road and trees/bushes on open ground (Medium/High: more). */
LK.city = () => {
  LK.roads = []; LK.wet = 0;
  const W = FW.build.world; if (!W) return;
  W.traverse((o) => { if (o.isMesh && o.material && o.material.userData && o.material.userData.road && !LK.roads.includes(o.material)) LK.roads.push(o.material); });
  LK.roads.forEach((m) => { m.userData.dry = m.userData.dry || { r: m.roughness, c: m.color.getHex() }; });
  const low = (S.tier || FW.assets.tier) === 'low', rnd = FW.rng((S.city ? S.city.id : 1) * 77 + 5);
  const lamps = []; for (let x = -180; x <= 180; x += low ? 40 : 26) for (const z of [20 - 12.6, 20 + 12.6]) if (free(x, z, 0.4, true)) lamps.push({ x, z, ry: z < 20 ? 0 : Math.PI });
  const trees = [[], [], []], bushes = []; const N = low ? 40 : 110;
  for (let i = 0, tries = 0; i < N && tries < N * 12; tries++) {
    const x = (rnd() - 0.5) * 380, z = -150 + rnd() * 290; if (!free(x, z, 2.2)) continue;
    if (rnd() < 0.7) trees[Math.floor(rnd() * (low ? 1 : 3))].push({ x, z, ry: rnd() * 6.3, s: 0.8 + rnd() * 0.45 }); else bushes.push({ x, z, ry: rnd() * 6.3, s: 0.8 + rnd() * 0.6 });
    S.solids.push({ cx: x, cz: z, r: 0.5 }); i++;
  }
  const add = (g) => { if (g) W.add(g); return !!g; };
  LK.placed = { lamps: add(instanced('streetlight', lamps)) ? lamps.length : 0, trees: 0, bushes: add(instanced('bush', bushes)) ? bushes.length : 0 };
  ['tree1', 'tree2', 'tree3'].forEach((n, k) => { if (add(instanced(n, trees[k]))) LK.placed.trees += trees[k].length; });
  lamps.forEach((l) => S.solids.push({ cx: l.x, cz: l.z, r: 0.3 }));
};

/** Every frame: wind, wet roads, light map for the hour (Medium/High). */
LK.update = (dt) => {
  LK.t += dt; WIND.value = LK.t;
  const rain = FW.sky && FW.sky.weather ? FW.sky.weather.rain : 0;
  LK.wet = rain > 0 ? Math.min(1, LK.wet + dt / 20) : Math.max(0, LK.wet - dt / 600);   // wet in 20 s, dry in 10 min
  for (const m of LK.roads) { const d = m.userData.dry; m.roughness = d.r - LK.wet * 0.55; m.color.setHex(d.c).multiplyScalar(1 - LK.wet * 0.28); }
  const tier = S.tier || 'medium';
  if (tier === 'low') { if (LK.env) clearEnv(); }
  else setEnv(pickEnv(FW.sky ? FW.sky.hour : 12));
  if (FW.scene.environment && 'environmentIntensity' in FW.scene) FW.scene.environmentIntensity = FW.sky && FW.sky.night > 0.5 ? 0.25 : 0.55;
};

/* ── photo mode: hide the interface, pick the time of day, save or share the picture ── */
let photoPanel = null;
LK.photo = (on) => {
  document.body.classList.toggle('nohud', on); document.body.classList.toggle('photo', on);
  if (!on) { if (photoPanel) photoPanel.remove(); photoPanel = null; FW.debugHour = null; return; }
  const h = FW.h, hour = Math.round((FW.sky ? FW.sky.hour : 12) * 2) / 2;
  const slider = h('input', { type: 'range', min: '5', max: '21', step: '0.5', value: String(hour), 'aria-label': 'Time of day', oninput: (e) => { FW.debugHour = +e.target.value; out.textContent = clock(+e.target.value); } });
  const out = h('b', {}, clock(hour));
  photoPanel = h('div', { class: 'photobar panel', role: 'toolbar', 'aria-label': 'Photo mode' },
    h('label', {}, 'Time ', slider, ' ', out),
    h('button', { type: 'button', onclick: () => LK.snap() }, '📸 Save picture'),
    h('button', { type: 'button', onclick: () => LK.photo(false) }, 'Done'));
  document.body.append(photoPanel);
};
const clock = (x) => String(Math.floor(x)).padStart(2, '0') + ':' + (x % 1 ? '30' : '00');
/** Saves (or shares, on phones) the current view. Near a stall, the share text carries the stall's name and link. */
LK.snap = () => { LK.wantSnap = true; };
LK.afterRender = () => {
  if (!LK.wantSnap) return; LK.wantSnap = false;
  FW.renderer.domElement.toBlob(async (blob) => {
    if (!blob) { LK.lastSnap = 'failed'; return FW.toast('Could not take the picture.'); }
    const stall = S.market && S.stallNear ? S.stallNear : null;
    const name = 'farm-world-' + (S.city ? S.city.slug : 'town') + '.png', file = new File([blob], name, { type: 'image/png' });
    const text = stall ? stall.name + ' on IQP Farm World' : 'IQP Farm World, ' + (S.city ? S.city.name : '');
    // phones share (WhatsApp, etc.); computers download the file
    if (navigator.maxTouchPoints > 0 && navigator.canShare && navigator.canShare({ files: [file] })) { try { await navigator.share({ files: [file], text, url: location.href }); LK.lastSnap = 'shared'; return; } catch (_) {} }
    const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.append(a); a.click(); setTimeout(() => { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    LK.lastSnap = 'saved'; FW.toast('Picture saved.');
  }, 'image/png');
};
const bp = document.getElementById('bPhoto'); if (bp) bp.onclick = () => { const m = document.getElementById('menu'); if (m) m.hidden = true; LK.photo(true); };
document.addEventListener('keydown', (e) => { if (e.code === 'KeyP' && !/INPUT|TEXTAREA|SELECT/.test((e.target && e.target.tagName) || '')) LK.photo(!document.body.classList.contains('photo')); });
})();
