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

A.make = (skin, outfit, hat, name) => {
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
  const hatM = m(0x2c3e50), straw = m(0xd9b66b, { roughness: 1 });
  if (hat === 1) { const c = new THREE.Mesh(geo('cap', () => new THREE.SphereGeometry(0.29, 14, 8, 0, Math.PI * 2, 0, Math.PI / 2)), hatM); c.position.y = 1.96; const b = new THREE.Mesh(geo('brim', () => new THREE.BoxGeometry(0.34, 0.03, 0.22)), hatM); b.position.set(0, 1.97, 0.3); body.add(c, b); }
  if (hat === 2) { const br = new THREE.Mesh(geo('fbrim', () => new THREE.CylinderGeometry(0.6, 0.6, 0.03, 18)), straw), tp = new THREE.Mesh(geo('ftop', () => new THREE.CylinderGeometry(0.22, 0.26, 0.2, 14)), straw); br.position.y = 2.05; tp.position.y = 2.15; body.add(br, tp); }
  if (hat === 3) { const w = new THREE.Mesh(geo('wrap', () => new THREE.CylinderGeometry(0.29, 0.31, 0.28, 14)), wax), kn = new THREE.Mesh(geo('knot', () => new THREE.SphereGeometry(0.12, 8, 6)), wax); w.position.y = 2.08; kn.position.set(0.16, 2.2, 0); body.add(w, kn); }
  const tag = T.labelSprite(name, null, 0.55); tag.position.y = 2.75; g.add(tag); u.tag = tag; return g;
};
A.say = (g, text) => { const u = g.userData; if (u.bubble) { g.remove(u.bubble); u.bubble.material.map.dispose(); u.bubble.material.dispose(); } const b = T.bubble(text); b.position.y = 2.95; g.add(b); u.bubble = b; u.bubbleUntil = performance.now() + 6500; };
A.setEmote = (g, code) => { const u = g.userData; if (u.emojiSp) { g.remove(u.emojiSp); u.emojiSp.material.map.dispose(); u.emojiSp.material.dispose(); u.emojiSp = null; } u.emote = code; u.emoteAt = performance.now();
  if (code > 0) { const e = T.emoji(A.EMOTES[code]); e.position.y = 3.3; g.add(e); u.emojiSp = e; } };
/** Per-frame pose: walking swing, idle sway, emote arms. `moving` 0..1 */
A.animate = (g, moving, dt) => { const u = g.userData; u.t += dt * (3 + moving * 8); const sw = Math.sin(u.t) * 0.7 * moving, now = performance.now();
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
