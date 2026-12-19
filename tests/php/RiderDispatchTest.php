<?php
// v15.8 dispatch: ready for pickup, one rider at a time, decline/expire moves on, widening circle, open to all,
// boost after 15 min, escalation after 60 min, the seller delivering themselves refunds the rider fee.
require_once __DIR__ . '/RiderExtrasTest.php';
use IqpBox\Services\RiderService as R;
use IqpBox\Services\RiderDispatchService as D;

if (!function_exists('rd_setup')) {
    /** Two online riders near the pickup (A at 1 km, B at 3 km) and one 8 km away (C); a paid order not yet packed. */
    function rd_setup(): array {
        [$i, $a] = rider_fixture(); rx_reset();
        \DB::run("REPLACE INTO app_settings (setting_key,setting_value) VALUES ('rider_boost','200')");
        $mk = function (string $n, float $lat, float $lng) {
            $u = (int)\DB::insert("INSERT INTO users (name,email,password,role,status,phone,phone_verified_at) VALUES (?,?,'x','buyer','active',?,NOW())", [$n, 't-rd-' . random_int(1, 1e9) . '@test.local', '+23480' . random_int(10000000, 99999999)]);
            \DB::run("INSERT INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,state,online,lat,lng,loc_at) VALUES (?,'approved','x','1','a.jpg','b.jpg','bike','Oyo',1,?,?,NOW())", [$u, $lat, $lng]);
            return $u; };
        \DB::run("UPDATE riders SET online=1, lat=7.444, lng=3.9133, loc_at=NOW(), auto_accept=0 WHERE user_id=?", [$a]);   // ~1 km north of the pickup
        $b = $mk('Bisi Rider', 7.462, 3.9133);   // ~3 km
        $c = $mk('Chidi Rider', 7.507, 3.9133);  // ~8 km
        \DB::run("UPDATE riders SET online=0 WHERE user_id NOT IN (?,?,?)", [$a, $b, $c]);
        [$oid, $ref] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        \DB::run('UPDATE rider_jobs SET ready_at=NULL, open_to_all=0, offers=0, radius_km=5, offer_rider=NULL, offer_expires=NULL, boost=0, escalated_at=NULL WHERE id=?', [$jid]);
        \DB::run('DELETE FROM rider_offers WHERE job_id=?', [$jid]);
        return [$i, $jid, $a, $b, $c, $ref];
    }
    function rd_job(int $jid): array { return \DB::fetch('SELECT * FROM rider_jobs WHERE id=?', [$jid]); }
    function rd_cleanup(array $uids): void { foreach ($uids as $u) { \DB::run('DELETE FROM rider_offers WHERE rider_id=?', [$u]); \DB::run('UPDATE rider_jobs SET rider_id=NULL WHERE rider_id=?', [$u]); \DB::run('DELETE FROM users WHERE id=?', [$u]); } }
}

