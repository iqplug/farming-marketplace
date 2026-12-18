<?php
// Prints a new VAPID key pair for push notifications (v15.1). Optional: without these lines in .env the site makes a
// pair once and keeps it in the database. Put them in .env BEFORE people turn notifications on: changing the keys later
// means every phone has to turn notifications on again.
require_once dirname(__DIR__) . '/config/helpers.php';
$k = \IqpBox\Services\PushService::newKeys();
echo "VAPID_PUBLIC_KEY=" . $k['public'] . "\n";
echo "VAPID_PRIVATE_KEY_PEM=\"" . str_replace("\n", '\n', trim($k['pem'])) . "\"\n";
echo "VAPID_SUBJECT=mailto:support@iqpbox.com\n";
