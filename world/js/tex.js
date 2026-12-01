/* Procedural textures (no image downloads): ground, paving, road, facades, wax-print fabrics, signs. */
(() => {
'use strict';
const FW = window.FW, rng = FW.rng;
const cache = new Map();
function cvs(w, h) { const c = document.createElement('canvas'); c.width = w; c.height = h; return [c, c.getContext('2d')]; }
function tex(c, rep, srgb = true) {
  const t = new THREE.CanvasTexture(c); t.wrapS = t.wrapT = THREE.RepeatWrapping; if (rep) t.repeat.set(rep[0], rep[1]);
  if (srgb) t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; return t;
}
function speckle(g, w, h, base, n, amt, seed) {
  g.fillStyle = base; g.fillRect(0, 0, w, h); const r = rng(seed);
  for (let i = 0; i < n; i++) { const v = Math.floor((r() - 0.5) * amt); g.fillStyle = `rgba(${v > 0 ? 255 : 0},${v > 0 ? 255 : 0},${v > 0 ? 255 : 0},${Math.abs(v) / 255})`; g.fillRect(r() * w, r() * h, 1 + r() * 3, 1 + r() * 3); }
}
const T = (FW.tex = {});

/** Biome by real latitude / country. Used for ground colour, trees and haze. */
T.biome = (city) => {
  const lat = +city.lat, cc = city.cc;
  if (['EG', 'LY', 'DZ', 'TN', 'MA', 'MR', 'NA', 'DJ', 'ER'].includes(cc) || (Math.abs(lat) > 18 && lat > 0)) return 'desert';
  if (lat > 8 || lat < -17 || ['ET', 'KE', 'UG', 'RW', 'ZM', 'ZW', 'BW', 'LS'].includes(cc)) return 'savanna';
  return 'tropical';
};
const GROUND = { desert: ['#c8a971', '#d9bf8a'], savanna: ['#a89558', '#8f8a4c'], tropical: ['#4f6b2f', '#5f7c3a'] };
T.ground = (biome) => cache.get('g' + biome) || (() => {
  const [c, g] = cvs(512, 512); speckle(g, 512, 512, GROUND[biome][0], 5200, 70, 11);
  const r = rng(5); for (let i = 0; i < 90; i++) { g.fillStyle = GROUND[biome][1] + '55'; g.beginPath(); g.ellipse(r() * 512, r() * 512, 10 + r() * 40, 6 + r() * 18, r() * 3, 0, 7); g.fill(); }
  const t = tex(c, [90, 90]); cache.set('g' + biome, t); return t; })();
T.paving = (hex = '#c9b88f') => cache.get('p' + hex) || (() => {
  const [c, g] = cvs(256, 256); speckle(g, 256, 256, hex, 1800, 40, 3); g.strokeStyle = 'rgba(70,55,30,.45)'; g.lineWidth = 2;
  for (let i = 0; i <= 256; i += 64) { g.beginPath(); g.moveTo(i, 0); g.lineTo(i, 256); g.moveTo(0, i); g.lineTo(256, i); g.stroke(); }
  const t = tex(c, [1, 1]); cache.set('p' + hex, t); return t; })();
T.road = () => cache.get('road') || (() => {
  const [c, g] = cvs(512, 128); speckle(g, 512, 128, '#4a4b4d', 2500, 60, 9);
  g.fillStyle = '#e8d56a'; for (let x = 0; x < 512; x += 128) g.fillRect(x + 20, 61, 70, 6);
  g.fillStyle = 'rgba(255,255,255,.65)'; g.fillRect(0, 4, 512, 3); g.fillRect(0, 121, 512, 3);
  const t = tex(c, [1, 1]); t.wrapT = THREE.ClampToEdgeWrapping; cache.set('road', t); return t; })();
T.wood = () => cache.get('wood') || (() => {
  const [c, g] = cvs(256, 256); g.fillStyle = '#8b5a2b'; g.fillRect(0, 0, 256, 256); const r = rng(21);
  for (let y = 0; y < 256; y += 32) { g.fillStyle = `hsl(28,${40 + r() * 14}%,${30 + r() * 12}%)`; g.fillRect(0, y, 256, 30); g.fillStyle = 'rgba(0,0,0,.25)'; g.fillRect(0, y + 30, 256, 2);
    for (let i = 0; i < 8; i++) { g.strokeStyle = 'rgba(40,20,5,.18)'; g.beginPath(); g.moveTo(0, y + r() * 30); g.lineTo(256, y + r() * 30); g.stroke(); } }
  const t = tex(c, [1, 1]); cache.set('wood', t); return t; })();
/** Building facade with a grid of windows; `lit` variant used as emissive map at night. */
T.facade = (floors = 4, cols = 5, hue = 30) => { const k = 'f' + floors + cols + hue; if (cache.has(k)) return cache.get(k);
  const W = 256, H = 64 * floors / 2 + 64, [c, g] = cvs(W, H), [e, ge] = cvs(W, H), r = rng(floors * 31 + cols + hue);
  g.fillStyle = `hsl(${hue},18%,78%)`; g.fillRect(0, 0, W, H); ge.fillStyle = '#000'; ge.fillRect(0, 0, W, H);
  const cw = W / cols, ch = H / (floors + 0.6);
  for (let f = 0; f < floors; f++) for (let i = 0; i < cols; i++) { const x = i * cw + cw * 0.22, y = f * ch + ch * 0.35, w = cw * 0.56, hh = ch * 0.5, lit = r() > 0.45;
    g.fillStyle = '#2a3b4a'; g.fillRect(x, y, w, hh); g.fillStyle = 'rgba(255,255,255,.15)'; g.fillRect(x, y, w, hh * 0.3);
    if (lit) { ge.fillStyle = `hsl(${40 + r() * 15},90%,${55 + r() * 20}%)`; ge.fillRect(x, y, w, hh); } }
  const res = { map: tex(c, null), emissiveMap: tex(e, null) }; cache.set(k, res); return res; };
T.roof = () => cache.get('roof') || (() => {
  const [c, g] = cvs(128, 128); g.fillStyle = '#9a4a32'; g.fillRect(0, 0, 128, 128);
  for (let x = 0; x < 128; x += 8) { g.fillStyle = x % 16 ? '#8a3e29' : '#b0573b'; g.fillRect(x, 0, 6, 128); }
  const t = tex(c, [1, 1]); cache.set('roof', t); return t; })();


/* ───────────── v3 city materials ───────────── */
/** Red-brown laterite earth (West African compounds, market floors). */
T.laterite = (tone = 0) => cache.get('lat' + tone) || (() => {
  const base = ['#9a5a3a', '#a8714a', '#8d6a47'][tone % 3], [c, g] = cvs(512, 512); speckle(g, 512, 512, base, 9000, 55, 41 + tone);
  const r = rng(17 + tone); for (let i = 0; i < 70; i++) { g.fillStyle = r() < 0.5 ? 'rgba(60,35,20,.18)' : 'rgba(220,170,120,.14)'; g.beginPath(); g.ellipse(r() * 512, r() * 512, 12 + r() * 60, 6 + r() * 26, r() * 3, 0, 7); g.fill(); }
  for (let i = 0; i < 40; i++) { g.strokeStyle = 'rgba(50,30,15,.18)'; g.lineWidth = 1 + r() * 2; g.beginPath(); let x = r() * 512, y = r() * 512; g.moveTo(x, y); for (let k = 0; k < 5; k++) { x += (r() - 0.5) * 60; y += (r() - 0.5) * 60; g.lineTo(x, y); } g.stroke(); }
  const t = tex(c, [1, 1]); cache.set('lat' + tone, t); return t; })();
/** Corrugated zinc roofing with rust streaks. */
T.zinc = (rust = 0.5) => cache.get('zinc' + rust) || (() => {
  const [c, g] = cvs(256, 256), r = rng(Math.round(rust * 100) + 3);
  for (let x = 0; x < 256; x += 8) { const l = 58 + Math.sin(x / 8 * Math.PI) * 10; g.fillStyle = `hsl(210,6%,${l}%)`; g.fillRect(x, 0, 8, 256); }
  for (let i = 0; i < 90 * rust; i++) { const x = r() * 256, y = r() * 256, w = 4 + r() * 18, hgt = 20 + r() * 140, gr = g.createLinearGradient(0, y, 0, y + hgt);
    gr.addColorStop(0, `rgba(${120 + r() * 40},${55 + r() * 25},25,${0.35 + r() * 0.4})`); gr.addColorStop(1, 'rgba(120,60,25,0)'); g.fillStyle = gr; g.fillRect(x, y, w, hgt); }
  g.fillStyle = 'rgba(0,0,0,.25)'; for (let y = 0; y < 256; y += 64) g.fillRect(0, y, 256, 2);
  const t = tex(c, [1, 1]); cache.set('zinc' + rust, t); return t; })();
/** Storey-building facade: painted render, burglar-proof barred windows, ground-floor shop shutters (no business names).
    Painted light so per-building tint (instance colour) shows; lit windows in the emissive map. */
T.storey = (floors = 2, cols = 3, seed = 1) => { const k = 'st' + floors + '_' + cols + '_' + seed; if (cache.has(k)) return cache.get(k);
  const W = 64 * cols, H = 96 * floors, [c, g] = cvs(W, H), [e, ge] = cvs(W, H), r = rng(floors * 97 + cols * 13 + seed);
  speckle(g, W, H, '#ece6da', 1400 * floors, 18, seed); ge.fillStyle = '#000'; ge.fillRect(0, 0, W, H);
  for (let f = 0; f < floors; f++) { const y0 = H - (f + 1) * 96;
    g.fillStyle = 'rgba(0,0,0,.10)'; g.fillRect(0, y0 + 92, W, 4);                                    // floor band
    for (let i = 0; i < cols; i++) { const x = i * 64;
      if (f === 0) { // shop shutter or door
        const sh = r() < 0.75; g.fillStyle = sh ? `hsl(${200 + r() * 30},10%,${45 + r() * 15}%)` : '#5a3a22'; g.fillRect(x + 8, y0 + 22, 48, 74);
        if (sh) { g.fillStyle = 'rgba(0,0,0,.22)'; for (let yy = y0 + 24; yy < y0 + 96; yy += 6) g.fillRect(x + 8, yy, 48, 1.5); }
        if (r() < 0.5) { g.fillStyle = 'rgba(255,255,255,.55)'; g.fillRect(x + 6, y0 + 6, 52, 12); g.fillStyle = 'rgba(40,40,40,.35)'; g.fillRect(x + 12, y0 + 10, 40, 4); } // blank painted sign band
        if (!sh && r() < 0.6) { ge.fillStyle = `hsl(42,90%,${50 + r() * 15}%)`; ge.fillRect(x + 10, y0 + 24, 44, 70); }
      } else {
        const lit = r() > 0.5; g.fillStyle = '#2b3640'; g.fillRect(x + 14, y0 + 20, 36, 46); g.fillStyle = 'rgba(150,200,230,.25)'; g.fillRect(x + 14, y0 + 20, 36, 14);
        g.fillStyle = '#1b1b1b'; for (let b = 0; b < 5; b++) g.fillRect(x + 16 + b * 8, y0 + 20, 2, 46); g.fillRect(x + 14, y0 + 42, 36, 2);   // burglar-proof bars
        g.fillStyle = 'rgba(0,0,0,.18)'; g.fillRect(x + 12, y0 + 66, 40, 4);
        if (lit) { ge.fillStyle = `hsl(${38 + r() * 14},85%,${50 + r() * 20}%)`; ge.fillRect(x + 14, y0 + 20, 36, 46); }
      } } }
  for (let i = 0; i < 6 * floors; i++) { const x = r() * W, y = r() * H, hh = 20 + r() * 80, gr = g.createLinearGradient(0, y, 0, y + hh); gr.addColorStop(0, 'rgba(90,70,50,.16)'); gr.addColorStop(1, 'rgba(90,70,50,0)'); g.fillStyle = gr; g.fillRect(x, y, 3 + r() * 6, hh); } // weather streaks
  const res = { map: tex(c, null), emissiveMap: tex(e, null) }; cache.set(k, res); return res; };

/** One window bay × one storey, tiled across real (OpenStreetMap) building walls. */
T.bay = () => cache.get('bay') || (() => {
  const [c, g] = cvs(64, 96), [e, ge] = cvs(64, 96); speckle(g, 64, 96, '#ece6da', 400, 16, 5); ge.fillStyle = '#000'; ge.fillRect(0, 0, 64, 96);
  g.fillStyle = 'rgba(0,0,0,.10)'; g.fillRect(0, 92, 64, 4); g.fillStyle = '#2b3640'; g.fillRect(14, 22, 36, 44); g.fillStyle = 'rgba(150,200,230,.25)'; g.fillRect(14, 22, 36, 13);
  g.fillStyle = '#1b1b1b'; for (let b = 0; b < 5; b++) g.fillRect(16 + b * 8, 22, 2, 44); g.fillRect(14, 43, 36, 2); g.fillStyle = 'rgba(0,0,0,.18)'; g.fillRect(12, 66, 40, 4);
  ge.fillStyle = 'hsl(40,85%,58%)'; ge.fillRect(14, 22, 36, 44);
  const res = { map: tex(c, null), emissiveMap: tex(e, null) }; cache.set('bay', res); return res; })();
/** Concrete for kerbs, poles, parapets. */
T.concrete = () => cache.get('conc') || (() => { const [c, g] = cvs(128, 128); speckle(g, 128, 128, '#b9b4aa', 1500, 40, 77); const t = tex(c, [1, 1]); cache.set('conc', t); return t; })();

/* 12 wax-print / kente-inspired fabric themes. Each: [bg, c1, c2, pattern] */
const FAB = [['#c0392b', '#f1c40f', '#1b1b1b', 'diamond'], ['#1f7a4d', '#f5e6a8', '#a04000', 'stripe'], ['#1f4e9c', '#ffd23f', '#ffffff', 'circle'], ['#e67e22', '#2c3e50', '#fdebd0', 'zigzag'],
  ['#7d3c98', '#f9e79f', '#1abc9c', 'diamond'], ['#16a085', '#f4d03f', '#7b241c', 'circle'], ['#f1c40f', '#c0392b', '#1b1b1b', 'stripe'], ['#2c3e50', '#e74c3c', '#f7dc6f', 'zigzag'],
  ['#d35400', '#fdf2e9', '#145a32', 'circle'], ['#117864', '#f8c471', '#ffffff', 'diamond'], ['#922b21', '#f9e79f', '#1a5276', 'stripe'], ['#5b2c6f', '#58d68d', '#f4d03f', 'zigzag']];
T.THEMES = FAB.length;
T.themeColor = (i) => FAB[((i % 12) + 12) % 12][0];
T.fabric = (i, rep = [3, 1]) => { i = ((i % 12) + 12) % 12; const k = 'fab' + i + rep; if (cache.has(k)) return cache.get(k);
  const [bg, c1, c2, pat] = FAB[i], [c, g] = cvs(128, 128); g.fillStyle = bg; g.fillRect(0, 0, 128, 128);
  if (pat === 'stripe') for (let x = 0; x < 128; x += 32) { g.fillStyle = c1; g.fillRect(x, 0, 12, 128); g.fillStyle = c2; g.fillRect(x + 16, 0, 5, 128); }
  else if (pat === 'diamond') for (let y = 0; y < 128; y += 64) for (let x = 0; x < 128; x += 64) { g.fillStyle = c1; g.beginPath(); g.moveTo(x + 32, y + 4); g.lineTo(x + 60, y + 32); g.lineTo(x + 32, y + 60); g.lineTo(x + 4, y + 32); g.fill(); g.fillStyle = c2; g.beginPath(); g.arc(x + 32, y + 32, 9, 0, 7); g.fill(); }
  else if (pat === 'circle') for (let y = 0; y < 128; y += 64) for (let x = 0; x < 128; x += 64) { g.strokeStyle = c1; g.lineWidth = 6; g.beginPath(); g.arc(x + 32, y + 32, 24, 0, 7); g.stroke(); g.fillStyle = c2; g.beginPath(); g.arc(x + 32, y + 32, 10, 0, 7); g.fill(); }
  else for (let y = 0; y < 128; y += 32) { g.strokeStyle = c1; g.lineWidth = 7; g.beginPath(); for (let x = 0; x <= 128; x += 16) g.lineTo(x, y + 12 + (x / 16 % 2 ? 12 : 0)); g.stroke(); g.fillStyle = c2; g.fillRect(0, y + 28, 128, 3); }
  const t = tex(c, rep); cache.set(k, t); return t; };

/* Canvas helpers for signs, banners, bubbles */
T.wrap = (g, text, maxW, maxLines) => { const words = String(text).split(/\s+/), lines = []; let cur = '';
  for (const w of words) { const t = cur ? cur + ' ' + w : w; if (g.measureText(t).width > maxW && cur) { lines.push(cur); cur = w; } else cur = t; }
  if (cur) lines.push(cur); if (lines.length > maxLines) { lines.length = maxLines; lines[maxLines - 1] = lines[maxLines - 1].replace(/.{0,2}$/, '…'); } return lines; };
T.roundRect = (g, x, y, w, h, r) => { g.beginPath(); g.moveTo(x + r, y); g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r); g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath(); };
/** Shop sign canvas texture: title + tagline over a fabric colour. */
T.sign = (title, tagline, theme, open = true) => { const [c, g] = cvs(512, 160);
  g.fillStyle = open ? T.themeColor(theme) : '#4b5563'; T.roundRect(g, 2, 2, 508, 156, 22); g.fill(); g.lineWidth = 6; g.strokeStyle = 'rgba(255,255,255,.85)'; g.stroke();
  g.fillStyle = '#fff'; g.textAlign = 'center'; g.shadowColor = 'rgba(0,0,0,.55)'; g.shadowBlur = 6;
  let fs = 54; g.font = `800 ${fs}px system-ui,sans-serif`; while (g.measureText(title).width > 470 && fs > 26) { fs -= 3; g.font = `800 ${fs}px system-ui,sans-serif`; }
  g.fillText(title, 256, tagline ? 78 : 96); if (tagline) { g.font = '600 28px system-ui,sans-serif'; g.fillStyle = '#fff8dc'; const l = T.wrap(g, tagline, 470, 1)[0]; g.fillText(l, 256, 128); }
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; return t; };
/** Billboard texture: either seller image (img element) with headline strip, or generated fabric poster. */
T.board = (b, img) => { const [c, g] = cvs(1024, 576);
  if (b && img) { g.drawImage(img, 0, 0, 1024, 576); }
  else if (b) { const t = T.fabric(b.theme || 0, [1, 1]); g.drawImage(t.image, 0, 0, 1024, 576); g.fillStyle = 'rgba(0,0,0,.28)'; g.fillRect(0, 0, 1024, 576); }
  else { const gr = g.createLinearGradient(0, 0, 1024, 576); gr.addColorStop(0, '#0f3d2a'); gr.addColorStop(1, '#14532d'); g.fillStyle = gr; g.fillRect(0, 0, 1024, 576);
    g.fillStyle = 'rgba(255,255,255,.06)'; for (let i = -576; i < 1024; i += 48) { g.beginPath(); g.moveTo(i, 576); g.lineTo(i + 576, 0); g.lineTo(i + 600, 0); g.lineTo(i + 24, 576); g.fill(); }
    g.fillStyle = '#facc15'; g.fillRect(0, 0, 1024, 16); g.fillRect(0, 560, 1024, 16);
    g.fillStyle = '#ffffff'; g.textAlign = 'center'; g.font = '900 112px system-ui,sans-serif'; g.fillText('ADVERTISE', 512, 210); g.fillText('HERE', 512, 320);
    g.fillStyle = '#facc15'; T.roundRect(g, 262, 372, 500, 84, 20); g.fill(); g.fillStyle = '#132a1d'; g.font = '800 44px system-ui,sans-serif'; g.fillText('Book this space', 512, 428);
    g.fillStyle = '#d1fae5'; g.font = '600 32px system-ui,sans-serif'; g.fillText('Sellers: Menu → My shop & ads', 512, 515); }
  if (b) { g.fillStyle = 'rgba(5,15,10,.78)'; g.fillRect(0, 396, 1024, 180); g.fillStyle = '#fff'; g.textAlign = 'left'; g.font = '800 58px system-ui'; let hl = b.headline, fs = 58; while (g.measureText(hl).width > 960 && fs > 30) { fs -= 4; g.font = `800 ${fs}px system-ui`; }
    g.fillText(hl, 32, 462); g.font = '34px system-ui'; g.fillStyle = '#c7f9d4'; const ln = T.wrap(g, b.body || ('By ' + String(b.seller_name || '').split(' ')[0]), 960, 2); ln.forEach((s, i) => g.fillText(s, 32, 512 + i * 40));
    g.fillStyle = '#22c55e'; T.roundRect(g, 790, 20, 214, 56, 14); g.fill(); g.fillStyle = '#04210f'; g.font = '800 30px system-ui'; g.textAlign = 'center'; g.fillText(b.product_id ? 'Shop now ›' : 'Visit ›', 897, 58); }
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; t.anisotropy = 4; return t; };
T.labelSprite = (text, sub, scale = 1, opts = {}) => {
  const [c, g] = cvs(512, 128); g.fillStyle = opts.bg || 'rgba(6,20,12,.82)'; T.roundRect(g, 4, 4, 504, 120, 20); g.fill();
  g.fillStyle = opts.fg || '#eaf5ee'; g.textAlign = 'center'; g.font = '700 40px system-ui,sans-serif'; g.fillText(text.length > 26 ? text.slice(0, 25) + '…' : text, 256, sub ? 56 : 78);
  if (sub) { g.fillStyle = '#9bb8a6'; g.font = '28px system-ui,sans-serif'; g.fillText(sub.length > 34 ? sub.slice(0, 33) + '…' : sub, 256, 100); }
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: t, depthTest: false, transparent: true, fog: false }));
  s.scale.set(4 * scale, 1 * scale, 1); s.renderOrder = 10; return s; };
