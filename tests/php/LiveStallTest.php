<?php
// Live selling at Farm World stalls (v12 Later): a stall owner goes live for up to 3 hours with a note, an optional
// product of theirs and an optional link to a live video on a known site; the city shows who is live.
use IqpBox\Services\LiveStallService as LS;
$throws = function (callable $f, string $needle) { try { $f(); } catch (\DomainException $e) { t_assert(str_contains($e->getMessage(), $needle), $e->getMessage()); return; } t_assert(false, 'no error for ' . $needle); };
return [
    'only stall owners go live; links must be from a known video site' => function () use ($throws) {
        $i = t_db_reset_fixture(); \DB::run('DELETE FROM stall_live');
        $throws(fn() => LS::start((int)$i['buyer'], 'Fresh yams now', null, '', 60), 'stall');
        $throws(fn() => LS::start((int)$i['sellerA'], 'Fresh yams now', null, 'https://evil.example/live', 60), 'YouTube');
        $throws(fn() => LS::start((int)$i['sellerA'], 'Fresh yams now', (int)$i['products']['sellerB'][0], '', 60), 'your own');
        $throws(fn() => LS::start((int)$i['sellerA'], 'hi', null, '', 60), 'note');
        LS::start((int)$i['sellerA'], 'Fresh yams now, ask me anything', (int)$i['products']['sellerA'][0], 'https://www.youtube.com/live/abc123', 600);
        $s = LS::mine((int)$i['sellerA']);
        t_assert($s && $s['live'], 'live');
        $left = strtotime($s['ends_at']) - time(); t_assert($left <= 3 * 3600 && $left > 3 * 3600 - 60, 'capped at 3 hours: ' . $left);
    },
    'the city lists live stalls until they stop' => function () {
        $i = t_db_reset_fixture(); \DB::run('DELETE FROM stall_live');
        LS::start((int)$i['sellerA'], 'Weighing cassava live', null, '', 30);
        $city = (int)\DB::fetch('SELECT m.city_id c FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE s.seller_id=?', [$i['sellerA']])['c'];
        $l = LS::forCity($city); t_equal(count($l), 1, 'one live'); t_equal($l[0]['note'], 'Weighing cassava live', 'note');
        LS::stop((int)$i['sellerA']);
        t_equal(LS::forCity($city), [], 'stopped');
    },
];
