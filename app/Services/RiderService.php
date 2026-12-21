<?php

namespace IqpBox\Services;

use IqpBox\Support\PrivatePhoto;

/**
 * v15.0 IQP Rider. Approved riders pick up goods from a seller's pickup point and deliver them to the buyer.
 * Design: docs/superpowers/specs/2026-12-18-iqp-rider-design.md
 *
 * - Fee = base + per km × (straight line × road factor), rates in app_settings (Admin → Riders). The buyer pays it at
 *   checkout; it is part of orders.shipping_cost, stored per job and kept out of the sellers' escrow (EscrowService::split).
 * - A job is open once its order is paid. One rider claims it (atomic). Before accepting a rider sees distances, fee and
 *   items, never phones or addresses; after accepting, the pickup; after pickup, the buyer.
 * - Pickup: the rider enters the seller's 4-digit pickup code; that dispatches the seller's part (TradeService::dispatch).
 * - Delivery: the rider enters the buyer's 6-digit handover code (HandoverService::confirm). The fee is then earned and
 *   joins the rider's payout balance (PayoutService::balance). A photo-only drop is earned when the order is delivered.
 * - settle() (10-minute cron): reopens jobs not picked up within 2 hours, cancels jobs of cancelled orders and pays
 *   photo-only drops whose order is now delivered.
 */
final class RiderService
{
    public const VEHICLES = ['bike' => 'Motorbike', 'tricycle' => 'Tricycle (keke)', 'car' => 'Car', 'van' => 'Van / pickup', 'truck' => 'Truck (large farm loads)'];
    /** v15.2: the most a rider's vehicle is offered, in kg (kg and litre items count as their quantity; bunches and pieces are not weighed). */
    public const CAPACITY_KG = ['bike' => 60, 'tricycle' => 300, 'car' => 150, 'van' => 1000, 'truck' => 15000];
    /** Loads heavier than this use the large-load rates (a van or truck); until staff set those rates, large loads are not offered. */
    public const LARGE_KG = 150;
    private const MAX_TRIES = 5;
    private const PICKUP_HOURS = 2;
    private const SEE_RADIUS_KM = 40;
    private const NUDGE = 'Set your rider pickup point';

    /** @return array{base_fee:float,per_km:float,max_km:float,road_factor:float,max_active:int} */
    public static function settings(): array
    {
        $rows = \DB::fetchAll("SELECT setting_key k, setting_value v FROM app_settings WHERE setting_key LIKE 'rider\\_%'");
        $s = array_column($rows, 'v', 'k');
        return [
            'base_fee' => max(0.0, (float)($s['rider_base_fee'] ?? 800)),
            'per_km' => max(0.0, (float)($s['rider_per_km'] ?? 150)),
            'max_km' => max(1.0, (float)($s['rider_max_km'] ?? 50)),
            'road_factor' => min(3.0, max(1.0, (float)($s['rider_road_factor'] ?? 1.3))),
            'max_active' => max(1, (int)($s['rider_max_active'] ?? 3)),
            'large_base_fee' => max(0.0, (float)($s['rider_large_base_fee'] ?? 0)),   // 0 = large loads not offered yet
            'large_per_km' => max(0.0, (float)($s['rider_large_per_km'] ?? 0)),
        ];
    }

    public static function saveSettings(array $in, int $adminId): array
    {
        $map = ['base_fee' => [0, 100000], 'per_km' => [0, 10000], 'max_km' => [1, 1000], 'road_factor' => [1, 3], 'max_active' => [1, 20], 'large_base_fee' => [0, 2000000], 'large_per_km' => [0, 100000]];
        foreach ($map as $k => [$lo, $hi]) {
            if (!isset($in[$k]) || $in[$k] === '') continue;
            if (!is_numeric($in[$k]) || (float)$in[$k] < $lo || (float)$in[$k] > $hi) throw new \DomainException("$k must be a number from $lo to $hi.");
            \DB::run('INSERT INTO app_settings (setting_key, setting_value, updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)',
                ['rider_' . $k, (string)(0 + $in[$k]), $adminId]);
        }
        return self::settings();
    }

    // ── distance and fee ──────────────────────────────────────────────

    private static function okLatLng($lat, $lng): bool
    {
        return is_numeric($lat) && is_numeric($lng) && abs((float)$lat) <= 90 && abs((float)$lng) <= 180 && !((float)$lat == 0.0 && (float)$lng == 0.0);
    }

