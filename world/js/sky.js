/* Sky, real solar position (from the city's latitude, longitude, local time and the date), moon, stars, clouds,
   lighting, ambient sound. The sun's elevation/azimuth are astronomically derived, not a fake day/night loop. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, rad = Math.PI / 180, LI = Math.PI; // r155+ physically based light units
const sky = (FW.sky = { night: 0, elev: 30, sunDir: null, hour: 12, lamps: [], emissive: [] });

/** Local civil hour -> solar elevation/azimuth. decl from server (day-of-year based). */
sky.solar = (city, hour) => {
  const lat = +city.lat * rad, dec = ((city.sun && city.sun.declination) || 0) * rad, off = +city.utc_offset || 0;
  const solarTime = hour + (+city.lng - off * 15) / 15;          // longitude correction vs the time-zone meridian (ignores equation of time, max ±16 min)
  const H = (solarTime - 12) * 15 * rad;
  const el = Math.asin(Math.sin(lat) * Math.sin(dec) + Math.cos(lat) * Math.cos(dec) * Math.cos(H));
  let az = Math.atan2(Math.sin(H), Math.cos(H) * Math.sin(lat) - Math.tan(dec) * Math.cos(lat)) + Math.PI; // from north, clockwise
  return { el: el / rad, az };
};
const SKY_VS = 'varying vec3 vP; void main(){ vP = normalize(position); gl_Position = projectionMatrix*modelViewMatrix*vec4(position,1.0); }';
const SKY_FS = `varying vec3 vP; uniform vec3 top; uniform vec3 hor; uniform vec3 sunDir; uniform vec3 sunCol; uniform float sunSize;
void main(){ float h = clamp(vP.y,0.0,1.0); vec3 c = mix(hor, top, pow(h,0.55));
  float d = max(dot(normalize(vP), sunDir),0.0); c += sunCol * (pow(d, 600.0)*3.0 + pow(d, 12.0)*0.35 + pow(d, 3.0)*0.12);
  gl_FragColor = vec4(c,1.0);
  #include <tonemapping_fragment>
  #include <colorspace_fragment>
}`;

