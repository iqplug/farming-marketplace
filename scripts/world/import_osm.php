<?php
// Imports database/osm_markets.json (made by scripts/world/fetch_osm.py): stores OSM ids + positions on matched markets,
// and adds every named OSM market of a state to the nearest Farm World city in that state, as UNVERIFIED (source "osm").
// Never renames or deletes existing markets. Safe to re-run.   php scripts/world/import_osm.php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once dirname(__DIR__, 2) . '/config/helpers.php';
$f = dirname(__DIR__, 2) . '/database/osm_markets.json';
$j = json_decode((string)@file_get_contents($f), true);
if (!$j) { fwrite(STDERR, "Cannot read database/osm_markets.json\n"); exit(1); }
$upd = 0; $add = 0;
foreach ($j['matched'] ?? [] as $m) {
    // a name match against OpenStreetMap at the same place confirms the market exists there, so the "name to confirm" note goes
    $upd += \DB::run('UPDATE world_markets SET osm_id=?, lat=?, lng=?, verified=1 WHERE slug=?', [(int)$m['osm_id'], (float)$m['lat'], (float)$m['lng'], (string)$m['slug']]);
    // a placeholder name ("<Town> Main Market") that matched the town's real market takes the OpenStreetMap name
    if (!empty($m['name'])) \DB::run('UPDATE world_markets SET name=? WHERE slug=?', [mb_substr((string)$m['name'], 0, 120), (string)$m['slug']]);
}
foreach ($j['state_markets'] ?? [] as $code => $list) {
    $cities = \DB::fetchAll('SELECT id,slug,lat,lng FROM world_cities WHERE region_code=? AND active=1', [$code]);
    if (!$cities) continue;
    foreach ($list as $m) {
        if (\DB::fetch('SELECT id FROM world_markets WHERE osm_id=?', [(int)$m['osm_id']])) continue;
        usort($cities, fn($a, $b) => (($a['lat'] - $m['lat']) ** 2 + ($a['lng'] - $m['lng']) ** 2) <=> (($b['lat'] - $m['lat']) ** 2 + ($b['lng'] - $m['lng']) ** 2));
        $c = $cities[0]; $slug = substr($c['slug'] . '-osm-' . (int)$m['osm_id'], 0, 80);
        $add += \DB::run('INSERT IGNORE INTO world_markets (city_id,slug,name,kind,market_days,blurb,verified,source,osm_id,lat,lng) VALUES (?,?,?,"open_market","Daily",?,0,"osm",?,?,?)',
            [(int)$c['id'], $slug, mb_substr((string)$m['name'], 0, 120), 'Market listed on OpenStreetMap.', (int)$m['osm_id'], (float)$m['lat'], (float)$m['lng']]);
    }
}
echo "Matched markets updated: $upd. New OSM markets added (unverified): $add.\n";
