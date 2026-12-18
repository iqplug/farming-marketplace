<?php
// v15.0 IQP Rider: fee, checkout choice, escrow split, approval, claiming, privacy, pickup and delivery codes, earnings.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\RiderService as R;
use IqpBox\Services\HandoverService as HO;
use IqpBox\Repositories\OrderRepository;

if (!function_exists('rider_fixture')) {
    /** Seller A has a pickup point in Ibadan (Bodija); the buyer is ~5 km away. Returns [ids, riderUserId]. */
    function rider_fixture(): array {
        $i = t_db_reset_fixture();
        \DB::run('DELETE FROM rider_jobs WHERE seller_id IN (?,?)', [$i['sellerA'], $i['sellerB']]);
        \DB::run('DELETE FROM rider_pickup_points WHERE seller_id IN (?,?)', [$i['sellerA'], $i['sellerB']]);
        R::setPickupPoint((int)$i['sellerA'], 7.4352, 3.9133, 'Bodija Market, gate 2');
        foreach (['base' => '800', 'per_km' => '150', 'max_km' => '50', 'road_factor' => '1.3', 'max_active' => '3'] as $k => $v)
            \DB::run('REPLACE INTO app_settings (setting_key, setting_value) VALUES (?,?)', ['rider_' . ($k === 'base' ? 'base_fee' : $k), $v]);
        $rid = \DB::fetch("SELECT id FROM users WHERE email='t-rider@test.local'");
        $rid = $rid ? (int)$rid['id'] : (int)\DB::insert("INSERT INTO users (name,email,password,role,status,verified) VALUES ('Ronke Rider','t-rider@test.local','x','buyer','active',1)");
        \DB::run('DELETE FROM riders WHERE user_id=?', [$rid]);
        \DB::run("INSERT INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,state) VALUES (?,'approved','x','1234','a.jpg','b.jpg','bike','Oyo')", [$rid]);
        return [$i, $rid];
    }
    /** Puts one of seller A's products and one of seller B's in the buyer's cart, creates the order with IQP Rider for A, pays it. */
    function rider_order(array $i, bool $riderForA = true): array {
        \DB::run('DELETE FROM cart WHERE user_id=?', [$i['buyer']]);
        foreach ([$i['products']['sellerA'][0], $i['products']['sellerB'][0]] as $pid) \DB::run('INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,2)', [$i['buyer'], $pid]);
        $o = (new OrderRepository())->createFromCart((int)$i['buyer'], ['name' => 'Bola', 'email' => 'b@test.local', 'phone' => '08030000000', 'address' => '12 Ring Road, Ibadan',
            'drop_lat' => 7.3900, 'drop_lng' => 3.8960, 'rider_sellers' => $riderForA ? [(int)$i['sellerA']] : []], 'paystack');
        $row = \DB::fetch('SELECT * FROM orders WHERE id=?', [$o['order_id']]);
        \IqpBox\Services\PaymentVerifyService::settle($row, 'paystack', 'RIDER-' . $o['order_ref']);
        return [(int)$o['order_id'], $o['order_ref']];
    }
}

