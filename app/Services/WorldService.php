<?php

namespace IqpBox\Services;

/** Farm World: shared 3D marketplace state (cities, markets, stalls, presence, chat, avatars). No gameplay. */
final class WorldService
{
    public const MAX_MARKETS = 100;
    public const VEHICLES = ['car', 'danfo', 'keke', 'okada', 'lorry'];
    /** Positions are metres from the main market; big OpenStreetMap towns open up to 1.2 km (world/js/main.js BOUND). */
    public const MAX_POS = 1200.0;
    public static function clampPos(float $v): float { return max(-self::MAX_POS, min(self::MAX_POS, $v)); }

    private const PRESENCE_TTL = 20;      // seconds a visitor counts as "online"
    private const SELLER_ROLES = ['farmer', 'wholesaler', 'seller', 'admin', 'superadmin'];
    private const MAX_STALLS_PER_SELLER = 5;
    public const BOARD_SLOTS = 4;                // billboards per market
    private const MAX_BOARDS_PER_SELLER = 3;
    private const MAX_BOARD_DAYS = 14;

    public static function localHour(string $tz): float
    {
        try {
            $d = new \DateTime('now', new \DateTimeZone($tz));
            return round((int)$d->format('G') + (int)$d->format('i') / 60, 2);
        } catch (\Throwable) {
            return 12.0;
        }
    }

    public static function utcOffset(string $tz): float
    {
        try { return round((new \DateTimeZone($tz))->getOffset(new \DateTime('now', new \DateTimeZone('UTC'))) / 3600, 2); }
        catch (\Throwable) { return 0.0; }
    }

    public function cities(): array
    {
        $ttl = self::PRESENCE_TTL;
        $rows = \DB::fetchAll(
            "SELECT c.id,c.slug,c.name,c.country,c.cc,c.lat,c.lng,c.tz,c.region_code,r.name AS region,
                (SELECT COUNT(*) FROM world_markets m WHERE m.city_id=c.id AND m.active=1 AND m.kind<>'grand') AS markets,
                (SELECT COUNT(*) FROM world_stalls s JOIN world_markets m2 ON m2.id=s.market_id WHERE m2.city_id=c.id) AS stalls,
                (SELECT COUNT(*) FROM world_presence p WHERE p.city_id=c.id AND p.updated_at > (NOW() - INTERVAL $ttl SECOND)) AS online
             FROM world_cities c LEFT JOIN world_regions r ON r.code=c.region_code WHERE c.active=1 ORDER BY c.country='Nigeria' DESC, c.country, c.sort_order, c.name"
        );
        foreach ($rows as &$r) { $r['local_hour'] = self::localHour($r['tz']); $r['utc_offset'] = self::utcOffset($r['tz']); }
        return $rows;
    }


