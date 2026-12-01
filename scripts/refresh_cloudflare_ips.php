<?php
// Refreshes config/cloudflare_ips.php from Cloudflare's published lists. Safe to run monthly from cron.
//   php scripts/refresh_cloudflare_ips.php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
$get = function (string $url): array {
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'header' => "User-Agent: IQP-Farms-ip-refresh\r\n"]]);
    $body = @file_get_contents($url, false, $ctx);
    $out = [];
    foreach (preg_split('/\s+/', (string)$body) as $line) {
        $line = trim($line);
        if ($line !== '' && preg_match('~^[0-9a-f:.]+/\d{1,3}$~i', $line)) { $out[] = $line; }
    }
    return $out;
};
$v4 = $get('https://www.cloudflare.com/ips-v4');
$v6 = $get('https://www.cloudflare.com/ips-v6');
if (count($v4) < 5 || count($v6) < 3) { fwrite(STDERR, "Download looked wrong (v4=" . count($v4) . ", v6=" . count($v6) . "); kept the old list.\n"); exit(1); }
$php = "<?php\n// Cloudflare edge address ranges (https://www.cloudflare.com/ips/), refreshed " . date('Y-m-d') . ".\n"
     . "// Refresh with: php scripts/refresh_cloudflare_ips.php\nreturn " . var_export(['v4' => $v4, 'v6' => $v6], true) . ";\n";
file_put_contents(dirname(__DIR__) . '/config/cloudflare_ips.php', $php);
echo 'Saved ' . count($v4) . ' IPv4 and ' . count($v6) . " IPv6 ranges.\n";
