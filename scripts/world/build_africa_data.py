#!/usr/bin/env python3
"""Builds the Farm World Africa directory from Natural Earth (public domain) plus a curated market list.

Outputs
  database/world_africa.json      states/provinces of every African country, and the cities + markets to add
  world/geo/states/<CC>.json      simplified state/province outlines per country, for the Africa map

Inputs (download once; both public domain, https://github.com/nvkelso/natural-earth-vector/tree/master/geojson)
  ne_10m_admin_1_states_provinces.geojson
  ne_10m_populated_places_simple.geojson

Usage: python3 scripts/world/build_africa_data.py /path/to/natural-earth-dir

HONESTY: market names added here are flagged verified=false. They are well-known market names where we are confident,
otherwise a plain "<City> Main Market" placeholder. Admins confirm or rename each one in Admin -> Farm World before
it shows without the "name not yet verified" label. scripts/world/fetch_osm_markets.py can replace these with
OpenStreetMap market names and positions."""
import json, math, os, sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
NE = sys.argv[1] if len(sys.argv) > 1 else '/tmp/ne'
AFRICA = ['DZ','AO','BJ','BW','BF','BI','CV','CM','CF','TD','KM','CG','CD','DJ','EG','GQ','ER','SZ','ET','GA','GM','GH','GN','GW','CI','KE','LS','LR','LY','MG','MW','ML','MR','MU','MA','MZ','NA','NE','NG','RW','ST','SN','SC','SL','SO','ZA','SS','SD','TZ','TG','TN','UG','ZM','ZW']

