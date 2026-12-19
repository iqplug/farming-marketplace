<?php

namespace IqpBox\Services;

use IqpBox\Services\RiderService as R;
use IqpBox\Services\RiderExtrasService as X;

/**
 * v15.8 dispatch, as delivery apps such as Glovo do it, for IQP:
 *  1. When the buyer pays, the seller is told to pack; the job waits ("seller is packing").
 *  2. The seller taps "Ready for pickup". Then the delivery is offered to ONE rider at a time: the best online rider
 *     nearby whose vehicle can carry the load and who has room (higher level first, then nearest). They have 45 s to
 *     accept or decline; then it goes to the next rider. Riders with automatic accept take it at once.
 *  3. When nobody suitable is left, the circle widens 5 → 10 → 20 → 40 km. After 3 unanswered offers, or when
 *     nobody is in reach, the delivery is also listed for every nearby rider (first to accept gets it).
 *  4. 15 minutes after ready with no rider: IQP adds a boost to the fee (setting rider_boost, ₦200 by default).
 *  5. 60 minutes: the seller, the buyer and IQP staff are told; the seller may deliver it themselves, and the buyer
 *     gets the rider fee back in their IQP wallet.
 * Timers run lazily (whenever riders, sellers or buyers load anything) and from cron/reconcile_payments.php.
 */
final class RiderDispatchService
{
    public const OFFER_SECONDS = 45;
    public const RADII = [5.0, 10.0, 20.0, 40.0];
    public const BOOST_AFTER_MIN = 15;
    public const ESCALATE_AFTER_MIN = 60;
    private const OPEN_AFTER_OFFERS = 3;

