<?php
// v15.2: "I'll collect it myself", live movers in Farm World, rider vehicle sizes and large loads.
require_once __DIR__ . '/RiderTest.php';
use IqpBox\Services\RiderService as R;
use IqpBox\Services\SelfPickupService as SP;
use IqpBox\Services\LiveMoversService as LM;
use IqpBox\Services\HandoverService as HO;
use IqpBox\Repositories\OrderRepository;

if (!function_exists('sp_order')) {
    /** Buyer orders from seller A (collect myself) and seller B (seller arranges), and pays. */
    function sp_order(array $i, array $extra = []): array {
        \DB::run('DELETE FROM self_pickups WHERE buyer_id=?', [$i['buyer']]);
        \DB::run('DELETE FROM cart WHERE user_id=?', [$i['buyer']]);
        foreach ([$i['products']['sellerA'][0], $i['products']['sellerB'][0]] as $pid) \DB::run('INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,2)', [$i['buyer'], $pid]);
        $o = (new OrderRepository())->createFromCart((int)$i['buyer'], ['name' => 'Bola', 'email' => 'b@test.local', 'phone' => '08030000000', 'address' => '12 Ring Road, Ibadan',
            'pickup_sellers' => [(int)$i['sellerA'], (int)$i['sellerB']]] + $extra, 'paystack');
        $row = \DB::fetch('SELECT * FROM orders WHERE id=?', [$o['order_id']]);
        \IqpBox\Services\PaymentVerifyService::settle($row, 'paystack', 'SP-' . $o['order_ref']);
        return [(int)$o['order_id'], $o['order_ref']];
    }
    function sp_city(): int { return (int)\DB::fetch("SELECT id FROM world_cities WHERE slug='ibadan'")['id']; }
}