# ── Nigeria: every state + FCT. (city, lat, lng) is filled from Natural Earth when the name matches, else the fallback here.
#    Markets: (name, kind, days, blurb). Names we are not sure of use "<City> Main Market".
NG = {
 'NG-AB': ('Aba', 5.1066, 7.3667, [('Ariaria International Market','open_market','Daily','Large trading market in Aba.')]),
 'NG-AD': ('Yola', 9.2035, 12.4954, [('Jimeta Modern Market','produce','Daily','Main market of Jimeta-Yola.')]),
 'NG-AK': ('Uyo', 5.0377, 7.9128, [('Akpan Andem Market','produce','Daily','Central market in Uyo.')]),
 'NG-AN': ('Onitsha', 6.1450, 6.7883, None),   # Onitsha already exists with its markets; add Awka below
 'NG-BA': ('Bauchi', 10.3158, 9.8442, [('Muda Lawal Market','produce','Daily','Central market in Bauchi.')]),
 'NG-BY': ('Yenagoa', 4.9267, 6.2676, [('Swali Market','produce','Daily','Main foodstuff market in Yenagoa.')]),
 'NG-BE': ('Makurdi', 7.7322, 8.5391, [('Wurukum Market','produce','Daily','Yam and grain market in Makurdi.')]),
 'NG-BO': ('Maiduguri', 11.8333, 13.1500, [('Monday Market','open_market','Daily','Main market in Maiduguri.')]),
 'NG-CR': ('Calabar', 4.9517, 8.3220, [('Watt Market','produce','Daily','Central market in Calabar.'), ('Marian Market','produce','Daily','Foodstuff market in Calabar.')]),
 'NG-DE': ('Asaba', 6.1983, 6.7333, [('Ogbeogonogo Market','produce','Daily','Main market in Asaba.')]),
 'NG-EB': ('Abakaliki', 6.3249, 8.1137, [('Abakaliki Rice Mill Market','grain','Daily','Rice processing and trading cluster.')]),
 'NG-ED': ('Benin City', 6.3350, 5.6037, [('Oba Market','open_market','Daily','Central market by the palace in Benin City.'), ('New Benin Market','produce','Daily','Foodstuff market in Benin City.')]),
 'NG-EK': ('Ado Ekiti', 7.6211, 5.2214, [('Oja Oba Ado-Ekiti','produce','Daily','Main market in Ado-Ekiti.')]),
 'NG-EN': ('Enugu', 6.4584, 7.5464, [('Ogbete Main Market','open_market','Daily','Central market in Enugu.')]),
 'NG-FC': ('Abuja', 9.0765, 7.3986, None),     # Abuja already exists
 'NG-GO': ('Gombe', 10.2897, 11.1673, [('Gombe Main Market','produce','Daily','Main market in Gombe.')]),
 'NG-IM': ('Owerri', 5.4836, 7.0333, [('Relief Market','produce','Daily','Large market in Owerri.'), ('Eke Ukwu Owerri','open_market','Daily','Traditional market in Owerri.')]),
 'NG-JI': ('Dutse', 11.7562, 9.3388, [('Dutse Main Market','produce','Daily','Main market in Dutse.'), ]),
 'NG-KD': ('Kaduna', 10.5222, 7.4383, [('Kaduna Central Market','open_market','Daily','Central market in Kaduna.')]),
 'NG-KN': ('Kano', 12.0000, 8.5167, None),     # Kano already exists; Dawanau added below
 'NG-KT': ('Katsina', 12.9908, 7.6018, [('Katsina Central Market','produce','Daily','Central market in Katsina.')]),
 'NG-KE': ('Birnin Kebbi', 12.4539, 4.1975, [('Birnin Kebbi Central Market','produce','Daily','Central market in Birnin Kebbi.')]),
 'NG-KO': ('Lokoja', 7.8023, 6.7333, [('Lokoja Main Market','produce','Daily','Main market in Lokoja.')]),
 'NG-KW': ('Ilorin', 8.4966, 4.5421, [('Ipata Market','produce','Daily','Foodstuff market in Ilorin.'), ('Oja Oba Ilorin','open_market','Daily','Traditional market in Ilorin.')]),
 'NG-LA': ('Lagos', 6.4531, 3.3958, None),     # Lagos already exists; Mile 12 added below
 'NG-NA': ('Lafia', 8.4939, 8.5153, [('Lafia Modern Market','produce','Daily','Main market in Lafia.')]),
 'NG-NI': ('Minna', 9.6139, 6.5569, [('Kure Ultra Modern Market','produce','Daily','Main market in Minna.')]),
 'NG-OG': ('Abeokuta', 7.1608, 3.3483, [('Kuto Market','produce','Daily','Market in Abeokuta.'), ('Lafenwa Market','produce','Daily','Market in Abeokuta.')]),
 'NG-ON': ('Akure', 7.2526, 5.1931, [('Oja Oba Akure','produce','Daily','Main market in Akure.')]),
 'NG-OS': ('Osogbo', 7.7710, 4.5560, [('Oja Oba Osogbo','produce','Daily','Main market in Osogbo.'), ('Igbonna Market','produce','Daily','Market in Osogbo.')]),
 'NG-OY': ('Ibadan', 7.3775, 3.9470, None),    # Ibadan already exists
 'NG-PL': ('Jos', 9.8965, 8.8583, [('Terminus Market','open_market','Daily','Central market in Jos.'), ('Farin Gada Market','produce','Daily','Vegetable market in Jos.')]),
 'NG-RI': ('Port Harcourt', 4.8156, 7.0498, [('Mile 1 Market','produce','Daily','Foodstuff market in Port Harcourt.'), ('Oil Mill Market','produce','Daily','Large market in Port Harcourt.')]),
 'NG-SO': ('Sokoto', 13.0622, 5.2339, [('Sokoto Central Market','produce','Daily','Central market in Sokoto.')]),
 'NG-TA': ('Jalingo', 8.8937, 11.3596, [('Jalingo Main Market','produce','Daily','Main market in Jalingo.')]),
 'NG-YO': ('Potiskum', 11.7128, 11.0780, [('Potiskum Cattle Market','livestock','Weekly','Major cattle market in Yobe State.')]),
 'NG-ZA': ('Gusau', 12.1628, 6.6614, [('Gusau Central Market','produce','Daily','Central market in Gusau.')]),
}
# extra markets for cities that already exist (added, never replacing)
EXTRA_EXISTING = {
 'lagos': [], 'kano': [],
 'onitsha': [], 'abuja': [('Dei-Dei Market','produce','Daily','Market on the outskirts of Abuja.')], 'ibadan': [],
}
NG_EXTRA_CITY = {'NG-AN': ('Awka', 6.2104, 7.0741, [('Eke Awka Market','produce','Daily','Main market in Awka.')])}

