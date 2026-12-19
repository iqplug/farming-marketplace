<?php
// v15.7 IQP Rider extras: tips, IQP bonuses, shifts, levels, automatic accept, licence expiry, busy areas, help chat.
require_once __DIR__ . '/RiderTest.php';
use IqpBox\Services\RiderService as R;
use IqpBox\Services\RiderExtrasService as X;
use IqpBox\Services\HandoverService as HO;
use IqpBox\Services\PayoutService as P;

if (!function_exists('rx_reset')) {
    function rx_reset(): void {
        foreach (['rush_pct' => '0', 'rush_hours' => '00-24', 'daily_target' => '0', 'daily_bonus' => '0', 'slot_cap' => '0'] as $k => $v)
            \DB::run('REPLACE INTO app_settings (setting_key, setting_value) VALUES (?,?)', ['rider_' . $k, $v]);
        \DB::run('DELETE FROM rider_shifts'); \DB::run('DELETE FROM rider_support');
    }
    /** A delivered job for the fixture rider; returns [ids, rider, job id, order ref]. */
    function rx_delivered(): array {
        [$i, $rid] = rider_fixture(); rx_reset(); [$oid, $ref] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        \DB::run('UPDATE rider_jobs SET created_at=NOW() - INTERVAL 5 MINUTE WHERE id=?', [$jid]);
        R::accept($rid, $jid); R::pickup($rid, $jid, R::pickupCode($jid));
        R::deliver($rid, $jid, HO::buyerView($ref, (int)$i['buyer'])['code'], null, 7.39, 3.896, 15);
        return [$i, $rid, $jid, $ref];
    }
}