sky.init = (scene, renderer) => {
  sky.scene = scene; sky.group = new THREE.Group(); scene.add(sky.group);
  sky.uni = { top: { value: new THREE.Color() }, hor: { value: new THREE.Color() }, sunDir: { value: new THREE.Vector3(0, 1, 0) }, sunCol: { value: new THREE.Color() }, sunSize: { value: 1 } };
  const dome = new THREE.Mesh(new THREE.SphereGeometry(520, 24, 16), new THREE.ShaderMaterial({ uniforms: sky.uni, vertexShader: SKY_VS, fragmentShader: SKY_FS, side: THREE.BackSide, depthWrite: false, fog: false }));
  dome.renderOrder = -10; sky.dome = dome; sky.group.add(dome);
  // stars
  const n = 700, pos = new Float32Array(n * 3), r = FW.rng(77);
  for (let i = 0; i < n; i++) { const u = r() * 2 - 1, a = r() * 6.283, s = Math.sqrt(1 - u * u); pos[i * 3] = Math.cos(a) * s * 500; pos[i * 3 + 1] = Math.abs(u) * 500 + 10; pos[i * 3 + 2] = Math.sin(a) * s * 500; }
  const sg = new THREE.BufferGeometry(); sg.setAttribute('position', new THREE.BufferAttribute(pos, 3));
  sky.stars = new THREE.Points(sg, new THREE.PointsMaterial({ color: 0xffffff, size: 1.6, sizeAttenuation: false, transparent: true, opacity: 0, fog: false, depthWrite: false }));
  sky.group.add(sky.stars);
  sky.moon = new THREE.Mesh(new THREE.SphereGeometry(14, 16, 12), new THREE.MeshBasicMaterial({ color: 0xe9eefc, fog: false })); sky.group.add(sky.moon);
  // clouds: soft sprites drifting slowly
  const cv = document.createElement('canvas'); cv.width = cv.height = 128; const g = cv.getContext('2d'), gr = g.createRadialGradient(64, 64, 4, 64, 64, 62);
  gr.addColorStop(0, 'rgba(255,255,255,.9)'); gr.addColorStop(1, 'rgba(255,255,255,0)'); g.fillStyle = gr; g.fillRect(0, 0, 128, 128);
  const ct = new THREE.CanvasTexture(cv); sky.clouds = [];
  for (let i = 0; i < 22; i++) { const m = new THREE.SpriteMaterial({ map: ct, transparent: true, opacity: 0.55, depthWrite: false, fog: false }), s = new THREE.Sprite(m), a = r() * 6.283, d = 160 + r() * 280;
    s.position.set(Math.cos(a) * d, 120 + r() * 70, Math.sin(a) * d); s.scale.set(90 + r() * 90, 30 + r() * 24, 1); s.userData.v = 1 + r() * 2; sky.group.add(s); sky.clouds.push(s); }
  sky.hemi = new THREE.HemisphereLight(0xffffff, 0x6b5a3a, 0.8);
  sky.sun = new THREE.DirectionalLight(0xffffff, 1.0);
  sky.sun.castShadow = true; sky.sun.shadow.mapSize.set(2048, 2048); const c = sky.sun.shadow.camera; c.left = c.bottom = -70; c.right = c.top = 70; c.near = 1; c.far = 400; sky.sun.shadow.bias = -0.0004; sky.sun.shadow.normalBias = 0.05;
  scene.add(sky.hemi, sky.sun, sky.sun.target);
  sky.fog = new THREE.Fog(0xcfe3f0, 80, 360); scene.fog = sky.fog; sky.initRain(scene);
};
/* real weather (Open-Meteo via api/world.php?action=weather): clouds dim the sun, rain falls around you, haze shortens the view */
sky.weather = { kind: 'clear', cloud: 0, rain: 0 };
sky.setWeather = (w) => { sky.weather = w ? { kind: w.kind || 'clear', cloud: Math.min(100, +w.cloud || 0) / 100, rain: w.kind === 'storm' ? 1 : w.kind === 'rain' ? Math.min(1, 0.35 + (+w.rain_mm || 0) / 6) : 0, temp: w.temp_c,
    // v15.5: real wind (km/h, the direction it blows FROM, degrees from north) → a drift vector in metres/second in world axes (north = -z)
    wind: w.wind_kmh != null ? (() => { const v = (+w.wind_kmh) / 3.6, b = (((+w.wind_dir || 0) + 180) * Math.PI) / 180; return { x: Math.sin(b) * v, z: -Math.cos(b) * v }; })() : { x: 0, z: 0 },
    vis: w.visibility_m != null ? +w.visibility_m : null } : { kind: 'clear', cloud: 0, rain: 0 }; if (sky.rainPts) sky.rainPts.visible = sky.weather.rain > 0; };
sky.initRain = (scene) => { const n = 2600, pos = new Float32Array(n * 6), r = FW.rng(9); for (let i = 0; i < n; i++) { const x = (r() - 0.5) * 70, y = r() * 30, z = (r() - 0.5) * 70; pos.set([x, y, z, x + 0.05, y - 0.7, z], i * 6); }
  const g = new THREE.BufferGeometry(); g.setAttribute('position', new THREE.BufferAttribute(pos, 3)); sky.rainPts = new THREE.LineSegments(g, new THREE.LineBasicMaterial({ color: 0xaabbcc, transparent: true, opacity: 0.45, depthWrite: false })); sky.rainPts.frustumCulled = false; sky.rainPts.visible = false; scene.add(sky.rainPts); };
sky.setCity = (city, biome) => { sky.city = city; sky.biome = biome; sky.haze = biome === 'desert' ? 0.9 : biome === 'savanna' ? 0.6 : 0.35; };

