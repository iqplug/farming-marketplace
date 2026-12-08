<?php
// v13 A2: quality grades. Staff write grade guides; the seller grades each line with a photo at dispatch; an inspector
// (staff) can override; the buyer can dispute a grade, which opens a dispute and holds that seller's escrow.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\QualityService as Q;
return [
    'guides need a description; grades are A, B or C' => function () {
        $cat = (int)\DB::fetch('SELECT id FROM categories WHERE active=1 ORDER BY id LIMIT 1')['id'];
        v13_throws(fn() => Q::setGuide(1, $cat, 'D', 'nope', ''), 'A, B or C');
        Q::setGuide(1, $cat, 'A', 'Dry, clean, no stones, even colour', 'IQP staff check list');
        t_equal(Q::guides($cat)[0]['grade'], 'A', 'saved');
    },
    'the seller grades only their own paid line, with a photo; the inspector overrides' => function () {
        [$i, $oid, $ref, $item] = v13_paid_order();
        v13_throws(fn() => Q::grade((int)$i['sellerB'], $item, 'A', ['uploads/q/1.jpg'], false), 'not found');
        v13_throws(fn() => Q::grade((int)$i['sellerA'], $item, 'A', [], false), 'photo');
        Q::grade((int)$i['sellerA'], $item, 'A', ['uploads/q/1.jpg'], false);
        t_equal(Q::forOrder($oid)[$item]['grade'], 'A', 'seller grade');
        Q::grade(1, $item, 'B', [], true);
        $g = Q::forOrder($oid)[$item]; t_equal([$g['grade'], $g['role']], ['B', 'inspector'], 'inspector wins');
        $rec = Q::sellerRecord((int)$i['sellerA']); t_assert(($rec['B'] ?? 0) >= 1, 'record counts the latest grade');
    },
    'a buyer can dispute a grade once, which opens a dispute' => function () {
        [$i, $oid, $ref, $item] = v13_paid_order();
        Q::grade((int)$i['sellerA'], $item, 'A', ['uploads/q/2.jpg'], false);
        v13_throws(fn() => Q::dispute((int)$i['sellerB'], $item, 'not grade A'), 'not found');
        Q::dispute((int)$i['buyer'], $item, 'Many stones, not grade A');
        t_assert((bool)\DB::fetch('SELECT id FROM disputes WHERE order_id=?', [$oid]), 'dispute opened');
        v13_throws(fn() => Q::dispute((int)$i['buyer'], $item, 'again'), 'already');
    },
];