return [
    'the fee is base + per km on the road estimate, and too far is not offered' => function () {
        [$i] = rider_fixture();
        $q = R::quote([(int)$i['sellerA'], (int)$i['sellerB']], 7.3900, 3.8960);
        $a = $q[(int)$i['sellerA']];
        t_assert($a['available'], 'seller A offered');
        t_assert($a['km'] > 5.5 && $a['km'] < 7.5, 'about 6.5 km by road: ' . $a['km']);
        t_equal($a['fee'], round(800 + 150 * $a['km'], 2), 'base + per km');
        t_assert(!$q[(int)$i['sellerB']]['available'] && str_contains($q[(int)$i['sellerB']]['why'], 'pickup'), 'seller B has no pickup point');
        $far = R::quote([(int)$i['sellerA']], 9.0765, 7.3986)[(int)$i['sellerA']];   // Abuja
        t_assert(!$far['available'] && str_contains($far['why'], 'km'), 'too far');
    },
    'checkout adds the fee, makes one job, and sellers never get the rider fee in escrow' => function () {
        [$i] = rider_fixture(); [$oid] = rider_order($i);
        $job = \DB::fetch('SELECT * FROM rider_jobs WHERE order_id=?', [$oid]);
        $o = \DB::fetch('SELECT subtotal, shipping_cost, total FROM orders WHERE id=?', [$oid]);
        t_equal((float)$o['shipping_cost'], (float)$job['fee'], 'shipping cost is the rider fee');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM rider_jobs WHERE order_id=?', [$oid])['n'], 1, 'one job (only seller A chose a rider)');
        $held = (float)\DB::fetch('SELECT COALESCE(SUM(amount_total),0) s FROM escrow_wallets WHERE order_id=?', [$oid])['s'];
        t_equal(round($held + (float)$job['fee'], 2), round((float)$o['total'], 2), 'escrow holds the order total minus the rider fee');
    },
    'the server works out the fee itself and ignores sellers without a pickup point' => function () {
        [$i] = rider_fixture();
        \DB::run('DELETE FROM cart WHERE user_id=?', [$i['buyer']]);
        \DB::run('INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)', [$i['buyer'], $i['products']['sellerB'][0]]);
        $o = (new OrderRepository())->createFromCart((int)$i['buyer'], ['name' => 'B', 'email' => 'b@test.local', 'address' => 'x', 'drop_lat' => 7.39, 'drop_lng' => 3.896, 'rider_sellers' => [(int)$i['sellerB']]], 'paystack');
        t_equal((float)\DB::fetch('SELECT shipping_cost FROM orders WHERE id=?', [$o['order_id']])['shipping_cost'], 0.0, 'no fee');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM rider_jobs WHERE order_id=?', [$o['order_id']])['n'], 0, 'no job');
    },
    'only approved riders see jobs, and before accepting they see areas, not phones or addresses' => function () {
        [$i, $rid] = rider_fixture(); [$oid] = rider_order($i);
        $jobs = R::openJobs($rid, 7.43, 3.91);
        $mine = array_values(array_filter($jobs, fn($j) => (int)$j['order_id'] === $oid));
        t_equal(count($mine), 1, 'job listed');
        $flat = json_encode($mine[0]);
        t_assert(!str_contains($flat, '0803') && !str_contains($flat, 'Ring Road') && !str_contains($flat, 'gate 2'), 'no phone or address before accepting: ' . $flat);
        \DB::run("UPDATE riders SET status='applied' WHERE user_id=?", [$rid]);
        v13_throws(fn() => R::openJobs($rid, 7.43, 3.91), 'approved');
    },
    'unpaid orders are not offered' => function () {
        [$i, $rid] = rider_fixture();
        \DB::run('DELETE FROM cart WHERE user_id=?', [$i['buyer']]);
        \DB::run('INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)', [$i['buyer'], $i['products']['sellerA'][0]]);
        $o = (new OrderRepository())->createFromCart((int)$i['buyer'], ['name' => 'B', 'email' => 'b@test.local', 'address' => 'x', 'drop_lat' => 7.39, 'drop_lng' => 3.896, 'rider_sellers' => [(int)$i['sellerA']]], 'paystack');
        t_assert(!array_filter(R::openJobs($rid, 7.43, 3.91), fn($j) => (int)$j['order_id'] === (int)$o['order_id']), 'not listed before payment');
    },
    'a job can be taken once; the rider then sees the pickup, and can give it back' => function () {
        [$i, $rid] = rider_fixture(); [$oid] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        $other = (int)\DB::insert("INSERT INTO users (name,email,password,role,status) VALUES ('Second Rider',?,'x','buyer','active')", ['t-rider2-' . random_int(1, 1e9) . '@test.local']);
        \DB::run("INSERT INTO riders (user_id,status,nin_enc,nin_last4,id_photo,selfie,vehicle,state) VALUES (?,'approved','x','9999','a.jpg','b.jpg','bike','Oyo')", [$other]);
        R::accept($rid, $jid);
        v13_throws(fn() => R::accept($other, $jid), 'taken');
        $a = R::active($rid)[0];
        t_equal($a['pickup_address'], 'Bodija Market, gate 2', 'pickup address after accepting');
        t_assert(empty($a['buyer_phone']), 'no buyer phone before pickup');
        R::release($rid, $jid);
        t_equal(\DB::fetch('SELECT status, rider_id FROM rider_jobs WHERE id=?', [$jid]), ['status' => 'open', 'rider_id' => null], 'back to open');
        \DB::run('DELETE FROM users WHERE id=?', [$other]);
    },
    'pickup needs the seller\'s code; it marks that seller dispatched and shows the buyer to the rider' => function () {
        [$i, $rid] = rider_fixture(); [$oid, $ref] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        R::accept($rid, $jid);
        $code = R::pickupCode($jid);
        t_assert(preg_match('/^\d{4}$/', $code) === 1, 'four digits');
        v13_throws(fn() => R::pickup($rid, $jid, $code === '0000' ? '1111' : '0000'), 'Wrong');
        R::pickup($rid, $jid, $code);
        t_equal(\DB::fetch('SELECT status FROM rider_jobs WHERE id=?', [$jid])['status'], 'picked_up', 'picked up');
        $sent = (int)\DB::fetch("SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND w.seller_id=? AND m.auto_release_at IS NOT NULL", [$oid, $i['sellerA']])['n'];
        t_assert($sent > 0, 'seller A dispatched (escrow clock started)');
        $a = R::active($rid)[0];
        t_equal([$a['buyer_phone'], $a['drop_address']], ['08030000000', '12 Ring Road, Ibadan'], 'buyer details after pickup');
    },
    'delivery with the buyer\'s code pays the rider into the payout balance, once' => function () {
        [$i, $rid] = rider_fixture(); [$oid, $ref] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        $before = \IqpBox\Services\PayoutService::balance($rid);
        R::accept($rid, $jid); R::pickup($rid, $jid, R::pickupCode($jid));
        $code = HO::buyerView($ref, (int)$i['buyer'])['code'];
        t_equal(R::deliver($rid, $jid, $code, null, 7.39, 3.896, 15), 'delivered', 'delivered');
        $fee = (float)\DB::fetch('SELECT fee FROM rider_jobs WHERE id=?', [$jid])['fee'];
        t_equal(round(\IqpBox\Services\PayoutService::balance($rid) - $before, 2), $fee, 'fee is withdrawable');
        R::settle(); t_equal(round(\IqpBox\Services\PayoutService::balance($rid) - $before, 2), $fee, 'not paid twice');
        v13_throws(fn() => R::deliver($rid, $jid, $code, null, null, null, null), 'not');
    },
    'a photo-only drop is paid when the order is delivered, not before' => function () {
        [$i, $rid] = rider_fixture(); [$oid, $ref] = rider_order($i, true);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        R::accept($rid, $jid); R::pickup($rid, $jid, R::pickupCode($jid));
        $before = \IqpBox\Services\PayoutService::balance($rid);
        t_equal(R::deliver($rid, $jid, '', 'storage/rider/x.jpg', null, null, null), 'dropped', 'photo only');
        R::settle(); t_equal(\IqpBox\Services\PayoutService::balance($rid), $before, 'not paid yet');
        \DB::run("UPDATE orders SET status='delivered' WHERE id=?", [$oid]); R::settle();
        t_assert(\IqpBox\Services\PayoutService::balance($rid) > $before, 'paid once the order is delivered');
    },
    'jobs not picked up in 2 hours go back to open; cancelled orders cancel their jobs' => function () {
        [$i, $rid] = rider_fixture(); [$oid] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        R::accept($rid, $jid); \DB::run('UPDATE rider_jobs SET accepted_at = NOW() - INTERVAL 3 HOUR WHERE id=?', [$jid]);
        R::settle(); t_equal(\DB::fetch('SELECT status FROM rider_jobs WHERE id=?', [$jid])['status'], 'open', 'reopened');
        \DB::run("UPDATE orders SET status='cancelled' WHERE id=?", [$oid]); R::settle();
        t_equal(\DB::fetch('SELECT status FROM rider_jobs WHERE id=?', [$jid])['status'], 'cancelled', 'cancelled with the order');
    },
    'applying stores the NIN encrypted, needs real photos, and a rejected rider can apply again' => function () {
        if (strlen((string)getenv('APP_KEY')) < 32) { t_assert(true, 'APP_KEY not set here; skipped'); return; }
        [$i, $rid] = rider_fixture(); \DB::run('DELETE FROM riders WHERE user_id=?', [$rid]);
        $img = function () { $im = imagecreatetruecolor(300, 200); imagefill($im, 0, 0, imagecolorallocate($im, 90, 120, 160)); $f = tempnam(sys_get_temp_dir(), 'rid') . '.jpg'; imagejpeg($im, $f); return $f; };
        $bad = tempnam(sys_get_temp_dir(), 'rbad'); file_put_contents($bad, '<?php echo 1;');
        v13_throws(fn() => R::apply($rid, ['nin' => '123', 'vehicle' => 'bike', 'state' => 'Oyo'], $img(), $img()), '11-digit');
        v13_throws(fn() => R::apply($rid, ['nin' => '12345678901', 'vehicle' => 'bike', 'state' => 'Oyo'], $bad, $img()), 'not a photo');
        R::apply($rid, ['nin' => '12345678901', 'vehicle' => 'tricycle', 'plate' => 'abc-123xy', 'state' => 'Oyo', 'lga' => 'Ibadan North'], $img(), $img());
        $row = \DB::fetch('SELECT * FROM riders WHERE user_id=?', [$rid]);
        t_equal([$row['status'], $row['nin_last4'], $row['plate']], ['applied', '8901', 'ABC-123XY'], 'saved');
        t_assert(!str_contains((string)$row['nin_enc'], '12345678901'), 'NIN not stored in plain');
        t_equal(R::ninFor($rid), '12345678901', 'staff can read it');
        t_assert(R::docPath($rid, false, $rid, 'selfie') !== null && R::docPath((int)$i['buyer'], false, $rid, 'selfie') === null, 'documents: the rider and staff only');
        v13_throws(fn() => R::openJobs($rid, 7.4, 3.9), 'approved');
        v13_throws(fn() => R::review((int)$i['admin'], $rid, false, ''), 'Say why');
        R::review((int)$i['admin'], $rid, false, 'The selfie is blurred');
        R::apply($rid, ['nin' => '12345678901', 'vehicle' => 'bike', 'state' => 'Oyo'], $img(), $img());
        R::review((int)$i['admin'], $rid, true);
        t_equal(R::me($rid)['rider']['status'], 'approved', 'approved after reapplying');
    },
    'refunding an order before pickup refunds the rider fee too; after pickup staff decide' => function () {
        [$i, $rid] = rider_fixture(); [$oid] = rider_order($i);
        $jid = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        $fee = (float)\DB::fetch('SELECT fee FROM rider_jobs WHERE id=?', [$jid])['fee'];
        R::accept($rid, $jid);
        \IqpBox\Services\OrderLifecycleService::changeStatus($oid, 'refunded', ['id' => (int)$i['admin']], 'test');
        $refunded = (int)\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE order_id=? AND entry_type='REFUND'", [$oid])['k'];
        $total = (int)round((float)\DB::fetch('SELECT total FROM orders WHERE id=?', [$oid])['total'] * 100);
        t_equal($refunded, $total, 'the whole order total, rider fee included, is refunded');
        t_equal(\DB::fetch('SELECT status FROM rider_jobs WHERE id=?', [$jid])['status'], 'cancelled', 'delivery cancelled');
        [$o2] = rider_order($i); $j2 = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$o2])['id'];
        R::accept($rid, $j2); R::pickup($rid, $j2, R::pickupCode($j2));
        \IqpBox\Services\OrderLifecycleService::changeStatus($o2, 'refunded', ['id' => (int)$i['admin']], 'test');
        t_equal(\DB::fetch('SELECT status FROM rider_jobs WHERE id=?', [$j2])['status'], 'picked_up', 'a rider carrying the goods is left for staff to decide');
        t_equal((int)\DB::fetch("SELECT COUNT(*) n FROM wallet_ledger WHERE order_id=? AND entry_type='REFUND' AND note LIKE '%IQP Rider%'", [$o2])['n'], 0, 'fee not refunded automatically');
    },
    'a rider cannot hold more than the active limit' => function () {
        [$i, $rid] = rider_fixture();
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('rider_max_active','1')");
        [$o1] = rider_order($i); [$o2] = rider_order($i);
        R::accept($rid, (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$o1])['id']);
        v13_throws(fn() => R::accept($rid, (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$o2])['id']), 'at a time');
    },
];
