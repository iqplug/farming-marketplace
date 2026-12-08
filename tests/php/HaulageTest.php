<?php
// Haulage board (v12 Later): anyone signed in posts a load; others quote; the poster accepts one quote; only then do
// the two see each other's phone numbers. IQP does not handle the haulage money.
use IqpBox\Services\HaulageService as HL;
$throws = function (callable $f, string $needle) { try { $f(); } catch (\DomainException $e) { t_assert(str_contains($e->getMessage(), $needle), $e->getMessage()); return; } t_assert(false, 'no error for ' . $needle); };
$post = fn(int $uid) => HL::post($uid, ['from_place' => 'Ibadan', 'to_place' => 'Lagos', 'cargo' => '40 bags of garri', 'weight_kg' => 2000, 'pickup_date' => date('Y-m-d', time() + 86400 * 2), 'budget' => '']);
return [
    'a load needs places, cargo, weight and a pickup date ahead' => function () use ($throws) {
        $i = t_db_reset_fixture();
        $throws(fn() => HL::post((int)$i['buyer'], ['from_place' => 'Ibadan', 'to_place' => 'Ibadan', 'cargo' => 'garri', 'weight_kg' => 100, 'pickup_date' => date('Y-m-d', time() + 86400)]), 'different');
        $throws(fn() => HL::post((int)$i['buyer'], ['from_place' => 'Ibadan', 'to_place' => 'Lagos', 'cargo' => 'garri bags', 'weight_kg' => 0, 'pickup_date' => date('Y-m-d', time() + 86400)]), 'weight');
        $throws(fn() => HL::post((int)$i['buyer'], ['from_place' => 'Ibadan', 'to_place' => 'Lagos', 'cargo' => 'garri bags', 'weight_kg' => 100, 'pickup_date' => date('Y-m-d', time() - 86400 * 2)]), 'date');
    },
    'haulers quote; phone numbers are hidden until the poster accepts' => function () use ($throws, $post) {
        $i = t_db_reset_fixture();
        \DB::run('UPDATE users SET phone=? WHERE id=?', ['+2348011111111', $i['buyer']]); \DB::run('UPDATE users SET phone=? WHERE id=?', ['+2348022222222', $i['sellerB']]);
        $id = $post((int)$i['buyer']);
        $throws(fn() => HL::quote((int)$i['buyer'], $id, 150000, 'Mitsubishi Canter 5t', ''), 'own');
        HL::quote((int)$i['sellerB'], $id, 150000, 'Mitsubishi Canter 5t', 'Can leave at 6am');
        HL::quote((int)$i['sellerA'], $id, 170000, 'Toyota Dyna 3t', '');
        $board = HL::board((int)$i['sellerB']);
        $row = array_values(array_filter($board, fn($l) => (int)$l['id'] === $id))[0];
        t_assert(!isset($row['poster_phone']), 'poster phone hidden on the board');
        $mine = array_values(array_filter(HL::mine((int)$i['buyer']), fn($l) => (int)$l['id'] === $id))[0];
        t_equal(count($mine['quotes']), 2, 'poster sees two quotes');
        t_assert(!str_contains(json_encode($mine), '2348022222222'), 'hauler phone hidden before accepting');
        $q = array_values(array_filter($mine['quotes'], fn($x) => (float)$x['price'] === 150000.0))[0];
        $throws(fn() => HL::accept((int)$i['sellerA'], (int)$q['id']), 'not found');
        HL::accept((int)$i['buyer'], (int)$q['id']);
        $mine = array_values(array_filter(HL::mine((int)$i['buyer']), fn($l) => (int)$l['id'] === $id))[0];
        t_equal($mine['status'], 'booked', 'booked');
        t_equal($mine['hauler_phone'], '+2348022222222', 'poster now sees the hauler phone');
        $jobs = HL::myQuotes((int)$i['sellerB']);
        $job = array_values(array_filter($jobs, fn($x) => (int)$x['load_id'] === $id))[0];
        t_equal([$job['status'], $job['poster_phone']], ['accepted', '+2348011111111'], 'hauler sees the poster phone');
        $lost = array_values(array_filter(HL::myQuotes((int)$i['sellerA']), fn($x) => (int)$x['load_id'] === $id))[0];
        t_equal([$lost['status'], $lost['poster_phone'] ?? null], ['declined', null], 'other quote declined, no phone');
        $throws(fn() => HL::quote((int)$i['sellerA'], $id, 140000, 'Truck', ''), 'no longer');
    },
];
