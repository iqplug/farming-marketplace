/* IQP Farm World v2 — renderer, input, movement, camera, networking, session. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, $ = FW.$, h = FW.h, api = FW.api, toast = FW.toast, UI = FW.ui, A = FW.avatar, T = FW.tex;
// A phone has no F key: prompts say "tap" there (see the prompt button below)
const TOUCH = matchMedia('(pointer:coarse)').matches || ('ontouchstart' in window && Math.min(innerWidth, innerHeight) < 820);
if (typeof THREE === 'undefined') { $('nogl').style.display = 'grid'; return; }
let renderer;
try { renderer = new THREE.WebGLRenderer({ canvas: $('c'), antialias: !TOUCH || devicePixelRatio >= 2 /* v15.31: smooth edges on phones with a dense screen too, not on basic touch devices */, powerPreference: 'default' /* v15.30: not the laptop's hot gaming chip */ }); } catch (e) { $('nogl').style.display = 'grid'; return; }
FW.renderer = renderer;
renderer.outputColorSpace = THREE.SRGBColorSpace; renderer.toneMapping = THREE.ACESFilmicToneMapping; renderer.toneMappingExposure = 0.92;
renderer.shadowMap.enabled = true; renderer.shadowMap.type = THREE.PCFShadowMap;
renderer.shadowMap.autoUpdate = false; renderer.shadowMap.needsUpdate = true;   // v15.30: redrawn about 10 times a second (see frame), not with every frame
const scene = (FW.scene = new THREE.Scene()), camera = (FW.camera = new THREE.PerspectiveCamera(60, 1, 0.2, 900));
const cam = (FW.cam = { yaw: Math.PI, pitch: 0.3, dist: 8.5, first: false, pos: new THREE.Vector3(), look: new THREE.Vector3() });   // v15.6: closer and lower by default, so the street fills the screen
const REDUCE = !!(window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches);
/** Critically damped spring (smooth time st seconds); vel[k] keeps the speed between frames. */
function damp(cur, target, vel, k, st, dt) { const w = 2 / Math.max(0.0001, st), x = w * dt, e = 1 / (1 + x + 0.48 * x * x + 0.235 * x * x * x), ch = cur - target, tmp = (vel[k] + w * ch) * dt; vel[k] = (vel[k] - w * tmp) * e; return target + (ch + tmp) * e; }
FW.sky.init(scene, renderer);
const ray = new THREE.Raycaster(), mouse = new THREE.Vector2(), frustum = new THREE.Frustum(), pm = new THREE.Matrix4();
const BOUND = (FW.BOUND = { x0: -195, x1: 195, z0: -150, z1: 140 });
let dpr = Math.min(devicePixelRatio || 1, 2);

/* ───────────── quality tiers ─────────────
   low:    1x pixels, no shadows, no post-processing, short draw distance (cheap phones, saves battery)
   medium: up to 1.5x pixels, 1024 shadows, plain render with MSAA (default for most devices)
   high:   up to 2x pixels, 2048 shadows, post-processing: ambient occlusion, bloom, cinematic grade */
const GRADE = { uniforms: { tDiffuse: { value: null }, uVig: { value: 0.28 }, uWarm: { value: 0.04 }, uSat: { value: 1.08 }, uTime: { value: 0 } },
  vertexShader: 'varying vec2 vUv; void main(){ vUv = uv; gl_Position = projectionMatrix*modelViewMatrix*vec4(position,1.0); }',
  fragmentShader: `uniform sampler2D tDiffuse; uniform float uVig, uWarm, uSat, uTime; varying vec2 vUv;
  float h(vec2 p){ return fract(sin(dot(p, vec2(12.9898,78.233)) + uTime) * 43758.5453); }
  void main(){ vec4 c = texture2D(tDiffuse, vUv); float l = dot(c.rgb, vec3(0.2126,0.7152,0.0722));
    c.rgb = mix(vec3(l), c.rgb, uSat);                                   // saturation
    c.rgb = c.rgb * c.rgb * (3.0 - 2.0 * c.rgb) * 0.25 + c.rgb * 0.75;    // gentle S-curve contrast
    c.rgb += vec3(uWarm, uWarm * 0.45, -uWarm * 0.6) * (1.0 - l);         // warm shadows, African golden light
    vec2 d = vUv - 0.5; c.rgb *= 1.0 - uVig * dot(d, d) * 2.2;            // vignette
    c.rgb += (h(vUv * 1000.0) - 0.5) / 255.0;                              // dither (no banding in the sky)
    gl_FragColor = c; }` };
const post = { composer: null, on: false };
function buildPost() {
  disposePost(); const w = innerWidth, hh = innerHeight;
  const rt = new THREE.WebGLRenderTarget(w * dpr, hh * dpr, { type: THREE.HalfFloatType, samples: 4 });
  const c = new THREE.EffectComposer(renderer, rt); c.setPixelRatio(dpr); c.setSize(w, hh);
  c.addPass(new THREE.RenderPass(scene, camera));
  const ao = new THREE.GTAOPass(scene, camera, w, hh); ao.updateGtaoMaterial({ radius: 1.2, distanceExponent: 1.5, thickness: 1.5, scale: 1 }); ao.blendIntensity = 0.85; c.addPass(ao);
  const bloom = new THREE.UnrealBloomPass(new THREE.Vector2(w, hh), 0.32, 0.55, 0.92); c.addPass(bloom);
  c.addPass(new THREE.OutputPass());
  const grade = new THREE.ShaderPass(GRADE); c.addPass(grade);
  Object.assign(post, { composer: c, bloom, ao, grade, on: true });
}
function disposePost() { if (post.composer) { post.composer.passes.forEach((p) => p.dispose && p.dispose()); post.composer.renderTarget1.dispose(); post.composer.renderTarget2.dispose(); } Object.assign(post, { composer: null, on: false }); }
function tier() { return S.quality === 'auto' ? (S.autoLow ? 'low' : S.autoTier || 'medium') : S.quality; }
function setQuality(q) {
  S.quality = q; try { localStorage.setItem('fw.q', q); } catch (_) {}
  const t = tier(), low = t === 'low', high = t === 'high'; S.tier = t;
  // v15.31: a phone packs 2 to 3 pixels where a laptop has one, so 1.25x looked blurred there (owner's report, 1 Jan 2027).
  // 1.75x costs no more than before v15.30 because phones now draw 30 pictures a second, not 60.
  dpr = Math.min(devicePixelRatio || 1, high ? 2 : TOUCH ? (low ? 1.25 : 1.75) : low ? 1 : 1.25) * (q === 'auto' && S.resK || 1); renderer.setPixelRatio(dpr); resize();
  // v15.30: rebuild the shaders only when shadows really go on or off (it froze the page for seconds on every change)
  if (renderer.shadowMap.enabled === low) { renderer.shadowMap.enabled = !low; scene.traverse((o) => { if (o.material) o.material.needsUpdate = true; }); }
  FW.sky.sun.castShadow = !low; renderer.shadowMap.needsUpdate = true;
  const sz = high ? 2048 : 1024; if (FW.sky.sun.shadow.mapSize.x !== sz) { FW.sky.sun.shadow.mapSize.set(sz, sz); if (FW.sky.sun.shadow.map) { FW.sky.sun.shadow.map.dispose(); FW.sky.sun.shadow.map = null; } }
  camera.far = low ? 420 : 900; camera.updateProjectionMatrix(); FW.sky.drawScale = low ? 0.75 : 1;
  if (high) buildPost(); else disposePost();
  if (FW.life && FW.life.setDensity) FW.life.setDensity(low ? 0.4 : high ? 1 : 0.7);
  const lbl = { auto: 'Auto', high: 'High', medium: 'Medium', low: 'Low' }[q] + (q === 'auto' ? ' · ' + t : '');
  if ($('qualNow')) $('qualNow').textContent = lbl;
}
function resize() { renderer.setSize(innerWidth, innerHeight, false); camera.aspect = innerWidth / innerHeight; camera.updateProjectionMatrix(); if (post.composer) { post.composer.setPixelRatio(dpr); post.composer.setSize(innerWidth, innerHeight); } }
addEventListener('resize', resize);
/** First-run tier guess: Medium, or Low on very weak devices. v15.30: nobody starts on High any more: ordinary laptops
    (Radeon, Iris) did, and its film effects made them hot and slow. It is one tap away in Menu → Graphics. */
