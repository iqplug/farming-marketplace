<?php
// v15.3: riders can apply before their phone is confirmed, but cannot go online or accept a delivery until it is
// (texted code, or IQP staff who called the number).
require_once __DIR__ . '/RiderTest.php';
use IqpBox\Services\RiderService as R;

return [
    'an approved rider without a confirmed phone cannot go online or accept' => function () {
        [$i, $rid] = rider_fixture(); [$oid] = rider_order($i);
        \DB::run("UPDATE users SET phone='+2348031112299', phone_verified_at=NULL WHERE id=?", [$rid]);
        v13_throws(fn() => R::setOnline($rid, true, 7.43, 3.91), 'Confirm your phone');
        R::setOnline($rid, false, null, null);   // going offline is always allowed
        $job = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        v13_throws(fn() => R::accept($rid, $job), 'Confirm your phone');
        t_equal(R::me($rid)['phone']['confirmed'], false, 'app is told');
    },
    'staff confirm the phone after calling, then the rider can work' => function () {
        [$i, $rid] = rider_fixture();
        \DB::run("UPDATE users SET phone='+2348031112299', phone_verified_at=NULL WHERE id=?", [$rid]);
        R::staffConfirmPhone(1, $rid);
        t_assert(R::phoneConfirmed($rid), 'confirmed');
        R::setOnline($rid, true, 7.43, 3.91);
        t_equal((int)\DB::fetch('SELECT online FROM riders WHERE user_id=?', [$rid])['online'], 1, 'online');
        R::setOnline($rid, false, null, null);
        \DB::run("UPDATE users SET phone=NULL, phone_verified_at=NULL WHERE id=?", [$rid]);
        v13_throws(fn() => R::staffConfirmPhone(1, $rid), 'no phone');
        \DB::run("UPDATE users SET phone='+2348031112222', phone_verified_at=NOW() WHERE id=?", [$rid]);
    },
];