# ── Rest of Africa: capital + largest city per country (from Natural Earth); markets we are confident of, else "<City> Main Market".
KNOWN = {
 'Cotonou': 'Dantokpa Market', 'Ouagadougou': 'Rood Woko Market', 'Praia': 'Sucupira Market', 'Yaounde': 'Mokolo Market', 'Bangui': 'PK5 Market',
 "N'Djamena": 'Grand Marché', 'Moroni': 'Volo Volo Market', 'Brazzaville': 'Marché Total', 'Asmara': 'Medebar Market', 'Libreville': 'Mont-Bouët Market',
 'Banjul': 'Albert Market', 'Conakry': 'Madina Market', 'Bissau': 'Bandim Market', 'Mombasa': 'Kongowea Market', 'Monrovia': 'Waterside Market',
 'Antananarivo': 'Analakely Market', 'Bamako': 'Grand Marché', 'Port Louis': 'Central Market', 'Niamey': 'Grand Marché', 'Victoria': 'Sir Selwyn Selwyn-Clarke Market',
 'Freetown': 'Big Market', 'Mogadishu': 'Bakara Market', 'Juba': 'Konyo Konyo Market', 'Khartoum': 'Souq Omdurman', 'Omdurman': 'Souq Omdurman', 'Lome': 'Grand Marché (Assigamé)',
 'Pretoria': 'Tshwane Fresh Produce Market',
}
SKIP_CITIES = {'Ibadan','Lagos','Kano','Abuja','Onitsha','Accra','Kumasi','Nairobi','Kampala','Dar es Salaam','Addis Ababa','Kigali','Dakar','Abidjan','Douala','Kinshasa','Lusaka','Harare','Johannesburg','Cape Town','Maputo','Marrakesh','Marrakech','Cairo','Tunis'}

def slugify(s):
    import re, unicodedata
    s = unicodedata.normalize('NFKD', s).encode('ascii', 'ignore').decode()
    return re.sub(r'[^a-z0-9]+', '-', s.lower()).strip('-')

def zones():
    z = []
    for line in open('/usr/share/zoneinfo/zone.tab'):
        if line.startswith('#'): continue
        cc, coord, tz = line.split('\t')[:3]
        import re
        m = re.match(r'([+-]\d{4,6})([+-]\d{5,7})', coord)
        def dms(s, deg):
            sign = -1 if s[0] == '-' else 1; s = s[1:]
            d, mm = int(s[:deg]), int(s[deg:deg+2]); ss = int(s[deg+2:] or 0)
            return sign * (d + mm / 60 + ss / 3600)
        z.append((cc, dms(m.group(1), 2), dms(m.group(2), 3), tz.strip()))
    return z
ZONES = zones()
def tz_for(cc, lat, lng):
    c = [z for z in ZONES if z[0] == cc] or ZONES
    return min(c, key=lambda z: (z[1] - lat) ** 2 + (z[2] - lng) ** 2)[3]

def dp(pts, eps):
    if len(pts) < 4: return pts
    keep = [False] * len(pts); keep[0] = keep[-1] = True; stack = [(0, len(pts) - 1)]
    while stack:
        a, b = stack.pop(); ax, ay = pts[a]; bx, by = pts[b]; dx, dy = bx - ax, by - ay; L = math.hypot(dx, dy); best, bi = -1, -1
        for i in range(a + 1, b):
            px, py = pts[i]; d = abs(dy * px - dx * py + bx * ay - by * ax) / L if L > 1e-9 else math.hypot(px - ax, py - ay)   # closed ring: distance to the start
            if d > best: best, bi = d, i
        if best > eps: keep[bi] = True; stack += [(a, bi), (bi, b)]
    return [p for p, k in zip(pts, keep) if k]