    public static function on(): bool { return dbColumnExists('rider_jobs', 'ready_at'); }
    public static function boostAmount(): float
    {
        return max(0.0, min(10000.0, (float)(\DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='rider_boost'")['v'] ?? 200)));
    }

    /** The seller says the goods are packed. */
    public static function ready(int $sellerId, int $jobId): void
    {
        $j = \DB::fetch('SELECT j.id, j.seller_id, j.status, j.ready_at, o.order_ref, o.buyer_id FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=?', [$jobId]);
        if (!$j || (int)$j['seller_id'] !== $sellerId) throw new \DomainException('Delivery not found.');
        if ($j['status'] !== 'open') throw new \DomainException('A rider already has this delivery.');
        if ($j['ready_at']) return;
        \DB::run('UPDATE rider_jobs SET ready_at=NOW() WHERE id=? AND ready_at IS NULL', [$jobId]);
        if (function_exists('createNotification')) createNotification((int)$j['buyer_id'], 'order', 'Your order is packed', 'The seller has packed ' . $j['order_ref'] . '. IQP is finding a rider now.', '/orders/' . rawurlencode($j['order_ref']));
        self::next($jobId);
    }

    /** Offer the job to the next suitable rider (widening the circle when needed). Returns the rider offered, or null. */
    public static function next(int $jobId): ?int
    {
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            $j = \DB::fetch("SELECT * FROM rider_jobs WHERE id=? FOR UPDATE", [$jobId]);
            if (!$j || $j['status'] !== 'open' || !$j['ready_at'] || (int)$j['seller_delivers']) { if ($own) $pdo->commit(); return null; }
            if ($j['offer_rider'] && $j['offer_expires'] && strtotime((string)$j['offer_expires']) > time()) { if ($own) $pdo->commit(); return (int)$j['offer_rider']; }   // still waiting for an answer
            $radius = (float)$j['radius_km']; $pick = null;
            foreach (self::RADII as $r) {
                if ($r < $radius) continue;
                $pick = self::candidate($j, $r);
                if ($pick) { $radius = $r; break; }
            }
            if (!$pick) {   // nobody in reach right now: list it for everyone nearby and wait
                \DB::run('UPDATE rider_jobs SET offer_rider=NULL, offer_expires=NULL, radius_km=?, open_to_all=1 WHERE id=?', [self::RADII[count(self::RADII) - 1], $jobId]);
                if ($own) $pdo->commit(); return null;
            }
            [$uid, $km] = $pick;
            \DB::run('UPDATE rider_jobs SET offer_rider=?, offer_expires=NOW() + INTERVAL ' . self::OFFER_SECONDS . ' SECOND, offers=offers+1, radius_km=?, open_to_all=IF(offers+1>?,1,open_to_all) WHERE id=?',
                [$uid, $radius, self::OPEN_AFTER_OFFERS, $jobId]);
            \DB::run('INSERT IGNORE INTO rider_offers (job_id, rider_id, km) VALUES (?,?,?)', [$jobId, $uid, round($km, 1)]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        // automatic accept: take it now
        if ((int)(\DB::fetch('SELECT auto_accept FROM riders WHERE user_id=?', [$uid])['auto_accept'] ?? 0) === 1) {
            try { R::accept($uid, $jobId); \DB::run('UPDATE rider_jobs SET auto_assigned=1 WHERE id=?', [$jobId]); self::answer($jobId, $uid, 'accepted');
                if (function_exists('createNotification')) createNotification($uid, 'rider', 'New delivery accepted for you', 'Automatic accept took a delivery ' . round($km, 1) . ' km away. Open IQP Rider for the pickup.', riderUrl('?tab=active'));
                return $uid; }
            catch (\DomainException $e) { self::answer($jobId, $uid, 'declined'); \DB::run('UPDATE rider_jobs SET offer_rider=NULL, offer_expires=NULL WHERE id=?', [$jobId]); return self::next($jobId); }
        }
        $fee = (float)$j['fee'] + (float)$j['boost'];
        if (function_exists('createNotification')) createNotification($uid, 'rider', 'Delivery offer: ₦' . number_format($fee) . ' — ' . self::OFFER_SECONDS . ' s to accept',
            round($km, 1) . ' km to the pickup · ' . $j['km'] . ' km trip. Open IQP Rider to accept.', riderUrl('?tab=jobs'));
        return $uid;
    }

    /** Best rider for this job within $radius km, who has not been offered it yet: higher level first, then nearest. */
    private static function candidate(array $j, float $radius): ?array
    {
        $s = R::settings(); $kg = R::jobKgPublic((int)$j['order_id'], (int)$j['seller_id']);
        $today = (new \DateTimeImmutable('now', new \DateTimeZone('Africa/Lagos')))->format('Y-m-d');
        $rows = \DB::fetchAll("SELECT r.user_id, r.lat, r.lng, r.vehicle, r.licence_expires,
                                      (SELECT COUNT(*) FROM rider_jobs a WHERE a.rider_id=r.user_id AND a.status IN ('accepted','picked_up')) busy
                               FROM riders r JOIN users u ON u.id=r.user_id
                               WHERE r.status='approved' AND r.online=1 AND r.lat IS NOT NULL AND r.loc_at > NOW() - INTERVAL 15 MINUTE
                                 AND u.phone_verified_at IS NOT NULL
                                 AND r.user_id NOT IN (SELECT rider_id FROM rider_offers WHERE job_id=?)", [(int)$j['id']]);
        $best = null;
        foreach ($rows as $r) {
            if ((int)$r['busy'] >= $s['max_active']) continue;
            if ($r['licence_expires'] && $r['licence_expires'] < $today) continue;
            if ($kg > (R::CAPACITY_KG[$r['vehicle']] ?? 60)) continue;
            $d = R::straightKm((float)$r['lat'], (float)$r['lng'], (float)$j['pickup_lat'], (float)$j['pickup_lng']);
            if ($d > $radius) continue;
            $lvl = ['gold' => 2, 'silver' => 1, 'bronze' => 0][X::level((int)$r['user_id'])['level']] + (X::onShift((int)$r['user_id']) ? 1 : 0);
            $key = [-$lvl, $d];
            if (!$best || $key < $best[0]) $best = [$key, (int)$r['user_id'], $d];
        }
        return $best ? [$best[1], $best[2]] : null;
    }

    private static function answer(int $jobId, int $riderId, string $a): void
    {
        \DB::run('UPDATE rider_offers SET answer=?, answered_at=NOW() WHERE job_id=? AND rider_id=? AND answer IS NULL', [$a, $jobId, $riderId]);
    }

    /** The offered rider says no: offer it to the next one. */
    public static function decline(int $riderId, int $jobId): void
    {
        $n = \DB::run('UPDATE rider_jobs SET offer_rider=NULL, offer_expires=NULL WHERE id=? AND offer_rider=? AND status="open"', [$jobId, $riderId]);
        if ($n !== 1) throw new \DomainException('This offer has already moved on.');
        self::answer($jobId, $riderId, 'declined');
        self::next($jobId);
    }

    /** Called by RiderService::accept before claiming: only the offered rider, or anyone once it is open to all. */
    public static function mayAccept(int $riderId, array $j): void
    {
        if (!self::on()) return;
        if (!$j['ready_at']) throw new \DomainException('The seller is still packing this order.');
        $offered = $j['offer_rider'] && strtotime((string)$j['offer_expires']) > time();
        if ($offered && (int)$j['offer_rider'] !== $riderId) throw new \DomainException('This delivery is offered to another rider right now.');
        if (!$offered && !(int)$j['open_to_all'] && (int)$j['offer_rider'] !== $riderId) throw new \DomainException('This delivery is not offered to you.');
    }

    public static function accepted(int $riderId, int $jobId): void
    {
        if (!self::on()) return;
        self::answer($jobId, $riderId, 'accepted');
        \DB::run('UPDATE rider_jobs SET offer_rider=NULL, offer_expires=NULL WHERE id=?', [$jobId]);
    }

    /** Timers: expired offers move on; boost after 15 min; escalate after 60 min. Cheap enough to run on every poll. */
    public static function tick(bool $force = false): array
    {
        if (!self::on()) return ['moved' => 0, 'boosted' => 0, 'escalated' => 0];
        if (!$force && function_exists('cache_get')) { if (cache_get('rider_dispatch_tick', 8) !== null) return ['moved' => 0, 'boosted' => 0, 'escalated' => 0]; cache_set('rider_dispatch_tick', 1, 8); }
        $moved = 0; $boosted = 0; $esc = 0;
        foreach (\DB::fetchAll("SELECT id, offer_rider FROM rider_jobs WHERE status='open' AND offer_rider IS NOT NULL AND offer_expires < NOW() LIMIT 50") as $r) {
            if (\DB::run('UPDATE rider_jobs SET offer_rider=NULL, offer_expires=NULL WHERE id=? AND offer_rider=? AND offer_expires < NOW()', [(int)$r['id'], (int)$r['offer_rider']]) === 1) {
                self::answer((int)$r['id'], (int)$r['offer_rider'], 'expired'); self::next((int)$r['id']); $moved++;
            }
        }
        // ready jobs nobody is being offered (e.g. no rider was online): try again
        foreach (\DB::fetchAll("SELECT id FROM rider_jobs WHERE status='open' AND ready_at IS NOT NULL AND offer_rider IS NULL AND seller_delivers=0 LIMIT 50") as $r) self::next((int)$r['id']);
        $boost = self::boostAmount();
        if ($boost > 0) foreach (\DB::fetchAll("SELECT j.id, j.fee FROM rider_jobs j WHERE j.status='open' AND j.boost=0 AND j.seller_delivers=0 AND j.ready_at < NOW() - INTERVAL " . self::BOOST_AFTER_MIN . " MINUTE LIMIT 50") as $r) {
            if (\DB::run('UPDATE rider_jobs SET boost=? WHERE id=? AND boost=0', [$boost, (int)$r['id']]) === 1) {
                $boosted++;
                \DB::run('DELETE FROM rider_offers WHERE job_id=? AND answer IN ("declined","expired")', [(int)$r['id']]);   // riders who said no may want it now
                \DB::run('UPDATE rider_jobs SET radius_km=? WHERE id=?', [self::RADII[0], (int)$r['id']]);
            }
        }
        foreach (\DB::fetchAll("SELECT j.id, j.seller_id, o.buyer_id, o.order_ref FROM rider_jobs j JOIN orders o ON o.id=j.order_id
                                WHERE j.status='open' AND j.escalated_at IS NULL AND j.seller_delivers=0 AND j.ready_at < NOW() - INTERVAL " . self::ESCALATE_AFTER_MIN . " MINUTE LIMIT 50") as $r) {
            if (\DB::run('UPDATE rider_jobs SET escalated_at=NOW() WHERE id=? AND escalated_at IS NULL', [(int)$r['id']]) !== 1) continue;
            $esc++;
            $link = '/orders/' . rawurlencode($r['order_ref']);
            if (function_exists('createNotification')) {
                createNotification((int)$r['seller_id'], 'alert', 'No rider yet for ' . $r['order_ref'], 'IQP is still looking. You can deliver it yourself from the order page; the buyer then gets the rider fee back.', $link);
                createNotification((int)$r['buyer_id'], 'order', 'Still finding a rider', 'No rider has taken ' . $r['order_ref'] . ' yet. IQP is on it; the seller may bring it themselves, in which case you get the rider fee back.', $link);
            }
            if (function_exists('notifyAdmin')) notifyAdmin('Delivery waiting an hour', $r['order_ref'] . ' (delivery #' . (int)$r['id'] . ') has had no rider for 60 minutes. Call a rider or the seller.');
        }
        return ['moved' => $moved, 'boosted' => $boosted, 'escalated' => $esc];
    }

    /** The seller delivers it themselves: the job is cancelled and the buyer gets the rider fee in their IQP wallet. */
    public static function sellerDelivers(int $sellerId, int $jobId): float
    {
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            $j = \DB::fetch('SELECT j.*, o.buyer_id, o.order_ref FROM rider_jobs j JOIN orders o ON o.id=j.order_id WHERE j.id=? FOR UPDATE', [$jobId]);
            if (!$j || (int)$j['seller_id'] !== $sellerId) throw new \DomainException('Delivery not found.');
            if ($j['status'] !== 'open') throw new \DomainException('A rider already has this delivery.');
            \DB::run("UPDATE rider_jobs SET status='cancelled', cancelled_at=NOW(), seller_delivers=1, offer_rider=NULL, offer_expires=NULL WHERE id=?", [$jobId]);
            $fee = (float)$j['fee'];
            if ($fee > 0) WalletService::credit((int)$j['buyer_id'], $fee, 'rider_refund', 'RFR-' . $jobId, 'IQP Rider fee back: the seller delivers ' . $j['order_ref']);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (function_exists('createNotification')) createNotification((int)$j['buyer_id'], 'order', 'The seller is bringing your order', 'The seller delivers ' . $j['order_ref'] . ' themselves. The ₦' . number_format($fee, 2) . ' rider fee is back in your IQP wallet. Give your handover code only when you have the goods.', '/orders/' . rawurlencode($j['order_ref']));
        return $fee;
    }

    /** For the order page: what the dispatch is doing now. */
    public static function state(array $j): array
    {
        if (!self::on() || $j['status'] !== 'open') return [];
        $offers = (int)$j['offers'];
        return ['ready' => (bool)$j['ready_at'], 'offers' => $offers, 'radius_km' => (float)$j['radius_km'], 'boost' => (float)$j['boost'],
            'offering' => $j['offer_rider'] && strtotime((string)$j['offer_expires']) > time(), 'escalated' => (bool)$j['escalated_at'],
            'minutes' => $j['ready_at'] ? (int)floor((time() - strtotime((string)$j['ready_at'])) / 60) : null];
    }
}
