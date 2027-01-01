<?php
use IqpBox\Services\MarketPriceFeed as F;
// v15.26 (owner's request, 1 Jan 2027): market prices fill in by themselves from the World Bank and WFP. Units are
// turned into per kg (crate, litre); a big jump or a price far from IQP listings waits for staff; a price staff typed
// in during the last 14 days is never replaced; the same price isn't stored twice.

$wb = function (array $c) {   // a World Bank answer for the national average, December 2026
    return json_encode(['data' => [array_merge(['mkt_name' => 'Market Average', 'price_date' => '2026-12-01',
        'components' => 'beans (2.5 KG, Index Weight = 0.4), eggs (30 pcs, Index Weight = 0.33), gari_fao (1 Kg, Index Weight = 1), milk (400 G, Index Weight = 2.5), yam (2.5 KG, Index Weight = 0.4)'], $c)]]);
};
$wfpMeta = json_encode(['result' => ['resources' => [['name' => 'Nigeria - Food Prices', 'url' => 'https://example.test/wfp.csv', 'last_modified' => '2026-11-29T08:59:39']]]]);
$wfpCsv = "date,admin1,admin2,market,market_id,latitude,longitude,category,commodity,commodity_id,unit,priceflag,pricetype,currency,price,usdprice\n"
    . "2026-10-15,Borno,Maiduguri,Monday,1,0,0,v,Tomatoes,1,0.5 KG,actual,Retail,NGN,300,0.2\n"
    . "2026-11-15,Borno,Maiduguri,Monday,1,0,0,v,Tomatoes,1,0.5 KG,actual,Retail,NGN,500,0.3\n"
    . "2026-11-15,Yobe,Damaturu,Damaturu,2,0,0,v,Tomatoes,1,0.5 KG,actual,Retail,NGN,700,0.4\n"
    . "2026-11-15,Yobe,Damaturu,Damaturu,2,0,0,v,Tomatoes,1,0.5 KG,actual,Wholesale,NGN,100,0.1\n"
    . "2026-11-15,Yobe,Damaturu,Damaturu,2,0,0,o,Oil (palm),1,L,actual,Retail,NGN,2400,1.5\n";
$clean = function () {
    \DB::run("DELETE FROM market_prices WHERE crop IN ('Beans','Eggs (crate of 30)','Garri','Milk powder','Yam','Tomatoes','Palm oil (per litre)')");
    \DB::run('DELETE FROM market_price_held');
    \DB::run("DELETE FROM app_settings WHERE setting_key = 'market_feed_state'");
};