return [
    'riders cannot take a delivery the seller has not packed; ready offers it to the nearest rider only' => function () {
        [$i, $jid, $a, $b, $c] = rd_setup();
        t_equal(count(R::openJobs($a, 7.444, 3.9133)), 0, 'not listed while packing');
        v13_throws(fn() => R::accept($a, $jid), 'still packing');
        D::ready((int)$i['sellerA'], $jid);
        $j = rd_job($jid); t_equal((int)$j['offer_rider'], $a, 'nearest rider offered'); t_equal((int)$j['offers'], 1, 'one offer');
        $l = R::openJobs($a, 7.444, 3.9133); t_equal(count($l), 1, 'A sees the offer'); t_assert($l[0]['offer'] && $l[0]['offer_left'] > 40, 'with a countdown');
        t_equal(count(R::openJobs($b, 7.462, 3.9133)), 0, 'B does not see it');
        v13_throws(fn() => R::accept($b, $jid), 'offered to another rider');
        rd_cleanup([$b, $c]);
    },
    'declining or letting it expire passes it on; then the circle widens; after 3 offers it is open to all' => function () {
        [$i, $jid, $a, $b, $c] = rd_setup(); D::ready((int)$i['sellerA'], $jid);
        D::decline($a, $jid);
        t_equal((int)rd_job($jid)['offer_rider'], $b, 'next nearest');
        \DB::run('UPDATE rider_jobs SET offer_expires=NOW() - INTERVAL 1 SECOND WHERE id=?', [$jid]);
        D::tick(true);
        $j = rd_job($jid); t_equal((int)$j['offer_rider'], $c, 'C at 8 km after widening'); t_equal((float)$j['radius_km'], 10.0, 'circle widened to 10 km');
        t_equal(\DB::fetch('SELECT answer FROM rider_offers WHERE job_id=? AND rider_id=?', [$jid, $b])['answer'], 'expired', 'B expired');
        D::decline($c, $jid);
        $j = rd_job($jid); t_equal((int)$j['open_to_all'], 1, 'open to all'); t_assert($j['offer_rider'] === null, 'nobody left to offer');
        R::accept($a, $jid);   // A can now take it from the list
        t_equal(rd_job($jid)['status'], 'accepted', 'taken');
        rd_cleanup([$b, $c]);
    },
    'a higher-level rider is offered first even when a little farther' => function () {
        [$i, $jid, $a, $b, $c] = rd_setup();
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Africa/Lagos'));
        \DB::run('INSERT INTO rider_shifts (rider_id, starts_at, ends_at) VALUES (?,?,?)', [$b, $now->modify('-1 hour')->format('Y-m-d H:i:s'), $now->modify('+1 hour')->format('Y-m-d H:i:s')]);
        D::ready((int)$i['sellerA'], $jid);
        t_equal((int)rd_job($jid)['offer_rider'], $b, 'B on shift goes first');
        rd_cleanup([$b, $c]); rx_reset();
    },
    'after 15 minutes IQP adds the boost (paid with the fee); after 60 the seller, buyer and staff are told' => function () {
        [$i, $jid, $a, $b, $c] = rd_setup(); D::ready((int)$i['sellerA'], $jid);
        \DB::run('UPDATE rider_jobs SET ready_at=NOW() - INTERVAL 16 MINUTE WHERE id=?', [$jid]);
        D::tick(true); t_equal((float)rd_job($jid)['boost'], 200.0, 'boost added');
        $l = R::openJobs((int)rd_job($jid)['offer_rider'], 7.45, 3.9133); t_equal($l[0]['boost'], 200.0, 'riders see the boost');
        \DB::run('DELETE FROM notifications WHERE user_id IN (?,?)', [(int)$i['sellerA'], (int)$i['buyer']]);
        \DB::run('UPDATE rider_jobs SET ready_at=NOW() - INTERVAL 61 MINUTE WHERE id=?', [$jid]);
        D::tick(true);
        t_assert((bool)rd_job($jid)['escalated_at'], 'escalated');
        t_assert((bool)\DB::fetch("SELECT id FROM notifications WHERE user_id=? AND title LIKE 'No rider yet%'", [(int)$i['sellerA']]), 'seller told');
        t_assert((bool)\DB::fetch("SELECT id FROM notifications WHERE user_id=? AND title='Still finding a rider'", [(int)$i['buyer']]), 'buyer told');
        // the boost is paid to whoever delivers
        $r = (int)rd_job($jid)['offer_rider'] ?: $a; \DB::run('UPDATE rider_jobs SET open_to_all=1, offer_rider=NULL WHERE id=?', [$jid]);
        R::accept($r, $jid); R::pickup($r, $jid, R::pickupCode($jid));
        R::deliver($r, $jid, \IqpBox\Services\HandoverService::buyerView(\DB::fetch('SELECT o.order_ref FROM orders o JOIN rider_jobs j ON j.order_id=o.id WHERE j.id=?', [$jid])['order_ref'], (int)$i['buyer'])['code'], null, 7.39, 3.896, 15);
        $j = rd_job($jid); t_equal((float)$j['bonus'], 200.0, 'boost paid as bonus'); t_assert(str_contains((string)$j['bonus_note'], 'IQP boost'), (string)$j['bonus_note']);
        rd_cleanup([$b, $c]);
    },
    'the seller may deliver it themselves: the job is cancelled and the buyer gets the rider fee back' => function () {
        [$i, $jid, $a, $b, $c] = rd_setup(); D::ready((int)$i['sellerA'], $jid);
        $fee = (float)rd_job($jid)['fee']; $w = \IqpBox\Services\WalletService::balance((int)$i['buyer']);
        v13_throws(fn() => D::sellerDelivers((int)$i['sellerB'], $jid), 'not found');
        t_equal(D::sellerDelivers((int)$i['sellerA'], $jid), $fee, 'fee returned');
        t_equal(round(\IqpBox\Services\WalletService::balance((int)$i['buyer']) - $w, 2), round($fee, 2), 'in the buyer wallet');
        $j = rd_job($jid); t_equal($j['status'], 'cancelled', 'cancelled'); t_equal((int)$j['seller_delivers'], 1, 'marked');
        v13_throws(fn() => R::accept($a, $jid), 'Another rider');
        rd_cleanup([$b, $c]);
    },
];