const C = (h) => new THREE.Color(h), tmp = new THREE.Color();
sky.update = (dt, focus) => {
  const city = sky.city; if (!city) return; const W = sky.weather;
  let hour = (S.hourBase + (performance.now() - S.hourAt) / 3600000) % 24; if (FW.debugHour != null) hour = FW.debugHour; sky.hour = hour;
  const { el, az } = sky.solar(city, hour); sky.elev = el;
  const elr = el * rad, dir = new THREE.Vector3(Math.sin(az) * Math.cos(elr), Math.sin(elr), -Math.cos(az) * Math.cos(elr)); // north = -z, east = +x
  sky.sunDir = dir; sky.uni.sunDir.value.copy(dir);
  const day = FW.clamp((el + 4) / 14, 0, 1), twi = FW.clamp(1 - Math.abs(el) / 9, 0, 1) * (el < 10 ? 1 : 0);
  sky.night = 1 - FW.clamp((el + 8) / 12, 0, 1);
  // sky colours
  const top = C(0x050a1d).lerp(C(0x2f78c8), day).lerp(C(0x5a3f7a), twi * 0.5);
  const hor = C(0x0d1428).lerp(C(sky.biome === 'desert' ? 0xe3d3b0 : 0xb7d6ee), day).lerp(C(0xff9a4d), twi * 0.75);
  sky.uni.top.value.copy(top); sky.uni.hor.value.copy(hor); sky.uni.sunCol.value.copy(C(0xfff1c8).lerp(C(0xff7a2e), twi)).multiplyScalar(day > 0 ? 1 : 0);
  if (W.cloud > 0.3 || W.rain) { const grey = C(0x8a96a3).multiplyScalar(0.35 + 0.65 * day); sky.uni.top.value.lerp(grey, Math.min(0.85, W.cloud * 0.7 + W.rain * 0.3)); sky.uni.hor.value.lerp(grey, Math.min(0.8, W.cloud * 0.6 + W.rain * 0.3)); }
  sky.fog.color.copy(sky.uni.hor.value).lerp(C(0x0a1020), sky.night * 0.5); sky.fog.near = W.kind === 'haze' ? 30 : 70; sky.fog.far = (360 - sky.haze * 120 - sky.night * 80) * (W.kind === 'haze' ? 0.45 : W.rain ? 0.7 : 1); if (W.vis != null && W.vis < 8000) { sky.fog.far = Math.min(sky.fog.far, Math.max(70, W.vis * 0.09)); sky.fog.near = Math.min(sky.fog.near, sky.fog.far * 0.3); }   // v15.5 real visibility (harmattan dust)
  if (sky.rainPts && sky.rainPts.visible) { const wd = W.wind || { x: 0, z: 0 }; sky.rainPts.rotation.set(FW.clamp(-wd.z / 22, -0.5, 0.5), 0, FW.clamp(wd.x / 22, -0.5, 0.5));  const p = sky.rainPts.geometry.attributes.position, a = p.array, f2 = focus || { x: 0, z: 0 }; for (let i = 0; i < a.length; i += 6) { a[i + 1] -= dt * 22; a[i + 4] -= dt * 22; if (a[i + 1] < 0) { a[i + 1] += 30; a[i + 4] += 30; } } p.needsUpdate = true; sky.rainPts.position.set(f2.x, 0, f2.z); sky.rainPts.material.opacity = 0.25 + 0.35 * W.rain; }
  // lights
  const sunUp = el > -1;
  const dim = 1 - 0.55 * W.cloud * (W.kind === 'partly' ? 0.4 : 1) - 0.2 * W.rain;
  sky.sun.visible = sunUp; sky.sun.intensity = sunUp ? FW.clamp(el / 25, 0.05, 1) * 1.45 * LI * dim : 0;
  sky.sun.color.copy(C(0xfff4dc).lerp(C(0xff9a55), twi));
  sky.hemi.intensity = (0.26 + 0.48 * day) * LI; sky.hemi.color.copy(hor).lerp(C(0xffffff), 0.4); sky.hemi.groundColor.copy(C(0x3b3524).lerp(C(0x7a6a46), day));
  if (!sunUp) { sky.hemi.intensity = 0.55 * LI; sky.hemi.color.copy(C(0x7a8cc8)); sky.hemi.groundColor.copy(C(0x2a2418)); }
  const f = focus || { x: 0, z: 0 };
  sky.sun.position.set(f.x + dir.x * 150, Math.max(18, dir.y * 150), f.z + dir.z * 150); sky.sun.target.position.set(f.x, 0, f.z); sky.sun.target.updateMatrixWorld();
  // moon: opposite the sun, simple (phase not modelled)
  const kf = FW.camera ? Math.min(1, (FW.camera.far * 0.9) / 540) : 1;   // keep the dome inside the camera's far plane (Low graphics uses far = 420): beyond it the sky was clipped to black
  sky.dome.scale.setScalar(kf); sky.stars.scale.setScalar(kf); if (FW.scene && !FW.scene.background) FW.scene.background = sky.fog.color;
  sky.moon.position.set(-dir.x * 440 * kf, Math.max(30, -dir.y * 440 * kf), -dir.z * 440 * kf); sky.moon.visible = el < 2; sky.moon.material.opacity = 1;
  sky.stars.material.opacity = FW.clamp(sky.night * 1.3 - 0.1, 0, 1); sky.group.position.set(f.x, 0, f.z);
  for (const c of sky.clouds) { const wd = W.wind; if (wd && (wd.x || wd.z)) { c.position.x += wd.x * dt * 3; c.position.z += wd.z * dt * 3; if (c.position.z > 420) c.position.z = -420; if (c.position.z < -420) c.position.z = 420; if (c.position.x < -420) c.position.x = 420; } else c.position.x += c.userData.v * dt; if (c.position.x > 420) c.position.x = -420; c.material.opacity = 0.15 + 0.5 * day; c.material.color.copy(tmp.set(0xffffff).lerp(C(0x394466), sky.night).lerp(C(0xffb88a), twi * 0.6)); }
  // night-time emissive things (windows, lanterns, lamp posts)
  const glow = FW.clamp(sky.night * 1.4, 0, 1);
  for (const m of sky.emissive) m.emissiveIntensity = (m.userData.base || 1) * glow;
  for (const s of sky.lamps) { s.material.opacity = glow * 0.9; s.visible = glow > 0.01; }   // v14: unlit lamp glows cost no draw call by day
  const tm = $clock(hour), wi = { rain: '🌧', storm: '⛈', overcast: '☁', partly: '⛅', haze: '🌫' }[W.kind] || (el > 0 ? '☀' : '🌙'); if (tm + wi !== sky.lastClock) { sky.lastClock = tm + wi; FW.$('clock').textContent = '🕒 ' + tm + ' · ' + wi + (W.temp != null ? ' ' + Math.round(W.temp) + '°C' : el > 0 ? ' ' + Math.round(el) + '°' : ''); }
  FW.$('clock').title = 'Local time in ' + city.name + '. Sun elevation ' + el.toFixed(1) + '°, ' + ((city.sun && city.sun.day_length_h) || '?') + ' h of daylight today (computed from latitude and date).';
};
function $clock(h) { return String(Math.floor(h)).padStart(2, '0') + ':' + String(Math.floor((h % 1) * 60)).padStart(2, '0'); }

