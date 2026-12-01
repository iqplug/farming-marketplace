<?php
use IqpBox\Services\MarketplaceService;
$find = function (int $pid): ?array { foreach ((new MarketplaceService())->listProducts(null, null, 500, null) as $p) if ($p['id'] === $pid) return $p; return null; };
return [
    'pending NAFDAC number shows no badge; approved shows it' => function () use ($find) {
        $f = t_db_reset_fixture(); $pid = $f['products']['sellerA'][0];
        \DB::run('UPDATE products SET nafdac_no="A1-1234", nafdac_status="pending" WHERE id=?', [$pid]);
        t_equal($find($pid)['nafdac_badge'] ?? null, false, 'pending');
        \IqpBox\Services\VerificationService::setNafdac($pid, 'A1-1234', 'approved', ['id' => $f['admin'], 'role' => 'admin']);
        t_equal($find($pid)['nafdac_badge'] ?? null, true, 'approved');
        t_assert((bool)\DB::fetch("SELECT id FROM audit_trail WHERE action='product.nafdac' AND entity_id=?", [$pid]), 'audited');
        \DB::run('UPDATE products SET nafdac_no=NULL, nafdac_status="none" WHERE id=?', [$pid]);
    },
    'a seller-typed NAFDAC certificate is not shown without approval' => function () use ($find) {
        $f = t_db_reset_fixture(); $pid = $f['products']['sellerA'][1];
        \DB::run('UPDATE products SET cert="NAFDAC Registered", nafdac_status="none" WHERE id=?', [$pid]);
        t_equal($find($pid)['cert'], '', 'cert hidden');
        \DB::run('UPDATE products SET cert=NULL WHERE id=?', [$pid]);
    },
    'products without reviews have no rating and no "Verified Seller" label' => function () use ($find) {
        $f = t_db_reset_fixture(); $pid = $f['products']['sellerB'][0];
        \DB::run('UPDATE products SET rating=NULL, reviews_count=0 WHERE id=?', [$pid]);
        $p = $find($pid);
        t_equal($p['rating'], null, 'rating');
        t_assert($p['seller'] !== 'Verified Seller', 'seller label');
    },
    'latest prices carry source and date' => function () {
        \DB::run("INSERT INTO market_prices (crop,price,trend,source,recorded_at) VALUES ('Test Cassava', 450, 'stable', 'Bodija market survey', NOW() - INTERVAL 8 DAY)");
        $rows = (new \IqpBox\Repositories\MarketReadRepository())->latestPrices();
        $r = null; foreach ($rows as $x) if ($x['crop'] === 'Test Cassava') $r = $x;
        t_equal([$r['source'] ?? null, $r['stale'] ?? null], ['Bodija market survey', true], 'source and stale');
        \DB::run("DELETE FROM market_prices WHERE crop='Test Cassava'");
    },
];