return [
    'units: bags, grams, crates and litres become per kg, crate or litre' => function () {
        t_equal(F::unit('2.5 KG'), [2.5, 'kg'], '2.5 kg');
        t_equal(F::unit('KG'), [1.0, 'kg'], 'a bare KG is 1 kg');
        t_equal(F::unit('400 G'), [0.4, 'kg'], 'grams');
        t_equal(F::unit('30 pcs'), [1.0, 'crate'], 'a crate of eggs');
        t_equal(F::unit('L'), [1.0, 'litre'], 'a litre');
        t_equal(F::unit('12 pcs'), null, 'other piece counts are not guessed');
    },
    'World Bank: the national average, converted, with the month in the source' => function () use ($wb) {
        $asked = [];
        F::$http = function ($u) use ($wb, &$asked) { $asked[] = $u; return str_contains($u, 'price_date=2027-01-01') ? json_encode(['data' => []])
            : $wb(['c_beans' => '2127.95', 'c_eggs' => '6191.27', 'c_gari_fao' => '686.06', 'c_milk' => '4618.89', 'c_yam' => '4325.31', 'c_fish' => null]); };
        try {
            $p = F::fromWorldBank(new DateTimeImmutable('2027-01-01'));
            t_assert(str_contains($asked[0], 'ISO3=NGA') && str_contains($asked[0], 'mkt_name=Market+Average'), 'asks for Nigeria, national average');
            t_assert(count($asked) === 2, 'January not out yet, so December is used');
            t_equal($p['Beans']['price'], 851.18, 'beans per 2.5 kg → per kg');
            t_equal($p['Eggs (crate of 30)']['price'], 6191.27, 'eggs per crate');
            t_equal($p['Milk powder']['price'], 11547.23, 'milk per 400 g → per kg');
            t_equal($p['Garri']['price'], 686.06, 'garri already per kg');
            t_assert(!isset($p['Fish']), 'an empty value is left out');
            t_equal($p['Yam']['source'], 'World Bank RTFP · Dec 2026 · national average, 73 markets', 'source names the month');
        } finally { F::$http = null; }
    },
    'WFP: newest month only, retail only, median across markets; skipped when the file has not changed' => function () use ($wfpMeta, $wfpCsv) {
        F::$http = fn($u) => str_contains($u, 'package_show') ? $wfpMeta : $wfpCsv;
        try {
            $seen = null; $p = F::fromWfp(null, $seen);
            t_equal($p['Tomatoes']['price'], 1200.0, 'median of ₦1,000 and ₦1,400 per kg (Nov), October and wholesale left out');
            t_equal($p['Palm oil (per litre)']['price'], 2400.0, 'palm oil per litre');
            t_assert(str_contains($p['Tomatoes']['source'], 'WFP · Nov 2026 · median of 2 markets in Borno, Yobe'), $p['Tomatoes']['source']);
            t_equal($seen, '2026-11-29T08:59:39', 'remembers the file date');
            t_equal(F::fromWfp($seen), [], 'the same file is not downloaded again');
        } finally { F::$http = null; }
    },
    'publish, hold a big jump, keep a price staff typed, and never store the same price twice' => function () use ($clean) {
        $clean();
        try {
            $src = 'World Bank RTFP · Dec 2026 · national average, 73 markets';
            $r = F::apply(['Beans' => ['price' => 850.0, 'source' => $src]]);
            t_equal($r['published'], 1, 'a new crop publishes');
            t_equal(F::apply(['Beans' => ['price' => 850.0, 'source' => $src]])['unchanged'], 1, 'the same price is not stored again');
            $r = F::apply(['Beans' => ['price' => 900.0, 'source' => 'World Bank RTFP · Jan 2027 · national average, 73 markets']]);
            t_equal($r['published'], 1, 'a small move (+6%) publishes');
            $last = \DB::fetch("SELECT price, change_amt, trend FROM market_prices WHERE crop='Beans' ORDER BY id DESC LIMIT 1");
            t_equal([(float)$last['price'], (float)$last['change_amt'], $last['trend']], [900.0, 50.0, 'up'], 'change and trend worked out');
            $r = F::apply(['Beans' => ['price' => 2000.0, 'source' => 'World Bank RTFP · Feb 2027 · national average, 73 markets']]);
            t_equal($r['held'], 1, 'a +122% jump waits');
            t_equal((float)\DB::fetch("SELECT price FROM market_prices WHERE crop='Beans' ORDER BY id DESC LIMIT 1")['price'], 900.0, 'the site still shows ₦900');
            $h = \DB::fetch("SELECT id, reason, prev_price FROM market_price_held WHERE crop='Beans' AND status='held'");
            t_assert(str_contains($h['reason'], 'moved +122%'), $h['reason']);
            t_equal(F::apply(['Beans' => ['price' => 2000.0, 'source' => 'World Bank RTFP · Feb 2027 · national average, 73 markets']])['unchanged'], 1, 'held once, not again');
            t_assert(F::decide((int)$h['id'], true, 1), 'approved');
            t_equal((float)\DB::fetch("SELECT price FROM market_prices WHERE crop='Beans' ORDER BY id DESC LIMIT 1")['price'], 2000.0, 'approved price shows');
            t_assert(!F::decide((int)$h['id'], false, 1), 'a decided price cannot be decided again');
            \DB::run("INSERT INTO market_prices (crop, price, change_amt, trend, source) VALUES ('Yam', 1500, 0, 'stable', 'Bodija market, staff visit')");
            t_equal(F::apply(['Yam' => ['price' => 1730.0, 'source' => $src]])['kept_manual'], 1, 'a price staff typed this fortnight is kept');
        } finally { $clean(); }
    },
    'a price 3× away from IQP listings waits, even with no earlier price' => function () use ($clean) {
        $clean();
        $seller = (int)\DB::fetch("SELECT id FROM users WHERE email='t-sellerA@test.local'")['id'];
        foreach ([1000, 1100, 1200] as $i => $pr) \DB::run("INSERT INTO products (seller_id, name, slug, price, unit, status) VALUES (?, 'Garri white', ?, ?, 'kg', 'active')", [$seller, 'feed-garri-' . $i, $pr]);
        try {
            t_equal(F::listingMedian('Garri'), 1100.0, 'median of the live listings');
            t_equal(F::listingMedians(['Garri', 'Yam']), ['Garri' => 1100.0, 'Yam' => null], 'the same for many crops in one query');
            t_equal([F::per('Eggs (crate of 30)'), F::per('Palm oil (per litre)'), F::per('Beans')], ['crate', 'litre', 'kg'], 'units');
            t_equal(F::apply(['Garri' => ['price' => 150.0, 'source' => 'WFP · Nov 2026 · median of 2 markets in Borno']])['held'], 1, '₦150 against ₦1,100 on IQP waits');
            t_equal(F::apply(['Garri' => ['price' => 900.0, 'source' => 'WFP · Dec 2026 · median of 2 markets in Borno']])['published'], 1, '₦900 publishes');
        } finally { \DB::run("DELETE FROM products WHERE slug LIKE 'feed-garri-%'"); $clean(); }
    },
    'the whole run: sources unreachable is reported, not an empty success' => function () use ($clean) {
        $clean(); F::$http = fn($u) => null;
        try {
            $r = F::run();
            t_equal($r['published'], 0, 'nothing published');
            t_assert(in_array('World Bank gave no Nigeria prices', $r['errors'], true), 'says the World Bank gave nothing');
            t_equal(F::lastRun()['at'], $r['at'], 'the admin page can show the last check');
        } finally { F::$http = null; $clean(); }
    },
    'v15.27: the imported prices reach the /prices page and the Partner API (HQ price watch), labelled by source' => function () use ($clean) {
        $clean();
        try {
            F::publish('Beans', 851.18, null, 'World Bank RTFP · Dec 2026 · national average, 73 markets');
            F::publish('Palm oil (per litre)', 2975.0, null, 'WFP · Nov 2026 · median of 14 markets in Borno, Yobe');
            F::publish('Yam', 1500.0, null, 'Bodija market, staff visit');   // a staff price is not an import
            $rows = array_column(F::officialRows(), null, 'crop');
            t_equal(array_keys($rows), ['Beans', 'Palm oil (per litre)'], 'only crops whose newest price is imported');
            t_equal([$rows['Beans']['date'], $rows['Beans']['per'], $rows['Beans']['url']], ['2026-12-01', 'kg', F::WB_PAGE], 'month, unit, link');
            t_assert(str_contains($rows['Beans']['source'], 'estimates'), 'the World Bank figures are called estimates');
            t_equal([$rows['Palm oil (per litre)']['per'], $rows['Palm oil (per litre)']['region']], ['litre', 'North-East (Borno, Yobe)'], 'WFP says where');
            $partner = array_column(\IqpBox\Services\PartnerApiService::prices(), null, 'product');
            t_equal([$partner['Beans']['price'], $partner['Beans']['unit'], $partner['Beans']['source_date']], [851.18, 'kg', '2026-12-01'], 'HQ gets the price per kg with its month');
            t_equal([$partner['Palm oil']['unit'] ?? null, isset($partner['Palm oil (per litre)'])], ['litre', false], 'HQ gets the plain name; the unit says litre');
            t_assert(!isset($partner['Yam']) || $partner['Yam']['source'] !== 'World Bank monthly food price estimates', 'a staff price is not passed off as an import');
        } finally { $clean(); }
    },
    'v15.28: a monthly price stays current until its month is old; a staff price for 7 days' => function () {
        $now = strtotime('2027-01-20'); $wb = 'World Bank RTFP · Dec 2026 · national average, 73 markets';
        t_assert(!F::isStale($wb, '2027-01-01 02:00:00', $now), 'unchanged for 19 days is still the December figure');
        t_assert(F::isStale($wb, '2027-01-01 02:00:00', strtotime('2027-04-01')), 'December is too old in April');
        t_assert(F::isStale('Bodija market, staff visit', '2027-01-01 02:00:00', $now), 'a staff price after 19 days');
        t_assert(!F::isStale('Bodija market, staff visit', '2027-01-18 02:00:00', $now), 'a staff price after 2 days');
    },
    'v15.28: a refused price is not asked about again every day, a revised one is' => function () use ($clean) {
        $clean(); $src = 'World Bank RTFP · Feb 2027 · national average, 73 markets';
        try {
            F::publish('Beans', 900.0, null, 'World Bank RTFP · Jan 2027 · national average, 73 markets');
            t_equal(F::apply(['Beans' => ['price' => 2000.0, 'source' => $src]])['held'], 1, 'held');
            F::decide((int)\DB::fetch("SELECT id FROM market_price_held WHERE crop='Beans'")['id'], false, 1);
            t_equal(F::apply(['Beans' => ['price' => 2000.0, 'source' => $src]])['held'], 0, 'the same price stays refused');
            t_equal(F::apply(['Beans' => ['price' => 1500.0, 'source' => $src]])['held'], 1, 'a revised price is asked about');
        } finally { $clean(); }
    },
    'v15.28: a failed WFP download is reported and tried again' => function () use ($clean, $wfpMeta, $wfpCsv) {
        $clean();
        try {
            F::$http = fn($u) => str_contains($u, 'package_show') ? $wfpMeta : null;
            t_assert(in_array('WFP did not answer', F::run()['errors'], true), 'reported');
            t_equal(F::lastChecked(), null, 'not counted as a check');
            F::$http = fn($u) => str_contains($u, 'package_show') ? $wfpMeta : (str_contains($u, 'wfp.csv') ? $wfpCsv : null);
            t_equal(F::run()['wfp'], 2, 'the next run reads the file');
            t_assert(!in_array('WFP did not answer', F::run()['errors'], true), 'an unchanged file is not an error');
        } finally { F::$http = null; $clean(); }
    },
];