return [
    'collect myself makes a free collection only for sellers with a pickup point' => function () {
        [$i] = rider_fixture(); [$oid] = sp_order($i);
        $rows = \DB::fetchAll('SELECT seller_id, status, pickup_address FROM self_pickups WHERE order_id=?', [$oid]);
        t_equal(count($rows), 1, 'only seller A (B has no pickup point)');
        t_equal((int)$rows[0]['seller_id'], (int)$i['sellerA'], 'seller A');
        t_equal($rows[0]['pickup_address'], 'Bodija Market, gate 2', 'pickup address copied');
        t_equal((float)\DB::fetch('SELECT shipping_cost FROM orders WHERE id=?', [$oid])['shipping_cost'], 0.0, 'no delivery fee');
    },
    'a seller is never both collected and rider-delivered' => function () {
        [$i] = rider_fixture(); [$oid] = sp_order($i, ['drop_lat' => 7.39, 'drop_lng' => 3.896, 'rider_sellers' => [(int)$i['sellerA']]]);
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM rider_jobs WHERE order_id=?', [$oid])['n'], 1, 'rider job kept');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM self_pickups WHERE order_id=?', [$oid])['n'], 0, 'no collection for the same seller');
    },
    'the trip: start, ping, the seller sees the buyer coming, the code hands it over' => function () {
        [$i] = rider_fixture(); [$oid, $ref] = sp_order($i);
        $A = (int)$i['sellerA']; $B = (int)$i['buyer'];
        t_equal(SP::ping($B, 7.40, 3.90), 0, 'no ping stored before the trip starts');
        SP::start($B, $ref, $A);
        t_assert((bool)\DB::fetch("SELECT 1 x FROM notifications WHERE user_id=? AND title LIKE '%on the way to collect%'", [$A]), 'seller told');
        t_equal(SP::ping($B, 7.42, 3.905), 1, 'ping stored');
        $seller = SP::forOrder($ref, $A)[0];
        t_assert($seller['live'] && $seller['role'] === 'seller' && $seller['km_left'] > 0, 'seller sees a live position and distance');
        t_assert($seller['seller_phone'] === null, 'seller does not get their own phone back');
        $buyer = SP::forOrder($ref, $B)[0];
        t_equal($buyer['role'], 'buyer', 'buyer view');
        t_equal(SP::forOrder($ref, (int)$i['sellerB']), [], 'other seller sees nothing');
        v13_throws(fn() => SP::collect($A, $ref, '000000'), '');
        SP::collect($A, $ref, HO::code($oid));
        $r = \DB::fetch('SELECT status, lat FROM self_pickups WHERE order_id=?', [$oid]);
        t_equal($r['status'], 'collected', 'collected');
        t_assert($r['lat'] === null, 'position wiped after collection');
        t_assert((bool)\DB::fetch('SELECT 1 x FROM order_handover WHERE order_id=? AND seller_id=?', [$oid, $A]), 'handover recorded with the code');
        v13_throws(fn() => SP::start($B, $ref, $A), 'already');
    },
    'only the buyer can start or stop, and an unpaid order cannot start' => function () {
        [$i] = rider_fixture();
        \DB::run('DELETE FROM cart WHERE user_id=?', [$i['buyer']]);
        \DB::run('INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,1)', [$i['buyer'], $i['products']['sellerA'][0]]);
        $o = (new OrderRepository())->createFromCart((int)$i['buyer'], ['name' => 'B', 'email' => 'b@test.local', 'address' => 'x', 'pickup_sellers' => [(int)$i['sellerA']]], 'paystack');
        v13_throws(fn() => SP::start((int)$i['buyer'], $o['order_ref'], (int)$i['sellerA']), 'Pay');
        v13_throws(fn() => SP::start((int)$i['sellerB'], $o['order_ref'], (int)$i['sellerA']), 'not found');
    },
    'Farm World shows riders anonymously to everyone and named to their own buyer, seller and themselves' => function () {
        [$i, $rid] = rider_fixture(); [$oid] = rider_order($i);
        \DB::run('UPDATE riders SET online=1, lat=7.3910, lng=3.9012, loc_at=NOW() WHERE user_id=?', [$rid]);
        $job = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        R::accept($rid, $job);
        $find = fn($v) => array_values(array_filter(LM::forCity(sp_city(), $v)['riders'], fn($r) => $r['key'] === 'r' . substr(hash('sha256', 'rider:' . $rid), 0, 10)));
        $pub = $find(null)[0];
        t_equal($pub['doing'], 'to_pickup', 'going to the pickup');
        t_equal($pub['vehicle'], 'bike', 'vehicle shown');
        t_assert(!isset($pub['name']) && !isset($pub['ref']) && !$pub['mine'], 'anonymous to the public');
        t_assert(!str_contains(json_encode($pub), (string)$rid), 'no user id');
        $buyer = $find((int)$i['buyer'])[0];
        t_assert($buyer['mine'] && $buyer['name'] === 'Ronke' && isset($buyer['ref']), 'buyer sees their rider by name');
        t_assert($find($rid)[0]['you'] === true, 'rider sees themselves');
        t_assert($find((int)$i['sellerB'])[0]['mine'] === false, 'seller B is not part of that job');
        \DB::run('UPDATE riders SET loc_at=NOW() - INTERVAL 20 MINUTE WHERE user_id=?', [$rid]);
        t_equal($find(null), [], 'stale positions are not shown');
    },
    'Farm World shows a self-pickup trip only to that buyer and seller' => function () {
        [$i] = rider_fixture(); [$oid, $ref] = sp_order($i);
        SP::start((int)$i['buyer'], $ref, (int)$i['sellerA']); SP::ping((int)$i['buyer'], 7.40, 3.91);
        t_equal(count(LM::forCity(sp_city(), (int)$i['sellerA'])['pickups']), 1, 'seller sees the buyer coming');
        t_equal(LM::forCity(sp_city(), (int)$i['buyer'])['pickups'][0]['role'], 'buyer', 'buyer sees their trip');
        t_equal(LM::forCity(sp_city(), (int)$i['sellerB'])['pickups'], [], 'others do not');
        t_equal(LM::forCity(sp_city(), null)['pickups'], [], 'guests do not');
    },
    'loads: kg and litres count, a bike is not offered a heavy job, trucks are' => function () {
        t_equal(R::loadKg([['unit' => 'kg', 'qty' => 50], ['unit' => 'litre', 'qty' => 20], ['unit' => 'bunch', 'qty' => 9]]), 70.0, '50 kg + 20 L');
        t_equal(R::vehicleFor(40), 'bike', 'small load'); t_equal(R::vehicleFor(800), 'van', 'medium'); t_equal(R::vehicleFor(5000), 'truck', 'large');
        [$i, $rid] = rider_fixture(); [$oid] = rider_order($i);
        \DB::run("UPDATE order_items SET qty=400, unit='kg' WHERE order_id=? AND seller_id=?", [$oid, $i['sellerA']]);
        t_assert(!array_filter(R::openJobs($rid, 7.43, 3.91), fn($j) => (int)$j['order_id'] === $oid), 'bike does not see a 400 kg job');
        $job = (int)\DB::fetch('SELECT id FROM rider_jobs WHERE order_id=?', [$oid])['id'];
        v13_throws(fn() => R::accept($rid, $job), 'too heavy');
        \DB::run("UPDATE riders SET vehicle='truck' WHERE user_id=?", [$rid]);
        $j = array_values(array_filter(R::openJobs($rid, 7.43, 3.91), fn($j) => (int)$j['order_id'] === $oid));
        t_assert($j && $j[0]['kg'] == 400.0, 'truck sees it with its weight');
    },
    'large loads use the large-load rates, and are not offered until staff set them' => function () {
        [$i] = rider_fixture();
        \DB::run("DELETE FROM app_settings WHERE setting_key IN ('rider_large_base_fee','rider_large_per_km')");
        $q = R::quote([(int)$i['sellerA']], 7.39, 3.896, [(int)$i['sellerA'] => 500])[(int)$i['sellerA']];
        t_assert(!$q['available'] && str_contains($q['why'], 'van or truck'), 'not offered without rates');
        R::saveSettings(['large_base_fee' => 5000, 'large_per_km' => 400], 1);
        $q = R::quote([(int)$i['sellerA']], 7.39, 3.896, [(int)$i['sellerA'] => 500])[(int)$i['sellerA']];
        t_assert($q['available'] && $q['large'], 'offered');
        t_equal($q['fee'], round(5000 + 400 * $q['km'], 2), 'large base + per km');
        $small = R::quote([(int)$i['sellerA']], 7.39, 3.896, [(int)$i['sellerA'] => 20])[(int)$i['sellerA']];
        t_equal($small['fee'], round(800 + 150 * $small['km'], 2), 'small loads keep the normal rates');
        \DB::run("DELETE FROM app_settings WHERE setting_key IN ('rider_large_base_fee','rider_large_per_km')");
    },
];
