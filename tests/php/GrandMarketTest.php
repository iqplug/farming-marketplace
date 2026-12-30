<?php
use IqpBox\Services\WorldService;

if (!function_exists('t_throws')) {
    function t_throws(callable $fn, string $msg): void { try { $fn(); } catch (\InvalidArgumentException $e) { return; } throw new TFail($msg . ' (expected a refusal)'); }
}

/** v15.18: sellers can open a stall in their city's Grand Market (about 1,000 stalls), on the same terms as the squares. */
$city = function (): array {   // the seeded first city, or a small test city where the world is not seeded
    $c = \DB::fetch('SELECT id, slug FROM world_cities WHERE active=1 ORDER BY id LIMIT 1');
    if (!$c) {
        \DB::run("INSERT IGNORE INTO world_cities (slug,name,country,cc,lat,lng,tz,sort_order,active) VALUES ('t-grand-city','Testville','Nigeria','NG',7.38,3.94,'Africa/Lagos',0,1)");
        $c = \DB::fetch("SELECT id, slug FROM world_cities WHERE slug='t-grand-city'");
    }
    return ['id' => (int)$c['id'], 'slug' => $c['slug']];
};
$cleanup = function (int $seller): void {
    \DB::run("DELETE s FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE m.kind='grand' AND s.seller_id=?", [$seller]);
};

return [
    'the Grand Market comes with the city but is not one of its ordinary markets' => function () use ($city) {
        $w = new WorldService();
        $c = $w->city($city()['slug']);
        t_assert(isset($c['grand']['id']), 'grand market present');
        t_equal($c['grand']['slots'], (int)$c['id'] % 3 === 0 ? 1040 : 1092, 'as many stalls as the city layout draws');
        foreach ($c['markets'] as $m) t_assert($m['kind'] !== 'grand', 'not among the ordinary markets');
        $again = $w->city($city()['slug']);
        t_equal($again['grand']['id'], $c['grand']['id'], 'created once');
    },
    'a seller claims a Grand Market stall far past the old 127 limit' => function () use ($city, $cleanup) {
        $f = t_db_reset_fixture(); $cleanup($f['sellerB']);
        $w = new WorldService();
        $g = $w->city($city()['slug'])['grand'];
        $u = \DB::fetch('SELECT * FROM users WHERE id=?', [$f['sellerB']]);
        $s = $w->claimStall($u, (int)$g['id'], 1000, 'Bello Grains');
        t_equal($s['slot'], 1000, 'slot kept');
        $g2 = $w->city($city()['slug'])['grand'];
        $mine = array_values(array_filter($g2['stalls'], fn($x) => (int)$x['seller_id'] === $f['sellerB']));
        t_equal(count($mine), 1, 'shown in the Grand Market');
        t_equal((int)$mine[0]['slot'], 1000, 'at its slot');
        t_assert(count($mine[0]['products']) >= 1 && count($mine[0]['products']) <= 4, 'with up to four real products');
        t_assert(isset($mine[0]['products'][0]['name'], $mine[0]['products'][0]['price']), 'product name and price');
        $cleanup($f['sellerB']);
    },
    'Grand Market claims follow the square rules' => function () use ($city, $cleanup) {
        $f = t_db_reset_fixture(); $cleanup($f['sellerB']);
        $w = new WorldService();
        $g = $w->city($city()['slug'])['grand'];
        $u = \DB::fetch('SELECT * FROM users WHERE id=?', [$f['sellerB']]);
        $buyer = \DB::fetch('SELECT * FROM users WHERE id=?', [$f['buyer']]);
        t_throws(fn() => $w->claimStall($u, (int)$g['id'], (int)$g['slots'], 'Too far'), 'past the last stall');
        t_throws(fn() => $w->claimStall($buyer, (int)$g['id'], 5, 'Buyer'), 'only sellers');
        $w->claimStall($u, (int)$g['id'], 5, 'First');
        t_throws(fn() => $w->claimStall($u, (int)$g['id'], 6, 'Second'), 'one stall per seller in the Grand Market');
        $cleanup($f['sellerB']);
        \DB::run("UPDATE products SET status='draft' WHERE seller_id=?", [$f['sellerB']]);
        t_throws(fn() => $w->claimStall($u, (int)$g['id'], 7, 'No goods'), 'needs a live product');
        \DB::run("UPDATE products SET status='active' WHERE seller_id=?", [$f['sellerB']]);
    },
    "the city brings today's market prices for the boards" => function () use ($city) {
        $c = (new WorldService())->city($city()['slug']);
        t_assert(is_array($c['prices']), 'prices list');
        t_assert(count($c['prices']) <= 12, 'at most twelve');
        foreach ($c['prices'] as $p) t_assert(isset($p['name'], $p['price'], $p['unit']), 'name, price, unit');
    },
];