    /** Straight-line kilometres (haversine). */
    public static function straightKm(float $a1, float $o1, float $a2, float $o2): float
    {
        $r = 6371.0; $dA = deg2rad($a2 - $a1); $dO = deg2rad($o2 - $o1);
        $h = sin($dA / 2) ** 2 + cos(deg2rad($a1)) * cos(deg2rad($a2)) * sin($dO / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($h)));
    }

    /** Road estimate: straight line × road factor, rounded up to 0.1 km (at least 0.5 km). */
    public static function roadKm(float $a1, float $o1, float $a2, float $o2): float
    {
        return max(0.5, ceil(self::straightKm($a1, $o1, $a2, $o2) * self::settings()['road_factor'] * 10) / 10);
    }

    /**
     * What IQP Rider would cost for each seller, from their pickup point to the buyer's location.
     * @param list<int> $sellerIds
     * @return array<int,array{available:bool,km:float,fee:float,why:string,pickup?:array}>
     */
    /** v15.2: weight of a list of items with 'unit' and 'qty' (kg and litre count; other units are not weighed). */
    public static function loadKg(array $items): float
    {
        $kg = 0.0;
        foreach ($items as $i) if (in_array(strtolower((string)($i['unit'] ?? '')), ['kg', 'litre', 'liter', 'l'], true)) $kg += max(0, (float)($i['qty'] ?? 0));
        return round($kg, 1);
    }

    /** The smallest vehicle that is offered a load of this weight (for messages and the 3D view). */
    public static function vehicleFor(float $kg): string
    {
        foreach (['bike', 'car', 'tricycle', 'van', 'truck'] as $v) if ($kg <= self::CAPACITY_KG[$v]) return $v;
        return 'truck';
    }

    private static function sellerLoads(int $buyerId): array
    {
        $out = [];
        foreach (\DB::fetchAll('SELECT p.seller_id, p.unit, c.qty FROM cart c JOIN products p ON p.id=c.product_id WHERE c.user_id=? AND p.status="active"', [$buyerId]) as $r) $out[(int)$r['seller_id']][] = $r;
        return array_map(fn($l) => self::loadKg($l), $out);
    }

    public static function quote(array $sellerIds, $lat, $lng, array $loads = []): array
    {
        $s = self::settings(); $out = [];
        foreach (array_unique(array_map('intval', $sellerIds)) as $sid) {
            $kg = (float)($loads[$sid] ?? 0); $large = $kg > self::LARGE_KG;
            $p = self::pickupPoint($sid);
            if (!$p) { $out[$sid] = ['available' => false, 'km' => 0.0, 'fee' => 0.0, 'why' => 'This seller has not set a pickup point for riders yet.']; continue; }
            if (!self::okLatLng($lat, $lng)) { $out[$sid] = ['available' => false, 'km' => 0.0, 'fee' => 0.0, 'why' => 'Share your location to see the rider fee.']; continue; }
            $km = self::roadKm((float)$p['lat'], (float)$p['lng'], (float)$lat, (float)$lng);
            if ($km > $s['max_km']) { $out[$sid] = ['available' => false, 'km' => $km, 'fee' => 0.0, 'why' => 'About ' . $km . ' km away; IQP Rider goes up to ' . $s['max_km'] . ' km.']; continue; }
            if ($kg > self::CAPACITY_KG['truck']) { $out[$sid] = ['available' => false, 'km' => $km, 'fee' => 0.0, 'kg' => $kg, 'why' => 'About ' . $kg . ' kg is more than one truck carries.']; continue; }
            if ($large && $s['large_base_fee'] <= 0) { $out[$sid] = ['available' => false, 'km' => $km, 'fee' => 0.0, 'kg' => $kg, 'why' => 'About ' . $kg . ' kg needs a van or truck, and IQP has not set large-load rider rates yet.']; continue; }
            $fee = $large ? $s['large_base_fee'] + $s['large_per_km'] * $km : $s['base_fee'] + $s['per_km'] * $km;
            $out[$sid] = ['available' => true, 'km' => $km, 'fee' => round($fee, 2), 'why' => '', 'pickup' => $p, 'kg' => $kg, 'vehicle' => self::VEHICLES[self::vehicleFor($kg)], 'large' => $large];
        }
        return $out;
    }

    /** Quote for the sellers in a buyer's cart (for the checkout page). */
    public static function quoteCart(int $buyerId, $lat, $lng): array
    {
        $sellers = array_map('intval', array_column(\DB::fetchAll('SELECT DISTINCT p.seller_id FROM cart c JOIN products p ON p.id=c.product_id WHERE c.user_id=? AND p.status="active"', [$buyerId]), 'seller_id'));
        $q = self::quote($sellers, $lat, $lng, self::sellerLoads($buyerId));
        $names = $sellers ? array_column(\DB::fetchAll('SELECT id, name FROM users WHERE id IN (' . implode(',', array_fill(0, count($sellers), '?')) . ')', $sellers), 'name', 'id') : [];
        $out = [];
        foreach ($q as $sid => $r) {
            unset($r['pickup']); $out[] = ['seller_id' => $sid, 'seller' => (string)($names[$sid] ?? ''), ...$r];
            // v15.6: a buyer wanted a rider but this seller has no pickup point: tell the seller (at most once a day)
            if (!$r['available'] && str_contains((string)$r['why'], 'pickup point') && function_exists('createNotification')
                && !\DB::fetch("SELECT id FROM notifications WHERE user_id=? AND title=? AND created_at > NOW() - INTERVAL 1 DAY", [$sid, self::NUDGE])) {
                createNotification($sid, 'alert', self::NUDGE, 'A buyer wanted an IQP Rider to collect your goods, but your pickup point is not set, so riders cannot take your orders. Set it in Seller tools (one tap at your shop, or search it on the map).', '/dashboard#tools');
            }
        }
        return $out;
    }

    /**
     * For OrderRepository: which of the chosen sellers really get a rider, and the total fee.
     * @param list<int> $cartSellers sellers in the order; @param list<int> $chosen sellers the buyer ticked
     * @return array{fee:float,jobs:list<array>}
     */
    public static function planForOrder(array $cartSellers, array $chosen, $lat, $lng, array $loads = []): array
    {
        $chosen = array_values(array_intersect(array_map('intval', $chosen), array_map('intval', $cartSellers)));
        if (!$chosen || !self::okLatLng($lat, $lng)) return ['fee' => 0.0, 'jobs' => []];
        $jobs = []; $fee = 0.0;
        foreach (self::quote($chosen, $lat, $lng, $loads) as $sid => $q) {
            if (!$q['available']) continue;
            $jobs[] = ['seller_id' => $sid, 'km' => $q['km'], 'fee' => $q['fee'], 'pickup' => $q['pickup'], 'drop_lat' => (float)$lat, 'drop_lng' => (float)$lng];
            $fee += $q['fee'];
        }
        return ['fee' => round($fee, 2), 'jobs' => $jobs];
    }

    /** Inside the order's transaction: one job per planned seller. */
    public static function createJobs(int $orderId, array $plan): void
    {
        foreach ($plan['jobs'] as $j) {
            \DB::insert('INSERT INTO rider_jobs (order_id, seller_id, pickup_lat, pickup_lng, pickup_address, drop_lat, drop_lng, km, fee) VALUES (?,?,?,?,?,?,?,?,?)',
                [$orderId, $j['seller_id'], $j['pickup']['lat'], $j['pickup']['lng'], $j['pickup']['address'], round($j['drop_lat'], 6), round($j['drop_lng'], 6), $j['km'], $j['fee']]);
        }
    }

    /** Total rider fees charged on an order, in kobo (EscrowService keeps it out of the sellers' shares). */
    public static function orderFeesKobo(int $orderId): int
    {
        if (!dbTableExists('rider_jobs')) return 0;
        return (int)round((float)(\DB::fetch('SELECT COALESCE(SUM(fee),0) f FROM rider_jobs WHERE order_id=?', [$orderId])['f'] ?? 0) * 100);
    }

    // ── seller pickup point ───────────────────────────────────────────

    public static function setPickupPoint(int $sellerId, $lat, $lng, string $address): array
    {
        if (!self::okLatLng($lat, $lng)) throw new \DomainException('Set the pickup point on your location first.');
        $address = trim(preg_replace('/\s+/', ' ', strip_tags($address)));
        if (mb_strlen($address) < 5) throw new \DomainException('Describe where riders collect the goods (for example "Bodija Market, gate 2, shop 14").');
        \DB::run('INSERT INTO rider_pickup_points (seller_id, lat, lng, address) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE lat=VALUES(lat), lng=VALUES(lng), address=VALUES(address)',
            [$sellerId, round((float)$lat, 6), round((float)$lng, 6), mb_substr($address, 0, 255)]);
        return self::pickupPoint($sellerId);
    }

    public static function pickupPoint(int $sellerId): ?array
    {
        if (!dbTableExists('rider_pickup_points')) return null;
        $p = \DB::fetch('SELECT lat, lng, address, updated_at FROM rider_pickup_points WHERE seller_id=?', [$sellerId]);
        return $p ? ['lat' => (float)$p['lat'], 'lng' => (float)$p['lng'], 'address' => $p['address'], 'updated_at' => $p['updated_at']] : null;
    }

    // ── riders: apply, review, status ─────────────────────────────────

    private static function key(): string
    {
        $k = (string)getenv('APP_KEY');
        if (strlen($k) < 32 || !function_exists('sodium_crypto_secretbox')) throw new \DomainException('Rider sign-up is not available yet: the site needs APP_KEY set (ask the IQP team).');
        return sodium_crypto_generichash('iqp-rider-nin|' . $k, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public static function decryptNin(string $blob): ?string
    {
        $n = substr($blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $p = @sodium_crypto_secretbox_open(substr($blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $n, self::key());
        return $p === false ? null : $p;
    }

    public static function apply(int $userId, array $in, string $idTmp, string $selfieTmp): array
    {
        $cur = \DB::fetch('SELECT status FROM riders WHERE user_id=?', [$userId]);
        if ($cur && in_array($cur['status'], ['applied', 'approved'], true)) throw new \DomainException($cur['status'] === 'approved' ? 'You are already an IQP Rider.' : 'Your application is being checked.');
        if ($cur && $cur['status'] === 'suspended') throw new \DomainException('Your rider account is suspended. Contact the IQP team.');
        // v15.11: NIN, international passport, driver's licence, voter's card or another country's national ID.
        // Older copies of the app send only "nin": that is a NIN.
        $idType = (string)($in['id_type'] ?? 'nin');
        if (!(\IqpBox\Support\IdTypes::TYPES[$idType]['rider'] ?? false)) throw new \DomainException('Choose the type of ID you will show.');
        $nin = \IqpBox\Support\IdTypes::validate($idType, (string)($in['id_number'] ?? $in['nin'] ?? ''));
        $vehicle = (string)($in['vehicle'] ?? '');
        if (!isset(self::VEHICLES[$vehicle])) throw new \DomainException('Choose your vehicle.');
        $plate = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)($in['plate'] ?? '')));
        $state = trim(strip_tags((string)($in['state'] ?? '')));
        if (mb_strlen($state) < 2) throw new \DomainException('Choose the state you ride in.');
        $lga = trim(strip_tags((string)($in['lga'] ?? '')));
        if (!$idTmp) throw new \DomainException('Add a photo of your ' . \IqpBox\Support\IdTypes::short($idType) . ' (the page or card with your photo on it).');
        if (!$selfieTmp) throw new \DomainException('Add a selfie: a clear photo of your face.');
        $key = self::key();
        $idPhoto = self::photo($idTmp, 'ID card'); $selfie = self::photo($selfieTmp, 'selfie');
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $enc = $nonce . sodium_crypto_secretbox($nin, $nonce, $key);
        if ($cur) foreach (['id_photo', 'selfie'] as $c) { $old = \DB::fetch("SELECT $c f FROM riders WHERE user_id=?", [$userId])['f'] ?? null; if ($p = PrivatePhoto::path('rider', $old)) @unlink($p); }
        \DB::run('INSERT INTO riders (user_id, status, id_type, nin_enc, nin_last4, id_photo, selfie, vehicle, plate, state, lga) VALUES (?,"applied",?,?,?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE status="applied", id_type=VALUES(id_type), nin_enc=VALUES(nin_enc), nin_last4=VALUES(nin_last4), id_photo=VALUES(id_photo), selfie=VALUES(selfie),
                  vehicle=VALUES(vehicle), plate=VALUES(plate), state=VALUES(state), lga=VALUES(lga), reject_reason=NULL, reviewed_by=NULL, reviewed_at=NULL',
            [$userId, $idType, $enc, substr($nin, -4), $idPhoto, $selfie, $vehicle, mb_substr($plate, 0, 16) ?: null, mb_substr($state, 0, 64), mb_substr($lga, 0, 64) ?: null]);
        if (function_exists('notifyAdmin')) notifyAdmin('New IQP Rider application', 'A rider applied. Check their ID and selfie in Admin → Riders.');
        return self::me($userId);
    }

    private static function photo(string $tmp, string $what): string
    {
        try { return PrivatePhoto::save($tmp, 'rider', 1600); }
        catch (\InvalidArgumentException $e) { throw new \DomainException('Your ' . $what . ': ' . $e->getMessage()); }
    }

    public static function review(int $adminId, int $userId, bool $approve, string $reason = ''): void
    {
        $reason = trim(strip_tags($reason));
        if (!$approve && mb_strlen($reason) < 5) throw new \DomainException('Say why, so the rider can fix it (for example "the selfie is blurred").');
        $to = $approve ? 'approved' : 'rejected';
        if (\DB::run('UPDATE riders SET status=?, reject_reason=?, reviewed_by=?, reviewed_at=NOW() WHERE user_id=? AND status IN ("applied","approved","suspended","rejected")',
                [$to, $approve ? null : mb_substr($reason, 0, 255), $adminId, $userId]) !== 1 && !\DB::fetch('SELECT 1 x FROM riders WHERE user_id=? AND status=?', [$userId, $to])) throw new \DomainException('Rider not found.');
        if (!$approve) \DB::run('UPDATE riders SET online=0 WHERE user_id=?', [$userId]);
        if (function_exists('createNotification')) createNotification($userId, 'system', $approve ? 'You are an IQP Rider' : 'Your rider application needs a fix',
            $approve ? 'Open the IQP Rider app, go online and take your first delivery.' : 'Reason: ' . $reason . '. Fix it and apply again in the IQP Rider app.', riderUrl());
    }

    public static function suspend(int $adminId, int $userId, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 5) throw new \DomainException('Say why the rider is suspended.');
        \DB::run('UPDATE riders SET status="suspended", online=0, reject_reason=?, reviewed_by=?, reviewed_at=NOW() WHERE user_id=?', [mb_substr(trim(strip_tags($reason)), 0, 255), $adminId, $userId]);
    }

    public static function me(int $userId): array
    {
        $r = dbTableExists('riders') ? \DB::fetch('SELECT status, vehicle, plate, state, lga, online, reject_reason, created_at FROM riders WHERE user_id=?', [$userId]) : null;
        $earned = (float)(\DB::fetch('SELECT COALESCE(SUM(fee),0) f FROM rider_jobs WHERE rider_id=? AND earned_at IS NOT NULL', [$userId])['f'] ?? 0);
        $done = (int)(\DB::fetch("SELECT COUNT(*) n FROM rider_jobs WHERE rider_id=? AND status IN ('delivered','dropped')", [$userId])['n'] ?? 0);
        return ['rider' => $r ? ['status' => $r['status'], 'vehicle' => $r['vehicle'], 'vehicle_label' => self::VEHICLES[$r['vehicle']] ?? $r['vehicle'], 'plate' => $r['plate'],
                'state' => $r['state'], 'lga' => $r['lga'], 'online' => (bool)$r['online'], 'reason' => $r['reject_reason'], 'since' => $r['created_at']] : null,
            'phone' => (function () use ($userId) { $u = \DB::fetch('SELECT phone FROM users WHERE id=?', [$userId]); $p = (string)($u['phone'] ?? '');
                return ['confirmed' => self::phoneConfirmed($userId), 'has' => $p !== '', 'masked' => $p !== '' ? \IqpBox\Support\Phone::mask($p) : null, 'texts' => \IqpBox\Services\PhoneCodeService::smsReady($p ?: null)]; })(),
            'earned_total' => $earned, 'deliveries' => $done,
            'extras' => dbColumnExists('rider_jobs', 'bonus') && $r ? (function () use ($userId) { $x = \DB::fetch('SELECT auto_accept, licence_expires FROM riders WHERE user_id=?', [$userId]);
                return ['auto_accept' => (bool)($x['auto_accept'] ?? 0), 'licence_expires' => $x['licence_expires'] ?? null, 'level' => \IqpBox\Services\RiderExtrasService::level($userId), 'bonus' => \IqpBox\Services\RiderExtrasService::bonusSettings(),
                    'rush_now' => \IqpBox\Services\RiderExtrasService::isRush(), 'help_unread' => (int)\DB::fetch('SELECT COUNT(*) n FROM rider_support WHERE rider_id=? AND from_staff=1 AND read_at IS NULL', [$userId])['n']]; })() : null, 'vehicles' => self::VEHICLES, 'settings' => self::settings(), 'rating' => self::ratingOf($userId)];
    }

    private static function requireApproved(int $riderId): array
    {
        $r = \DB::fetch('SELECT * FROM riders WHERE user_id=?', [$riderId]);
        if (!$r || $r['status'] !== 'approved') throw new \DomainException('Only approved IQP Riders can do this.');
        return $r;
    }

    /** v15.3: buyers and sellers call riders, so a rider's phone must be confirmed (texted code, or IQP staff who called it). */
    public static function phoneConfirmed(int $userId): bool
    {
        $u = \DB::fetch('SELECT phone, phone_verified_at FROM users WHERE id=?', [$userId]);
        return $u && !empty($u['phone_verified_at']) && str_starts_with((string)$u['phone'], '+');
    }

    private static function requirePhone(int $riderId): void
    {
        if (!self::phoneConfirmed($riderId)) throw new \DomainException('Confirm your phone number before you take deliveries: Profile → Confirm my phone. If the text does not arrive, IQP staff can confirm it by calling you.');
    }

    /** Staff confirm a rider's phone after calling it (used while text messages are not working). */
    public static function staffConfirmPhone(int $adminId, int $riderId): void
    {
        $u = \DB::fetch('SELECT phone FROM users WHERE id=?', [$riderId]);
        if (!$u || !str_starts_with((string)$u['phone'], '+')) throw new \DomainException('This rider has no phone number with a country code on their account.');
        if (\DB::fetch('SELECT 1 x FROM users WHERE phone=? AND phone_verified_at IS NOT NULL AND id<>?', [$u['phone'], $riderId])) throw new \DomainException('That number is already confirmed on another account.');
        \DB::run('UPDATE users SET phone_verified_at=NOW() WHERE id=?', [$riderId]);
        if (function_exists('audit')) audit('rider.phone_confirmed_by_call', 'users', $riderId, null, ['by' => $adminId]);
        if (function_exists('createNotification')) createNotification($riderId, 'system', 'Your phone number is confirmed', 'IQP staff confirmed your number by phone. You can take deliveries once your documents are approved.', riderUrl());
    }

    public static function setOnline(int $riderId, bool $online, $lat, $lng): void
    {
        self::requireApproved($riderId);
        if ($online) self::requirePhone($riderId);
        if ($online && dbColumnExists('riders', 'licence_expires') && \IqpBox\Services\RiderExtrasService::licenceExpired($riderId)) throw new \DomainException('Your driving licence has expired. Update its expiry date in Profile to go online again.');
        $ok = self::okLatLng($lat, $lng);
        \DB::run('UPDATE riders SET online=?, lat=?, lng=?, loc_at=IF(?, NOW(), loc_at) WHERE user_id=?',
            [$online ? 1 : 0, $ok ? round((float)$lat, 6) : null, $ok ? round((float)$lng, 6) : null, $ok ? 1 : 0, $riderId]);
    }

    // ── jobs ──────────────────────────────────────────────────────────

    private const PAID_OPEN = "o.payment_status='paid' AND o.status NOT IN ('cancelled','refunded')";

    /** Items of one seller's part, as "2 × Tomatoes (kg)". */
    private static function jobKg(int $orderId, int $sellerId): float
    {
        return self::loadKg(\DB::fetchAll('SELECT unit, qty FROM order_items WHERE order_id=? AND seller_id=?', [$orderId, $sellerId]));
    }

    public static function jobKgPublic(int $orderId, int $sellerId): float { return self::jobKg($orderId, $sellerId); }

    private static function items(int $orderId, int $sellerId): array
    {
        return array_map(fn($r) => (int)$r['qty'] . ' × ' . $r['product_name'] . ($r['unit'] ? ' (' . $r['unit'] . ')' : ''),
            \DB::fetchAll('SELECT product_name, unit, qty FROM order_items WHERE order_id=? AND seller_id=? ORDER BY id', [$orderId, $sellerId]));
    }

    /** Open jobs near the rider (within 40 km of the pickup), nearest first. No phones or addresses. */
    public static function openJobs(int $riderId, $lat, $lng): array
    {
        self::requireApproved($riderId);
        $disp = \IqpBox\Services\RiderDispatchService::on();
        if ($disp) { try { \IqpBox\Services\RiderDispatchService::tick(); } catch (\Throwable $e) { error_log('rider tick: ' . $e->getMessage()); } }
        // v15.8: only packed deliveries, offered to this rider or open to every nearby rider
        $rows = \DB::fetchAll('SELECT j.id, j.order_id, j.seller_id, j.km, j.fee, j.pickup_lat, j.pickup_lng, j.drop_lat, j.drop_lng, j.created_at, u.name AS seller'
                               . ($disp ? ', j.boost, j.offer_rider, j.offer_expires, j.open_to_all, j.ready_at' : '') . '
                               FROM rider_jobs j JOIN orders o ON o.id=j.order_id JOIN users u ON u.id=j.seller_id
                               WHERE j.status="open" AND ' . self::PAID_OPEN . ($disp ? ' AND j.ready_at IS NOT NULL AND ((j.offer_rider=' . (int)$riderId . ' AND j.offer_expires > NOW()) OR (j.open_to_all=1 AND (j.offer_rider IS NULL OR j.offer_expires <= NOW())))' : '') . ' ORDER BY j.id DESC LIMIT 200');
        $here = self::okLatLng($lat, $lng);
        $wait = dbColumnExists('rider_jobs', 'bonus') ? \IqpBox\Services\RiderExtrasService::waitSeconds($riderId) : 0;   // v15.7 levels: better riders see new deliveries first
        $rush = dbColumnExists('rider_jobs', 'bonus') && \IqpBox\Services\RiderExtrasService::isRush() ? \IqpBox\Services\RiderExtrasService::bonusSettings()['rush_pct'] : 0.0;
        $cap = self::CAPACITY_KG[(string)(\DB::fetch('SELECT vehicle FROM riders WHERE user_id=?', [$riderId])['vehicle'] ?? 'bike')] ?? 60;
        $out = [];
        foreach ($rows as $r) {
            $kg = self::jobKg((int)$r['order_id'], (int)$r['seller_id']);
            if ($kg > $cap) continue;   // too heavy for this rider's vehicle
            $to = $here ? round(self::straightKm((float)$lat, (float)$lng, (float)$r['pickup_lat'], (float)$r['pickup_lng']), 1) : null;
            if ($to !== null && $to > self::SEE_RADIUS_KM) continue;
            $offer = $disp && (int)$r['offer_rider'] === $riderId && strtotime((string)$r['offer_expires']) > time();
            if (!$offer && $wait > 0 && strtotime((string)($r['ready_at'] ?? $r['created_at'])) > time() - $wait) continue;
            $out[] = ['id' => (int)$r['id'], 'order_id' => (int)$r['order_id'], 'seller' => $r['seller'], 'fee' => (float)$r['fee'] + (float)($r['boost'] ?? 0), 'boost' => (float)($r['boost'] ?? 0), 'trip_km' => (float)$r['km'],
                'offer' => $offer, 'offer_left' => $offer ? max(0, strtotime((string)$r['offer_expires']) - time()) : null,
                'to_pickup_km' => $to, 'items' => self::items((int)$r['order_id'], (int)$r['seller_id']), 'kg' => $kg, 'posted' => $r['created_at'],
                'rush_bonus' => $rush > 0 ? round((float)$r['fee'] * $rush / 100, 2) : 0.0];
        }
        usort($out, fn($a, $b) => [$b['offer'], $a['to_pickup_km'] ?? 1e9] <=> [$a['offer'], $b['to_pickup_km'] ?? 1e9]);   // an offer to you first
        return $out;
    }

    public static function accept(int $riderId, int $jobId): void
    {
        self::requireApproved($riderId);
        self::requirePhone($riderId);
        $s = self::settings();
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            \DB::fetch('SELECT user_id FROM riders WHERE user_id=? FOR UPDATE', [$riderId]);   // one claim at a time per rider
            $busy = (int)\DB::fetch("SELECT COUNT(*) n FROM rider_jobs WHERE rider_id=? AND status IN ('accepted','picked_up')", [$riderId])['n'];
            if ($busy >= $s['max_active']) throw new \DomainException('You can carry ' . $s['max_active'] . ' deliveries at a time. Finish one first.');
            $jr = \DB::fetch('SELECT * FROM rider_jobs WHERE id=?', [$jobId]);
            if ($jr && $jr['status'] === 'open') \IqpBox\Services\RiderDispatchService::mayAccept($riderId, $jr);   // v15.8: offered to you, or open to all
            $veh = (string)(\DB::fetch('SELECT vehicle FROM riders WHERE user_id=?', [$riderId])['vehicle'] ?? 'bike');
            if ($jr && self::jobKg((int)$jr['order_id'], (int)$jr['seller_id']) > (self::CAPACITY_KG[$veh] ?? 60)) throw new \DomainException('This load is too heavy for your ' . strtolower(self::VEHICLES[$veh] ?? $veh) . '.');
            $n = \DB::run('UPDATE rider_jobs j JOIN orders o ON o.id=j.order_id SET j.rider_id=?, j.status="accepted", j.accepted_at=NOW()
                           WHERE j.id=? AND j.status="open" AND j.rider_id IS NULL AND ' . self::PAID_OPEN, [$riderId, $jobId]);
            if ($n !== 1) throw new \DomainException('Another rider has taken this delivery.');
            \IqpBox\Services\RiderDispatchService::accepted($riderId, $jobId);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        $j = self::job($jobId);
        $name = self::firstName($riderId);
        if (function_exists('createNotification')) {
            createNotification((int)$j['seller_id'], 'order', 'An IQP Rider is coming for ' . $j['order_ref'],
                $name . ' will collect the goods. Give them your pickup code only when you hand the goods over.', '/orders/' . rawurlencode($j['order_ref']));
            createNotification((int)$j['buyer_id'], 'order', 'A rider took your delivery', $name . ' will collect ' . $j['order_ref'] . ' from the seller.', '/orders/' . rawurlencode($j['order_ref']));
        }
    }

    /** Give a job back before pickup. */
    public static function release(int $riderId, int $jobId): void
    {
        if (\DB::run('UPDATE rider_jobs SET rider_id=NULL, status="open", accepted_at=NULL WHERE id=? AND rider_id=? AND status="accepted"', [$jobId, $riderId]) !== 1)
            throw new \DomainException('You can only give back a delivery you have not picked up.');
    }

    private static function job(int $jobId): array
    {
        $j = \DB::fetch('SELECT j.*, o.order_ref, o.buyer_id, o.shipping_name, o.shipping_phone, o.shipping_addr, o.status AS order_status FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=?', [$jobId]);
        if (!$j) throw new \DomainException('Delivery not found.');
        return $j;
    }

    private static function ownJob(int $riderId, int $jobId, string $status): array
    {
        $j = self::job($jobId);
        if ((int)$j['rider_id'] !== $riderId) throw new \DomainException('Delivery not found.');
        if ($j['status'] !== $status) throw new \DomainException(match ($j['status']) {
            'accepted' => 'Collect the goods first: enter the seller\'s pickup code.',
            'picked_up' => 'You already collected this delivery.',
            'delivered', 'dropped' => 'This delivery is not open any more: it was already delivered.',
            'cancelled' => 'This delivery was cancelled.',
            default => 'This delivery is not open any more.',
        });
        return $j;
    }

    private static function firstName(int $uid): string
    {
        $n = trim((string)(\DB::fetch('SELECT name FROM users WHERE id=?', [$uid])['name'] ?? 'Your rider'));
        return explode(' ', $n)[0] ?: 'Your rider';
    }

    /** The rider's current deliveries, with what they may see at each step. */
    public static function active(int $riderId): array
    {
        $rows = \DB::fetchAll("SELECT j.*, o.order_ref, o.shipping_name, o.shipping_phone, o.shipping_addr, u.name AS seller, u.phone AS seller_phone
                               FROM rider_jobs j JOIN orders o ON o.id=j.order_id JOIN users u ON u.id=j.seller_id
                               WHERE j.rider_id=? AND j.status IN ('accepted','picked_up') ORDER BY j.accepted_at", [$riderId]);
        return array_map(function ($r) {
            $after = $r['status'] === 'picked_up';
            return ['id' => (int)$r['id'], 'status' => $r['status'], 'order_ref' => $r['order_ref'], 'fee' => (float)$r['fee'], 'trip_km' => (float)$r['km'],
                'seller' => $r['seller'], 'seller_phone' => $r['seller_phone'], 'pickup_address' => $r['pickup_address'],
                'pickup_lat' => (float)$r['pickup_lat'], 'pickup_lng' => (float)$r['pickup_lng'],
                'items' => self::items((int)$r['order_id'], (int)$r['seller_id']),
                'buyer' => $after ? $r['shipping_name'] : null, 'buyer_phone' => $after ? $r['shipping_phone'] : null, 'drop_address' => $after ? $r['shipping_addr'] : null,
                'drop_lat' => $after ? (float)$r['drop_lat'] : null, 'drop_lng' => $after ? (float)$r['drop_lng'] : null,
                'accepted_at' => $r['accepted_at'], 'picked_up_at' => $r['picked_up_at']];
        }, $rows);
    }

    /** The 4-digit code the seller gives the rider at handover (shown to the seller only). */
    public static function pickupCode(int $jobId): string
    {
        $n = hexdec(substr(hash_hmac('sha256', 'rider-pickup:' . $jobId, HandoverService::secret()), 0, 10)) % 10000;
        return str_pad((string)$n, 4, '0', STR_PAD_LEFT);
    }

    private static function checkTries(int $jobId): void
    {
        $wrong = (int)\DB::fetch('SELECT COUNT(*) n FROM rider_code_tries WHERE job_id=? AND ok=0 AND created_at > NOW() - INTERVAL 1 HOUR', [$jobId])['n'];
        if ($wrong >= self::MAX_TRIES) throw new \DomainException('Too many wrong codes. Try again in an hour, or call the IQP team.');
    }

    public static function pickup(int $riderId, int $jobId, string $code): void
    {
        $j = self::ownJob($riderId, $jobId, 'accepted');
        self::checkTries($jobId);
        if (!hash_equals(self::pickupCode($jobId), preg_replace('/\D/', '', $code))) {
            \DB::insert('INSERT INTO rider_code_tries (job_id, ok) VALUES (?,0)', [$jobId]);
            throw new \DomainException('Wrong pickup code. Ask the seller to read it from their order page.');
        }
        \DB::insert('INSERT INTO rider_code_tries (job_id, ok) VALUES (?,1)', [$jobId]);
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            $sent = (int)\DB::fetch("SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND w.seller_id=? AND m.auto_release_at IS NOT NULL",
                [(int)$j['order_id'], (int)$j['seller_id']])['n'];
            if ($sent === 0) TradeService::dispatch($j['order_ref'], (int)$j['seller_id'], 'IQP Rider delivery #' . $jobId, null);
            \DB::run('UPDATE rider_jobs SET status="picked_up", picked_up_at=NOW() WHERE id=? AND status="accepted"', [$jobId]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (function_exists('createNotification')) createNotification((int)$j['buyer_id'], 'order', 'Your rider has your goods',
            self::firstName($riderId) . ' collected ' . $j['order_ref'] . '. Have your 6-digit handover code ready; give it only when the goods are in your hands.', '/orders/' . rawurlencode($j['order_ref']));
    }

    /** At the door: the buyer's 6-digit code (or a photo if the buyer is absent). Returns 'delivered' or 'dropped'. */
    public static function deliver(int $riderId, int $jobId, string $code, ?string $photo, $lat, $lng, $acc): string
    {
        $j = self::ownJob($riderId, $jobId, 'picked_up');
        $how = HandoverService::confirm($j['order_ref'], (int)$j['seller_id'], $riderId, $code, $photo,
            is_numeric($lat) ? (float)$lat : null, is_numeric($lng) ? (float)$lng : null, is_numeric($acc) ? (int)$acc : null);
        $status = $how === 'code' ? 'delivered' : 'dropped';
        \DB::run('UPDATE rider_jobs SET status=?, delivered_at=NOW() WHERE id=? AND status="picked_up"', [$status, $jobId]);
        if ($status === 'delivered') self::earn($jobId);
        return $status;
    }

    /** Marks the fee earned once; it then counts in PayoutService::balance. */
    private static function earn(int $jobId): bool
    {
        $ok = \DB::run('UPDATE rider_jobs SET earned_at=NOW() WHERE id=? AND earned_at IS NULL AND rider_id IS NOT NULL', [$jobId]) === 1;
        $bonus = [0.0, ''];
        if ($ok && dbColumnExists('rider_jobs', 'bonus')) { try { $bonus = \IqpBox\Services\RiderExtrasService::applyBonus($jobId); } catch (\Throwable $e) { error_log('rider bonus: ' . $e->getMessage()); } }
        if ($ok && function_exists('createNotification')) {
            $j = \DB::fetch('SELECT rider_id, fee FROM rider_jobs WHERE id=?', [$jobId]);
            createNotification((int)$j['rider_id'], 'payment', 'You earned ₦' . number_format((float)$j['fee'] + $bonus[0], 2), 'The delivery is confirmed' . ($bonus[0] > 0 ? ' (including a ₦' . number_format($bonus[0], 2) . ' IQP bonus: ' . $bonus[1] . ')' : '') . '. Withdraw your earnings to your bank in the IQP Rider app.', riderUrl());
        }
        return $ok;
    }

    /** Fees earned by a rider (for PayoutService::balance), in kobo. */
    public static function earnedKobo(int $riderId): int
    {
        if (!dbTableExists('rider_jobs')) return 0;
        // v15.7: fee and IQP bonus once earned, plus buyers' tips (a tip is the rider's as soon as it is given)
        $x = dbColumnExists('rider_jobs', 'tip')
            ? \DB::fetch('SELECT COALESCE(SUM(CASE WHEN earned_at IS NOT NULL THEN fee + bonus ELSE 0 END),0) + COALESCE(SUM(tip),0) f FROM rider_jobs WHERE rider_id=?', [$riderId])
            : \DB::fetch('SELECT COALESCE(SUM(fee),0) f FROM rider_jobs WHERE rider_id=? AND earned_at IS NOT NULL', [$riderId]);
        return (int)round((float)($x['f'] ?? 0) * 100);
    }

    public static function earnings(int $riderId, int $limit = 50): array
    {
        $extra = dbColumnExists('rider_jobs', 'tip') ? ', j.tip, j.bonus, j.bonus_note' : '';
        return \DB::fetchAll('SELECT j.id, o.order_ref, j.fee, j.km, j.status, j.delivered_at, j.earned_at' . $extra . ' FROM rider_jobs j JOIN orders o ON o.id=j.order_id
                              WHERE j.rider_id=? AND j.status IN ("delivered","dropped") ORDER BY j.delivered_at DESC LIMIT ' . max(1, min(200, $limit)), [$riderId]);
    }

    /** Cron: reopen stale claims, cancel jobs of cancelled orders, pay photo-only drops once the order is delivered. */
    public static function settle(): array
    {
        if (!dbTableExists('rider_jobs')) return ['reopened' => 0, 'cancelled' => 0, 'paid' => 0];
        $reopened = \DB::run('UPDATE rider_jobs SET rider_id=NULL, status="open", accepted_at=NULL WHERE status="accepted" AND accepted_at < NOW() - INTERVAL ' . self::PICKUP_HOURS . ' HOUR');
        $cancelled = \DB::run("UPDATE rider_jobs j JOIN orders o ON o.id=j.order_id SET j.status='cancelled', j.cancelled_at=NOW()
                               WHERE j.status IN ('open','accepted') AND o.status IN ('cancelled','refunded')");
        $paid = 0;
        foreach (\DB::fetchAll("SELECT j.id FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.status='dropped' AND j.earned_at IS NULL AND o.status IN ('delivered','completed')") as $r)
            if (self::earn((int)$r['id'])) $paid++;
        return ['reopened' => $reopened, 'cancelled' => $cancelled, 'paid' => $paid];
    }

    /**
     * When a paid order is refunded: rider fees not earned yet, for deliveries not collected yet, go back to the buyer
     * (REFUND ledger entry) and those deliveries are cancelled. A rider already carrying the goods keeps the job and
     * staff are told to decide, since the rider has done real work. Runs inside the refund's transaction.
     */
    public static function refundOrder(int $orderId): void
    {
        if (!dbTableExists('rider_jobs')) return;
        $o = \DB::fetch('SELECT buyer_id, order_ref FROM orders WHERE id=?', [$orderId]);
        foreach (\DB::fetchAll('SELECT id, seller_id, status, fee FROM rider_jobs WHERE order_id=? AND earned_at IS NULL FOR UPDATE', [$orderId]) as $j) {
            if (in_array($j['status'], ['open', 'accepted', 'cancelled'], true)) {
                if ($j['status'] !== 'cancelled') \DB::run('UPDATE rider_jobs SET status="cancelled", cancelled_at=NOW() WHERE id=?', [(int)$j['id']]);
                if (function_exists('ledgerEntry')) ledgerEntry('REFUND', $orderId, (int)$o['buyer_id'], (int)$j['seller_id'], (float)$j['fee'], 'IQP Rider fee refunded (delivery #' . (int)$j['id'] . ')');
            } elseif (function_exists('notifyAdmin')) {
                notifyAdmin('Refund with a rider on the road', $o['order_ref'] . ': delivery #' . (int)$j['id'] . ' is ' . $j['status'] . '. Decide whether the rider is paid and whether the buyer gets the ₦' . number_format((float)$j['fee'], 2) . ' rider fee back.');
            }
        }
    }

    // ── v15.1: live position, buyer tracking, trips, ratings, alerts ───

    private const LIVE_MINUTES = 10;          // a position older than this is not shown as live
    private const SPEED_KMH = ['bike' => 25, 'tricycle' => 20, 'car' => 30, 'van' => 28, 'truck' => 22];   // city averages for an "about" time

    /** The rider's phone sends its position every ~15 s while the app is open and they are online or carrying deliveries. */
    public static function ping(int $riderId, $lat, $lng, $acc = null): void
    {
        self::requireApproved($riderId);
        if (!self::okLatLng($lat, $lng)) throw new \DomainException('No location.');
        \DB::run('UPDATE riders SET lat=?, lng=?, loc_at=NOW() WHERE user_id=?', [round((float)$lat, 6), round((float)$lng, 6), $riderId]);
    }

    /** Map tiles for the live maps. OpenStreetMap's free tiles by default (light use, credit shown); MAP_TILE_URL and
     *  MAP_TILE_ATTRIBUTION in .env switch to a paid provider (MapTiler, Stadia, Mapbox...) when traffic grows. */
    public static function tiles(): array
    {
        $url = (string)(getenv('MAP_TILE_URL') ?: 'https://tile.openstreetmap.org/{z}/{x}/{y}.png');
        return ['url' => preg_match('#^https://#', $url) ? $url : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
            'attribution' => (string)(getenv('MAP_TILE_ATTRIBUTION') ?: '© OpenStreetMap contributors')];
    }

    /**
     * What the buyer (or staff) sees on the order's map. The rider's live position is shared only while the rider is
     * carrying this buyer's goods, and only if it is less than 10 minutes old.
     */
    public static function track(string $orderRef, int $viewerId, bool $isStaff = false): array
    {
        $o = \DB::fetch('SELECT id, buyer_id, drop_lat, drop_lng FROM orders WHERE order_ref=?', [$orderRef]);
        if (!$o || (!$isStaff && (int)$o['buyer_id'] !== $viewerId)) throw new \DomainException('Order not found.');
        $out = ['drop' => $o['drop_lat'] !== null ? ['lat' => (float)$o['drop_lat'], 'lng' => (float)$o['drop_lng']] : null, 'riders' => [], 'tiles' => self::tiles()];
        foreach (\DB::fetchAll("SELECT j.id, j.status, j.rider_id, j.pickup_lat, j.pickup_lng, j.drop_lat, j.drop_lng, r.lat, r.lng, r.loc_at, r.vehicle, u.name,
                                   TIMESTAMPDIFF(SECOND, r.loc_at, NOW()) AS age FROM rider_jobs j LEFT JOIN riders r ON r.user_id=j.rider_id LEFT JOIN users u ON u.id=j.rider_id
                                  WHERE j.order_id=? AND j.status IN ('accepted','picked_up')", [(int)$o['id']]) as $j) {
            $live = $j['status'] === 'picked_up' && $j['lat'] !== null && $j['age'] !== null && (int)$j['age'] <= self::LIVE_MINUTES * 60;
            $row = ['job' => (int)$j['id'], 'status' => $j['status'], 'rider' => explode(' ', trim((string)$j['name']))[0], 'vehicle' => self::VEHICLES[$j['vehicle']] ?? $j['vehicle'],
                'pickup' => ['lat' => (float)$j['pickup_lat'], 'lng' => (float)$j['pickup_lng']], 'live' => $live];
            if ($live) {
                $km = self::roadKm((float)$j['lat'], (float)$j['lng'], (float)$j['drop_lat'], (float)$j['drop_lng']);
                $row += ['lat' => (float)$j['lat'], 'lng' => (float)$j['lng'], 'seen_seconds' => (int)$j['age'], 'km_left' => $km,
                    'minutes_left' => max(1, (int)ceil($km / (self::SPEED_KMH[$j['vehicle']] ?? 25) * 60))];
            }
            $out['riders'][] = $row;
        }
        return $out;
    }

    /**
     * The order to visit the stops of all the rider's current deliveries: start from where the rider is, always go to
     * the nearest stop that is allowed next (a drop only after its pickup). Drops are known only after pickup (privacy),
     * so the plan grows as goods are collected.
     */
    public static function trip(int $riderId, $lat = null, $lng = null): array
    {
        $jobs = self::active($riderId);
        $stops = [];
        foreach ($jobs as $j) {
            if ($j['status'] === 'accepted') $stops[] = ['job' => $j['id'], 'kind' => 'pickup', 'lat' => $j['pickup_lat'], 'lng' => $j['pickup_lng'], 'label' => 'Collect from ' . $j['seller'], 'ref' => $j['order_ref']];
            if ($j['drop_lat'] !== null) $stops[] = ['job' => $j['id'], 'kind' => 'drop', 'lat' => $j['drop_lat'], 'lng' => $j['drop_lng'], 'label' => 'Deliver to ' . ($j['buyer'] ?: 'buyer'), 'ref' => $j['order_ref']];
        }
        $here = self::okLatLng($lat, $lng) ? [(float)$lat, (float)$lng] : null;
        if (!$here) { $r = \DB::fetch('SELECT lat, lng FROM riders WHERE user_id=?', [$riderId]); if ($r && $r['lat'] !== null) $here = [(float)$r['lat'], (float)$r['lng']]; }
        $plan = []; $done = []; $cur = $here;
        while ($stops) {
            $best = null; $bestD = INF;
            foreach ($stops as $i => $st) {
                $pickupLeft = $st['kind'] === 'drop' && array_filter($stops, fn($o) => $o['kind'] === 'pickup' && $o['job'] === $st['job']);
                if ($pickupLeft) continue;
                $d = $cur ? self::straightKm($cur[0], $cur[1], $st['lat'], $st['lng']) : 0;
                if ($d < $bestD) { $bestD = $d; $best = $i; }
            }
            $st = $stops[$best]; unset($stops[$best]);
            $st['km_from_last'] = $cur ? round(self::straightKm($cur[0], $cur[1], $st['lat'], $st['lng']), 1) : null;
            $plan[] = $st; $cur = [$st['lat'], $st['lng']];
        }
        $url = null;
        if ($plan) {
            $last = end($plan);
            $way = array_map(fn($s) => $s['lat'] . ',' . $s['lng'], array_slice($plan, 0, -1));
            $url = 'https://www.google.com/maps/dir/?api=1&travelmode=driving&destination=' . $last['lat'] . ',' . $last['lng'] . ($way ? '&waypoints=' . rawurlencode(implode('|', $way)) : '');
        }
        return ['stops' => $plan, 'directions' => $url];
    }

    /** Open jobs that fit the rider's current trip: pickup within 1.5 km of a pickup they already hold. */
    public static function fitsTrip(int $riderId, array $jobs): array
    {
        $mine = \DB::fetchAll("SELECT pickup_lat, pickup_lng, seller_id FROM rider_jobs WHERE rider_id=? AND status='accepted'", [$riderId]);
        if (!$mine) return $jobs;
        foreach ($jobs as &$j) {
            $p = \DB::fetch('SELECT pickup_lat, pickup_lng, seller_id FROM rider_jobs WHERE id=?', [$j['id']]);
            foreach ($mine as $m) {
                if ((int)$m['seller_id'] === (int)$p['seller_id']) { $j['fits'] = 'Same seller as a delivery you are collecting'; break; }
                if (self::straightKm((float)$m['pickup_lat'], (float)$m['pickup_lng'], (float)$p['pickup_lat'], (float)$p['pickup_lng']) <= 1.5) { $j['fits'] = 'Pickup close to one you are collecting'; break; }
            }
        }
        unset($j);
        usort($jobs, fn($a, $b) => [empty($a['fits']), $a['to_pickup_km'] ?? 1e9] <=> [empty($b['fits']), $b['to_pickup_km'] ?? 1e9]);
        return $jobs;
    }

    /** After payment: a push to up to 20 online approved riders whose last position (30 min) is within 15 km of a pickup. */
    public static function announce(int $orderId): int
    {
        if (!dbTableExists('rider_jobs')) return 0;
        $n = 0;
        if (\IqpBox\Services\RiderDispatchService::on()) {   // v15.8: riders are offered the delivery once the seller taps "Ready for pickup"
            foreach (\DB::fetchAll("SELECT j.id, j.seller_id, o.order_ref FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.order_id=? AND j.status='open' AND j.ready_at IS NULL", [$orderId]) as $j) {
                if (function_exists('createNotification')) createNotification((int)$j['seller_id'], 'order', 'Pack ' . $j['order_ref'] . ' for an IQP Rider',
                    'The buyer paid for rider delivery. Pack the goods, then tap "Ready for pickup" on the order page; IQP then sends the nearest rider.', '/orders/' . rawurlencode($j['order_ref']));
                $n++;
            }
            return $n;
        }
        foreach (\DB::fetchAll("SELECT id, pickup_lat, pickup_lng, fee, km FROM rider_jobs WHERE order_id=? AND status='open'", [$orderId]) as $j) {
            if (dbColumnExists('riders', 'auto_accept') && \IqpBox\Services\RiderExtrasService::autoAssign((int)$j['id'])) { $n++; continue; }   // v15.7 automatic accept
            $near = [];
            foreach (\DB::fetchAll("SELECT user_id, lat, lng FROM riders WHERE status='approved' AND online=1 AND lat IS NOT NULL AND loc_at > NOW() - INTERVAL 30 MINUTE") as $r) {
                $d = self::straightKm((float)$r['lat'], (float)$r['lng'], (float)$j['pickup_lat'], (float)$j['pickup_lng']);
                if ($d <= 15) $near[] = [$d, (int)$r['user_id']];
            }
            sort($near);
            foreach (array_slice($near, 0, 20) as [$d, $uid]) {
                if (function_exists('createNotification')) createNotification($uid, 'rider', 'New delivery near you: ₦' . number_format((float)$j['fee']),
                    round($d, 1) . ' km to pickup · ' . $j['km'] . ' km trip. Open IQP Rider to take it.', riderUrl('?tab=jobs'));
                $n++;
            }
        }
        return $n;
    }

    /** The buyer rates the rider once, within 14 days of delivery. */
    public static function rate(int $buyerId, int $jobId, int $stars, string $comment = ''): void
    {
        $j = \DB::fetch('SELECT j.id, j.rider_id, j.status, j.delivered_at, o.buyer_id FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=?', [$jobId]);
        if (!$j || (int)$j['buyer_id'] !== $buyerId || !$j['rider_id']) throw new \DomainException('Delivery not found.');
        if (!in_array($j['status'], ['delivered', 'dropped'], true)) throw new \DomainException('You can rate the rider once the goods are delivered.');
        if ($j['delivered_at'] && strtotime((string)$j['delivered_at']) < time() - 14 * 86400) throw new \DomainException('Ratings close 14 days after delivery.');
        if ($stars < 1 || $stars > 5) throw new \DomainException('Choose 1 to 5 stars.');
        $comment = trim(preg_replace('/\s+/', ' ', strip_tags($comment)));
        try {
            \DB::insert('INSERT INTO rider_ratings (job_id, rider_id, buyer_id, stars, comment) VALUES (?,?,?,?,?)', [$jobId, (int)$j['rider_id'], $buyerId, $stars, $comment !== '' ? mb_substr($comment, 0, 280) : null]);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') throw new \DomainException('You already rated this delivery.');
            throw $e;
        }
        // v15.9: the rider sees the rating straight away (the buyer's name is not shown)
        if (function_exists('createNotification')) createNotification((int)$j['rider_id'], 'info', 'A buyer rated you ' . str_repeat('★', $stars) . str_repeat('☆', 5 - $stars),
            ($comment !== '' ? '"' . mb_substr($comment, 0, 140) . '" ' : '') . 'See your rating in IQP Rider → Profile.', riderUrl('?tab=me'));
        if ($stars <= 2 && function_exists('notifyAdmin')) notifyAdmin('Low rider rating', 'Delivery #' . $jobId . ' got ' . $stars . ' star(s)' . ($comment !== '' ? ': ' . mb_substr($comment, 0, 200) : '.'));
    }

    /** @return array{average:?float,count:int,recent:list<array>} comments are shown to the rider without the buyer's name */
    public static function ratingOf(int $riderId, int $recent = 5): array
    {
        if (!dbTableExists('rider_ratings')) return ['average' => null, 'count' => 0, 'recent' => []];
        $a = \DB::fetch('SELECT AVG(stars) a, COUNT(*) n FROM rider_ratings WHERE rider_id=?', [$riderId]);
        return ['average' => $a['n'] ? round((float)$a['a'], 1) : null, 'count' => (int)$a['n'],
            'recent' => \DB::fetchAll('SELECT stars, comment, created_at FROM rider_ratings WHERE rider_id=? ORDER BY created_at DESC LIMIT ' . max(0, min(20, $recent)), [$riderId])];
    }

    // ── what buyers, sellers and staff see ────────────────────────────

    /** Rider jobs of an order: buyers see status, rider's first name and vehicle; the seller also sees their pickup code. */
    public static function forOrder(int $orderId, int $viewerId, bool $isStaff = false): array
    {
        if (!dbTableExists('rider_jobs')) return [];
        $rated = dbTableExists('rider_ratings') ? 'rt.stars' : 'NULL';
        $tipCol = dbColumnExists('rider_jobs', 'tip') ? 'j.tip' : '0';
        $disp = \IqpBox\Services\RiderDispatchService::on();
        if ($disp) { try { \IqpBox\Services\RiderDispatchService::tick(); } catch (\Throwable $e) { error_log('rider tick: ' . $e->getMessage()); } }
        $dcols = $disp ? ', j.ready_at, j.offers, j.radius_km, j.boost, j.offer_rider, j.offer_expires, j.escalated_at, j.seller_delivers, j.open_to_all' : '';
        $rows = \DB::fetchAll('SELECT j.id, j.seller_id, j.rider_id, j.status, j.fee, j.km, j.accepted_at, j.picked_up_at, j.delivered_at, ' . $tipCol . ' AS tip' . $dcols . ', r.vehicle, r.plate, ru.name AS rider_name, ru.phone AS rider_phone, su.name AS seller, ' . $rated . ' AS rated
                               FROM rider_jobs j JOIN users su ON su.id=j.seller_id LEFT JOIN riders r ON r.user_id=j.rider_id LEFT JOIN users ru ON ru.id=j.rider_id'
                               . ($rated !== 'NULL' ? ' LEFT JOIN rider_ratings rt ON rt.job_id=j.id' : '') . ' WHERE j.order_id=? ORDER BY j.id', [$orderId]);
        return array_map(function ($r) use ($viewerId, $isStaff, $tipCol, $disp) {
            $isSeller = (int)$r['seller_id'] === $viewerId;
            $hasRider = $r['rider_id'] !== null;
            return ['id' => (int)$r['id'], 'seller_id' => (int)$r['seller_id'], 'seller' => $r['seller'], 'status' => $r['status'], 'fee' => (float)$r['fee'], 'km' => (float)$r['km'],
                'rider' => $hasRider ? explode(' ', trim((string)$r['rider_name']))[0] : null,
                'vehicle' => $hasRider ? (self::VEHICLES[$r['vehicle']] ?? $r['vehicle']) : null, 'plate' => $hasRider ? $r['plate'] : null,
                // the rider's phone is shown once they have the goods (buyer) or once they have accepted (seller)
                'rider_phone' => $hasRider && ($isStaff || ($isSeller && $r['status'] === 'accepted') || $r['status'] === 'picked_up') ? $r['rider_phone'] : null,
                'pickup_code' => ($isSeller || $isStaff) && $r['status'] === 'accepted' ? self::pickupCode((int)$r['id']) : null,
                'accepted_at' => $r['accepted_at'], 'picked_up_at' => $r['picked_up_at'], 'delivered_at' => $r['delivered_at'],
                'rated' => $r['rated'] !== null ? (int)$r['rated'] : null,
                'tip' => (float)$r['tip'],
                'dispatch' => $disp ? \IqpBox\Services\RiderDispatchService::state($r) : [], 'seller_delivers' => $disp && (int)$r['seller_delivers'] === 1,
                'can_ready' => $disp && ($isSeller || $isStaff) && $r['status'] === 'open' && !$r['ready_at'],
                'can_self_deliver' => $disp && $isSeller && $r['status'] === 'open' && $r['ready_at'] && strtotime((string)$r['ready_at']) < time() - 20 * 60,
                'can_tip' => $tipCol !== '0' && (float)$r['tip'] <= 0 && $hasRider && in_array($r['status'], ['delivered', 'dropped'], true) && $r['delivered_at'] && strtotime((string)$r['delivered_at']) > time() - 7 * 86400,
                'can_rate' => $r['rated'] === null && $hasRider && in_array($r['status'], ['delivered', 'dropped'], true) && $r['delivered_at'] && strtotime((string)$r['delivered_at']) > time() - 14 * 86400];
        }, $rows);
    }

    public static function adminList(string $status = 'applied'): array
    {
        $where = $status === 'all' ? '1' : 'r.status=?';
        return \DB::fetchAll('SELECT r.user_id, r.status, r.id_type, r.nin_last4, r.vehicle, r.plate, r.state, r.lga, r.online, r.reject_reason, r.created_at, r.reviewed_at, u.name, u.email, u.phone, u.phone_verified_at,
                                (SELECT COUNT(*) FROM rider_jobs j WHERE j.rider_id=r.user_id AND j.status IN ("delivered","dropped")) AS deliveries,
                                (SELECT ROUND(AVG(stars),1) FROM rider_ratings rr WHERE rr.rider_id=r.user_id) AS rating,
                                (SELECT COUNT(*) FROM rider_ratings rr WHERE rr.rider_id=r.user_id) AS ratings
                              FROM riders r JOIN users u ON u.id=r.user_id WHERE ' . $where . ' ORDER BY r.created_at DESC LIMIT 200', $status === 'all' ? [] : [$status]);
    }

    public static function adminJobs(int $limit = 100): array
    {
        return \DB::fetchAll('SELECT j.id, o.order_ref, j.status, j.fee, j.km, j.created_at, j.accepted_at, j.picked_up_at, j.delivered_at, j.earned_at, su.name AS seller, ru.name AS rider' . (dbColumnExists('rider_jobs', 'tip') ? ', j.tip, j.bonus, j.auto_assigned' : '') . (dbColumnExists('rider_jobs', 'ready_at') ? ', j.ready_at, j.offers, j.radius_km, j.boost, j.escalated_at, j.seller_delivers' : '') . '
                              FROM rider_jobs j JOIN orders o ON o.id=j.order_id JOIN users su ON su.id=j.seller_id LEFT JOIN users ru ON ru.id=j.rider_id ORDER BY j.id DESC LIMIT ' . max(1, min(500, $limit)));
    }

    /** Path of a rider's ID photo or selfie, for that rider or staff only. */
    public static function docPath(int $viewerId, bool $isStaff, int $riderId, string $which): ?string
    {
        if (!$isStaff && $viewerId !== $riderId) return null;
        if (!in_array($which, ['id_photo', 'selfie'], true)) return null;
        $r = \DB::fetch("SELECT $which f FROM riders WHERE user_id=?", [$riderId]);
        return $r ? PrivatePhoto::path('rider', $r['f']) : null;
    }

    /** Staff only: the full NIN, to check it. */
    public static function ninFor(int $riderId): ?string
    {
        $r = \DB::fetch('SELECT nin_enc FROM riders WHERE user_id=?', [$riderId]);
        return $r ? self::decryptNin((string)$r['nin_enc']) : null;
    }
}
