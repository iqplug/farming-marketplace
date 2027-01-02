<?php
declare(strict_types=1);
namespace IqpBox\Services;

/**
 * v15.32: tells Bing (whose results DuckDuckGo, Yahoo and others also show) and Yandex which pages are new or changed,
 * through the free IndexNow service, once a day from cron/daily.php. Google doesn't use it. The key is not a secret:
 * IndexNow reads it from /<key>.txt on this site to see that the message comes from the site's owner.
 */
final class IndexNowService
{
    public const KEY = '846b4018bca22a96d35480fde0cff79f';
    public const API = 'https://api.indexnow.org/indexnow';
    /** Tests replace this with function (string $url, string $json): int (the HTTP status). */
    public static $http = null;

    private static function post(string $json): int
    {
        if (self::$http) return (int)(self::$http)(self::API, $json);
        $ch = curl_init(self::API);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8'], CURLOPT_USERAGENT => 'IQP-Farms/1.0 (+https://iqpbox.com)']);
        curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code;
    }

    /** Sends the pages changed since the last accepted run (all of them the first time). @return array{sent:int, status:int} */
    public static function run(string $site): array
    {
        $host = (string)parse_url($site, PHP_URL_HOST);
        if (!str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) || str_ends_with($host, '.test')) return ['sent' => 0, 'status' => 0];   // not on a test machine
        $last = (int)(\DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key = 'indexnow_last'")['setting_value'] ?? 0);
        $now = time(); $site = rtrim($site, '/'); $urls = [];
        foreach (SitemapService::urls() as $u) if ($u['at'] > $last) $urls[] = $site . $u['path'];
        if (!$urls) return ['sent' => 0, 'status' => 200];
        $code = self::post((string)json_encode(['host' => $host, 'key' => self::KEY, 'keyLocation' => $site . '/' . self::KEY . '.txt', 'urlList' => array_slice($urls, 0, 10000)], JSON_UNESCAPED_SLASHES));
        if ($code !== 200 && $code !== 202) return ['sent' => 0, 'status' => $code];   // tried again tomorrow
        \DB::run('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)', ['indexnow_last', (string)$now]);
        return ['sent' => count($urls), 'status' => $code];
    }
}