    /** Seller insights: last 14 days of visits, private chats and offers per stall, plus ad results. */
    public function insights(array $user): array
    {
        $uid = (int)$user['id'];
        $rows = \DB::fetchAll('SELECT d.stall_id,d.day,d.visits,d.chats,d.offers,s.title FROM world_stall_daily d JOIN world_stalls s ON s.id=d.stall_id WHERE s.seller_id=? AND d.day >= CURDATE() - INTERVAL 13 DAY ORDER BY d.day', [$uid]);
        $sales = \DB::fetchAll("SELECT DATE(o.created_at) AS day, COUNT(DISTINCT o.id) AS orders, SUM(oi.subtotal) AS revenue FROM order_items oi JOIN orders o ON o.id=oi.order_id AND o.payment_status='paid'
            WHERE oi.seller_id=? AND o.created_at >= CURDATE() - INTERVAL 13 DAY GROUP BY DATE(o.created_at) ORDER BY day", [$uid]);
        return ['days' => $rows, 'sales' => $sales];
    }

    /** "Make an offer": a buyer request (RFQ) addressed to this stall's seller, plus a private message so they see it now. */
    public function makeOffer(array $user, int $productId, float $qty, float $price, string $note, int $stallId): array
    {
        $p = \DB::fetch("SELECT p.id,p.name,p.unit,p.price,p.seller_id,u.name AS seller FROM products p JOIN users u ON u.id=p.seller_id WHERE p.id=? AND p.status='active'", [$productId]);
        if (!$p) throw new \InvalidArgumentException('That product is not available.');
        if ((int)$p['seller_id'] === (int)$user['id']) throw new \InvalidArgumentException('This is your own product.');
        if ($qty <= 0 || $price <= 0) throw new \InvalidArgumentException('Enter a quantity and your price per ' . $p['unit'] . '.');
        $note = trim(mb_substr($note, 0, 300));
        $title = 'Offer: ' . $p['name'] . ' (' . rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.') . ' ' . $p['unit'] . ' at ₦' . number_format($price, 2) . ')';
        $id = (int)\DB::insert("INSERT INTO rfqs (buyer_id,title,description,target_price,quantity,unit,expires_at,status,created_at) VALUES (?,?,?,?,?,?,NOW() + INTERVAL 7 DAY,'open',NOW())",
            [(int)$user['id'], mb_substr($title, 0, 250), 'Offer made in Farm World to ' . $p['seller'] . ' for product #' . $p['id'] . ' (listed at ₦' . number_format((float)$p['price'], 2) . '/' . $p['unit'] . ').' . ($note ? "\n\n" . $note : ''), $price, max(1, (int)ceil($qty)), $p['unit']]);
        try { ChatService::sendDm($user, (int)$p['seller_id'], '💬 Offer: ' . rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.') . ' ' . $p['unit'] . ' of ' . $p['name'] . ' at ₦' . number_format($price, 2) . '/' . $p['unit'] . ($note ? '. ' . mb_substr($note, 0, 80) : ''), $stallId ?: null); } catch (\Throwable $e) {}
        if ($stallId) \DB::run('INSERT INTO world_stall_daily (stall_id,day,offers) VALUES (?,CURDATE(),1) ON DUPLICATE KEY UPDATE offers=offers+1', [$stallId]);
        if (function_exists('createNotification')) createNotification((int)$p['seller_id'], 'rfq', 'New offer on ' . $p['name'], $title . ' from ' . explode(' ', trim((string)$user['name']))[0] . '. Reply with a quote from your dashboard.', '/?tab=rfq');
        return ['rfq_id' => $id, 'message' => 'Offer sent to ' . explode(' ', trim((string)$p['seller']))[0] . '. They can accept with a quote; you will be notified.'];
    }

    /** Directory for the Africa map: states/provinces of a country with their Farm World cities and markets. */
    public function regions(string $cc): array
    {
        $cc = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $cc), 0, 2));
        $states = \DB::fetchAll('SELECT code,name,type,lat,lng FROM world_regions WHERE cc=? ORDER BY name', [$cc]);
        $cities = \DB::fetchAll('SELECT c.slug,c.name,c.region_code,c.lat,c.lng FROM world_cities c WHERE c.cc=? AND c.active=1 ORDER BY c.name', [$cc]);
        $mk = \DB::fetchAll("SELECT m.name,m.verified,c.slug FROM world_markets m JOIN world_cities c ON c.id=m.city_id WHERE c.cc=? AND m.active=1 AND m.kind<>'grand' ORDER BY m.name", [$cc]);
        foreach ($cities as &$c) $c['markets'] = array_values(array_map(fn($m) => ['name' => $m['name'], 'verified' => (int)$m['verified']], array_filter($mk, fn($m) => $m['slug'] === $c['slug'])));
        unset($c);
        return ['cc' => $cc, 'states' => $states, 'cities' => $cities];
    }

    /** Map search across every city, state/province and market in Africa. */
    public function directorySearch(string $q): array
    {
        $q = trim(mb_substr($q, 0, 40)); if (mb_strlen($q) < 2) return [];
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        return \DB::fetchAll("SELECT 'market' AS type, m.name, m.verified, c.slug, c.name AS city, c.country, r.name AS region FROM world_markets m JOIN world_cities c ON c.id=m.city_id AND c.active=1 LEFT JOIN world_regions r ON r.code=c.region_code WHERE m.active=1 AND m.kind<>'grand' AND m.name LIKE ?
            UNION ALL SELECT 'city', c.name, 1, c.slug, c.name, c.country, r.name FROM world_cities c LEFT JOIN world_regions r ON r.code=c.region_code WHERE c.active=1 AND (c.name LIKE ? OR r.name LIKE ? OR c.country LIKE ?)
            LIMIT 40", [$like, $like, $like, $like]);
    }

    public function city(string $slug): ?array
    {
        $c = \DB::fetch('SELECT c.id,c.slug,c.name,c.country,c.cc,c.lat,c.lng,c.tz,c.region_code,r.name AS region FROM world_cities c LEFT JOIN world_regions r ON r.code=c.region_code WHERE c.slug=? AND c.active=1', [$slug]);
        if (!$c) return null;
        $c['local_hour'] = self::localHour($c['tz']);
        $c['utc_offset'] = self::utcOffset($c['tz']);
        // v14 open world: every active market in the city (up to MAX_MARKETS). The first four form the IQP market square at
        // the centre: markets where sellers have stalls come first, then verified names. The rest stand on a street grid
        // north of the square and are built when a player comes near (world/js/build.js).
        $markets = \DB::fetchAll('SELECT m.id,m.slug,m.name,m.kind,m.market_days,m.blurb,m.slots,m.verified,m.source,m.osm_id,
                (SELECT COUNT(*) FROM world_stalls s WHERE s.market_id=m.id) AS claimed
            FROM world_markets m WHERE m.city_id=? AND m.active=1 AND m.kind<>\'grand\' ORDER BY claimed > 0 DESC, m.verified DESC, m.id LIMIT ' . self::MAX_MARKETS, [$c['id']]);
        foreach ($markets as $k => &$mm) { $mm['square'] = $k < 4 ? 1 : 0; $mm['claimed'] = (int)$mm['claimed']; } unset($mm);
        $ids = array_column($markets, 'id');
        $stalls = [];
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stalls = \DB::fetchAll(
                "SELECT s.id,s.market_id,s.slot,s.title,s.tagline,s.theme,s.seller_id,u.name AS seller_name,u.verified,
                        IF(s.banner_status='approved',s.banner_path,NULL) AS banner_path,
                        fp.name AS featured_name,fp.price AS featured_price,fp.unit AS featured_unit,
                        (SELECT COUNT(*) FROM products p WHERE p.seller_id=s.seller_id AND p.status='active') AS product_count
                 FROM world_stalls s JOIN users u ON u.id=s.seller_id AND u.status='active'
                 LEFT JOIN products fp ON fp.id=s.featured_product_id AND fp.seller_id=s.seller_id AND fp.status='active'
                 WHERE s.market_id IN ($in) ORDER BY s.market_id, s.slot", $ids);
            $boards = \DB::fetchAll(
                "SELECT b.id,b.market_id,b.slot,b.headline,b.body,b.theme,b.product_id,b.seller_id,
                        IF(b.image_status='approved',b.image_path,NULL) AS image_path,u.name AS seller_name
                 FROM world_billboards b JOIN users u ON u.id=b.seller_id AND u.status='active'
                 WHERE b.market_id IN ($in) AND b.status='live' AND b.ends_at > NOW() ORDER BY b.market_id, b.slot", $ids);
        }
        foreach ($markets as &$m) {
            $m['stalls'] = array_values(array_filter($stalls, fn($s) => (int)$s['market_id'] === (int)$m['id']));
            $m['boards'] = array_values(array_filter($boards ?? [], fn($b) => (int)$b['market_id'] === (int)$m['id']));
            $m['board_slots'] = self::BOARD_SLOTS;
        }
        $promo = AdService::liveForCity((int)$c['id']);
        foreach ($markets as &$m) foreach ($m['stalls'] as &$st) { $st['featured'] = isset($promo['featured'][(int)$st['id']]) ? $promo['featured'][(int)$st['id']] : 0; } unset($m, $st);
        $c['markets'] = $markets;
        // v15.18: the Grand Market, where sellers can also open a stall (same rules as the squares)
        try { $c['grand'] = $this->grandMarket($c); } catch (\Throwable $e) { error_log('grand market: ' . $e->getMessage()); $c['grand'] = null; }
        // v15.18: today's market prices for the boards at the market gates (checked prices only, no estimates)
        try {
            $c['prices'] = array_map(fn($r) => ['name' => $r['name'], 'price' => (float)$r['market_price'], 'unit' => $r['unit'], 'region' => $r['region'], 'source_date' => $r['source_date']],
                array_slice(PriceRecordService::latest(false), 0, 12));
        } catch (\Throwable $e) { error_log('world prices: ' . $e->getMessage()); $c['prices'] = []; }
        $c['landmarks'] = \DB::fetchAll('SELECT id,slug,name,kind,blurb FROM world_landmarks WHERE city_id=? ORDER BY id', [$c['id']]);
        $c['sun'] = self::sun((float)$c['lat'], (float)$c['lng']);
        $c['sales'] = $this->recentSales((int)$c['id'], 0);
        // v12: market days running now or within a week in this city
        try { $c['market_days'] = dbTableExists('market_days') ? MarketDayService::forCity((int)$c['id']) : []; } catch (\Throwable $e) { error_log('market days: ' . $e->getMessage()); $c['market_days'] = []; }
        // v12 Later: auctions and live sessions at this city's stalls
        try { $c['auctions'] = dbTableExists('auctions') ? AuctionService::forCity((int)$c['id']) : []; $c['live_stalls'] = dbTableExists('stall_live') ? LiveStallService::forCity((int)$c['id']) : []; }
        catch (\Throwable $e) { error_log('world live: ' . $e->getMessage()); $c['auctions'] = []; $c['live_stalls'] = []; }
        return $c;
    }

    /** How many stalls the city's Grand Market has: the same number world/js/build.js draws for the city's layout. */
    public static function grandSlots(int $cityId): int
    {
        return $cityId % 3 === 0 ? 1040 : 1092;   // four 60 m sheds a row (10 a side), else three 84 m or two 126 m (14 or 21 a side); 13 rows
    }

    /** The slot columns hold numbers past 127 only after migration 051; until then Grand Market stalls stay closed. */
    public static function grandReady(): bool
    {
        static $ok = null;
        if ($ok === null) {
            try {
                $t = \DB::fetch("SELECT DATA_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='world_stalls' AND COLUMN_NAME='slot'");
                $ok = $t && strtolower((string)$t['t']) !== 'tinyint';
            } catch (\Throwable $e) { $ok = false; }
        }
        return $ok;
    }

    /** The city's Grand Market (created the first time it is needed) with its claimed stalls and each seller's newest four products. */
    public function grandMarket(array $c): ?array
    {
        if (!self::grandReady()) return null;
        $slug = mb_substr($c['slug'] . '-grand-market', 0, 80);
        $slots = self::grandSlots((int)$c['id']);
        $g = \DB::fetch('SELECT id,name,slots FROM world_markets WHERE slug=?', [$slug]);
        if (!$g) {
            try {
                \DB::insert("INSERT INTO world_markets (city_id,slug,name,kind,market_days,blurb,slots,active,verified,source) VALUES (?,?,?,'grand','Daily',?,?,1,1,'iqp')",
                    [(int)$c['id'], $slug, mb_substr($c['name'] . ' Grand Market', 0, 120), 'IQP Farm World covered market: sellers can open a stall here.', $slots]);
            } catch (\PDOException $e) { if ((int)($e->errorInfo[1] ?? 0) !== 1062) throw $e; }   // another request made it first
            $g = \DB::fetch('SELECT id,name,slots FROM world_markets WHERE slug=?', [$slug]);
        } elseif ((int)$g['slots'] !== $slots) {
            \DB::run('UPDATE world_markets SET slots=? WHERE id=?', [$slots, $g['id']]);
        }
        $stalls = \DB::fetchAll(
            "SELECT s.id,s.market_id,s.slot,s.title,s.tagline,s.theme,s.seller_id,u.name AS seller_name,u.verified,
                    fp.name AS featured_name,fp.price AS featured_price,fp.unit AS featured_unit
             FROM world_stalls s JOIN users u ON u.id=s.seller_id AND u.status='active'
             LEFT JOIN products fp ON fp.id=s.featured_product_id AND fp.seller_id=s.seller_id AND fp.status='active'
             WHERE s.market_id=? AND s.slot < ? ORDER BY s.slot", [$g['id'], $slots]);
        if ($stalls) {
            $sellers = array_values(array_unique(array_map(fn($s) => (int)$s['seller_id'], $stalls)));
            $in = implode(',', array_fill(0, count($sellers), '?'));
            $rows = \DB::fetchAll("SELECT id,seller_id,name,price,unit,image_path FROM products WHERE status='active' AND seller_id IN ($in) ORDER BY seller_id, id DESC", $sellers);
            $by = [];
            foreach ($rows as $r) { $k = (int)$r['seller_id']; if (count($by[$k] ?? []) < 4) $by[$k][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'price' => (float)$r['price'], 'unit' => $r['unit'], 'image_path' => $r['image_path']]; }
            $promo = AdService::liveForCity((int)$c['id']);
            foreach ($stalls as &$s) {
                $s['products'] = $by[(int)$s['seller_id']] ?? [];
                $s['product_count'] = count($s['products']);
                $s['featured'] = $promo['featured'][(int)$s['id']] ?? 0;
            }
            unset($s);
        }
        return ['id' => (int)$g['id'], 'name' => $g['name'], 'slots' => $slots, 'stalls' => $stalls];
    }

    public function stall(int $id): ?array
    {
        $s = \DB::fetch(
            "SELECT s.id,s.market_id,s.slot,s.title,s.tagline,s.theme,s.seller_id,s.featured_product_id,s.visits,
                    s.banner_status,IF(s.banner_status='approved',s.banner_path,NULL) AS banner_path,u.name AS seller_name,u.verified
             FROM world_stalls s JOIN users u ON u.id=s.seller_id AND u.status='active' WHERE s.id=?", [$id]);
        if (!$s) return null;
        $s['products'] = \DB::fetchAll(
            "SELECT id,name,price,unit,moq,stock,origin,image_path FROM products
             WHERE seller_id=? AND status='active' ORDER BY id DESC LIMIT 60", [$s['seller_id']]);
        return $s;
    }

    /** One round trip per second per client: upsert my position, return nearby people + new chat. */
    public function sync(string $pkey, ?int $userId, string $name, array $av, int $cityId, float $x, float $z, float $ry, int $sinceChat, int $emote = 0, int $mv = 0, int $sinceSale = 0, int $sinceDm = 0, string $veh = '', float $spd = 0): array
    {
        $x = self::clampPos($x); $z = self::clampPos($z);
        $veh = in_array($veh, self::VEHICLES, true) ? $veh : null;            // driving: car, danfo, keke, okada, lorry
        $spd = $veh ? max(-3, min(12, $spd)) : 0;                               // m/s; 40 km/h is the top speed
        \DB::run(
            'INSERT INTO world_presence(pkey,user_id,name,city_id,x,z,ry,skin,outfit,hat,mv,emote,emote_at,veh,spd) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,IF(?>0,NOW(),NULL),?,?)
             ON DUPLICATE KEY UPDATE user_id=VALUES(user_id),name=VALUES(name),city_id=VALUES(city_id),x=VALUES(x),z=VALUES(z),ry=VALUES(ry),
               skin=VALUES(skin),outfit=VALUES(outfit),hat=VALUES(hat),mv=VALUES(mv),veh=VALUES(veh),spd=VALUES(spd),
               emote=IF(VALUES(emote)>0,VALUES(emote),emote),emote_at=IF(VALUES(emote)>0,NOW(),emote_at),updated_at=NOW()',
            [$pkey, $userId, $name, $cityId, $x, $z, $ry, $av['skin'], $av['outfit'], $av['hat'], $mv ? 1 : 0, max(0, min(6, $emote)), max(0, min(6, $emote)), $veh, $spd]);
        if (mt_rand(1, 60) === 1) {
            \DB::run('DELETE FROM world_presence WHERE updated_at < (NOW() - INTERVAL 5 MINUTE)');
        }
        if (mt_rand(1, 40) === 1) ChatService::purge();   // ephemeral chat: quiet conversations disappear
        $peers = \DB::fetchAll(
            'SELECT pkey AS id,user_id,name,x,z,ry,skin,outfit,hat,mv,veh,spd,IF(emote_at > (NOW() - INTERVAL 4 SECOND),emote,0) AS emote FROM world_presence
             WHERE city_id=? AND pkey<>? AND updated_at > (NOW() - INTERVAL 15 SECOND) ORDER BY updated_at DESC LIMIT 80', [$cityId, $pkey]);
        $online = (int)(\DB::fetch('SELECT COUNT(*) n FROM world_presence WHERE city_id=? AND updated_at > (NOW() - INTERVAL ' . self::PRESENCE_TTL . ' SECOND)', [$cityId])['n'] ?? 0);
        $keep = ChatService::keepMinutes();
        if ($sinceChat > 0) {
            $chat = \DB::fetchAll('SELECT id,market_id,user_id,name,body,UNIX_TIMESTAMP(created_at) AS ts FROM world_chat WHERE city_id=? AND id>? ORDER BY id LIMIT 50', [$cityId, $sinceChat]);
        } else { // on arrival: only conversations that are still going
            $chat = array_reverse(\DB::fetchAll("SELECT id,market_id,user_id,name,body,UNIX_TIMESTAMP(created_at) AS ts FROM world_chat WHERE city_id=? AND created_at > NOW() - INTERVAL $keep MINUTE ORDER BY id DESC LIMIT 30", [$cityId]));
        }
        if ($userId) { $bl = ChatService::blockedIds($userId); if ($bl) $chat = array_values(array_filter($chat, fn($c) => !in_array((int)$c['user_id'], $bl, true))); }
        $last = (int)(\DB::fetch('SELECT COALESCE(MAX(id),0) n FROM world_chat WHERE city_id=?', [$cityId])['n'] ?? 0);
        $sales = $this->recentSales($cityId, $sinceSale);
        // sellers who are in the world right now and have a stall in this city ("live now" at their stall)
        $live = array_map('intval', array_column(\DB::fetchAll('SELECT DISTINCT s.id FROM world_presence p JOIN world_stalls s ON s.seller_id=p.user_id JOIN world_markets m ON m.id=s.market_id AND m.city_id=?
            WHERE p.user_id IS NOT NULL AND p.updated_at > (NOW() - INTERVAL ' . self::PRESENCE_TTL . ' SECOND)', [$cityId]), 'id'));
        $out = ['peers' => $peers, 'chat' => $chat, 'online' => $online, 'last_id' => $last, 'sales' => $sales, 'live_stalls' => $live];
        if ($userId) $out['dms'] = ChatService::dmsFor($userId, $sinceDm);
        return $out;
    }

    public function sendChat(array $user, string $name, int $cityId, ?int $marketId, string $body): array
    {
        $body = ChatService::prepare($user, $body);
        if (!\DB::fetch('SELECT 1 x FROM world_cities WHERE id=? AND active=1', [$cityId])) throw new \InvalidArgumentException('Unknown city.');
        if ($marketId !== null && !\DB::fetch('SELECT 1 x FROM world_markets WHERE id=? AND city_id=?', [$marketId, $cityId])) $marketId = null;
        $id = (int)\DB::insert('INSERT INTO world_chat(city_id,market_id,user_id,name,body) VALUES(?,?,?,?,?)', [$cityId, $marketId, (int)$user['id'], $name, $body]);
        RealtimeService::publish($cityId, ['t' => 'chat', 'id' => $id, 'market_id' => $marketId, 'user_id' => (int)$user['id'], 'name' => $name, 'body' => $body, 'ts' => time()]);
        return ['id' => $id, 'body' => $body];
    }

    public function avatar(?int $userId): array
    {
        $a = $userId ? \DB::fetch('SELECT skin,outfit,hat FROM world_avatars WHERE user_id=?', [$userId]) : null;
        return $a ? array_map('intval', $a) : ['skin' => 0, 'outfit' => 0, 'hat' => 0];
    }

    public function saveAvatar(int $userId, int $skin, int $outfit, int $hat): array
    {
        // hat: 0-3 headwear as before; +4 = man, +8 = woman (v14.9). 0-3 keep the body the outfit gave them.
        if ($skin < 0 || $skin > 5 || $outfit < 0 || $outfit > 7 || $hat < 0 || $hat > 11) throw new \InvalidArgumentException('Invalid avatar option.');
        \DB::run('INSERT INTO world_avatars(user_id,skin,outfit,hat) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE skin=VALUES(skin),outfit=VALUES(outfit),hat=VALUES(hat)', [$userId, $skin, $outfit, $hat]);
        return ['skin' => $skin, 'outfit' => $outfit, 'hat' => $hat];
    }

    public function claimStall(array $user, int $marketId, int $slot, string $title): array
    {
        if (!in_array((string)($user['role'] ?? ''), self::SELLER_ROLES, true)) throw new \InvalidArgumentException('Only registered sellers can open a stall.');
        $m = \DB::fetch('SELECT id,slots,kind FROM world_markets WHERE id=? AND active=1', [$marketId]);
        if (!$m) throw new \InvalidArgumentException('Unknown market.');
        if ($m['kind'] === 'grand' && !self::grandReady()) throw new \InvalidArgumentException('Grand Market stalls open after the next update.');
        if ($slot < 0 || $slot >= (int)$m['slots']) throw new \InvalidArgumentException('Invalid stall slot.');
        $uid = (int)$user['id'];
        $has = (int)(\DB::fetch("SELECT COUNT(*) n FROM products WHERE seller_id=? AND status='active'", [$uid])['n'] ?? 0);
        if ($has < 1) throw new \InvalidArgumentException('List at least one active product before opening a stall.');
        if ((int)(\DB::fetch('SELECT COUNT(*) n FROM world_stalls WHERE seller_id=?', [$uid])['n'] ?? 0) >= self::MAX_STALLS_PER_SELLER) throw new \InvalidArgumentException('Stall limit reached.');
        $title = trim(preg_replace('/\s+/u', ' ', strip_tags($title)) ?? '');
        $title = mb_substr($title !== '' ? $title : (explode(' ', trim((string)$user['name']))[0] . "'s stall"), 0, 60);
        try {
            $id = (int)\DB::insert('INSERT INTO world_stalls(market_id,slot,seller_id,title) VALUES(?,?,?,?)', [$marketId, $slot, $uid, $title]);
        } catch (\PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) throw new \InvalidArgumentException('That stall is taken, or you already have a stall in this market.');
            throw $e;
        }
        return ['id' => $id, 'market_id' => $marketId, 'slot' => $slot, 'title' => $title];
    }

    public function releaseStall(array $user, int $stallId): void
    {
        $isAdmin = \IqpBox\Security\Permission::canFor($user, 'admin.access');
        $n = $isAdmin
            ? \DB::run('DELETE FROM world_stalls WHERE id=?', [$stallId])
            : \DB::run('DELETE FROM world_stalls WHERE id=? AND seller_id=?', [$stallId, (int)$user['id']]);
        if ($n !== 1) throw new \InvalidArgumentException('Stall not found.');
    }

    /* ───────────── real activity: paid order lines at stalls in this city (buyers are never named) ───────────── */
    public function recentSales(int $cityId, int $sinceId): array
    {
        try {
            return \DB::fetchAll(
                "SELECT oi.id,oi.product_name,oi.qty,oi.unit,st.title AS stall,m.name AS market,UNIX_TIMESTAMP(o.created_at) AS ts
                 FROM order_items oi
                 JOIN orders o ON o.id=oi.order_id AND o.payment_status='paid'
                 JOIN world_stalls st ON st.seller_id=oi.seller_id
                 JOIN world_markets m ON m.id=st.market_id AND m.city_id=?
                 WHERE oi.id>? AND o.created_at > (NOW() - INTERVAL 2 DAY)
                 GROUP BY oi.id ORDER BY oi.id DESC LIMIT " . ($sinceId > 0 ? 10 : 8), [$cityId, $sinceId]);
        } catch (\Throwable) {
            return [];
        }
    }

    /** Find a product among stalls in a city: cheapest first. Used by the in-world search + navigation. */
    public function search(int $cityId, string $q): array
    {
        $q = trim(mb_substr($q, 0, 40));
        if (mb_strlen($q) < 2) return [];
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
        $rows = \DB::fetchAll(
            "SELECT p.id AS product_id,p.name,p.price,p.unit,p.moq,p.image_path,st.id AS stall_id,st.title AS stall,st.market_id,st.slot,m.name AS market
             FROM products p
             JOIN world_stalls st ON st.seller_id=p.seller_id
             JOIN world_markets m ON m.id=st.market_id AND m.city_id=? AND m.active=1
             WHERE p.status='active' AND p.name LIKE ? ORDER BY p.price ASC LIMIT 25", [$cityId, $like]);
        // Sponsored products that match the search go first, always labelled. Never inserted when they do not match.
        $sp = AdService::liveForCity($cityId)['sponsored']; $shown = [];
        foreach ($rows as &$r) { $pid = (int)$r['product_id']; $r['sponsored'] = isset($sp[$pid]) ? $sp[$pid] : 0; if ($r['sponsored'] && !isset($shown[$r['sponsored']])) $shown[$r['sponsored']] = $r['sponsored']; } unset($r);
        usort($rows, fn($a, $b) => ($b['sponsored'] ? 1 : 0) <=> ($a['sponsored'] ? 1 : 0));
        if ($shown) AdService::countPromo('impressions', array_values($shown));
        return $rows;
    }

    /** Solar position helper: day length and noon elevation for the city (client computes the live sun from this + lat/lng). */
    public static function sun(float $lat, float $lng): array
    {
        $doy = (int)gmdate('z') + 1;
        $decl = 23.44 * sin(deg2rad(360 / 365 * ($doy - 81)));
        $cosH = -tan(deg2rad($lat)) * tan(deg2rad($decl));
        $day = $cosH <= -1 ? 24.0 : ($cosH >= 1 ? 0.0 : round(2 * rad2deg(acos($cosH)) / 15, 2));
        return ['declination' => round($decl, 2), 'day_length_h' => $day];
    }

    /* ───────────── seller shop customisation ───────────── */
    private function ownStall(array $user, int $stallId): array
    {
        $isAdmin = \IqpBox\Security\Permission::canFor($user, 'admin.access');
        $s = $isAdmin
            ? \DB::fetch('SELECT * FROM world_stalls WHERE id=?', [$stallId])
            : \DB::fetch('SELECT * FROM world_stalls WHERE id=? AND seller_id=?', [$stallId, (int)$user['id']]);
        if (!$s) throw new \InvalidArgumentException('Stall not found.');
        return $s;
    }

    private static function cleanText(string $t, int $max): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', strip_tags($t)) ?? '');
        return mb_substr($t, 0, $max);
    }

    public function updateStall(array $user, int $stallId, string $title, string $tagline, int $theme, ?int $featuredId): array
    {
        $s = $this->ownStall($user, $stallId);
        $title = self::cleanText($title, 60);
        if ($title === '') throw new \InvalidArgumentException('Give your shop a name.');
        $theme = max(0, min(11, $theme));
        if ($featuredId) {
            if (!\DB::fetch("SELECT 1 x FROM products WHERE id=? AND seller_id=? AND status='active'", [$featuredId, (int)$s['seller_id']])) throw new \InvalidArgumentException('Pick one of your active products to feature.');
        } else { $featuredId = null; }
        \DB::run('UPDATE world_stalls SET title=?,tagline=?,theme=?,featured_product_id=? WHERE id=?', [$title, self::cleanText($tagline, 100) ?: null, $theme, $featuredId, $stallId]);
        return ['id' => $stallId, 'title' => $title, 'tagline' => self::cleanText($tagline, 100), 'theme' => $theme, 'featured_product_id' => $featuredId];
    }

    /** Validate + re-encode an uploaded image (strips metadata, kills polyglots). Returns site-relative path. */
    public static function saveImage(array $file, int $maxW, int $maxH, string $prefix): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '') && !defined('WORLD_TEST_UPLOADS')) throw new \InvalidArgumentException('Upload failed. Try a smaller image.');
        if (($file['size'] ?? 0) > 4 * 1024 * 1024) throw new \InvalidArgumentException('Image is larger than 4 MB.');
        if (!function_exists('imagecreatetruecolor')) throw new \InvalidArgumentException('Image uploads are not available on this server.');
        $info = @getimagesize($file['tmp_name']);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) throw new \InvalidArgumentException('Use a JPG, PNG or WebP image.');
        if ($info[0] < 200 || $info[1] < 60 || $info[0] > 8000 || $info[1] > 8000) throw new \InvalidArgumentException('Image dimensions are not suitable.');
        $src = match ($info[2]) { IMAGETYPE_JPEG => @imagecreatefromjpeg($file['tmp_name']), IMAGETYPE_PNG => @imagecreatefrompng($file['tmp_name']), default => @imagecreatefromwebp($file['tmp_name']) };
        if (!$src) throw new \InvalidArgumentException('Could not read that image.');
        // cover-crop to the target aspect ratio, then scale down
        $ar = $maxW / $maxH; $sw = $info[0]; $sh = $info[1]; $cx = 0; $cy = 0;
        if ($sw / $sh > $ar) { $nw = (int)round($sh * $ar); $cx = (int)(($sw - $nw) / 2); $sw = $nw; } else { $nh = (int)round($sw / $ar); $cy = (int)(($sh - $nh) / 2); $sh = $nh; }
        $tw = min($maxW, $sw); $th = (int)round($tw / $ar);
        $dst = imagecreatetruecolor($tw, $th);
        imagecopyresampled($dst, $src, 0, 0, $cx, $cy, $tw, $th, $sw, $sh);
        $dir = dirname(__DIR__, 2) . '/uploads/world';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) throw new \InvalidArgumentException('Upload folder is not writable.');
        if (!is_writable($dir)) throw new \InvalidArgumentException('Upload folder is not writable. Set uploads/world to 755 (or 775) for your PHP user.');
        $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.jpg';
        if (!@imagejpeg($dst, $dir . '/' . $name, 82)) throw new \InvalidArgumentException('Could not save the image.');
        return 'uploads/world/' . $name;
    }

    public function setBanner(array $user, int $stallId, array $file): array
    {
        $s = $this->ownStall($user, $stallId);
        $path = self::saveImage($file, 1200, 400, 'banner');
        if (!empty($s['banner_path'])) @unlink(dirname(__DIR__, 2) . '/' . $s['banner_path']);
        $isAdmin = \IqpBox\Security\Permission::canFor($user, 'admin.access');
        $status = $isAdmin ? 'approved' : 'pending';
        \DB::run('UPDATE world_stalls SET banner_path=?,banner_status=? WHERE id=?', [$path, $status, $stallId]);
        return ['banner_path' => $path, 'banner_status' => $status];
    }

    public function clearBanner(array $user, int $stallId): void
    {
        $s = $this->ownStall($user, $stallId);
        if (!empty($s['banner_path'])) @unlink(dirname(__DIR__, 2) . '/' . $s['banner_path']);
        \DB::run("UPDATE world_stalls SET banner_path=NULL,banner_status='none' WHERE id=?", [$stallId]);
    }

    public function noteVisit(int $stallId): void { \DB::run('UPDATE world_stalls SET visits=visits+1 WHERE id=?', [$stallId]); \DB::run('INSERT INTO world_stall_daily (stall_id,day,visits) VALUES (?,CURDATE(),1) ON DUPLICATE KEY UPDATE visits=visits+1', [$stallId]); }

    /* ───────────── billboards (ad space) ───────────── */
    public function myShop(array $user): array
    {
        $uid = (int)$user['id'];
        $stalls = \DB::fetchAll(
            "SELECT s.id,s.market_id,s.slot,s.title,s.tagline,s.theme,s.featured_product_id,s.visits,s.banner_path,s.banner_status,m.name AS market,c.name AS city
             FROM world_stalls s JOIN world_markets m ON m.id=s.market_id JOIN world_cities c ON c.id=m.city_id WHERE s.seller_id=? ORDER BY s.id", [$uid]);
        $boards = \DB::fetchAll(
            "SELECT b.id,b.market_id,b.slot,b.headline,b.body,b.image_path,b.image_status,b.product_id,b.theme,b.status,b.ends_at,b.impressions,b.clicks,b.price_total,b.pay_status,b.hold_until,b.days,m.name AS market
             FROM world_billboards b JOIN world_markets m ON m.id=b.market_id WHERE b.seller_id=? ORDER BY b.id DESC", [$uid]);
        $products = \DB::fetchAll("SELECT id,name,price,unit FROM products WHERE seller_id=? AND status='active' ORDER BY name LIMIT 100", [$uid]);
        foreach ($boards as &$b) $b['orders_7d'] = AdService::ordersAfterClick('board', (int)$b['id']); unset($b);
        $promos = \DB::fetchAll("SELECT p.*,s.title AS stall,pr.name AS product FROM world_promos p JOIN world_stalls s ON s.id=p.stall_id LEFT JOIN products pr ON pr.id=p.product_id WHERE p.seller_id=? AND p.status IN ('pending_payment','live','ended') ORDER BY p.id DESC LIMIT 20", [$uid]);
        foreach ($promos as &$p) $p['orders_7d'] = AdService::ordersAfterClick('promo', (int)$p['id']); unset($p);
        $receipts = \DB::fetchAll("SELECT reference,gateway,purpose,amount,status,created_at,paid_at FROM payment_intents WHERE user_id=? AND purpose IN ('ad_board','ad_promo','wallet_topup') ORDER BY id DESC LIMIT 20", [$uid]);
        $rates = array_map(fn($r) => $r + ['quote7' => AdService::quote($r['placement'], $r['tier'], 7)], AdService::rates());
        return ['stalls' => $stalls, 'boards' => $boards, 'products' => $products, 'promos' => $promos, 'receipts' => $receipts, 'rates' => $rates,
            'vat_percent' => AdService::vatPercent(), 'wallet' => WalletService::balance($uid), 'prime_slots' => AdService::PRIME_SLOTS, 'hold_minutes' => AdService::HOLD_MINUTES];
    }

    public function bookBoard(array $user, int $marketId, int $slot, string $headline, string $body, ?int $productId, int $theme, int $days, ?array $file): array
    {
        if (!in_array((string)($user['role'] ?? ''), self::SELLER_ROLES, true)) throw new \InvalidArgumentException('Only sellers can book billboard space.');
        $uid = (int)$user['id'];
        if ($slot < 0 || $slot >= self::BOARD_SLOTS) throw new \InvalidArgumentException('Invalid billboard slot.');
        if (!\DB::fetch('SELECT 1 x FROM world_markets WHERE id=? AND active=1', [$marketId])) throw new \InvalidArgumentException('Unknown market.');
        if (!\DB::fetch('SELECT 1 x FROM world_stalls WHERE market_id=? AND seller_id=?', [$marketId, $uid])) throw new \InvalidArgumentException('Open a stall in this market first, then you can advertise here.');
        $headline = self::cleanText($headline, 70);
        if (mb_strlen($headline) < 3) throw new \InvalidArgumentException('Write a headline (at least 3 characters).');
        $days = max(1, min(self::MAX_BOARD_DAYS, $days));
        if ($productId && !\DB::fetch("SELECT 1 x FROM products WHERE id=? AND seller_id=? AND status='active'", [$productId, $uid])) throw new \InvalidArgumentException('Pick one of your active products.');
        // free the slot if its booking has ended or an unpaid hold has lapsed
        AdService::releaseExpiredHolds();
        \DB::run("DELETE FROM world_billboards WHERE market_id=? AND slot=? AND ends_at <= NOW() AND status='live'", [$marketId, $slot]);
        $isAdmin = \IqpBox\Security\Permission::canFor($user, 'admin.access');
        $quote = AdService::quote('billboard', AdService::boardTier($slot), $days);
        if (!$quote['available'] && !$isAdmin) throw new \InvalidArgumentException('Billboard space is not on sale right now.');
        $pay = $isAdmin ? 'house' : ($quote['total'] > 0 ? 'unpaid' : 'free'); $price = $pay === 'unpaid' ? $quote['total'] : 0;
        $mine = (int)(\DB::fetch('SELECT COUNT(*) n FROM world_billboards WHERE seller_id=? AND ends_at > NOW()', [$uid])['n'] ?? 0);
        if ($mine >= self::MAX_BOARDS_PER_SELLER) throw new \InvalidArgumentException('You can run up to ' . self::MAX_BOARDS_PER_SELLER . ' billboards at once.');
        if (\DB::fetch('SELECT 1 x FROM world_billboards WHERE market_id=? AND seller_id=? AND ends_at > NOW()', [$marketId, $uid])) throw new \InvalidArgumentException('You already have a billboard in this market.');
        $img = null; $imgStatus = 'none';
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $img = self::saveImage($file, 1280, 720, 'board');
            $imgStatus = \IqpBox\Security\Permission::canFor($user, 'admin.access') ? 'approved' : 'pending';
        }
        try {
            $id = (int)\DB::insert(
                "INSERT INTO world_billboards(market_id,slot,seller_id,headline,body,image_path,image_status,product_id,theme,status,ends_at,price_total,pay_status,hold_until,days) VALUES(?,?,?,?,?,?,?,?,?,?,NOW() + INTERVAL ? DAY,?,?," . ($pay === 'unpaid' ? 'NOW() + INTERVAL ' . AdService::HOLD_MINUTES . ' MINUTE' : 'NULL') . ",?)",
                [$marketId, $slot, $uid, $headline, self::cleanText($body, 140) ?: null, $img, $imgStatus, $productId ?: null, max(0, min(11, $theme)), $pay === 'unpaid' ? 'pending_payment' : 'live', $days, $price, $pay, $days]);
        } catch (\PDOException $e) {
            if ($img) @unlink(dirname(__DIR__, 2) . '/' . $img);
            if ((int)($e->errorInfo[1] ?? 0) === 1062) throw new \InvalidArgumentException('That billboard slot is already booked.');
            throw $e;
        }
        return ['id' => $id, 'image_status' => $imgStatus, 'days' => $days, 'quote' => $quote, 'needs_payment' => $pay === 'unpaid', 'hold_minutes' => AdService::HOLD_MINUTES];
    }

    public function cancelBoard(array $user, int $id): void
    {
        $isAdmin = \IqpBox\Security\Permission::canFor($user, 'admin.access');
        $b = \DB::fetch($isAdmin ? 'SELECT * FROM world_billboards WHERE id=?' : 'SELECT * FROM world_billboards WHERE id=? AND seller_id=?', $isAdmin ? [$id] : [$id, (int)$user['id']]);
        if (!$b) throw new \InvalidArgumentException('Billboard not found.');
        if ($b['pay_status'] === 'paid' && $b['status'] === 'review') { AdService::rejectBoard($id, 'cancelled by the seller before approval'); return; }
        if (!empty($b['image_path'])) @unlink(dirname(__DIR__, 2) . '/' . $b['image_path']);
        \DB::run('DELETE FROM world_billboards WHERE id=?', [$id]);
    }

    public function adEvent(string $kind, int $boardId): void
    {
        $col = $kind === 'click' ? 'clicks' : 'impressions';
        $n = \DB::run("UPDATE world_billboards SET $col=$col+1 WHERE id=? AND status='live' AND ends_at > NOW()", [$boardId]);
        if ($n && $kind === 'click') { $u = auth(); AdService::recordClick('board', $boardId, $u ? (int)$u['id'] : null); }
    }

    /* ───────────── admin moderation ───────────── */
    public function pendingImages(): array
    {
        return [
            'banners' => \DB::fetchAll("SELECT s.id,s.title,s.banner_path AS path,u.name AS seller,u.email FROM world_stalls s JOIN users u ON u.id=s.seller_id WHERE s.banner_status='pending' ORDER BY s.id"),
            'boards'  => \DB::fetchAll("SELECT b.id,b.headline AS title,b.image_path AS path,u.name AS seller,u.email FROM world_billboards b JOIN users u ON u.id=b.seller_id WHERE b.image_status='pending' ORDER BY b.id"),
        ];
    }

    public function moderate(string $kind, int $id, bool $approve): void
    {
        if ($kind === 'banner') {
            if ($approve) \DB::run("UPDATE world_stalls SET banner_status='approved' WHERE id=?", [$id]);
            else { $s = \DB::fetch('SELECT banner_path FROM world_stalls WHERE id=?', [$id]); if ($s && $s['banner_path']) @unlink(dirname(__DIR__, 2) . '/' . $s['banner_path']); \DB::run("UPDATE world_stalls SET banner_path=NULL,banner_status='rejected' WHERE id=?", [$id]); }
        } elseif ($kind === 'board') {
            if ($approve) \DB::run("UPDATE world_billboards SET image_status='approved' WHERE id=?", [$id]);
            else { $b = \DB::fetch('SELECT image_path FROM world_billboards WHERE id=?', [$id]); if ($b && $b['image_path']) @unlink(dirname(__DIR__, 2) . '/' . $b['image_path']); \DB::run("UPDATE world_billboards SET image_path=NULL,image_status='rejected' WHERE id=?", [$id]); }
        } else { throw new \InvalidArgumentException('Unknown item.'); }
    }
}
