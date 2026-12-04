<?php
// Idempotent seeder for the Farm World: cities, markets, landmarks from database/world.json. Never touches stalls/chat.
//   php scripts/seed_world.php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/database.php';
$w = json_decode((string)file_get_contents(dirname(__DIR__) . '/database/world.json'), true);
if (!$w) { fwrite(STDERR, "Cannot read database/world.json\n"); exit(1); }
$db = DB::conn(); $db->beginTransaction(); $m = $l = 0;
try {
  foreach ($w['cities'] as $c) {
    $row = DB::fetch('SELECT id FROM world_cities WHERE slug=?', [$c['slug']]);
    $vals = [$c['name'], $c['country'], $c['cc'], $c['lat'], $c['lng'], $c['tz'], $c['sort']];
    if ($row) { $cid = (int)$row['id']; DB::run('UPDATE world_cities SET name=?,country=?,cc=?,lat=?,lng=?,tz=?,sort_order=?,active=1 WHERE id=?', array_merge($vals, [$cid])); }
    else $cid = (int)DB::insert('INSERT INTO world_cities(name,country,cc,lat,lng,tz,sort_order,slug) VALUES(?,?,?,?,?,?,?,?)', array_merge($vals, [$c['slug']]));
    foreach ($c['markets'] as $k) {
      DB::run('INSERT INTO world_markets(city_id,slug,name,kind,market_days,blurb) VALUES(?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE name=VALUES(name),kind=VALUES(kind),market_days=VALUES(market_days),blurb=VALUES(blurb),city_id=VALUES(city_id)',
              [$cid, $k['slug'], $k['name'], $k['kind'], $k['days'], $k['blurb']]); $m++;
    }
    foreach ($c['landmarks'] as $k) {
      DB::run('INSERT INTO world_landmarks(city_id,slug,name,kind) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE name=VALUES(name),kind=VALUES(kind),city_id=VALUES(city_id)',
              [$cid, $k['slug'], $k['name'], $k['kind']]); $l++;
    }
  }
  // v3: Africa directory (states/provinces of every country, one city per Nigerian state, capital + largest city elsewhere).
  $af = json_decode((string)@file_get_contents(dirname(__DIR__) . '/database/world_africa.json'), true);
  if ($af && DB::fetch("SHOW TABLES LIKE 'world_regions'")) {
    $r = 0;
    foreach ($af['regions'] as $cc => $reg) foreach ($reg['states'] as $st) {
      DB::run('INSERT INTO world_regions (cc,code,name,type,lat,lng) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE cc=VALUES(cc),name=VALUES(name),type=VALUES(type),lat=VALUES(lat),lng=VALUES(lng)', [$cc, $st['code'], $st['name'], $st['type'], $st['lat'], $st['lng']]); $r++;
    }
    foreach ($af['existing_states'] ?? [] as $slug => $code) DB::run('UPDATE world_cities SET region_code=? WHERE slug=? AND (region_code IS NULL OR region_code="")', [$code, $slug]);
    foreach ($af['cities'] as $c) {
      $row = DB::fetch('SELECT id FROM world_cities WHERE slug=?', [$c['slug']]);
      $vals = [$c['name'], $c['country'], $c['cc'], $c['lat'], $c['lng'], $c['tz'], $c['sort'], $c['state']];
      if ($row) { $cid = (int)$row['id']; DB::run('UPDATE world_cities SET name=?,country=?,cc=?,lat=?,lng=?,tz=?,sort_order=?,region_code=? WHERE id=?', array_merge($vals, [$cid])); }
      else $cid = (int)DB::insert('INSERT INTO world_cities(name,country,cc,lat,lng,tz,sort_order,region_code,slug) VALUES(?,?,?,?,?,?,?,?,?)', array_merge($vals, [$c['slug']]));
      foreach ($c['markets'] as $k) {
        // INSERT IGNORE: an admin's later rename/verification is never overwritten by a re-seed
        DB::run('INSERT IGNORE INTO world_markets(city_id,slug,name,kind,market_days,blurb,verified,source) VALUES(?,?,?,?,?,?,0,"curated-v3")', [$cid, $k['slug'], $k['name'], $k['kind'], $k['days'], $k['blurb']]); $m++;
      }
    }
    foreach ($af['extra_markets'] ?? [] as $slug => $list) { $c = DB::fetch('SELECT id FROM world_cities WHERE slug=?', [$slug]); if (!$c) continue;
      foreach ($list as $k) { DB::run('INSERT IGNORE INTO world_markets(city_id,slug,name,kind,market_days,blurb,verified,source) VALUES(?,?,?,?,?,?,0,"curated-v3")', [(int)$c['id'], $slug . '-' . strtolower(preg_replace('/[^a-z0-9]+/i', '-', $k[0])), $k[0], $k[1], $k[2], $k[3]]); $m++; } }
    echo $r . " states/provinces, " . count($af['cities']) . " directory cities.\n";
  }
  $db->commit();
  // Flagship stall for the company seller (a real account with real active products), if both exist. Never invents vendors.
  $seller = DB::fetch("SELECT id FROM users WHERE email=?", [strtolower(getenv('COMPANY_SELLER_EMAIL') ?: 'seller@iqpfarms.com')]);
  $mk = DB::fetch("SELECT id FROM world_markets WHERE slug='ibadan-bodija-market'");
  if ($seller && $mk && (int)(DB::fetch("SELECT COUNT(*) n FROM products WHERE seller_id=? AND status='active'", [$seller['id']])['n'] ?? 0) > 0) {
    DB::run("INSERT IGNORE INTO world_stalls(market_id,slot,seller_id,title) VALUES(?,?,?,?)", [$mk['id'], 0, $seller['id'], 'iQP Farms Flagship']);
  }
  echo count($w['cities']) . " cities, $m markets, $l landmarks seeded.\n";
  // v11: real market positions matched on OpenStreetMap (database/osm_markets.json), so a fresh install gets them too
  if (is_file(dirname(__DIR__) . '/database/osm_markets.json')) passthru(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/world/import_osm.php'));
} catch (Throwable $e) { $db->rollBack(); fwrite(STDERR, "World seed failed: " . $e->getMessage() . "\n"); exit(1); }
