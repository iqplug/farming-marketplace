/* Farm World v15.5 — live real-world data. (1) Real names over real places: banks, churches, mosques, schools, shops and
   other named buildings from OpenStreetMap float above them as you pass (the nearest 14 within 140 m). (2) The weather is
   re-read every 10 minutes (Open-Meteo through our server): wind blows the rain and the clouds the real way, dust haze
   (harmattan) closes the view to the real visibility. (3) Menu → 📡 Live data lists every live source in the scene with
   its time, so nothing on screen is invented. */
(() => {
'use strict';
const FW = window.FW, S = FW.S, h = FW.h;
const L = (FW.live = { labels: new Map(), last: 0, wx: null, wxAt: 0 });
const ICON = (k = '', t = '') => {
  if (t === 'mosque') return '🕌'; if (t === 'church' || t === 'cathedral' || t === 'chapel') return '⛪';
  const m = { 'amenity:bank': '🏦', 'amenity:atm': '🏧', 'amenity:place_of_worship': '🛐', 'amenity:school': '🏫', 'amenity:university': '🎓', 'amenity:college': '🎓', 'amenity:hospital': '🏥',
    'amenity:clinic': '🏥', 'amenity:pharmacy': '💊', 'amenity:fuel': '⛽', 'amenity:restaurant': '🍲', 'amenity:fast_food': '🍲', 'amenity:cafe': '☕', 'amenity:bar': '🍺', 'amenity:police': '🚓',
    'amenity:marketplace': '🛒', 'amenity:bus_station': '🚌', 'amenity:post_office': '📮', 'tourism:hotel': '🏨', 'tourism:guest_house': '🏨', 'leisure:park': '🌳', 'leisure:stadium': '🏟' };
  if (m[k]) return m[k]; if (k.startsWith('shop:')) return '🏪'; if (k.startsWith('office:')) return '🏢'; if (t === 'school') return '🏫'; if (t === 'hospital') return '🏥'; return '📍';
};

/** Called by main.js when a city is built: clear the old labels. */
L.city = () => { for (const s of L.labels.values()) { s.parent && s.parent.remove(s); s.material.map.dispose(); s.material.dispose(); } L.labels.clear(); L.last = 0; };

function updateLabels(now) {
  if (now - L.last < 1500) return; L.last = now;
  const B = FW.build, W = B.world; if (!W) return;
  const all = [];
  for (const q of B.named || []) all.push({ key: 'b' + q.x.toFixed(1) + ',' + q.z.toFixed(1), x: q.x, z: q.z, y: q.y + 2.2, n: q.n, i: ICON(q.u, q.t) });
  for (const q of B.places || []) all.push({ key: 'p' + q.x.toFixed(1) + ',' + q.z.toFixed(1), x: q.x, z: q.z, y: 4.2, n: q.n, i: ICON(q.k) });
  const near = all.map((q) => [Math.hypot(q.x - S.me.x, q.z - S.me.z), q]).filter(([d]) => d < 140).sort((a, b) => a[0] - b[0]).slice(0, 14);
  const keep = new Set(near.map(([, q]) => q.key));
  for (const [k, s] of L.labels) if (!keep.has(k)) { s.parent && s.parent.remove(s); s.material.map.dispose(); s.material.dispose(); L.labels.delete(k); }
  for (const [, q] of near) { if (L.labels.has(q.key)) continue;
    const s = FW.tex.labelSprite(q.i + ' ' + q.n, null, 0.8, { bg: 'rgba(255,255,255,.86)', fg: '#16301f' }); s.position.set(q.x, q.y, q.z); s.userData.osm = q.n; W.add(s); L.labels.set(q.key, s); }
}

/* weather, re-read every 10 minutes while the city is open */
function refreshWeather(now) {
  const c = S.city; if (!c || S.dataSaver || now - L.wxAt < 600000) return; L.wxAt = now;
  fetch(FW.API + '?action=weather&city_id=' + c.id, { credentials: 'same-origin' }).then((r) => r.json()).then((j) => { if (S.city === c && j && j.weather) { FW.sky.setWeather(j.weather); L.wx = j.weather; } }).catch(() => {});
}
L.setWeather = (w) => { L.wx = w; L.wxAt = performance.now(); };

L.update = (now) => { updateLabels(now); refreshWeather(now); };

const dirName = (d) => ['north', 'north-east', 'east', 'south-east', 'south', 'south-west', 'west', 'north-west'][Math.round(((+d % 360) + 360) % 360 / 45) % 8];
const t = (iso) => { try { return new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }); } catch (_) { return '?'; } };
L.open = () => {
  const c = S.city || {}, sky = FW.sky, B = FW.build, hs = B.heightStats, w = L.wx, row = (k, v) => h('li', null, h('b', null, k + ': '), v);
  const hour = sky.hour != null ? String(Math.floor(sky.hour)).padStart(2, '0') + ':' + String(Math.floor((sky.hour % 1) * 60)).padStart(2, '0') : '?';
  FW.openSide(h('h3', null, '📡 Live data in ' + (c.name || 'this city')),
    h('p', { class: 'hint' }, 'Everything below is read from real sources now; nothing is made up. Where a value is worked out, it says so.'),
    h('h4', null, '🕒 Time and sun'),
    h('ul', null, row('Local time', hour), row('Sun', (sky.elev != null ? sky.elev.toFixed(1) + '° above the horizon' : '?') + ' (computed from the city\'s latitude, longitude and today\'s date)'),
      row('Daylight today', ((c.sun && c.sun.day_length_h) || '?') + ' hours')),
    h('h4', null, '🌦 Weather now'),
    w ? h('ul', null, row('Sky', { clear: 'clear', partly: 'partly cloudy', overcast: 'overcast', rain: 'rain', storm: 'thunderstorm', haze: 'haze or fog' }[w.kind] || w.kind),
      w.temp_c != null ? row('Temperature', Math.round(w.temp_c) + ' °C') : null, w.humidity != null ? row('Humidity', w.humidity + '%') : null,
      w.wind_kmh != null ? row('Wind', Math.round(w.wind_kmh) + ' km/h' + (w.wind_dir != null ? ' from the ' + dirName(w.wind_dir) : '')) : null,
      w.visibility_m != null ? row('Visibility', w.visibility_m >= 10000 ? Math.round(w.visibility_m / 1000) + ' km' : (w.visibility_m / 1000).toFixed(1) + ' km' + (w.visibility_m < 5000 ? ' (dusty haze: the view in Farm World closes in the same way)' : '')) : null,
      row('Cloud cover', (w.cloud ?? '?') + '%'), row('Source', 'Open-Meteo (open-meteo.com, CC BY 4.0), read ' + t(w.at) + ', re-read every 10 minutes'))
      : h('p', null, 'The weather service has not answered yet (or Data saver is on), so the sky shows clear weather.'),
    h('h4', null, '🏙 Streets and buildings'),
    hs ? h('ul', null, row('Outlines', (hs.measured + hs.estimated) + ' real building outlines from OpenStreetMap'),
      row('Heights', hs.measured + ' measured by mappers (storeys or metres), ' + hs.estimated + ' estimated from each building\'s type and size (most buildings in this area have no recorded height yet)'),
      row('Map detail', hs.detail ? 'types, roofs and names read from OpenStreetMap on ' + String(hs.at || '').slice(0, 10) + ' (refreshed every 30 days)' : 'basic outlines only; the detailed map is still being read'),
      row('Named places', String((B.named || []).length + (B.places || []).length)), row('Source', '© OpenStreetMap contributors, ODbL'))
      : h('p', null, 'This city uses the generated street layout (no OpenStreetMap map yet).'),
    h('h4', null, '🛒 Market and riders'),
    h('ul', null, row('People in this city now', String(1 + S.peers.size)),
      row('IQP Riders on the road now', String(FW.movers ? [...FW.movers.list.values()].filter((e) => e.d && (e.d.type === 'rider')).length : 0) + ' (their phones report where they are)'),
      row('Latest sales shown', String((c.sales || []).length) + ' real orders from this market'))
  );
};
const menu = document.getElementById('menu');
if (menu) menu.insertBefore(h('button', { id: 'bLive', role: 'menuitem', onclick: () => L.open() }, '📡 Live data'), menu.firstChild);
})();
