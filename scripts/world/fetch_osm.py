#!/usr/bin/env python3
"""Download real street layouts and market locations from OpenStreetMap for Farm World.
Run this ONCE on any computer with internet and Python 3 (no extra packages). It only reads public data.

  python3 scripts/world/fetch_osm.py https://iqpbox.com            # every city
  python3 scripts/world/fetch_osm.py https://iqpbox.com ibadan kano  # only these city slugs
  python3 scripts/world/fetch_osm.py https://iqpbox.com --priority    # the 37 state capitals + 10 largest African cities (v4)
  OSM_RADIUS=700 python3 scripts/world/fetch_osm.py ...              # smaller tiles (default 2000 m)
  python3 scripts/world/fetch_osm.py https://iqpbox.com --markets NG # also list every named market in each Nigerian state

Writes
  world/tiles/<city-slug>.json        roads, building footprints, water and parks within 2 km (OSM_RADIUS) of the city's main market
  world/tiles/index.json              the list of towns that have a tile (Farm World only asks for these)
  database/osm_markets.json           OSM market names + positions matched to Farm World markets (and, with --markets, all named
                                      markets per state). Import with:  php scripts/world/import_osm.php
Upload world/tiles/ and database/osm_markets.json to the same folders on the server, then run the import.

Data © OpenStreetMap contributors, available under the Open Database Licence (ODbL). Farm World shows that credit
whenever a city uses these tiles. Please keep it. Overpass API is a shared free service: the script waits between
requests; do not run it in a loop."""
import json, math, os, re, sys, time, unicodedata, urllib.parse, urllib.request, difflib

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
OVERPASS = os.environ.get('OVERPASS_URL', 'https://overpass-api.de/api/interpreter')   # if it refuses you, try https://maps.mail.ru/osm/tools/overpass/api/interpreter
RADIUS = int(os.environ.get('OSM_RADIUS', '2000'))   # metres around the main market (v4: 2 km; Farm World streams it in 200 m chunks)
UA = 'IQP-FarmWorld-tilebuilder/1.0 (+https://iqpbox.com)'

def get_json(url, data=None):
    req = urllib.request.Request(url, data=data, headers={'User-Agent': UA})
    with urllib.request.urlopen(req, timeout=180) as r: return json.loads(r.read().decode('utf-8'))

def overpass(q):
    for attempt in range(4):
        try: return get_json(OVERPASS, urllib.parse.urlencode({'data': q}).encode())
        except Exception as e:
            wait = 20 * (attempt + 1); print('   overpass busy (%s), retrying in %ds' % (e, wait)); time.sleep(wait)
    raise SystemExit('Overpass did not answer. Try later or set OVERPASS_URL to another public instance.')

def local(lat0, lng0):
    k = 111320.0; c = math.cos(math.radians(lat0))
    return lambda lat, lng: (round((lng - lng0) * k * c, 1), round((lat0 - lat) * k, 1))   # x east, z south (metres)

ROAD_W = {'motorway': 16, 'trunk': 14, 'primary': 12, 'secondary': 10, 'tertiary': 8, 'unclassified': 6.5, 'residential': 6, 'living_street': 5, 'service': 4.5}

def find_markets(lat, lng, names):
    q = '[out:json][timeout:60];nwr["amenity"="marketplace"](around:6000,%f,%f);out center tags;' % (lat, lng)
    res = overpass(q)['elements']; found = []
    for e in res:
        nm = (e.get('tags') or {}).get('name')
        if not nm: continue
        c = e.get('center') or {'lat': e.get('lat'), 'lon': e.get('lon')}
        found.append({'osm_id': e['id'], 'osm_type': e['type'], 'name': nm, 'lat': c['lat'], 'lng': c['lon']})
    matches = {}
    for n in names:
        a = core(n); scored = [(score(a, core(f['name'])), f) for f in found]
        if scored:
            sc, best = max(scored, key=lambda x: x[0])
            if sc >= 0.85: matches[n] = best
    return matches, found

# v11: compare names without the generic words. "Bodija Market" and "Oja Oba Market" used to score 0.6+ only because
# both end in "Market", which anchored tiles on the wrong market.
GENERIC = {'market', 'markets', 'marche', 'the', 'main', 'central', 'modern', 'ultra', 'international', 'new', 'old', 'big', 'general', 'daily'}
def core(s):
    s = unicodedata.normalize('NFD', s); s = ''.join(ch for ch in s if not unicodedata.combining(ch)).lower()
    return ' '.join(w for w in re.sub(r'[^a-z0-9 ]+', ' ', s).split() if w not in GENERIC)
def score(a, b):
    if not a or not b: return 0
    if a == b: return 1
    if len(a) >= 4 and len(b) >= 4 and (a in b or b in a): return 0.9
    return difflib.SequenceMatcher(None, a, b).ratio()

