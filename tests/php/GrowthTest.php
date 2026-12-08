<?php
// v13 Phase C: farm visit (C1), cooperatives (C3), diaspora gifting (C4), harvest calendar (C5), export readiness (C6).
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\FarmProfileService as FP;
use IqpBox\Services\CooperativeService as CO;
use IqpBox\Services\GiftService as GF;
use IqpBox\Services\HarvestService as HV;
use IqpBox\Services\ExportService as EX;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
return [
    'C1 a farm page shows only what the seller entered, never an exact address, up to 6 photos' => function () {
        $i = t_db_reset_fixture(); $s = (int)$i['sellerA'];
        \DB::run('DELETE FROM farm_photos WHERE seller_id=?', [$s]); \DB::run('DELETE FROM farm_profiles WHERE seller_id=?', [$s]);
        t_equal(FP::view($s), null, 'nothing until filled in');
        v13_throws(fn() => FP::save((int)$i['buyer'], ['state' => 'Oyo', 'lga' => 'Saki West', 'crops' => 'Cassava']), 'sellers');
        FP::save($s, ['state' => 'Oyo', 'lga' => 'Saki West', 'crops' => 'Cassava, yam', 'harvest_months' => [3, 4, 13], 'about' => 'Family farm since 1998']);
        for ($k = 0; $k < 6; $k++) FP::addPhoto($s, 'uploads/farm/p' . $k . '.jpg', 'Field ' . $k);
        v13_throws(fn() => FP::addPhoto($s, 'uploads/farm/p7.jpg', ''), '6 photos');
        $v = FP::view($s); t_equal([$v['state'], $v['lga'], $v['harvest_months'], count($v['photos'])], ['Oyo', 'Saki West', [3, 4], 6], 'saved');
        t_assert(!array_key_exists('address', $v), 'no address field');
        \DB::run('DELETE FROM farm_photos WHERE seller_id=?', [$s]);   // the paths above are not real files; leave nothing that pages would try to load
    },
    'C3 a verified cooperative lists approved members\' stock; members keep their own payouts' => function () {
        $i = t_db_reset_fixture();
        \DB::run('DELETE m FROM cooperative_members m JOIN cooperatives c ON c.id=m.cooperative_id WHERE c.admin_user_id=?', [$i['sellerA']]);
        \DB::run('DELETE FROM cooperative_members WHERE user_id IN (?,?)', [$i['sellerA'], $i['sellerB']]); \DB::run('DELETE FROM cooperatives WHERE admin_user_id=?', [$i['sellerA']]);
        v13_throws(fn() => CO::create((int)$i['buyer'], 'Buyers Coop', 'Oyo'), 'farmers');
        $cid = CO::create((int)$i['sellerA'], 'Saki Cassava Growers', 'Oyo');
        v13_throws(fn() => CO::requestJoin((int)$i['sellerB'], $cid), 'not verified');
        CO::verify(1, $cid);
        CO::requestJoin((int)$i['sellerB'], $cid);
        t_equal(count(array_filter(CO::stock($cid), fn($p) => (int)$p['seller_id'] === (int)$i['sellerB'])), 0, 'pending member not listed');
        v13_throws(fn() => CO::decide((int)$i['sellerB'], $cid, (int)$i['sellerB'], true), 'not found');
        CO::decide((int)$i['sellerA'], $cid, (int)$i['sellerB'], true);
        $sellers = array_unique(array_map(fn($p) => (int)$p['seller_id'], CO::stock($cid)));
        sort($sellers); $want = [(int)$i['sellerA'], (int)$i['sellerB']]; sort($want);
        t_equal($sellers, $want, 'both members\' stock, each with its own seller');
    },
    'C4 a gift goes to the recipient; the price abroad is shown at the dated rate plus the margin' => function () use ($env) {
        $i = t_db_reset_fixture(); $ref = 'T-GIFT-' . random_int(100000, 999999);
        $oid = (int)\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,135800,0,135800,'pending','unpaid')", [$ref, $i['buyer']]);
        v13_throws(fn() => GF::attach((int)$i['sellerB'], $ref, ['recipient_name' => 'Mama Ngozi', 'recipient_phone' => '08031234567', 'recipient_address' => '12 Ogui Road, Enugu']), 'not found');
        GF::attach((int)$i['buyer'], $ref, ['recipient_name' => 'Mama Ngozi', 'recipient_phone' => '08031234567', 'recipient_address' => '12 Ogui Road, Enugu', 'message' => 'Happy Christmas']);
        $o = \DB::fetch('SELECT shipping_name, shipping_phone, shipping_addr FROM orders WHERE id=?', [$oid]);
        t_equal([$o['shipping_name'], $o['shipping_phone']], ['Mama Ngozi', '+2348031234567'], 'delivery goes to the recipient');
        \DB::run("DELETE FROM app_settings WHERE setting_key='fx_rates'");
        $q = $env(['GIFT_FX_MARGIN' => '3'], fn() => GF::quote($ref, (int)$i['buyer'], 'USD'));
        t_equal([$q['currency'], $q['amount']], ['USD', 103.0], '₦135,800 / ₦1,358 = $100 + 3%');
        v13_throws(fn() => GF::quote($ref, (int)$i['buyer'], 'NGN'), 'USD, GBP, EUR or CAD');
    },
    'C5 the calendar only holds sourced entries; in-season matches product names' => function () {
        v13_throws(fn() => HV::add(1, 'Yam', 'yam', 'Southern Nigeria', [7, 8], 'my guess', ''), 'source');
        $rows = HV::inSeason(7); t_assert(in_array('Maize (main season)', array_column($rows, 'crop'), true), 'maize in season in July');
        t_assert(!in_array('Millet', array_column($rows, 'crop'), true), 'millet not in July');
        t_assert(HV::matches('White maize 50kg', $rows), 'matches a maize product'); t_assert(!HV::matches('Dried crayfish', $rows), 'no match');
        foreach (HV::all() as $r) t_assert(str_starts_with($r['source_url'], 'https://'), 'every entry has a source link');
    },
    'C6 export-ready needs both a phytosanitary certificate and a certificate of origin, approved and in date' => function () {
        $i = t_db_reset_fixture(); $pid = (int)$i['products']['sellerA'][0]; $s = (int)$i['sellerA'];
        \DB::run('DELETE FROM export_documents WHERE product_id=?', [$pid]);
        v13_throws(fn() => EX::upload((int)$i['sellerB'], $pid, 'EU', 'phytosanitary', 'uploads/export/a.pdf', null), 'not found');
        $a = EX::upload($s, $pid, 'EU', 'phytosanitary', 'uploads/export/a.pdf', date('Y-m-d', time() + 86400 * 60));
        $b = EX::upload($s, $pid, 'EU', 'origin', 'uploads/export/b.pdf', null);
        t_equal(EX::readiness($pid), [], 'not ready while pending');
        EX::review(1, $a, 'approved', ''); EX::review(1, $b, 'approved', '');
        t_equal(EX::readiness($pid), ['EU'], 'ready for the EU');
        \DB::run('UPDATE export_documents SET expires_on = CURDATE() - INTERVAL 1 DAY WHERE id=?', [$a]);
        t_equal(EX::readiness($pid), [], 'expired certificate removes the badge');
    },
];
