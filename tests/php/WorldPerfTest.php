<?php
// Farm World speed reports (v12): only known values are stored; bad reports are refused.
use IqpBox\Services\WorldPerfService;
$good = ['device' => 'phone', 'os' => 'android', 'browser' => 'chrome', 'gpu' => 'Mali-G52 <script>', 'cores' => 8, 'memory_gb' => 4,
         'quality' => 'medium', 'fps_median' => '41.2', 'fps_low' => '22.5', 'seconds' => 30];
return [
    'a good report is stored without unsafe characters' => function () use ($good) {
        \DB::run('DELETE FROM world_perf'); \DB::run("DELETE FROM rate_limits WHERE bucket LIKE 'world_perf%'");
        WorldPerfService::record($good);
        $r = \DB::fetch('SELECT * FROM world_perf ORDER BY id DESC LIMIT 1');
        t_equal($r['device'], 'phone', 'device'); t_equal((float)$r['fps_median'], 41.2, 'fps');
        t_assert(!str_contains($r['gpu'], '<'), 'gpu cleaned');
        t_equal(count(WorldPerfService::summary()), 1, 'summary row');
    },
    'unknown values and impossible numbers are refused' => function () use ($good) {
        foreach ([['device' => 'fridge'], ['quality' => 'ultra'], ['fps_median' => '0'], ['fps_median' => '500'],
                  ['fps_low' => '60'], ['seconds' => 3]] as $bad) {
            $threw = false; try { WorldPerfService::record(array_merge($good, $bad)); } catch (\InvalidArgumentException $e) { $threw = true; }
            t_assert($threw, json_encode($bad) . ' refused');
        }
    },
    'more than three reports an hour from one address are dropped quietly' => function () use ($good) {
        \DB::run('DELETE FROM world_perf'); \DB::run("DELETE FROM rate_limits WHERE bucket LIKE 'world_perf%'");
        for ($i = 0; $i < 5; $i++) WorldPerfService::record($good);
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM world_perf')['n'], 3, 'capped at 3');
    },
];
