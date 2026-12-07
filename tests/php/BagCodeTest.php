<?php
// Bag QR codes (v12 Next, "farm passport"): a seller makes a code for a batch of their own product; anyone with the code
// sees where it came from; updates are the seller's only; withdrawn codes say so.
use IqpBox\Services\BagCodeService as BC;
$ids = fn() => t_db_reset_fixture();
$mk = function (array $i, array $over = []) {
    return BC::create($i['sellerA'], $over + ['product_id' => $i['products']['sellerA'][0], 'quantity' => 500, 'unit' => 'kg', 'bags' => 10,
        'farm_location' => 'Iseyin, Oyo State', 'harvested_on' => '2026-11-20', 'packed_on' => '2026-11-25', 'batch_label' => 'Garri lot 7']);
};
return [
    'a code is made for the seller\'s own product, readable and hard to mistype' => function () use ($ids, $mk) {
        $i = $ids(); $p = $mk($i);
        t_assert(preg_match('/^[A-HJ-NP-Z2-9]{10}$/', $p['code']) === 1, 'no 0/O/1/I: ' . $p['code']);
        $pub = BC::publicView($p['code'], false);
        t_equal([$pub['farm_location'], $pub['bags'], $pub['seller']], ['Iseyin, Oyo State', 10, 'Amaka SellerA'], 'public details');
        t_equal($pub['events'][0]['event'], 'created', 'history starts');
        t_assert(!array_key_exists('seller_id', $pub) && !array_key_exists('email', $pub), 'no private data');
    },
    'another seller\'s product, bad dates and silly numbers are refused' => function () use ($ids, $mk) {
        $i = $ids();
        foreach ([['product_id' => $i['products']['sellerB'][0]], ['harvested_on' => '2099-01-01'], ['packed_on' => '2026-11-01'], ['bags' => 0], ['quantity' => -5], ['farm_location' => 'x']] as $bad) {
            $threw = false; try { $mk($i, $bad); } catch (\DomainException $e) { $threw = true; } t_assert($threw, json_encode($bad));
        }
    },
    'only the seller adds updates, and a withdrawn code says so' => function () use ($ids, $mk) {
        $i = $ids(); $p = $mk($i);
        BC::addEvent($i['sellerA'], $p['id'], 'shipped', 'Left Iseyin by truck, waybill 4471');
        $threw = false; try { BC::addEvent($i['sellerB'], $p['id'], 'note', 'not mine'); } catch (\DomainException $e) { $threw = true; } t_assert($threw, 'other seller refused');
        $threw = false; try { BC::addEvent($i['sellerA'], $p['id'], 'delivered', 'x'); } catch (\DomainException $e) { $threw = true; } t_assert($threw, 'unknown update type refused');
        BC::withdraw($i['sellerA'], $p['id']);
        $pub = BC::publicView($p['code'], false);
        t_equal($pub['status'], 'withdrawn', 'withdrawn'); t_equal(end($pub['events'])['event'], 'withdrawn', 'logged');
    },
    'scans are counted; unknown codes give nothing' => function () use ($ids, $mk) {
        $i = $ids(); $p = $mk($i); \DB::run("DELETE FROM rate_limits WHERE bucket='bag_scan'");
        BC::publicView($p['code'], true); BC::publicView($p['code'], true);
        t_equal((int)\DB::fetch('SELECT scans FROM farm_passports WHERE id=?', [$p['id']])['scans'], 1, 'same visitor counted once an hour');
        t_equal(BC::publicView('ZZZZZZZZZZ', true), null, 'unknown'); t_equal(BC::publicView("x' OR 1=1", true), null, 'junk');
    },
    '(cleanup)' => function () use ($ids) { $i = $ids(); \DB::run('DELETE e FROM farm_passport_events e JOIN farm_passports p ON p.id=e.passport_id WHERE p.seller_id=?', [$i['sellerA']]); \DB::run('DELETE FROM farm_passports WHERE seller_id=?', [$i['sellerA']]); t_assert(true, ''); },
];
