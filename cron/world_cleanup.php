<?php
// Every 5 minutes (cPanel → Cron Jobs):  */5 * * * * php /home/USER/public_html/cron/world_cleanup.php
// Ephemeral chat: deletes conversations quiet for 15 minutes (setting chat_keep_minutes), private messages likewise,
// reported copies after 7 days, stale presence rows. The world also does this opportunistically, so the cron is a backstop.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once dirname(__DIR__) . '/config/helpers.php';
$r = \IqpBox\Services\ChatService::purge();
$r['presence'] = \DB::run('DELETE FROM world_presence WHERE updated_at < (NOW() - INTERVAL 5 MINUTE)');
echo date('c') . ' ' . json_encode($r) . "\n";

cronMark('world_cleanup');