/* ───────────── optional ambient sound (WebAudio, generated; off until the user turns it on) ───────────── */
const au = (sky.audio = { ctx: null });
sky.setSound = (on) => {
  S.sound = on;
  if (on && !au.ctx) {
    try {
      const A = window.AudioContext || window.webkitAudioContext; au.ctx = new A();
      au.master = au.ctx.createGain(); au.master.gain.value = sky.volume(); au.master.connect(au.ctx.destination);
      const mk = (type, f, q) => { const b = au.ctx.createBuffer(1, au.ctx.sampleRate * 2, au.ctx.sampleRate), d = b.getChannelData(0); for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
        const src = au.ctx.createBufferSource(); src.buffer = b; src.loop = true; const fl = au.ctx.createBiquadFilter(); fl.type = type; fl.frequency.value = f; fl.Q.value = q; const g = au.ctx.createGain(); g.gain.value = 0;
        src.connect(fl); fl.connect(g); g.connect(au.master); src.start(); return g; };
      au.crowd = mk('bandpass', 420, 0.7); au.wind = mk('lowpass', 260, 0.4); au.traffic = mk('lowpass', 140, 0.9);
      // generator hum near markets (strongest at night) and the engine of the vehicle you drive
      const osc = (type, f) => { const o = au.ctx.createOscillator(), g = au.ctx.createGain(); o.type = type; o.frequency.value = f; g.gain.value = 0; o.connect(g); g.connect(au.master); o.start(); return { o, g }; };
      au.gen = osc('sawtooth', 100); au.gen2 = osc('sine', 50); au.engine = osc('sawtooth', 55);
      const lp = au.ctx.createBiquadFilter(); lp.type = 'lowpass'; lp.frequency.value = 380; au.gen.g.disconnect(); au.gen.g.connect(lp); au.engine.g.disconnect(); au.engine.g.connect(lp); lp.connect(au.master);
      au.fast = setInterval(() => { if (!S.sound || !au.ctx) return; const D = FW.drive, t = au.ctx.currentTime;
        au.engine.g.gain.setTargetAtTime(D && D.on ? 0.035 + Math.abs(D.speed) * 0.004 : 0, t, 0.15); if (D && D.on) au.engine.o.frequency.setTargetAtTime(48 + Math.abs(D.speed) * 9, t, 0.12); }, 120);
      au.t = setInterval(() => { if (!S.sound || !au.ctx) return; const d = sky.night, near = S.nearMarket ? 1 : 0.25;
        au.crowd.gain.setTargetAtTime(0.05 * near * (1 - d * 0.7), au.ctx.currentTime, 0.6); au.wind.gain.setTargetAtTime(0.03 + 0.02 * d, au.ctx.currentTime, 0.6);
        let car = 99; for (const q of (FW.life && FW.life.cars) || []) if (q.g.visible) car = Math.min(car, Math.hypot(q.g.position.x - S.me.x, q.g.position.z - S.me.z));
        au.traffic.gain.setTargetAtTime(0.06 * Math.max(0, 1 - car / 45) * (1 - d * 0.5), au.ctx.currentTime, 0.5);
        const hum = (S.nearMarket ? 0.012 : 0.003) * (0.4 + d); au.gen.g.gain.setTargetAtTime(hum, au.ctx.currentTime, 1); au.gen2.g.gain.setTargetAtTime(hum * 0.8, au.ctx.currentTime, 1);
        if (Math.random() < 0.18 * (1 - d)) chirp(); else if (Math.random() < 0.3 * d) cricket(); }, 1000);
    } catch (_) { au.ctx = null; }
  }
  if (au.ctx) { if (on) au.ctx.resume(); else au.ctx.suspend(); }
  try { localStorage.setItem('fw.sound', on ? '1' : '0'); } catch (_) {}
};
/** Volume 0..1 (saved). */
sky.volume = (v) => { if (v != null) { try { localStorage.setItem('fw.vol', String(v)); } catch (_) {} if (au.master) au.master.gain.setTargetAtTime(v, au.ctx.currentTime, 0.05); return v; }
  let x = 0.7; try { const s = localStorage.getItem('fw.vol'); if (s != null) x = Math.max(0, Math.min(1, +s)); } catch (_) {} return x; };