function guessTier() {
  const gl = renderer.getContext(), dbg = gl.getExtension('WEBGL_debug_renderer_info'), gpu = String(dbg ? gl.getParameter(dbg.UNMASKED_RENDERER_WEBGL) : '').toLowerCase();
  const mem = navigator.deviceMemory || 4, cores = navigator.hardwareConcurrency || 4;
  if (/swiftshader|llvmpipe|software/.test(gpu) || mem <= 2 || cores <= 2) return 'low';
  return 'medium';
}
/* ───────────── me + peers ───────────── */
const meG = { g: null };
function rebuildMe() { if (meG.g) scene.remove(meG.g); meG.g = A.make(S.avatar.skin, S.avatar.outfit, S.avatar.hat, S.user ? S.user.name.split(' ')[0] : 'You'); meG.g.userData.tag.visible = false; meG.g.visible = !cam.first; scene.add(meG.g); }
async function refreshSession() { const b = await api(FW.API + '?action=bootstrap'); S.csrf = b.csrf_token; S.user = b.user; S.avatar = b.avatar; UI.renderAccount(); rebuildMe(); UI.refreshCart(); }
function disposeAvatar(g) { scene.remove(g); g.traverse((o) => { if (o.material && o.material.map && o.isSprite) { o.material.map.dispose(); o.material.dispose(); } }); }