return [
    'a tip comes from the buyer wallet, goes to the rider in full, once' => function () {
        [$i, $rid, $jid] = rx_delivered();
        \IqpBox\Services\WalletService::credit((int)$i['buyer'], 5000, 'topup', 'RX-' . uniqid());
        $before = P::balance($rid); $w = \IqpBox\Services\WalletService::balance((int)$i['buyer']);
        X::tip((int)$i['buyer'], $jid, 500);
        t_equal(round(P::balance($rid) - $before, 2), 500.0, 'rider balance up by the tip');
        t_equal(round($w - \IqpBox\Services\WalletService::balance((int)$i['buyer']), 2), 500.0, 'buyer wallet down by the tip');
        v13_throws(fn() => X::tip((int)$i['buyer'], $jid, 500), 'already tipped');
        v13_throws(fn() => X::tip((int)$i['sellerA'], $jid, 500), 'not found');
    },
    'IQP bonuses: rush-hour percent and the daily target, added to what the rider can withdraw' => function () {
        [$i, $rid] = rider_fixture(); rx_reset();
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('rider_rush_pct','20'),('rider_daily_target','1'),('rider_daily_bonus','1000')");
        \DB::run('DELETE FROM rider_jobs WHERE rider_id=?', [$rid]);
        [$oid, $ref] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        \DB::run('UPDATE rider_jobs SET created_at=NOW() - INTERVAL 5 MINUTE WHERE id=?', [$jid]);
        $before = P::balance($rid);
        R::accept($rid, $jid); R::pickup($rid, $jid, R::pickupCode($jid));
        R::deliver($rid, $jid, HO::buyerView($ref, (int)$i['buyer'])['code'], null, 7.39, 3.896, 15);
        $j = \DB::fetch('SELECT fee, bonus, bonus_note FROM rider_jobs WHERE id=?', [$jid]);
        t_equal((float)$j['bonus'], round((float)$j['fee'] * 0.2 + 1000, 2), 'rush 20% + daily ₦1,000');
        t_assert(str_contains($j['bonus_note'], 'rush hour') && str_contains($j['bonus_note'], '1 deliveries today'), $j['bonus_note']);
        t_equal(round(P::balance($rid) - $before, 2), round((float)$j['fee'] + (float)$j['bonus'], 2), 'fee + bonus withdrawable');
        rx_reset();
    },
    'shifts: book a 2-hour slot, the cap fills, cancel needs an hour of notice' => function () {
        [$i, $rid] = rider_fixture(); rx_reset();
        $tz = new \DateTimeZone('Africa/Lagos'); $d = (new \DateTimeImmutable('tomorrow', $tz))->setTime(10, 0)->format('Y-m-d H:i:s');
        X::book($rid, $d);
        $s = X::slots($rid); $tom = array_values(array_filter($s['days'], fn($x) => $x['date'] === substr($d, 0, 10)))[0]['slots'];   // late at night today has no slots left
        t_assert((bool)array_filter($tom, fn($x) => $x['start'] === $d && $x['mine'] && $x['booked'] === 1), 'booked and shown as mine');
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('rider_slot_cap','1')");
        $other = (int)\DB::fetch('SELECT id FROM users WHERE email=?', ['t-sellerA@test.local'])['id'] ?: (int)$i['sellerA'];
        \DB::run("INSERT IGNORE INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,state) VALUES (?,'approved','x','9','a','b','bike','Oyo')", [(int)$i['sellerB']]);
        v13_throws(fn() => X::book((int)$i['sellerB'], $d), 'full');
        v13_throws(fn() => X::book($rid, (new \DateTimeImmutable('tomorrow', $tz))->setTime(11, 0)->format('Y-m-d H:i:s')), 'slots shown');
        X::unbook($rid, $d); t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM rider_shifts WHERE rider_id=?', [$rid])['n'], 0, 'cancelled');
        \DB::run('DELETE FROM riders WHERE user_id=?', [(int)$i['sellerB']]); rx_reset();
    },
    'levels: when a higher-level rider is online, a new Bronze rider waits 60 s for fresh deliveries; nobody waits otherwise' => function () {
        [$i, $rid] = rider_fixture(); rx_reset();
        \DB::run('DELETE FROM rider_jobs WHERE rider_id=?', [$rid]);
        t_equal(X::level($rid)['level'], 'bronze', 'new rider');
        t_equal(X::waitSeconds($rid), 0, 'no better rider online: no wait');
        $o = (int)$i['sellerB'];
        \DB::run("INSERT IGNORE INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,state) VALUES (?,'approved','x','9','a','b','bike','Oyo')", [$o]);
        \DB::run('UPDATE riders SET online=1, lat=7.43, lng=3.91, loc_at=NOW() WHERE user_id=?', [$o]);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Africa/Lagos')); $a = $now->modify('-1 hour')->format('Y-m-d H:i:s'); $z = $now->modify('+1 hour')->format('Y-m-d H:i:s');
        \DB::run('INSERT INTO rider_shifts (rider_id, starts_at, ends_at) VALUES (?,?,?)', [$o, $a, $z]);   // on shift: counts as Silver
        t_equal(X::waitSeconds($rid), 60, 'Bronze waits behind an online Silver');
        [$oid] = rider_order($i);
        t_equal(count(R::openJobs($rid, 7.4352, 3.9133)), 0, 'a fresh delivery is hidden for now');
        \DB::run('INSERT INTO rider_shifts (rider_id, starts_at, ends_at) VALUES (?,?,?)', [$rid, $a, $z]);
        t_equal(X::waitSeconds($rid), 0, 'on a shift too: same level, no wait');
        \DB::run('DELETE FROM rider_shifts'); \DB::run('UPDATE rider_jobs SET created_at=NOW() - INTERVAL 2 MINUTE WHERE order_id=?', [$oid]);
        t_equal(count(R::openJobs($rid, 7.4352, 3.9133)), 1, 'visible once old enough');
        \DB::run('DELETE FROM riders WHERE user_id=?', [$o]); rx_reset();
    },
    'automatic accept: once the seller is ready, the offer to a rider who switched it on is accepted at once' => function () {
        [$i, $rid] = rider_fixture(); rx_reset();
        \DB::run('UPDATE riders SET online=1, lat=7.436, lng=3.914, loc_at=NOW(), auto_accept=1 WHERE user_id=?', [$rid]);
        [$oid] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        \DB::run('UPDATE rider_jobs SET ready_at=NULL, open_to_all=0 WHERE id=?', [$jid]);
        \IqpBox\Services\RiderDispatchService::ready((int)$i['sellerA'], $jid);
        $j = \DB::fetch('SELECT rider_id, status, auto_assigned FROM rider_jobs WHERE id=?', [$jid]);
        t_equal((int)$j['rider_id'], $rid, 'assigned'); t_equal($j['status'], 'accepted', 'accepted'); t_equal((int)$j['auto_assigned'], 1, 'flagged');
        \DB::run('UPDATE riders SET auto_accept=0, online=0 WHERE user_id=?', [$rid]);
    },
    'an expired licence blocks going online; reminders go 30 and 7 days before' => function () {
        [$i, $rid] = rider_fixture(); rx_reset();
        X::setLicence($rid, (new \DateTimeImmutable('-2 days'))->format('Y-m-d'));
        v13_throws(fn() => R::setOnline($rid, true, 7.43, 3.91), 'expired');
        X::setLicence($rid, (new \DateTimeImmutable('+5 days'))->format('Y-m-d'));
        R::setOnline($rid, true, 7.43, 3.91);
        \DB::run('DELETE FROM notifications WHERE user_id=?', [$rid]);
        t_assert(X::licenceReminders() >= 1, 'a reminder went');
        t_assert((bool)\DB::fetch("SELECT id FROM notifications WHERE user_id=? AND title='Licence expires soon'", [$rid]), 'rider told');
        t_equal(X::licenceReminders(), 0, 'not twice for the same step');
        X::setLicence($rid, ''); R::setOnline($rid, false, null, null);
        v13_throws(fn() => X::setLicence($rid, '2026-02-31'), 'expiry date');
    },
    'busy areas count real deliveries; help chat goes both ways' => function () {
        [$i, $rid] = rider_fixture(); rx_reset(); rider_order($i);
        $h = X::heat(); t_assert(count($h) >= 1 && $h[0]['w'] == 1.0 && abs($h[0]['lat'] - 7.44) < 0.02, json_encode($h[0] ?? null));
        X::supportSend($rid, 'The seller is not at the shop');
        $in = X::supportInbox(); t_assert((bool)array_filter($in, fn($r) => (int)$r['rider_id'] === $rid && (int)$r['unread'] === 1), 'staff see it unread');
        X::supportSend($rid, 'We are calling the seller now', null, (int)$i['admin'] ?? 1);
        $t = X::supportThread($rid); t_equal(count($t), 2, 'two messages'); t_assert(!$t[0]['mine'] && $t[1]['mine'], 'newest first: staff reply, then rider');
        v13_throws(fn() => X::supportSend($rid, ' '), 'Write your message');
    },
];