/** Sound the visitor left on last time comes back on their first tap or key press (browsers forbid sound before that). Never on Data saver. */
sky.restoreSound = () => {
  let want = false; try { want = localStorage.getItem('fw.sound') === '1'; } catch (_) {}
  if (!want || S.dataSaver) return;
  const go = () => { removeEventListener('pointerdown', go, true); removeEventListener('keydown', go, true); if (!S.dataSaver) { sky.setSound(true); const b = document.getElementById('bSound'); if (b) b.textContent = '🔊 Sound on'; } };
  addEventListener('pointerdown', go, true); addEventListener('keydown', go, true);
};
function tone(f0, f1, dur, vol, type = 'sine') { const c = au.ctx, o = c.createOscillator(), g = c.createGain(); g.connect(au.master); o.type = type; o.frequency.setValueAtTime(f0, c.currentTime); o.frequency.exponentialRampToValueAtTime(f1, c.currentTime + dur);
  g.gain.setValueAtTime(0, c.currentTime); g.gain.linearRampToValueAtTime(vol, c.currentTime + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, c.currentTime + dur); o.connect(g); o.start(); o.stop(c.currentTime + dur + 0.05); }
function chirp() { const f = 2200 + Math.random() * 1600; tone(f, f * 1.4, 0.12, 0.02); setTimeout(() => au.ctx && tone(f * 1.2, f * 0.9, 0.1, 0.015), 140); }
function cricket() { for (let i = 0; i < 3; i++) setTimeout(() => au.ctx && tone(4200, 4300, 0.05, 0.008, 'square'), i * 90); }
sky.step = () => { if (au.ctx && S.sound) tone(90 + Math.random() * 30, 60, 0.07, 0.012, 'triangle'); };
sky.pop = () => { if (au.ctx && S.sound) tone(520, 880, 0.12, 0.03); };
})();
