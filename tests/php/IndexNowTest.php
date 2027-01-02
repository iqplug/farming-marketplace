<?php
use IqpBox\Services\IndexNowService as I;
// v15.32: Bing had none of the site (2 Jan 2027). The site now tells it about new and changed pages once a day.
return [
    'all pages the first time, then only changed ones; a refusal is tried again; never from a test machine' => function () {
        $keep = \DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key = 'indexnow_last'"); $got = []; $code = 403;
        I::$http = function ($u, $j) use (&$got, &$code) { $got[] = json_decode($j, true); return $code; };
        try {
            \DB::run("DELETE FROM app_settings WHERE setting_key = 'indexnow_last'");
            t_equal(I::run('http://127.0.0.1:8110')['sent'], 0, 'a test machine'); t_equal(count($got), 0, 'sends nothing');
            t_equal(I::run('https://iqpbox.com')['sent'], 0, 'refused'); $code = 202;
            $r = I::run('https://iqpbox.com'); t_assert($r['sent'] > 15, 'everything after a refusal');
            t_assert(in_array('https://iqpbox.com/shop', $got[1]['urlList'], true) && $got[1]['host'] === 'iqpbox.com', 'full addresses');
            t_equal(trim((string)file_get_contents(dirname(__DIR__, 2) . '/' . I::KEY . '.txt')), I::KEY, 'the key file is there');
            \DB::run("UPDATE app_settings SET setting_value = ? WHERE setting_key = 'indexnow_last'", [(string)(time() + 60)]);
            t_equal(I::run('https://iqpbox.com')['sent'], 0, 'nothing changed, nothing sent'); t_equal(count($got), 2, 'and no call made');
        } finally { I::$http = null; \DB::run("DELETE FROM app_settings WHERE setting_key = 'indexnow_last'"); if ($keep) \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('indexnow_last', ?)", [$keep['setting_value']]); }
    },
];
