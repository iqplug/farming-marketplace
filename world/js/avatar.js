/* Avatars: articulated figures (legs, arms, head), wax-print clothing, hats, name tags, chat bubbles, emotes. */
(() => {
'use strict';
const FW = window.FW, T = FW.tex;
const SKIN = [0xf1c27d, 0xe0ac69, 0xc68642, 0x8d5524, 0x6b4423, 0x4a2c17];
const OUTFIT = [0xc0392b, 0x27ae60, 0x2980b9, 0xf39c12, 0x8e44ad, 0x16a085, 0xecf0f1, 0x2c3e50];
const A = (FW.avatar = { SKIN, OUTFIT, EMOTES: ['', '👋', '👏', '👍', '🙏', '😄', '🤝'] , EMOTE_NAMES: ['', 'Wave', 'Clap', 'Thumbs up', 'Thank you', 'Smile', 'Handshake'] });
const gc = {}, mats = {};
const geo = (k, f) => gc[k] || (gc[k] = f());
const m = (c, o) => { const k = c + JSON.stringify(o || {}); return mats[k] || (mats[k] = new THREE.MeshStandardMaterial(Object.assign({ color: c, roughness: 0.8 }, o || {}))); };

/** Hat meshes (0 none, 1 cap, 2 straw hat, 3 head wrap) placed for the v3 body; the CC0 bodies move the group down. */
function hats(hat, wax) {
  const grp = new THREE.Group(), hatM = m(0x2c3e50), straw = m(0xd9b66b, { roughness: 1 });
  if (hat === 1) { const c = new THREE.Mesh(geo('cap', () => new THREE.SphereGeometry(0.29, 14, 8, 0, Math.PI * 2, 0, Math.PI / 2)), hatM); c.position.y = 1.96; const b = new THREE.Mesh(geo('brim', () => new THREE.BoxGeometry(0.34, 0.03, 0.22)), hatM); b.position.set(0, 1.97, 0.3); grp.add(c, b); }
  if (hat === 2) { const br = new THREE.Mesh(geo('fbrim', () => new THREE.CylinderGeometry(0.6, 0.6, 0.03, 18)), straw), tp = new THREE.Mesh(geo('ftop', () => new THREE.CylinderGeometry(0.22, 0.26, 0.2, 14)), straw); br.position.y = 2.05; tp.position.y = 2.15; grp.add(br, tp); }
  if (hat === 3) { const w = new THREE.Mesh(geo('wrap', () => new THREE.CylinderGeometry(0.29, 0.31, 0.28, 14)), wax), kn = new THREE.Mesh(geo('knot', () => new THREE.SphereGeometry(0.12, 8, 6)), wax); w.position.y = 2.08; kn.position.set(0.16, 2.2, 0); grp.add(w, kn); }
  return grp;
}

/* v14.9: lifelike people (CC0, Quaternius Universal Base Characters + Modular Outfits + Universal Animation Library,
   built by tools/models/build_humans.mjs). A man and a woman, chosen by the visitor. The older cartoon people
   (v4) are kept only as a fallback if the new files cannot load.
   The hat number carries the body: 0-3 = headwear only (body follows the outfit, as before), +4 = man, +8 = woman. */
const HUMANS = { man: 'human_man', woman: 'human_woman' }, OLD = ['man_casual', 'woman_casual', 'man_shirt', 'woman_dress'];
A.BODY = ['Man', 'Woman'];
A.hatStyle = (hat) => (hat | 0) % 4;
A.body = (hat, outfit) => { hat |= 0; return hat >= 8 ? 'woman' : hat >= 4 ? 'man' : (outfit % 2 ? 'woman' : 'man'); };
A.withBody = (style, body) => (style % 4) + (body === 'woman' ? 8 : 4);
A.people = () => { const h = Object.values(HUMANS).filter((n) => FW.assets && FW.assets.has(n)); return h.length ? h : OLD.filter((n) => FW.assets && FW.assets.has(n)); };
/* Skin shades are multipliers on the model's own skin texture (lighter to darker), so faces keep their detail. */
const SKIN_K = [1.32, 1.17, 1.02, 0.86, 0.72, 0.6];
const HAIR = [0x1a120c, 0x120c08, 0x231710, 0x0d0a08];
/** Paints the light parts of the clothes (shirt, blouse) in the chosen colour; dark trousers, belts and boots stay. */
function tintClothes(mat, col) {
  mat.userData.tint = col;
  mat.onBeforeCompile = (sh) => {
    sh.uniforms.uTint = { value: new THREE.Color(col) };
    // Measured on the clothing texture in sRGB: the cream cloth is l 0.45-0.65, saturation under 0.17; skin, boots,
    // belts and trousers fall outside and keep their colour.
    sh.fragmentShader = sh.fragmentShader.replace('#include <map_fragment>', `#include <map_fragment>
      { vec3 sc = pow(max(diffuseColor.rgb, vec3(0.0)), vec3(1.0 / 2.2)); float l = dot(sc, vec3(0.299, 0.587, 0.114));
        float sat = max(sc.r, max(sc.g, sc.b)) - min(sc.r, min(sc.g, sc.b));
        float k = smoothstep(0.40, 0.50, l) * (1.0 - smoothstep(0.15, 0.21, sat));
        vec3 t = pow(uTint, vec3(1.0 / 2.2)) * (0.25 + 1.0 * l);
        diffuseColor.rgb = mix(diffuseColor.rgb, pow(t, vec3(2.2)), k); }`).replace('void main() {', 'uniform vec3 uTint;\nvoid main() {');
  };
  mat.customProgramCacheKey = () => 'tint' + col;
}
A.dress = (obj, skin, outfit) => {
  const human = /^human_/.test(obj.userData.model || '');
  const sk = new THREE.Color(SKIN[skin % 6]), cl = new THREE.Color(OUTFIT[outfit % 8]), dark = new THREE.Color(0x1d1712), low = new THREE.Color(0x2f3a4a);
  obj.traverse((o) => {
    if (!o.isMesh || !o.material) return;
    const list = Array.isArray(o.material) ? o.material : [o.material];
    const out = list.map((mt) => { const n = (mt.name || '').toLowerCase(), c = mt.clone(); c.userData.keep = false;
      if (human) {
        if (/hair/.test(n)) c.color.setHex(HAIR[(skin + outfit) % 4]);
        else if (/regular|superhero/.test(n)) { const k = SKIN_K[skin % 6]; c.color.setRGB(k, k * 0.97, k * 0.95); }
        else if (/peasant/.test(n)) tintClothes(c, OUTFIT[outfit % 8]);
        return c;
      }
      if (/skin|face|hand/.test(n)) c.color.copy(sk);
      else if (/hair|brow|beard/.test(n)) c.color.copy(dark);
      else if (/shirt|top|dress|jacket|tank|coat|blouse|cloth|torso/.test(n)) c.color.copy(cl);
      else if (/pant|trouser|skirt|jean|short|leg/.test(n)) c.color.copy(low);
      return c; });
    o.material = Array.isArray(o.material) ? out : out[0];
  });
};
function makeGlb(skin, outfit, hat, name) {
  const body = A.body(hat, outfit), style = A.hatStyle(hat);
  let model = FW.assets.has(HUMANS[body]) ? HUMANS[body] : null;
  if (!model) { const old = OLD.filter((n) => FW.assets.has(n)); if (!old.length) return null; model = old.find((n) => n.startsWith(body)) || old[outfit % old.length]; }
  const obj = FW.assets.get(model); if (!obj) return null;
  A.dress(obj, skin, outfit);
  const human = /^human_/.test(model);
  // A head wrap covers the hair, so the buns/long hair under it are hidden (caps and farm hats sit on top of it).
  if (human && style === 3) obj.traverse((o) => { if (o.isMesh && /hair_(buns|long)/i.test(o.name)) o.visible = false; });
  const g = new THREE.Group(), bodyG = new THREE.Group(); g.add(bodyG); bodyG.add(obj);
  const wax = new THREE.MeshStandardMaterial({ map: T.fabric(outfit * 3 + 1, [1, 1]), roughness: 0.9 });
  const hg = hats(style, wax); bodyG.add(hg);
  let headBone = null; if (human) obj.traverse((o) => { if (o.isBone && o.name === 'Head') headBone = o; });
  if (headBone) {
    // The hat shapes were made for a cartoon head of radius 0.27 centred at y 1.9. Measured on these models the crown is
    // ~21 cm (man) / ~18 cm (woman) above the Head bone, so the skull centre is ~11 / ~10 cm above it, radius ~10 cm.
    // The hat is then fixed to that bone so it nods with the head.
    const hp = new THREE.Vector3(); g.updateMatrixWorld(true); headBone.getWorldPosition(hp);
    const k = body === 'woman' ? 0.36 : 0.38, up = body === 'woman' ? 0.10 : 0.115;
    hg.scale.setScalar(k); hg.position.set(hp.x, hp.y + up - 1.9 * k + (style === 3 ? 0.035 : 0), hp.z + 0.005);   // a wrap sits above the brows
    g.updateMatrixWorld(true); headBone.attach(hg);
  } else { hg.position.y = -0.24; hg.scale.setScalar(0.9); }
  const stub = () => new THREE.Object3D();
  const u = (g.userData = { skin, outfit, hat, gender: body, body: bodyG, head: stub(), legL: stub(), legR: stub(), armL: stub(), armR: stub(), t: 0, glb: true, human, anim: FW.assets.animate(obj) });
  const tag = T.labelSprite(name, null, 0.55); tag.position.y = 2.3; g.add(tag); u.tag = tag; return g;
}

A.make = (skin, outfit, hat, name) => {
  const names = A.people();
  if (names.length) { const g = makeGlb(skin, outfit, hat, name); if (g) return g; }
  const g = new THREE.Group(), s = m(SKIN[skin % 6], { roughness: 0.65 }), cloth = m(OUTFIT[outfit % 8]), wax = new THREE.MeshStandardMaterial({ map: T.fabric(outfit * 3 + 1, [1, 1]), roughness: 0.9 }), dark = m(0x2a2a2a);
  const body = new THREE.Group(); g.add(body);
  const torso = new THREE.Mesh(geo('torso', () => new THREE.CylinderGeometry(0.34, 0.4, 0.95, 14)), cloth); torso.position.y = 1.15; torso.castShadow = true; body.add(torso);
  const sash = new THREE.Mesh(geo('sash', () => new THREE.CylinderGeometry(0.41, 0.43, 0.36, 14)), wax); sash.position.y = 0.85; body.add(sash);
  const head = new THREE.Mesh(geo('head', () => new THREE.SphereGeometry(0.27, 16, 12)), s); head.position.y = 1.9; head.castShadow = true; body.add(head);
  for (const x of [-0.1, 0.1]) { const e = new THREE.Mesh(geo('eye', () => new THREE.SphereGeometry(0.035, 6, 6)), dark); e.position.set(x, 1.93, 0.245); body.add(e); }
  const nose = new THREE.Mesh(geo('nose', () => new THREE.SphereGeometry(0.04, 6, 6)), s); nose.position.set(0, 1.87, 0.27); body.add(nose);
  const limb = (geom, mat, x, y) => { const p = new THREE.Group(); p.position.set(x, y, 0); const mesh = new THREE.Mesh(geom, mat); mesh.position.y = -geom.parameters.height / 2; mesh.castShadow = true; p.add(mesh); body.add(p); return p; };
  const legG = geo('leg', () => new THREE.CylinderGeometry(0.11, 0.1, 0.78, 8)), armG = geo('arm', () => new THREE.CylinderGeometry(0.075, 0.07, 0.72, 8));
  const u = (g.userData = { skin, outfit, hat, body, head, legL: limb(legG, m(0x2f3a4a), -0.16, 0.78), legR: limb(legG, m(0x2f3a4a), 0.16, 0.78), armL: limb(armG, cloth, -0.43, 1.55), armR: limb(armG, cloth, 0.43, 1.55), t: 0, emote: 0, emoteAt: 0 });
  for (const sx of [-1, 1]) { const hand = new THREE.Mesh(geo('hand', () => new THREE.SphereGeometry(0.08, 8, 6)), s); hand.position.y = -0.74; (sx < 0 ? u.armL : u.armR).add(hand); }
  body.add(hats(A.hatStyle(hat), wax));
  const tag = T.labelSprite(name, null, 0.55); tag.position.y = 2.75; g.add(tag); u.tag = tag; return g;
};
A.say = (g, text) => { const u = g.userData; if (u.bubble) { g.remove(u.bubble); u.bubble.material.map.dispose(); u.bubble.material.dispose(); } const b = T.bubble(text); b.position.y = u.glb ? 2.6 : 2.95; g.add(b); u.bubble = b; u.bubbleUntil = performance.now() + 6500; };
A.setEmote = (g, code) => { const u = g.userData; if (u.emojiSp) { g.remove(u.emojiSp); u.emojiSp.material.map.dispose(); u.emojiSp.material.dispose(); u.emojiSp = null; } u.emote = code; u.emoteAt = performance.now();
  if (code > 0) { const e = T.emoji(A.EMOTES[code]); e.position.y = u.glb ? 2.95 : 3.3; g.add(e); u.emojiSp = e; } };
/** Per-frame pose: walking swing, idle sway, emote arms. `moving` 0..1 */
A.animate = (g, moving, dt) => { const u = g.userData;
  if (u.glb && u.anim) {
    const now = performance.now(), clap = u.emote === 2 && now - u.emoteAt < 3800;
    // Lifelike people talk with their hands while their chat bubble shows, and reach out for wave / handshake.
    const reach = (u.emote === 1 || u.emote === 6) && now - u.emoteAt < 2600, talk = u.bubble && now < u.bubbleUntil;
    u.anim.play(clap ? 'Clap' : moving > 0.75 ? 'Run' : moving > 0.05 ? 'Walk' : reach && u.anim.acts.Interact ? 'Interact' : talk && u.anim.acts.Talk ? 'Talk' : 'Idle');
    u.anim.mixer.update(dt * (moving > 0.05 && moving <= 0.75 ? 0.6 + moving * 0.8 : 1));
    if (u.emote && !clap && now - u.emoteAt >= 3800 && u.emojiSp) A.setEmote(g, 0);
    if (u.bubble && now > u.bubbleUntil) { g.remove(u.bubble); u.bubble.material.map.dispose(); u.bubble.material.dispose(); u.bubble = null; }
    return;
  }
  u.t += dt * (3 + moving * 8); const sw = Math.sin(u.t) * 0.7 * moving, now = performance.now();
  u.legL.rotation.x = sw; u.legR.rotation.x = -sw; u.armL.rotation.x = -sw * 0.8; u.armR.rotation.x = sw * 0.8; u.armL.rotation.z = 0.08; u.armR.rotation.z = -0.08;
  u.body.position.y = moving ? Math.abs(Math.sin(u.t)) * 0.06 : Math.sin(now / 900) * 0.01; u.body.rotation.z = moving ? Math.sin(u.t) * 0.03 : 0; u.head.rotation.y = moving ? 0 : Math.sin(now / 2300) * 0.25;
  if (u.emote && now - u.emoteAt < 3800) { const e = (now - u.emoteAt) / 1000;
    if (u.emote === 1) { u.armR.rotation.x = Math.PI; u.armR.rotation.z = -0.3 + Math.sin(e * 9) * 0.5; }
    else if (u.emote === 2) { u.armL.rotation.x = u.armR.rotation.x = -1.2; u.armL.rotation.z = 0.45 - Math.abs(Math.sin(e * 10)) * 0.5; u.armR.rotation.z = -0.45 + Math.abs(Math.sin(e * 10)) * 0.5; }
    else if (u.emote === 3) { u.armR.rotation.x = -1.4; }
    else if (u.emote === 4) { u.body.rotation.x = 0.35 * Math.sin(Math.min(1, e * 2) * Math.PI); }
    else if (u.emote === 5) { u.head.rotation.z = Math.sin(e * 4) * 0.2; }
    else if (u.emote === 6) { u.armR.rotation.x = -1.3; u.armR.rotation.z = Math.sin(e * 8) * 0.15; } }
  else if (u.emote && u.emojiSp) A.setEmote(g, 0);
  if (u.bubble && now > u.bubbleUntil) { g.remove(u.bubble); u.bubble.material.map.dispose(); u.bubble.material.dispose(); u.bubble = null; } };
})();