T.bubble = (text) => { const [c, g] = cvs(512, 192); g.font = '600 34px system-ui,sans-serif'; const lines = T.wrap(g, text, 440, 3), h = 40 + lines.length * 42;
  g.fillStyle = 'rgba(255,255,255,.96)'; T.roundRect(g, 8, 8, 496, h, 26); g.fill(); g.beginPath(); g.moveTo(236, h + 6); g.lineTo(256, h + 30); g.lineTo(276, h + 6); g.fill();
  g.fillStyle = '#10261a'; g.textAlign = 'center'; lines.forEach((l, i) => g.fillText(l, 256, 56 + i * 42));
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: t, depthTest: false, transparent: true, fog: false }));
  s.scale.set(3.2, 1.2, 1); s.center.set(0.5, 0); s.renderOrder = 12; return s; };
T.emoji = (ch) => { const [c, g] = cvs(128, 128); g.font = '90px serif'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.fillText(ch, 64, 70);
  const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: new THREE.CanvasTexture(c), depthTest: false, transparent: true, fog: false })); s.scale.set(1.1, 1.1, 1); s.renderOrder = 12; return s; };
T.glow = () => cache.get('glow') || (() => { const [c, g] = cvs(64, 64), gr = g.createRadialGradient(32, 32, 0, 32, 32, 32); gr.addColorStop(0, 'rgba(255,220,150,1)'); gr.addColorStop(1, 'rgba(255,180,80,0)');
  g.fillStyle = gr; g.fillRect(0, 0, 64, 64); const t = new THREE.CanvasTexture(c); cache.set('glow', t); return t; })();
})();