def tile(slug, lat, lng):
    q = ('[out:json][timeout:120];('
         'way["highway"~"^(motorway|trunk|primary|secondary|tertiary|unclassified|residential|living_street|service)$"](around:{r},{a},{b});'
         'way["building"](around:{r},{a},{b});'
         'way["natural"="water"](around:{r},{a},{b});way["landuse"="reservoir"](around:{r},{a},{b});'
         'way["leisure"="park"](around:{r},{a},{b});way["landuse"="grass"](around:{r},{a},{b});'
         ');out geom;').format(r=RADIUS, a=lat, b=lng)
    els = overpass(q)['elements']; P = local(lat, lng); out = {'source': '© OpenStreetMap contributors, ODbL', 'origin': [lat, lng], 'radius': RADIUS, 'roads': [], 'buildings': [], 'water': [], 'parks': []}
    for e in els:
        g = e.get('geometry'); t = e.get('tags') or {}
        if not g: continue
        pts = [list(P(p['lat'], p['lon'])) for p in g]
        if 'highway' in t: out['roads'].append({'k': t['highway'], 'w': ROAD_W.get(t['highway'], 6), 'n': t.get('name', '')[:40], 'p': pts})
        elif 'building' in t:
            if len(pts) < 4: continue   # a building outline too small to draw; it used to fall through and become a park
            lv = t.get('building:levels'); h = t.get('height')
            try: lv = max(1, min(30, int(float(lv)))) if lv else None
            except ValueError: lv = None
            try: h = float(str(h).replace('m', '')) if h else None
            except ValueError: h = None
            out['buildings'].append({'l': lv, 'h': h, 'p': pts[:-1]})
        elif t.get('natural') == 'water' or t.get('landuse') == 'reservoir': out['water'].append(pts)
        else: out['parks'].append(pts)
    return out

# v4 priority set: the 36 state capitals + Abuja, and the 10 largest African cities (matched by city name)
PRIORITY = ['Umuahia', 'Yola', 'Uyo', 'Awka', 'Bauchi', 'Yenagoa', 'Makurdi', 'Maiduguri', 'Calabar', 'Asaba', 'Abakaliki', 'Benin City',
            'Ado Ekiti', 'Enugu', 'Gombe', 'Owerri', 'Dutse', 'Kaduna', 'Kano', 'Katsina', 'Birnin Kebbi', 'Lokoja', 'Ilorin', 'Ikeja', 'Lafia',
            'Minna', 'Abeokuta', 'Akure', 'Osogbo', 'Ibadan', 'Jos', 'Port Harcourt', 'Sokoto', 'Jalingo', 'Damaturu', 'Gusau', 'Abuja',
            'Lagos', 'Kinshasa', 'Cairo', 'Luanda', 'Dar es Salaam', 'Johannesburg', 'Khartoum', 'Abidjan', 'Addis Ababa', 'Nairobi']

def write_index():
    d = os.path.join(ROOT, 'world', 'tiles')
    slugs = sorted(f[:-5] for f in os.listdir(d) if f.endswith('.json') and f != 'index.json')
    with open(os.path.join(d, 'index.json'), 'w') as fh: json.dump({'tiles': slugs, 'source': '© OpenStreetMap contributors, ODbL'}, fh)
    print('world/tiles/index.json lists %d towns' % len(slugs))

def main():
    if len(sys.argv) < 2: print(__doc__); sys.exit(1)
    site = sys.argv[1].rstrip('/'); args = sys.argv[2:]; states_cc = None
    if '--markets' in args: i = args.index('--markets'); states_cc = args[i + 1] if i + 1 < len(args) else 'NG'; args = args[:i] + args[i + 2:]
    cities = get_json(site + '/api/world.php?action=cities')['cities']
    if '--priority' in args:
        want = {n.lower() for n in PRIORITY}; args = [a for a in args if a != '--priority']
        cities = [c for c in cities if c['name'].lower() in want or c['slug'].replace('-', ' ') in want]
        print('Priority set: %d of %d towns found in this site' % (len(cities), len(PRIORITY)))
    if args: cities = [c for c in cities if c['slug'] in args]
    os.makedirs(os.path.join(ROOT, 'world', 'tiles'), exist_ok=True)
    report = {'source': '© OpenStreetMap contributors, ODbL', 'matched': [], 'state_markets': {}}
    for c in cities:
        print('•', c['name'], c['country'])
        city = get_json(site + '/api/world.php?action=city&slug=' + urllib.parse.quote(c['slug']))['city']
        names = [m['name'] for m in city['markets']]
        matches, _ = find_markets(float(c['lat']), float(c['lng']), names); time.sleep(5)
        for m in city['markets']:
            if m['name'] in matches: x = matches[m['name']]; report['matched'].append({'slug': m['slug'], 'osm_name': x['name'], 'osm_id': x['osm_id'], 'lat': x['lat'], 'lng': x['lng']})
        first = city['markets'][0]['name'] if city['markets'] else None
        lat, lng = (matches[first]['lat'], matches[first]['lng']) if first in matches else (float(c['lat']), float(c['lng']))
        t = tile(c['slug'], lat, lng); t['anchor'] = 'market:' + first if first in matches else 'city-centre'
        with open(os.path.join(ROOT, 'world', 'tiles', c['slug'] + '.json'), 'w') as fh: json.dump(t, fh, separators=(',', ':'))
        print('   %d roads, %d buildings, anchored on %s' % (len(t['roads']), len(t['buildings']), t['anchor'])); time.sleep(8)
    if states_cc:
        regions = get_json(site + '/api/world.php?action=regions&cc=' + states_cc)['states']
        for st in regions:
            print('• markets in', st['name'])
            q = '[out:json][timeout:120];area["ISO3166-2"="%s"]->.a;nwr["amenity"="marketplace"]["name"](area.a);out center tags;' % st['code']
            try: els = overpass(q)['elements']
            except SystemExit: continue
            report['state_markets'][st['code']] = [{'osm_id': e['id'], 'name': e['tags']['name'], 'lat': (e.get('center') or e)['lat'], 'lng': (e.get('center') or e)['lon']} for e in els if 'lat' in (e.get('center') or e)]
            print('   %d named markets' % len(report['state_markets'][st['code']])); time.sleep(8)
    with open(os.path.join(ROOT, 'database', 'osm_markets.json'), 'w') as fh: json.dump(report, fh, indent=1, ensure_ascii=False)
    write_index()
    print('Done. Upload world/tiles/ and database/osm_markets.json, then run: php scripts/world/import_osm.php')

if __name__ == '__main__': main()
