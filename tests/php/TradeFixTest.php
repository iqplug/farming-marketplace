<?php
// Final review fixes for the Trade Desk (stage 3).
use IqpBox\Services\OrderLifecycleService;
use IqpBox\Services\TradeService;
require_once __DIR__ . '/EscrowTest.php';  // t_make_order(), t_db_reset_fixture()
$paid = function (array $f, array $items): int {
    $oid = t_make_order($f, $items);
    $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$oid]);
    \IqpBox\Services\PaymentVerifyService::settle($o, 'wallet_test_ignore', 'T-TR-' . $oid . '-' . mt_rand());
    return $oid;
};
// Close what these tests open, so other tests that count due escrows only see their own orders.
$done = function (int ...$oids) { foreach ($oids as $o) { \DB::run("UPDATE escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id SET m.auto_release_at=NULL WHERE w.order_id=?", [$o]); \DB::run("UPDATE escrow_wallets SET status='released' WHERE order_id=? AND status IN ('holding','partial_release','disputed')", [$o]); } };
$ref = fn(int $oid) => \DB::fetch('SELECT order_ref FROM orders WHERE id=?', [$oid])['order_ref'];
$wallet = fn(int $oid, int $seller) => \DB::fetch('SELECT status FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$oid, $seller])['status'];
return [
    "one seller's dispatch does not start the other seller's release clock" => function () use ($paid, $ref, $wallet, $done) {
        $f = t_db_reset_fixture();
        $oid = $paid($f, ['sellerA' => [[0, 1]], 'sellerB' => [[0, 1]]]);
        TradeService::dispatch($ref($oid), $f['sellerA'], 'WB-A', null);
        $clock = fn(int $s) => \DB::fetch("SELECT MIN(m.auto_release_at) t FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND w.seller_id=?", [$oid, $s])['t'];
        t_assert($clock($f['sellerA']) !== null, "A's clock started");
        t_equal($clock($f['sellerB']), null, "B's clock not started");
        t_assert(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'] !== 'shipped', 'order not shipped until every seller dispatched');
        OrderLifecycleService::autoReleaseDue(time() + 8 * 86400);
        t_equal($wallet($oid, $f['sellerB']), 'holding', "B's money still held after 8 days");
        TradeService::dispatch($ref($oid), $f['sellerB'], 'WB-B', null);
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'shipped', 'shipped once both dispatched');
        $done($oid);
    },
    'a seller cannot dispatch twice (the clock is not reset)' => function () use ($paid, $ref, $done) {
        $f = t_db_reset_fixture();
        $oid = $paid($f, ['sellerA' => [[0, 1]]]);
        TradeService::dispatch($ref($oid), $f['sellerA'], 'WB-1', null);
        $thrown = false; try { TradeService::dispatch($ref($oid), $f['sellerA'], 'WB-2', null); } catch (\DomainException $e) { $thrown = true; }
        t_assert($thrown, 'second dispatch refused');
        $done($oid);
    },
    "a problem report holds only the named seller's escrow" => function () use ($paid, $ref, $wallet, $done) {
        $f = t_db_reset_fixture();
        $oid = $paid($f, ['sellerA' => [[0, 1]], 'sellerB' => [[0, 1]]]);
        TradeService::reportProblem($ref($oid), $f['buyer'], 'Seller B sent the wrong grade.', $f['sellerB']);
        t_equal($wallet($oid, $f['sellerB']), 'disputed', 'B held');
        t_equal($wallet($oid, $f['sellerA']), 'holding', 'A untouched');
        t_equal((int)\DB::fetch('SELECT against_user_id a FROM disputes WHERE order_id=?', [$oid])['a'], $f['sellerB'], 'dispute names B');
        $done($oid);
    },
    'resolving a dispute for the seller releases the held escrow; for the buyer refunds it' => function () use ($paid, $ref, $wallet) {
        $f = t_db_reset_fixture();
        $oid = $paid($f, ['sellerA' => [[0, 1]]]);
        $d = TradeService::reportProblem($ref($oid), $f['buyer'], 'Bags arrived wet and mouldy.', null);
        TradeService::resolveDispute($d, 'resolved_seller', ['id' => $f['superadmin'], 'role' => 'superadmin']);
        t_equal($wallet($oid, $f['sellerA']), 'released', 'released to seller');
        $oid2 = $paid($f, ['sellerA' => [[1, 1]]]);
        $d2 = TradeService::reportProblem($ref($oid2), $f['buyer'], 'Never arrived at all, two weeks.', null);
        TradeService::resolveDispute($d2, 'resolved_buyer', ['id' => $f['superadmin'], 'role' => 'superadmin']);
        t_equal($wallet($oid2, $f['sellerA']), 'refunded', 'refunded to buyer');
    },
    'page titles keep dollar signs and backslashes from data' => function () {
        $r = new \IqpBox\Http\PageRenderer('https://x.test');
        $html = $r->render(['status' => 200, 'title' => 'Bulk yam $10 off \\1 now', 'description' => 'd', 'canonical' => '/shop', 'noindex' => false, 'image' => null, 'html' => '<p>$1</p>', 'route' => ['tab' => 'shop']],
            '<head><!--meta:start--><title>x</title><!--meta:end--></head><div id="root"><!--ssr--></div>');
        t_assert(str_contains($html, '<title>Bulk yam $10 off \\1 now</title>'), 'title intact');
        t_assert(str_contains($html, '<p>$1</p>'), 'body intact');
    },
    'presence positions are kept up to 1.2 km (big towns), not 400 m' => function () {
        t_equal(\IqpBox\Services\WorldService::clampPos(1100.0), 1100.0, 'inside big town');
        t_equal(\IqpBox\Services\WorldService::clampPos(5000.0), 1200.0, 'clamped');
        t_equal(\IqpBox\Services\WorldService::clampPos(-5000.0), -1200.0, 'clamped low');
    },
    'starter blog posts are not re-added after staff delete them' => function () {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/020_blog_posts.sql');
        $seed = substr($sql, strpos($sql, 'INSERT'));
        \DB::run("DELETE FROM blog_posts WHERE slug = 'where-our-market-prices-come-from'");
        \DB::conn()->exec($seed);
        t_equal(\DB::fetch("SELECT COUNT(*) n FROM blog_posts WHERE slug = 'where-our-market-prices-come-from'")['n'], 0, 'not re-added');
        \DB::conn()->exec("DELETE FROM blog_posts"); \DB::conn()->exec($seed);
        t_equal((int)\DB::fetch("SELECT COUNT(*) n FROM blog_posts")['n'], 2, 'seeded into an empty table');
    },
];