/* ───────────── city loading ───────────── */
/** world/tiles/index.json lists the towns that have an OpenStreetMap tile (scripts/world/fetch_osm.py); no 404s for the rest. */
/** The first city's map, if boot.js already started it (used once). */
const early = (slug) => { const e = window.__fwTile; window.__fwTile = null; return e && e.slug === slug ? e.p : null; };
let tileIx = null; const tileIndex = () => (tileIx = tileIx || fetch(FW.BASE + 'world/tiles/index.json', { cache: 'no-cache' }).then((x) => (x.ok ? x.json() : [])).then((j) => (Array.isArray(j) ? j : j.tiles || [])).catch(() => []));
FW.loadCity = (...a) => loadCity(...a);   // v15.2: used by homes (after signing in) and tests
async function warmShaders() {
  if (!renderer.compileAsync) return;
  const was = $('where') && $('where').innerHTML; if ($('where')) $('where').innerHTML = '<b>Getting the city ready…</b><small></small>';
  // v15.30: the sun, the shadows and the sky's light go in first. They used to arrive after the warm-up, and every
  // material in the city was then built a second time, in the middle of the first pictures.
  try { FW.sky.update(0, S.me); if (FW.look) FW.look.update(0); if (FW.look && FW.look.envReady) await Promise.race([FW.look.envReady, new Promise((r) => setTimeout(r, 3000))]); } catch (_) {}
  camera.updateMatrixWorld();
  try { await Promise.race([renderer.compileAsync(scene, camera), new Promise((r) => setTimeout(r, 8000))]); } catch (_) { /* first frame compiles what is left */ }
  if ($('where') && was != null) $('where').innerHTML = was;
}
async function loadCity(slug, keepPos, openStallId) {
  if (FW.drive) FW.drive.abandon();
  S.pause = true; while (S.busy) await new Promise((r) => setTimeout(r, 30));
  try {
    // v15.5: live OpenStreetMap building detail (types, storeys, roofs, names), saved on the server; the city opens without it after 7 s
    const detailP = tileIndex().then((ix) => (ix.includes(slug) && !S.dataSaver ? Promise.race([api(FW.API + '?action=osm_detail&slug=' + encodeURIComponent(slug))
      .then((st) => (st && st.ready ? fetch(FW.BASE + st.url, { cache: 'force-cache' }).then((x) => (x.ok ? x.json() : null)) : null)), new Promise((ok) => setTimeout(() => ok(null), 7000))]) : null)).catch(() => null);
    const [r, tile] = await Promise.all([api(FW.API + '?action=city&slug=' + encodeURIComponent(slug)), tileIndex().then((ix) => (ix.includes(slug) ? early(slug) || fetch(FW.BASE + 'world/tiles/' + encodeURIComponent(slug) + '.json', { cache: 'force-cache' }).then((x) => (x.ok ? x.json() : null)) : null)).catch(() => null)]);
    const c = r.city, old = S.city, px = S.me.x, pz = S.me.z; c.tile = tile; if (tile) tile.detail = await detailP;
    // v4: a big OpenStreetMap tile (≥ 1 km radius) opens the whole town up to walking and driving (max 1.2 km out)
    { const RB = tile && tile.radius >= 1000 ? Math.min(tile.radius - 80, 1200) : 0; Object.assign(BOUND, RB ? { x0: -RB, x1: RB, z0: -RB, z1: RB } : { x0: -195, x1: 195, z0: -150, z1: 140 }); }
    S.city = c; S.hourBase = c.local_hour; S.hourAt = performance.now(); S.since = 0; S.market = null; S.goto = S.goto && old && old.slug === c.slug ? S.goto : null; $('log').textContent = ''; $('feed').textContent = '';
    for (const p of S.peers.values()) disposeAvatar(p.g); S.peers.clear(); FW.build.buildCity(c); { const Bc = FW.build.core, G = FW.build.grand, Dg = FW.build.dgrid; if (Bc) { BOUND.x0 = Math.min(BOUND.x0, Bc.x0 - 20, Dg ? Dg.x0 - 40 : 0); BOUND.x1 = Math.max(BOUND.x1, Bc.x1 + 20, Dg ? Dg.x1 + 40 : 0); BOUND.z0 = Math.min(BOUND.z0, (G ? G.z0 : Bc.z0) - 30); } }   // v15.6: the bigger market area stays reachable
    if (FW.look) FW.look.city(); if (FW.live) FW.live.city(); if (FW.trade) FW.trade.city(); if (FW.homes) FW.homes.city(c, { spawn: !keepPos && !openStallId }); if (FW.build.safeSpot && !(FW.homes && FW.homes.inside)) { const f = FW.build.safeSpot(S.me.x, S.me.z); S.me.x = f.x; S.me.z = f.z; }   // v15.4: never start inside a building if (FW.movers) FW.movers.city(); $('where').dataset.ok = '';
    if (keepPos && old && old.slug === c.slug) { S.me.x = px; S.me.z = pz; }
    // v15.21: compile the city's shaders in the background before its first frame; compiling them all at once on that
    // frame froze the page for seconds (Chrome's "Page Unresponsive" on Windows, owner's report 30 Dec 2026)
    await warmShaders();
    FW.closeSide(); UI.updateWhere(true); gotoChanged(); $('attrib').hidden = !tile; $('attrib').textContent = tile ? 'Streets & buildings © OpenStreetMap contributors' : '';
    { const hs = FW.build.heightStats; $('attrib').title = tile && hs ? 'Building outlines are real (OpenStreetMap' + (hs.detail ? ', updated ' + String(hs.at || '').slice(0, 10) : '') + '). Heights: ' + hs.measured + ' measured by mappers, ' + hs.estimated + ' estimated from each building\'s type and size.' : ''; }
    FW.sky.setWeather(null); if (!S.dataSaver) api(FW.API + '?action=weather&city_id=' + c.id).then((w) => { if (S.city === c) { FW.sky.setWeather(w.weather); if (FW.live) FW.live.setWeather(w.weather); } }).catch(() => {});
    S.sinceSale = c.sales.reduce((m, s) => Math.max(m, +s.id), 0); for (const s of c.sales.slice().reverse().slice(-4)) UI.sale(s);
    if (FW.v13) FW.v13.city(c); else { FW.marketDays(c); FW.liveNow(c); }
    { S.cineSeen = S.cineSeen || new Set(); const reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
      if (!S.cineSeen.has(c.slug) && !reduce && !/[?&]notour\b/.test(location.search) && (!navigator.webdriver || /[?&]cine=1\b/.test(location.search))) { S.cineSeen.add(c.slug); S.cine = { t0: performance.now(), dur: 4200, a: FW.cam.yaw };
        const stop = () => { S.cine = null; ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach((ev) => removeEventListener(ev, stop, true)); };
        ['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach((ev) => addEventListener(ev, stop, true)); } }
    { const tb = document.getElementById('tour'); if (tb && !tb.hidden && S.tourCity && S.tourCity !== c.slug) tb.hidden = true; S.tourCity = S.tourCity || c.slug; }   // tips named the previous city
    UI.logLine('', 'Entered ' + c.name + ', ' + c.country + '. Market and landmark names are real places used for orientation only; stalls belong to registered IQP sellers.', 't');
    document.title = c.name + ' · IQP Farm World'; history.replaceState(null, '', '#' + c.slug + (openStallId ? '/s' + openStallId : ''));
    $('city').value = c.slug; S.boards.forEach((b) => (b.sent = false)); if (RT.ws && RT.ws.readyState === 1) RT.ws.send(JSON.stringify({ t: 'join', c: c.id })); RT.shown.clear();
    if (openStallId) { for (const mk of c.grand ? [...c.markets, Object.assign({ kind: 'grand' }, c.grand)] : c.markets) { const st = mk.stalls.find((s) => +s.id === +openStallId); if (st) { const pos = stallPos(mk, st); UI.setGoto({ x: pos.x, z: pos.z, label: st.title }); S.me.x = pos.x; S.me.z = pos.z + 3; UI.openStall({ type: 'stall', marketId: mk.id, slot: +st.slot, data: st, x: pos.x, z: pos.z }); break; } } }
  } finally { S.pause = false; }
}
function stallPos(mk, st) {
  if (mk && mk.kind === 'grand') { const g = FW.build.grandStallPos && FW.build.grandStallPos(st.slot); if (g) return g; }   // v15.18
  const P = (FW.build.mpos && FW.build.mpos[mk.id]) || { mx: 0, mz: -45, rows: Math.ceil(mk.slots / 6) };   // v14: positions come from the build (square or district grid)
  const rows = P.rows, mx = P.mx, mz = P.mz, col = +st.slot % 6, row = Math.floor(+st.slot / 6);
  return { x: mx + (col - 2.5) * 9.8, z: mz + (row - (rows - 1) / 2) * 13 - 1 + (row % 2 ? -4.6 : 4.6) };
}

/* ───────────── waypoint beacon ───────────── */
const beacon = new THREE.Group(); { const bm = new THREE.MeshBasicMaterial({ color: 0xfacc15, transparent: true, opacity: 0.35, blending: THREE.AdditiveBlending, depthWrite: false, fog: false });
  const col = new THREE.Mesh(new THREE.CylinderGeometry(0.5, 0.5, 60, 14, 1, true), bm); col.position.y = 30; const ring = new THREE.Mesh(new THREE.RingGeometry(1.4, 1.9, 32), bm.clone()); ring.rotation.x = -Math.PI / 2; ring.position.y = 0.1; beacon.add(col, ring); beacon.visible = false; scene.add(beacon); beacon.userData.ring = ring; }
// v14 route line on the ground from you to the destination (dashed, redrawn as you move)
const routeLine = new THREE.Line(new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(), new THREE.Vector3(0, 0, 1)]), new THREE.LineDashedMaterial({ color: 0xfacc15, dashSize: 1.2, gapSize: 0.8, transparent: true, opacity: 0.9, depthWrite: false }));
routeLine.visible = false; routeLine.renderOrder = 3; scene.add(routeLine);
function drawRoute() { if (!S.goto) { routeLine.visible = false; return; } const a = new THREE.Vector3(S.me.x, 0.25, S.me.z), b = new THREE.Vector3(S.goto.x, 0.25, S.goto.z);
  routeLine.geometry.setFromPoints([a, b]); routeLine.computeLineDistances(); routeLine.visible = a.distanceTo(b) > 4; }
function gotoChanged() { beacon.visible = !!S.goto; if (S.goto) beacon.position.set(S.goto.x, 0, S.goto.z); $('goto').classList.toggle('on', !!S.goto); drawRoute(); }
const tapRing = new THREE.Mesh(new THREE.RingGeometry(0.5, 0.7, 24), new THREE.MeshBasicMaterial({ color: 0x22c55e, transparent: true, opacity: 0.8, depthWrite: false })); tapRing.rotation.x = -Math.PI / 2; tapRing.visible = false; scene.add(tapRing);
const hoverRing = new THREE.Mesh(new THREE.RingGeometry(3.2, 3.5, 40), new THREE.MeshBasicMaterial({ color: 0xfacc15, transparent: true, opacity: 0.85, depthWrite: false })); hoverRing.rotation.x = -Math.PI / 2; hoverRing.visible = false; scene.add(hoverRing);

/* ───────────── networking (adaptive polling; no WebSocket needed on shared hosting) ───────────── */
const RT = { ws: null, url: '', tries: 0, room: 0, shown: new Set(), lastSend: 0, last: '' };
function upsertPeer(p) { // p: {id,user_id,name,x,z,ry,mv,skin,outfit,hat,emote}
  let o = S.peers.get(p.id);
  if (!o || o.skin !== +p.skin || o.outfit !== +p.outfit || o.hat !== +p.hat || o.name !== p.name) { if (o) disposeAvatar(o.g); const g = A.make(+p.skin, +p.outfit, +p.hat, p.name); g.position.set(+p.x, 0, +p.z); scene.add(g); o = { g, skin: +p.skin, outfit: +p.outfit, hat: +p.hat, name: p.name, lastEmote: 0, mvAt: 0 }; S.peers.set(p.id, o); }
  o.uid = +p.user_id || 0; o.tx = +p.x; o.tz = +p.z; o.try = +p.ry; o.mv = +p.mv; o.seen = performance.now();
  if (FW.drive) FW.drive.peerVehicle(o, p.veh || null); o.spd = +p.spd || 0;
  if (+p.emote > 0 && +p.emote !== o.lastEmote) { A.setEmote(o.g, +p.emote); o.lastEmote = +p.emote; setTimeout(() => (o.lastEmote = 0), 4000); }
  return o; }
S.chatShown = new Set();
function showChat(c) { if (S.chatShown.has(+c.id)) return; S.chatShown.add(+c.id); if (S.chatShown.size > 600) S.chatShown.clear(); const mk = c.market_id && S.city.markets.find((m) => m.id == c.market_id); UI.logLine(c.name + (mk ? ' @' + mk.name : ''), c.body, mk ? 'm' : '', 'chat', c);
  if (S.user && +c.user_id === +S.user.id) A.say(meG.g, c.body); else { const o = S.peers.get('u' + c.user_id); if (o) A.say(o.g, c.body); } }
async function sync() {
  if (!S.city || S.busy || S.pause) return; S.busy = true;
  try {
    const emote = S.emote; if (!RT.ws) S.emote = 0;
    const PP = FW.homes ? FW.homes.publicPos() : S.me, r = await api(FW.API, { action: 'sync', city_id: S.city.id, x: PP.x.toFixed(2), z: PP.z.toFixed(2), ry: S.me.ry.toFixed(2), veh: S.me.veh || '', spd: S.me.spd || 0, since: S.since, emote, mv: S.me.mv ? 1 : 0, since_sale: S.sinceSale, since_dm: S.sinceDm || 0 });
    if (r.fade) S.chatFade = +r.fade;
    const now = performance.now();
    // peers: from the socket when it is up (smoother); polling still adds visitors who are not on the socket
    if (!RT.ws) { const seen = new Set(); for (const p of r.peers) { seen.add(p.id); upsertPeer(p).viaPoll = true; } for (const [id, o] of S.peers) if (!seen.has(id)) { disposeAvatar(o.g); S.peers.delete(id); } }
    else for (const p of r.peers) if (!S.peers.has(p.id) || S.peers.get(p.id).viaPoll) { const o = upsertPeer(p); o.viaPoll = true; }
    const others = RT.ws ? Math.max(RT.room - 1, S.peers.size) : r.peers.length; $('online').textContent = others ? '👥 ' + (others + 1) + ' ' + FW.i18n.t('here') : '👤 ' + FW.i18n.t('justYou');
    for (const c of r.chat) { S.since = Math.max(S.since, +c.id); if (RT.ws && RT.shown.has(+c.id)) continue; showChat(c); }
    S.since = Math.max(S.since, +r.last_id || 0);
    for (const s of r.sales.slice().reverse()) { S.sinceSale = Math.max(S.sinceSale, +s.id); UI.sale(s); }
    if (r.dms) for (const d of r.dms) { S.sinceDm = Math.max(S.sinceDm || 0, d.id); UI.dmIn(d); }
    UI.setLive(r.live_stalls || []);
    S.lastSyncAt = now;
  } catch (e) { if (e.status === 429) toast('Slow down: rate limited'); } finally { S.busy = false; }
}
(function loop() { const hidden = document.hidden, alone = S.peers.size === 0, d = hidden ? 5000 : RT.ws ? 2500 : alone ? 1500 : 700; sync().finally(() => setTimeout(loop, d)); })();

/* ───────────── optional WebSocket (realtime/server.js): 5 updates/s of nearby people; falls back to polling by itself ───────────── */
async function rtConnect() {
  if (!RT.url || RT.ws || document.hidden) return;
  let t; try { t = await api(FW.API + '?action=rt_token'); } catch (_) { return rtRetry(); } if (!t.url || !t.token) return;
  let ws; try { ws = new WebSocket(t.url + (t.url.includes('?') ? '&' : '?') + 't=' + encodeURIComponent(t.token)); } catch (_) { return rtRetry(); }
  ws.onopen = () => { RT.ws = ws; RT.tries = 0; if (S.city) ws.send(JSON.stringify({ t: 'join', c: S.city.id })); for (const o of S.peers.values()) o.viaPoll = true; };
  ws.onmessage = (ev) => { let j; try { j = JSON.parse(ev.data); } catch (_) { return; }
    if (j.t === 's') { RT.room = j.o || 0; for (const p of j.p) { const [id, name, x, z, ry, mv, skin, outfit, hat, emote, uid, veh, spd] = p; const o = upsertPeer({ id, name, x, z, ry, mv, skin, outfit, hat, emote, user_id: uid, veh, spd }); o.viaPoll = false; }
      for (const id of j.g) { const o = S.peers.get(id); if (o && !o.viaPoll) { disposeAvatar(o.g); S.peers.delete(id); } } }
    else if (j.t === 'trade' || j.t === 'order') { if (FW.trade) FW.trade.refresh(); }
    else if (j.t === 'chat') { if (S.city && !RT.shown.has(j.id)) { RT.shown.add(j.id); if (RT.shown.size > 500) RT.shown.clear(); S.since = Math.max(S.since, j.id - 1); showChat(j); } }
    else if (j.t === 'dm') sync();
    else if (j.t === 'typing') UI.typing(j.from, j.name); };
  ws.onclose = () => { if (RT.ws === ws) RT.ws = null; rtRetry(); };
  ws.onerror = () => { try { ws.close(); } catch (_) {} };
}
function rtRetry() { RT.tries++; setTimeout(rtConnect, Math.min(30000, 2000 * Math.pow(2, Math.min(4, RT.tries - 1)))); }
function rtSend(now) { if (!RT.ws || RT.ws.readyState !== 1) return; const PP = FW.homes ? FW.homes.publicPos() : S.me; const st = PP.x.toFixed(1) + ',' + PP.z.toFixed(1) + ',' + S.me.ry.toFixed(2) + ',' + S.me.mv + ',' + (S.me.veh || '');
  if ((st !== RT.last && now - RT.lastSend > 100) || now - RT.lastSend > 2000) { RT.ws.send(JSON.stringify({ t: 'p', veh: S.me.veh || '', spd: S.me.spd || 0, x: +PP.x.toFixed(2), z: +PP.z.toFixed(2), ry: +S.me.ry.toFixed(2), mv: S.me.mv })); RT.last = st; RT.lastSend = now; }
  if (S.emote) { RT.ws.send(JSON.stringify({ t: 'e', e: S.emote })); S.emote = 0; } }
FW.rt = RT; FW.rtTyping = (to) => { if (RT.ws && RT.ws.readyState === 1) RT.ws.send(JSON.stringify({ t: 'typing', to })); };
document.addEventListener('visibilitychange', () => { if (document.hidden && RT.ws) RT.ws.close(); else if (!document.hidden) rtConnect(); });

/* ───────────── input ───────────── */
const typing = () => /INPUT|TEXTAREA|SELECT/.test((document.activeElement || {}).tagName || '');
addEventListener('keydown', (e) => {
  if (typing()) { if (e.key === 'Escape') document.activeElement.blur(); return; }
  S.keys[e.code] = true; S.walkTo = ['KeyW', 'KeyA', 'KeyS', 'KeyD', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(e.code) ? null : S.walkTo;
  if (S.goto && S.goto.auto && ['KeyW', 'KeyA', 'KeyS', 'KeyD', 'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight'].includes(e.code)) S.goto.auto = false;
  if (e.code === 'Escape') { FW.closeSide(); FW.closeModal(); menu(false); if (UI.closeMap) UI.closeMap(); }
  else if (e.code === 'KeyF') interact(); else if (e.code === 'KeyM') UI.openMap(); else if (e.code === 'KeyC') toggleCam(); else if (e.key === '/') { e.preventDefault(); $('chatIn').focus(); }
  else if (/^Digit[1-6]$/.test(e.code)) emote(+e.code.slice(5)); else if (e.code === 'KeyB') UI.openSearch(); else if (e.code === 'KeyH') toggleHud(); else if (e.code === 'KeyT') UI.setTab(S.tab = S.tab === 'live' ? 'chat' : 'live'); });
addEventListener('keyup', (e) => (S.keys[e.code] = false)); addEventListener('blur', () => (S.keys = {}));
const cv = $('c'); let drag = null, hover = null, lastHover = 0;
// v15.23 (as IQP HQ): a second finger makes it a pinch, which only zooms: it never spins the view and never walks you
const fingers = new Set(); let pinched = false;
cv.addEventListener('pointerdown', (e) => { fingers.add(e.pointerId); if (fingers.size > 1) { pinched = true; drag = null; return; } pinched = false; drag = { x: e.clientX, y: e.clientY, moved: 0, id: e.pointerId, b: e.button, t: performance.now(), touch: e.pointerType === 'touch' }; cv.setPointerCapture(e.pointerId); });
for (const ev of ['pointerup', 'pointercancel']) cv.addEventListener(ev, (e) => { fingers.delete(e.pointerId); }, true);
cv.addEventListener('pointermove', (e) => { if (drag && drag.id === e.pointerId && !pinched) { const dx = e.clientX - drag.x, dy = e.clientY - drag.y; drag.moved += Math.abs(dx) + Math.abs(dy); drag.x = e.clientX; drag.y = e.clientY; cam.yaw -= dx * 0.006; cam.pitch = FW.clamp(cam.pitch + dy * 0.004, cam.first ? -1.2 : 0.08, cam.first ? 1.2 : 1.25); } else hoverAt(e.clientX, e.clientY); });
cv.addEventListener('pointerup', (e) => { const click = drag && !pinched && drag.id === e.pointerId && drag.moved < (drag.touch ? 12 : 6) && drag.b !== 2 && performance.now() - drag.t < 600; drag = null; if (fingers.size === 0) pinched = false; if (click) clickAt(e.clientX, e.clientY); });
cv.addEventListener('pointerleave', () => { hover = null; $('tip').classList.remove('on'); hoverRing.visible = false; });
cv.addEventListener('wheel', (e) => { cam.dist = FW.clamp(cam.dist + e.deltaY * 0.012, 3.5, 60); e.preventDefault(); }, { passive: false });
cv.addEventListener('contextmenu', (e) => e.preventDefault());
function frontOf(hit) { const g = hit.parent, p = new THREE.Vector3(); g.getWorldPosition(p); const ry = g.rotation.y; return { x: p.x + Math.sin(ry) * 4.6, z: p.z + Math.cos(ry) * 4.6, cx: p.x, cz: p.z }; }
function pickInfo(hit) { const o = hit.object, pk = Object.assign({}, o.userData.pick); if (pk.at) { pk.x = pk.at.x; pk.z = pk.at.z; } else if (pk.type === 'stall') { const f = frontOf(o); pk.x = f.x; pk.z = f.z; } else { const p = new THREE.Vector3(); o.getWorldPosition(p); pk.x = p.x; pk.z = p.z + (pk.type === 'board' ? 6 : /^v13/.test(pk.type) ? 3 : 12); } pk.dist = Math.hypot(pk.x - S.me.x, pk.z - S.me.z); return pk; }
function hoverAt(x, y) { const now = performance.now(); if (now - lastHover < 60) return; lastHover = now; mouse.set((x / innerWidth) * 2 - 1, -(y / innerHeight) * 2 + 1); ray.setFromCamera(mouse, camera);
  const hit = ray.intersectObjects(S.pickables, false)[0]; hover = hit ? pickInfo(hit) : null; const t = $('tip');
  if (hover) { t.textContent = (hover.type === 'board' ? '📢 ' : hover.type === 'landmark' ? '🏛 ' : hover.data ? '🏪 ' : '➕ ') + hover.name; t.style.left = x + 14 + 'px'; t.style.top = y + 14 + 'px'; t.classList.add('on'); cv.style.cursor = 'pointer';
    if (hover.type === 'stall') { const rp = hit.object.userData.pick.at ? hit.object.position : hit.object.parent.position; hoverRing.position.set(rp.x, 0.12, rp.z); hoverRing.visible = true; } else hoverRing.visible = false; } else { t.classList.remove('on'); cv.style.cursor = ''; hoverRing.visible = false; } }
function open(pk) { if (pk.onOpen) return pk.onOpen(pk); if (pk.type === 'stall') UI.openStall(pk); else if (pk.type === 'board') { pk.fromClick = true; UI.openBoard(pk); } else if (pk.type === 'landmark') UI.openLandmark(pk); else if (pk.type === 'trade' && FW.trade) FW.trade.open(pk); else if (FW.v13) FW.v13.open(pk); }
function clickAt(x, y) {
  mouse.set((x / innerWidth) * 2 - 1, -(y / innerHeight) * 2 + 1); ray.setFromCamera(mouse, camera); const hit = ray.intersectObjects(S.pickables, false)[0];
  if (hit) { const pk = pickInfo(hit); if (pk.dist > 22 && pk.type !== 'landmark') { UI.setGoto({ x: pk.x, z: pk.z, label: pk.name, auto: true }); S.goto.auto = true; return toast('Walking there… tap again when you arrive.'); } return open(pk); }
  const pt = new THREE.Vector3(); if (ray.ray.intersectPlane(new THREE.Plane(new THREE.Vector3(0, 1, 0), 0), pt) && pt.distanceTo(camera.position) < 140) { S.walkTo = { x: FW.clamp(pt.x, BOUND.x0, BOUND.x1), z: FW.clamp(pt.z, BOUND.z0, BOUND.z1) }; if (S.goto) S.goto.auto = false; tapRing.position.set(S.walkTo.x, 0.15, S.walkTo.z); tapRing.visible = true; } }
function nearestPick() { let best = null, bd = 9; for (const o of S.pickables) { const p = o.userData.pick; if (!o.userData.wp) { const v = new THREE.Vector3(); o.getWorldPosition(v); o.userData.wp = p.type === 'stall' ? frontOf(o) : { x: v.x, z: v.z, cx: v.x, cz: v.z }; } const w = o.userData.wp, d = Math.hypot(w.x - S.me.x, w.z - S.me.z); if (d < bd && p.type !== 'landmark') { bd = d; best = o; } } return best; }
// On a phone there is no F key: the prompt itself is a button, and its text says to tap (the 👆 Interact button does the same)
$('prompt').addEventListener('click', (e) => { e.preventDefault(); e.stopPropagation(); interact(); });
function interact() { const o = nearestPick(); if (!o) return toast('Nothing to interact with nearby. Walk up to a stall or billboard.'); open(pickInfo({ object: o, parent: o.parent })); }
function emote(i) { S.emote = i; A.setEmote(meG.g, i); FW.sky.pop(); }
function toggleCam() { cam.first = !cam.first; cam.pitch = cam.first ? 0 : 0.42; if (meG.g) meG.g.visible = !cam.first; $('bCam').textContent = cam.first ? '👁 First person' : '🎥 Third person'; }
const joy = $('joy'), knob = joy.firstElementChild;
joy.addEventListener('pointerdown', (e) => { joy.setPointerCapture(e.pointerId); joy.dataset.on = 1; moveJoy(e); S.walkTo = null; }); joy.addEventListener('pointermove', (e) => { if (joy.dataset.on) moveJoy(e); });
joy.addEventListener('pointerup', () => { joy.dataset.on = ''; S.joy = { x: 0, y: 0 }; knob.style.transform = ''; });
function moveJoy(e) { const r = joy.getBoundingClientRect(), dx = (e.clientX - r.left - r.width / 2) / 45, dy = (e.clientY - r.top - r.height / 2) / 45, m = Math.hypot(dx, dy) || 1, k = Math.min(1, m) / m; S.joy = { x: dx * k, y: dy * k }; knob.style.transform = 'translate(' + S.joy.x * 30 + 'px,' + S.joy.y * 30 + 'px)'; }
$('mini').addEventListener('click', () => { S.miniZoom = !S.miniZoom; });
let pinch = null; cv.addEventListener('touchmove', (e) => { if (e.touches.length === 2) { const d = Math.hypot(e.touches[0].clientX - e.touches[1].clientX, e.touches[0].clientY - e.touches[1].clientY); if (pinch) cam.dist = FW.clamp(cam.dist - (d - pinch) * 0.03, 3.5, 60); pinch = d; } }, { passive: true }); cv.addEventListener('touchend', () => (pinch = null));

/* ───────────── movement + collision ───────────── */
function collide(p) {
  for (const s of S.solids) {
    if (s.cx !== undefined) { const dx = p.x - s.cx, dz = p.z - s.cz, d = Math.hypot(dx, dz), m = s.r + 0.55; if (d < m && d > 0) { p.x = s.cx + (dx / d) * m; p.z = s.cz + (dz / d) * m; } }
    else { const x0 = s.x0 - 0.55, x1 = s.x1 + 0.55, z0 = s.z0 - 0.55, z1 = s.z1 + 0.55; if (p.x > x0 && p.x < x1 && p.z > z0 && p.z < z1) { const l = p.x - x0, r = x1 - p.x, t = p.z - z0, b = z1 - p.z, mn = Math.min(l, r, t, b); if (mn === l) p.x = x0; else if (mn === r) p.x = x1; else if (mn === t) p.z = z0; else p.z = z1; } } }
  if (!(FW.homes && FW.homes.box) && FW.build.bldgPush && !(S.me.veh === 'heli')) FW.build.bldgPush(p, 0.55);   // v15.4: real outlines, roads always free
  const BB = (FW.homes && FW.homes.box) || BOUND;   // v15.2: inside a building the room's walls are the limit
  p.x = FW.clamp(p.x, BB.x0, BB.x1); p.z = FW.clamp(p.z, BB.z0, BB.z1);
}
function camFree(x, y, z) { if (y > 5.2) return true; for (const q of S.solids) { if (q.cx !== undefined) continue; if (x > q.x0 - 0.9 && x < q.x1 + 0.9 && z > q.z0 - 0.9 && z < q.z1 + 0.9) { if (q.x1 - q.x0 > 8 || q.z1 - q.z0 > 8) { if (y < 12) return false; } else if (y < 4.9) return false; } } return true; }
let last = performance.now(), frames = 0, stepAcc = 0, vx = 0, vz = 0, fpsAcc = 0, fpsN = 0, lowStreak = 0;
// v12: one anonymous frame-rate report per visit, measured 15 to 45 s after the world starts, only while it is
// visible and not paused, so staff can see how real phones run it (Admin → Farm World speed). No personal data.
const PERF = { t0: 0, d: [], sent: (() => { try { return sessionStorage.getItem('fw_perf') === '1'; } catch (_) { return true; } })(),
  // shorter windows only for automated tests on a local machine (?perftest)
  w: /[?&]perftest\b/.test(location.search) && /^(127\.0\.0\.1|localhost)$/.test(location.hostname) ? [1000, 4000, 5] : [15000, 45000, 60] };
function perfSample(ms) {
  if (PERF.sent || document.hidden || S.pause || !S.city || ms <= 0 || ms > 1000) { if (document.hidden) PERF.t0 = 0; return; }
  const now = performance.now(); if (!PERF.t0) { PERF.t0 = now; PERF.d = []; return; }
  const el = now - PERF.t0; if (el > PERF.w[0]) PERF.d.push(ms);
  if (el < PERF.w[1] || PERF.d.length < PERF.w[2]) return;
  PERF.sent = true; try { sessionStorage.setItem('fw_perf', '1'); } catch (_) {}
  const d = PERF.d.slice().sort((a, b) => a - b), at = (q) => d[Math.min(d.length - 1, Math.floor(q * d.length))];
  const ua = navigator.userAgent || '';
  const device = /iPad|Tablet/i.test(ua) || (/Android/i.test(ua) && !/Mobile/i.test(ua)) ? 'tablet' : /Mobi|Android|iPhone|iPod/i.test(ua) ? 'phone' : 'desktop';
  const os = /Android/i.test(ua) ? 'android' : /iPhone|iPad|iPod/i.test(ua) ? 'ios' : /Windows/i.test(ua) ? 'windows' : /Mac OS X|Macintosh/i.test(ua) ? 'mac' : /Linux/i.test(ua) ? 'linux' : 'other';
  const browser = /SamsungBrowser/i.test(ua) ? 'samsung' : /Edg\//i.test(ua) ? 'edge' : /Firefox|FxiOS/i.test(ua) ? 'firefox' : /Chrome|CriOS/i.test(ua) ? 'chrome' : /Safari/i.test(ua) ? 'safari' : 'other';
  let gpu = ''; try { const gl = renderer.getContext(), ext = gl.getExtension('WEBGL_debug_renderer_info'); gpu = String(ext ? gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) : gl.getParameter(gl.RENDERER)).slice(0, 80); } catch (_) {}
  api(FW.API, { action: 'perf', device, os, browser, gpu, cores: navigator.hardwareConcurrency || 0, memory_gb: navigator.deviceMemory || 0,
    quality: S.tier, fps_median: (1000 / at(0.5)).toFixed(1), fps_low: (1000 / at(0.95)).toFixed(1), seconds: Math.max(10, Math.round((now - PERF.t0 - PERF.w[0]) / 1000)) }).catch(() => {});
}
/* v15.30 frame pace. The screen asks for 60 to 144 pictures a second; drawing every one kept phones hot and laptop fans
   loud. Phones draw 30 a second and computers up to 60; after 6 s with nobody touching anything it is 15 and 24, and full
   pace returns with the first touch. */
const PACE = { touched: performance.now(), idle: false, gap: 0, shadow: 0, near: 0 };
['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart', 'touchmove'].forEach((ev) => addEventListener(ev, () => { PACE.touched = performance.now(); }, { passive: true, capture: true }));
function pace(now) {
  const busy = S.cine || S.walkTo || S.me.mv || (S.goto && S.goto.auto) || (FW.drive && FW.drive.on) || (FW.cinema && FW.cinema.on) || S.joy.x || S.joy.y;
  if (busy) PACE.touched = now;
  PACE.idle = now - PACE.touched > 6000; const gap = PACE.idle ? (TOUCH ? 1000 / 15 : 1000 / 24) : TOUCH ? 1000 / 30 : 1000 / 60;
  if (gap !== PACE.gap) { PACE.gap = gap; fpsAcc = 0; fpsN = 0; lowStreak = 0; }
  return gap;
}
function loop(now) { requestAnimationFrame(loop); if (now - last < pace(now) - 2) return; frame(now); }
FW.pace = PACE;
function frame(now) {
  if (!PACE.idle) perfSample(now - last);
  const dt = Math.min(0.05, (now - last) / 1000); last = now; frames++; const t = now / 1000;
  fpsN++; if (!fpsAcc) fpsAcc = now; if (now - fpsAcc > 3000) { const avg = (now - fpsAcc) / 1000 / fpsN; S.fps = Math.round(1 / avg); if ($('fps')) $('fps').textContent = S.fps + ' fps · ' + S.tier; if (S.quality === 'auto' && !S.autoLow) { lowStreak = avg > Math.max(0.034, PACE.gap * 0.00135) ? lowStreak + 1 : 0; if (lowStreak >= 2) { lowStreak = 0; if (!S.resK) { S.resK = 0.8; setQuality('auto'); } else { if (S.autoTier === 'high') S.autoTier = 'medium'; else S.autoLow = true; setQuality('auto'); toast('Switched to lighter graphics for smoother movement (Menu → Graphics).'); } } } fpsAcc = now; fpsN = 0; }
  let ix = (S.keys.KeyD || S.keys.ArrowRight ? 1 : 0) - (S.keys.KeyA || S.keys.ArrowLeft ? 1 : 0) + S.joy.x, iz = (S.keys.KeyS || S.keys.ArrowDown ? 1 : 0) - (S.keys.KeyW || S.keys.ArrowUp ? 1 : 0) + S.joy.y;
  if (S.keys.KeyQ) cam.yaw += dt * 1.6; if (S.keys.KeyE) cam.yaw -= dt * 1.6;
  // v4 driving: the vehicle takes the same inputs; the camera swings round behind it
  const driving = !!(FW.drive && FW.drive.on);
  if (driving) { FW.drive.step(dt, ix, iz); ix = 0; iz = 0; vx = 0; vz = 0; S.walkTo = null; if (S.goto) S.goto.auto = false;
    let dy = FW.drive.camYaw() + (cam.first ? Math.PI : 0) - cam.yaw; dy = Math.atan2(Math.sin(dy), Math.cos(dy)); cam.yaw += dy * Math.min(1, dt * 2.2); }
  let wx = 0, wz = 0, mag = Math.hypot(ix, iz), run = S.keys.ShiftLeft || S.keys.ShiftRight || S.run;
  if (mag > 0.05) { const n = 1 / Math.max(1, mag), sy = Math.sin(cam.yaw), cy = Math.cos(cam.yaw); wx = (-ix * cy - iz * sy) * n; wz = (ix * sy - iz * cy) * n; mag = Math.min(1, mag); S.walkTo = null; if (S.goto) S.goto.auto = false; }
  else { const tgt = S.walkTo || (S.goto && S.goto.auto ? S.goto : null); if (tgt) { const dx = tgt.x - S.me.x, dz = tgt.z - S.me.z, d = Math.hypot(dx, dz); if (d < 1.2) { if (S.walkTo) { S.walkTo = null; tapRing.visible = false; } if (S.goto && S.goto.auto) S.goto.auto = false; } else { wx = dx / d; wz = dz / d; mag = Math.min(1, d / 3); run = d > 30 || run; } } }
  const sp = (run ? 12 : 7) * mag, ax = wx * sp, az = wz * sp, k = Math.min(1, dt * 9); vx += (ax - vx) * k; vz += (az - vz) * k; const speed = Math.hypot(vx, vz), moving = speed > 0.3;
  if (moving) { const ox = S.me.x, oz = S.me.z; S.me.x += vx * dt; S.me.z += vz * dt; collide(S.me); if (Math.hypot(S.me.x - ox, S.me.z - oz) < speed * dt * 0.2) { vx *= 0.5; vz *= 0.5; } let da = Math.atan2(vx, vz) - S.me.ry; da = Math.atan2(Math.sin(da), Math.cos(da)); S.me.ry += da * Math.min(1, dt * 12); stepAcc += speed * dt; if (stepAcc > 2.2) { stepAcc = 0; FW.sky.step(); } }
  S.me.mv = moving ? 1 : 0; if (S.walkTo) { tapRing.visible = true; tapRing.scale.setScalar(1 + Math.sin(t * 6) * 0.15); } else tapRing.visible = false;
  const g = meG.g; if (g) { g.visible = !driving && !cam.first; g.position.set(S.me.x, 0, S.me.z); g.rotation.y = S.me.ry; A.animate(g, Math.min(1, speed / 7), dt); }
  for (const o of S.peers.values()) { const dx = o.tx - o.g.position.x, dz = o.tz - o.g.position.z, d = Math.hypot(dx, dz), mv = d > 0.08; const kk = Math.min(1, dt * (d > 6 ? 12 : 5)); o.g.position.x += dx * kk; o.g.position.z += dz * kk;
    let da = o.try - o.g.rotation.y; da = Math.atan2(Math.sin(da), Math.cos(da)); o.g.rotation.y += da * Math.min(1, dt * 8); A.animate(o.g, mv ? Math.min(1, d * 1.2) : 0, dt); }
  // camera
  const fy = cam.first ? 1.7 : 1.55;
  if (cam.first) { cam.pos.set(S.me.x, fy, S.me.z); cam.look.set(S.me.x - Math.sin(cam.yaw) * Math.cos(cam.pitch) * 5, fy + Math.sin(-cam.pitch) * 5, S.me.z - Math.cos(cam.yaw) * Math.cos(cam.pitch) * 5); camera.position.copy(cam.pos); camera.lookAt(cam.look); }
  else { const yb = S.me.y || 0, D = FW.drive, drv = driving && D.car, air = drv && D.kind === 'heli';
    // v15.5 camera operator: the focus point leads the vehicle a little (you see where you are going) and both the focus
    // and the camera move on critically damped springs, so turns and stops feel like a real camera following you.
    const lead = drv ? Math.max(-3, Math.min(9, (D.speed || 0) * 0.32)) : 0, fxT = S.me.x + (drv ? Math.cos(D.h) * lead : 0), fzT = S.me.z + (drv ? -Math.sin(D.h) * lead : 0), fyT = fy + yb;
    if (!cam.f || frames < 3) { cam.f = new THREE.Vector3(fxT, fyT, fzT); cam.fv = new THREE.Vector3(); cam.pv = new THREE.Vector3(); }
    const st = air ? 0.35 : drv ? 0.2 : 0.09;
    cam.f.x = damp(cam.f.x, fxT, cam.fv, 'x', st, dt); cam.f.y = damp(cam.f.y, fyT, cam.fv, 'y', air ? 0.25 : 0.12, dt); cam.f.z = damp(cam.f.z, fzT, cam.fv, 'z', st, dt);
    const hx = cam.f.x, hy = cam.f.y + 0.25, hz = cam.f.z, tx = hx + Math.sin(cam.yaw) * Math.cos(cam.pitch) * -cam.dist, ty = hy + Math.sin(cam.pitch) * cam.dist, tz = hz + Math.cos(cam.yaw) * Math.cos(cam.pitch) * -cam.dist;
    // keep the camera out of stalls/buildings: shorten the boom until the point is free
    let ft = 1; for (; ft > 0.12; ft -= 0.08) { const px = hx + (tx - hx) * ft, py = hy + (ty - hy) * ft, pz = hz + (tz - hz) * ft; if (camFree(px, py, pz)) break; }
    const cx2 = hx + (tx - hx) * ft, cy2 = hy + (ty - hy) * ft, cz2 = hz + (tz - hz) * ft;
    if (frames < 3) cam.pos.set(cx2, cy2, cz2);
    else { const ps = ft < 1 ? 0.04 : air ? 0.45 : drv ? 0.24 : 0.14; cam.pos.x = damp(cam.pos.x, cx2, cam.pv, 'x', ps, dt); cam.pos.y = damp(cam.pos.y, cy2, cam.pv, 'y', ps, dt); cam.pos.z = damp(cam.pos.z, cz2, cam.pv, 'z', ps, dt); }
    cam.pos.y = Math.max(cam.pos.y, 0.8); camera.position.copy(cam.pos);
    // a hand-held feel: tiny slow drift (breathing), a little more when walking fast, engine shake in vehicles, rotor buzz in the air
    if (!REDUCE) { const amp = air ? 0.05 : drv ? Math.min(0.04, Math.abs(D.speed || 0) * 0.0025) : 0.012 + Math.min(1, speed / 7) * 0.02, tt = now / 1000;
      camera.position.x += (Math.sin(tt * 1.3) + Math.sin(tt * 2.9 + 1.7) * 0.5) * amp; camera.position.y += (Math.sin(tt * 1.7 + 0.5) + Math.sin(tt * 3.7) * 0.4) * amp * 0.8 + (drv && !air ? Math.sin(tt * 31) * amp * 0.15 : 0); }
    camera.lookAt(hx, hy - 0.25, hz);
    if (FW.cinema && FW.cinema.update(dt, now, camera)) S.cine = null;
    // v14 arrival shot: a slow descent from above the city that ends behind you; any key, click or tap skips it
    if (S.cine) { const u = Math.min(1, (now - S.cine.t0) / S.cine.dur), e = u * u * (3 - 2 * u), a = S.cine.a + (1 - e) * 1.2;
      const sx = S.me.x + Math.sin(a) * 150, sy = 95, sz = S.me.z + Math.cos(a) * 150;
      camera.position.set(sx + (cam.pos.x - sx) * e, sy + (cam.pos.y - sy) * e, sz + (cam.pos.z - sz) * e); camera.lookAt(S.me.x, fy * e, S.me.z); if (u >= 1) S.cine = null; } }
  // v15.4 cinematic lens: the view widens a little with speed (and in the air), eased so it never jumps
  { const sp = driving ? Math.abs(FW.drive.speed || 0) : 0, air = (S.me.y || 0) > 2 ? 6 : 0, want = FW.cinema && FW.cinema.on ? FW.cinema.fov : (cam.first ? 66 : camera.aspect < 1 ? 72 : 62) + Math.min(14, sp * 0.45) + air;   // v15.6: wider lens, wider still on a phone held upright
    if (Math.abs(camera.fov - want) > 0.05) { camera.fov += (want - camera.fov) * Math.min(1, dt * 2); camera.updateProjectionMatrix(); } }
  if (FW.fade) { FW.fade.u.uFadeA.value.copy(camera.position); FW.fade.u.uFadeB.value.set(S.me.x, 1.55 + (S.me.y || 0), S.me.z); FW.fade.u.uFadeOn.value = cam.first || driving ? 0 : 1; }
  rtSend(now); FW.sky.update(dt, S.me); if (FW.live) FW.live.update(now); if (FW.look) FW.look.update(dt); if (FW.stream) FW.stream.update(S.me, camera.far);
  for (const fn of FW.build.anim) fn(t, dt);
  if (S.goto) { beacon.userData.ring.scale.setScalar(1 + Math.sin(t * 4) * 0.2); const d = Math.hypot(S.goto.x - S.me.x, S.goto.z - S.me.z); if (d < 3.5 && !S.goto.auto) { S.goto = null; gotoChanged(); toast('You have arrived.'); } else { $('gotoTxt').textContent = (S.goto.label || 'Destination') + ' · ' + Math.round(d) + ' m'; const ang = Math.atan2(S.goto.x - S.me.x, S.goto.z - S.me.z) - cam.yaw + Math.PI; $('gotoArrow').style.transform = 'rotate(' + (-ang * 180 / Math.PI + 180) + 'deg)'; } }
  if (frames % 15 === 0 || frames === 1) { if (FW.homes) FW.homes.update(); if (FW.build.grandUpdate) FW.build.grandUpdate(); UI.updateWhere(); const o = nearestPick(), pk = o && o.userData.pick; UI.prompt(pk ? (TOUCH ? '👆 Tap here · ' : 'F · ') + (pk.prompt ? pk.prompt : pk.type === 'trade' ? 'Trade Desk: bulk buying' : pk.type === 'board' ? 'View ad' : pk.data ? 'Browse ' + pk.name : 'Claim or inspect stall') : ''); }
  if (frames % 4 === 0) UI.drawMini();
  if (frames % 10 === 0) drawRoute();
  // honest ad metrics: a billboard counts as viewed after 1.2 s on screen within 60 m
  camera.updateMatrixWorld(); pm.multiplyMatrices(camera.projectionMatrix, camera.matrixWorldInverse); frustum.setFromProjectionMatrix(pm);
  for (const b of S.boards) { if (!b.id || b.sent) continue; if (Math.hypot(b.x - S.me.x, b.z - S.me.z) < 60 && frustum.containsPoint(b.g.userData.panel.getWorldPosition(new THREE.Vector3()))) { b.seen += dt; if (b.seen > 1.2) { b.sent = true; api(FW.API, { action: 'ad_event', kind: 'view', id: b.id }).catch(() => {}); } } }
  if (S.paused3d) return;
  if (now - PACE.near > 250 || frames < 3) { PACE.near = now; if (FW.build.nearUpdate) FW.build.nearUpdate(); }   // by the clock: on a slow phone 15 pictures can take seconds
  if (now - PACE.shadow > (S.tier === 'high' ? 50 : 100)) { PACE.shadow = now; renderer.shadowMap.needsUpdate = true; }
  if (FW.movers) FW.movers.step(dt); if (FW.life) FW.life.update(t, dt); if (post.on) { post.grade.uniforms.uTime.value = t % 10; post.composer.render(dt); if (FW.look) FW.look.afterRender(); } else renderer.render(scene, camera); if (FW.look) FW.look.afterRender();
}


/* ───────────── HUD: menu, hide-interface, chat drawer, help ───────────── */
function menu(open) { const m = $('menu'), b = $('bMenu'); const on = open === undefined ? m.hidden : open; m.hidden = !on; b.setAttribute('aria-expanded', on ? 'true' : 'false'); if (on) { const f = m.querySelector('button:not([style*="none"]),a'); if (f) f.focus(); } }
function toggleHud() { document.body.classList.toggle('nohud'); if (document.body.classList.contains('nohud')) toast('Interface hidden. Press H to show it again.'); }
$('bMenu').onclick = (e) => { e.stopPropagation(); menu(); };
$('menu').addEventListener('click', (e) => { if (e.target.closest('button,a') && e.target.id !== 'bQual') menu(false); });
addEventListener('pointerdown', (e) => { if (!$('menu').hidden && !e.target.closest('#menu,#bMenu')) menu(false); });
$('bHud').onclick = toggleHud;
$('bSaver').onclick = () => { S.dataSaver = !S.dataSaver; if (S.dataSaver && S.sound) { FW.sky.setSound(false); try { localStorage.setItem('fw.sound', '1'); } catch (_) {} $('bSound').textContent = '🔈 Sound off'; } try { localStorage.setItem('fw.saver', S.dataSaver ? '1' : '0'); } catch (_) {} if (S.dataSaver) { S.autoLow = false; setQuality('low'); FW.life.setDensity(0.2); FW.sky.setWeather(null); } else setQuality('auto'); $('bSaver').querySelector('b').textContent = S.dataSaver ? 'On' : 'Off'; toast(S.dataSaver ? 'Data saver on: lightest graphics, fewer people and cars, no weather downloads.' : 'Data saver off.'); };
$('b2d').onclick = () => UI.open2D();
$('bLang').onclick = () => UI.chooseLang();
$('bHelp').onclick = () => FW.modal(h('h3', null, 'Controls'), h('div', { class: 'card' }, h('div', null, 'W A S D or arrows · move (Shift to run)'), h('div', null, 'Drag · look around · wheel or pinch · zoom'), h('div', null, 'Click the ground · walk there'), h('div', null, 'F · open the stall or billboard in front of you'), h('div', null, 'B · find produce · M · Africa map · T · live market'), h('div', null, 'C · first/third person · 1–6 · emotes · / · chat · H · hide interface')),
  h('p', { class: 'note' }, 'Ambient shoppers and traffic are decoration. Only named avatars are real people, and only they are counted in "here".'), h('button', { class: 'pri', onclick: FW.closeModal }, 'Got it'));
const syncChat = () => document.body.classList.toggle('chatopen', !$('chat').classList.contains('min'));
$('chatMin').onclick = () => { const c = $('chat'), m = c.classList.toggle('min'); syncChat(); $('chatMin').setAttribute('aria-expanded', m ? 'false' : 'true'); try { localStorage.setItem('fw.chatmin', m ? '1' : '0'); } catch (_) {} };
{ let m = matchMedia('(max-width:640px), (pointer:coarse)').matches; try { const v = localStorage.getItem('fw.chatmin'); if (v !== null) m = v === '1'; } catch (_) {} if (m) $('chat').classList.add('min'); syncChat(); }
if (/[?&]fps\b/.test(location.search)) $('fps').hidden = false;

/* ───────────── wiring ───────────── */
FW.hooks = Object.assign(FW.hooks, { refreshSession, rebuildMe, warm: (o) => (renderer.compileAsync ? renderer.compileAsync(o, camera, scene) : Promise.resolve()), previewAvatar: (a) => { const p = Object.assign({}, S.avatar); S.avatar = a; rebuildMe(); S.avatar = p; }, reload: () => loadCity(S.city.slug, true), travel: (slug) => loadCity(slug), stallPos, gotoChanged, emote });
$('chatForm').addEventListener('submit', async (e) => { e.preventDefault(); const i = $('chatIn'), v = i.value.trim(); if (!v) return; if (!S.user) return UI.openLogin('Sign in to chat.'); try { await api(FW.API, { action: 'chat_send', city_id: S.city.id, market_id: S.market || '', body: v }); i.value = ''; } catch (er) { toast(er.message); } });
$('tabChat').onclick = () => UI.setTab('chat'); $('tabLive').onclick = () => UI.setTab('live');
$('bAvatar').onclick = UI.openAvatar; $('bMap').onclick = UI.openMap; $('bSearch').onclick = UI.openSearch; $('bShop').onclick = () => UI.openShop(); $('bCam').onclick = toggleCam; $('bAct').onclick = interact;
$('bRun').onclick = () => { S.run = !S.run; $('bRun').classList.toggle('on', S.run); };
$('bSound').onclick = () => { if (S.dataSaver && !S.sound) return toast('Sound is off while Data saver is on.'); FW.sky.setSound(!S.sound); $('bSound').textContent = S.sound ? '🔊 Sound on' : '🔈 Sound off'; };
if ($('vol')) { $('vol').value = String(Math.round(FW.sky.volume() * 100)); $('vol').oninput = (e) => FW.sky.volume(+e.target.value / 100); }
FW.sky.restoreSound();
$('bQual').onclick = () => { const o = ['auto', 'high', 'medium', 'low'], n = o[(o.indexOf(S.quality) + 1) % o.length]; S.autoLow = false; setQuality(n); toast('Graphics: ' + n); };
$('bCart').onclick = () => UI.openCart(); $('bDm').onclick = () => UI.openDmList();
$('gotoX').onclick = () => { S.goto = null; gotoChanged(); }; $('gotoGo').onclick = () => { if (S.goto) S.goto.auto = true; };
$('city').onchange = () => loadCity($('city').value);
addEventListener('hashchange', () => { const [slug, s] = location.hash.slice(1).split('/'); if (slug && (!S.city || slug !== S.city.slug)) loadCity(slug, false, s ? +s.replace('s', '') : 0); });

async function boot() {
  let q = 'auto'; try { q = localStorage.getItem('fw.q') || 'auto'; } catch (_) {}
  UI.buildEmotes(); UI.setTab('chat');
  // v15.30: the city list loads beside the session check, without cookies, so a first visit can't end up with two sessions
  const csP = fetch(FW.API + '?action=cities', { credentials: 'omit' }).then((x) => x.json()).catch(() => null); const b = await api(FW.API + '?action=bootstrap'); S.csrf = b.csrf_token; S.user = b.user; S.avatar = b.avatar; RT.url = b.rt_url || ''; if (b.chat) S.chatFade = +b.chat.fade; UI.renderAccount();
  let cs = await csP; if (!cs || !cs.cities) cs = await api(FW.API + '?action=cities'); S.cities = cs.cities; const sel = $('city'); sel.textContent = '';
  const groups = new Map(); for (const c of S.cities) { if (!groups.has(c.country)) groups.set(c.country, h('optgroup', { label: c.country + (c.cc === 'NG' ? ' · 36 states + FCT' : '') })); groups.get(c.country).append(h('option', { value: c.slug }, c.name + (c.region && c.cc === 'NG' ? ' · ' + c.region.replace('Federal Capital Territory', 'FCT') : '') + (+c.stalls ? ' 🟢' : ''))); }
  for (const og of groups.values()) sel.append(og);
  const [want, sid] = (location.hash || '').slice(1).split('/'), pick = S.cities.find((c) => c.slug === want) || S.cities.find((c) => c.slug === 'ibadan') || S.cities[0];
  { // back from Paystack / Flutterwave: /world/?pay=paid&ref=XXX#city
    const u = new URL(location.href), pay = u.searchParams.get('pay'), ref = u.searchParams.get('pref');
    if (pay) { u.searchParams.delete('pay'); u.searchParams.delete('pref'); history.replaceState(null, '', u.pathname + u.search + u.hash);
      setTimeout(async () => { if (pay === 'paid') { toast('✅ Payment confirmed. Thank you!', 7000); FW.sky.pop(); } else if (pay === 'failed') toast('The payment did not go through. You can try again.', 7000);
        else { toast('Checking your payment…', 4000); try { const r = await api(FW.PAY + '?action=status&check=1&ref=' + encodeURIComponent(ref || '')); toast(r.payment.status === 'paid' ? '✅ Payment confirmed.' : 'Payment not confirmed yet. It will update automatically if it went through.', 7000); } catch (_) {} } }, 1500); } }
  try { S.dataSaver = localStorage.getItem('fw.saver') === '1'; } catch (_) {} if (S.dataSaver) { q = 'low'; $('bSaver').querySelector('b').textContent = 'On'; }
  rebuildMe(); S.autoTier = guessTier(); setQuality(q); resize(); await loadCity(pick.slug, false, sid ? +sid.replace('s', '') : 0); UI.refreshCart(); requestAnimationFrame(loop); rtConnect(); FW.i18n.apply(); UI.tour();
  $('loading').classList.add('off'); setTimeout(() => $('loading').remove(), 600);
}
{ const m = /[?&]hour=([\d.]+)/.exec(location.search); if (m) FW.debugHour = +m[1]; }
if (location.search.includes('debug')) window.__w = { S, camera, cam, scene, FW, UI, loadCity, renderer, RT };
boot().catch((e) => { $('where').textContent = 'Could not load Farm World: ' + e.message; $('loading').classList.add('off'); });
})();