def main():
    adm = json.load(open(os.path.join(NE, 'ne_10m_admin_1_states_provinces.geojson')))['features']
    pop = [f['properties'] for f in json.load(open(os.path.join(NE, 'ne_10m_populated_places_simple.geojson')))['features']]
    out = {'_note': 'Generated by scripts/world/build_africa_data.py from Natural Earth (public domain) + a curated market list. New market names are unverified until an admin confirms them.',
           'regions': {}, 'cities': [], 'extra_markets': EXTRA_EXISTING}
    os.makedirs(os.path.join(ROOT, 'world', 'geo', 'states'), exist_ok=True)
    country_names = {}
    for cc in AFRICA:
        feats = [f for f in adm if f['properties'].get('iso_a2') == cc]
        states, shapes = [], []
        for f in feats:
            p = f['properties']; name = p.get('name') or p.get('gn_name') or '?'; code = p.get('iso_3166_2') or (cc + '-' + slugify(name)[:6].upper())
            states.append({'code': code, 'name': name, 'type': p.get('type_en') or 'Region', 'lat': round(p.get('latitude') or 0, 4), 'lng': round(p.get('longitude') or 0, 4)})
            country_names[cc] = p.get('admin') or cc
            g = f['geometry']; polys = g['coordinates'] if g['type'] == 'MultiPolygon' else [g['coordinates']]
            eps = 0.01 if cc == 'NG' else 0.03
            rings = []
            for poly in polys:
                r = dp([(round(x, 3), round(y, 3)) for x, y in poly[0]], eps)
                if len(r) >= 4: rings.append([[x, y] for x, y in r])
            shapes.append({'c': code, 'n': name, 'p': rings})
        out['regions'][cc] = {'country': country_names.get(cc, cc), 'states': sorted(states, key=lambda s: s['name'])}
        with open(os.path.join(ROOT, 'world', 'geo', 'states', cc + '.json'), 'w') as fh: json.dump({'source': 'Natural Earth 1:10m admin-1 (public domain), simplified', 'cc': cc, 'states': shapes}, fh, separators=(',', ':'))

    def find_city(name, cc):
        n = name.lower().replace('-', ' ')
        c = [p for p in pop if p['iso_a2'] == cc and (p['name'].lower() == n or p['nameascii'].lower() == n or n in (p.get('namealt') or '').lower())]
        return max(c, key=lambda p: p['pop_max']) if c else None
    def state_of(cc, lat, lng):
        st = out['regions'].get(cc, {}).get('states', [])
        return min(st, key=lambda s: (s['lat'] - lat) ** 2 + (s['lng'] - lng) ** 2)['code'] if st else ''

    def add_city(name, cc, lat, lng, state, markets, sort):
        slug = slugify(name)
        out['cities'].append({'slug': slug, 'name': name, 'country': country_names.get(cc, cc), 'cc': cc, 'lat': round(lat, 4), 'lng': round(lng, 4), 'tz': tz_for(cc, lat, lng), 'sort': sort, 'state': state,
            'markets': [{'slug': slug + '-' + slugify(m[0])[:50], 'name': m[0], 'kind': m[1], 'days': m[2], 'blurb': m[3], 'verified': False} for m in markets], 'landmarks': []})

    sort = 100
    for code, (city, lat, lng, markets) in NG.items():
        if markets is None: continue
        p = find_city(city, 'NG'); lat, lng = (p['latitude'], p['longitude']) if p else (lat, lng)
        add_city(city, 'NG', lat, lng, code, markets, sort); sort += 1
    for code, (city, lat, lng, markets) in NG_EXTRA_CITY.items():
        p = find_city(city, 'NG'); lat, lng = (p['latitude'], p['longitude']) if p else (lat, lng); add_city(city, 'NG', lat, lng, code, markets, sort); sort += 1

    sort = 300
    for cc in AFRICA:
        if cc == 'NG': continue
        cand = [p for p in pop if p['iso_a2'] == cc]
        if not cand: continue
        cap = [p for p in cand if p['adm0cap'] == 1 or p['featurecla'] == 'Admin-0 capital']
        largest = max(cand, key=lambda p: p['pop_max'])
        picks = []
        for p in (cap[:1] + [largest]):
            if p['name'] in SKIP_CITIES or any(q['name'] == p['name'] for q in picks): continue
            picks.append(p)
        for p in picks:
            name = p['name']
            mk = KNOWN.get(name) or KNOWN.get(p['name'])
            markets = [(mk, 'open_market', 'Daily', 'Market in ' + name + '.')] if mk else [(name + ' Main Market', 'open_market', 'Daily', 'Main market area of ' + name + '.')]
            add_city(name, cc, p['latitude'], p['longitude'], state_of(cc, p['latitude'], p['longitude']), markets, sort); sort += 1
    # state of each city that already existed in database/world.json (nearest state centre; good enough for grouping)
    base = json.load(open(os.path.join(ROOT, 'database', 'world.json')))
    out['existing_states'] = {c['slug']: state_of(c['cc'], c['lat'], c['lng']) for c in base['cities']}
    out['existing_states']['ibadan'] = 'NG-OY'; out['existing_states']['lagos'] = 'NG-LA'; out['existing_states']['kano'] = 'NG-KN'; out['existing_states']['abuja'] = 'NG-FC'; out['existing_states']['onitsha'] = 'NG-AN'
    seen = set(); out['cities'] = [c for c in out['cities'] if not (c['slug'] in seen or seen.add(c['slug']))]
    with open(os.path.join(ROOT, 'database', 'world_africa.json'), 'w') as fh: json.dump(out, fh, indent=1, ensure_ascii=False)
    print(len(out['regions']), 'countries,', sum(len(r['states']) for r in out['regions'].values()), 'states/provinces,', len(out['cities']), 'cities,', sum(len(c['markets']) for c in out['cities']), 'markets')

if __name__ == '__main__': main()
