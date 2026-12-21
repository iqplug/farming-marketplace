<?php
// IQP FARMS — Public settings (safe subset) for frontend
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
// v13 A5: a signed-in user's language choice (used for SMS and USSD once the language is checked)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_POST['action'] ?? '') === 'lang') {
    if (isLoggedIn()) {
        verifyCsrf();
        $l = (string)($_POST['lang'] ?? '');
        if (in_array($l, ['en', 'pcm', 'yo', 'ha', 'ig'], true)) \DB::run('UPDATE users SET lang=? WHERE id=?', [$l, (int)(auth()['id'] ?? 0)]);
    }
    echo json_encode(['success' => true]); exit;
}
$out = [
    'site_name' => 'IQP Farms Limited',
    'whatsapp_number' => '2348148559017',
    'contact_email' => 'admin@iqpbox.com',
    // Only gateways that can really take money: a key must be set (checked server-side, never sent).
    'gateways' => ['paystack' => getenv('PAYSTACK_SECRET_KEY') !== false && getenv('PAYSTACK_SECRET_KEY') !== '',
                   'flutterwave' => getenv('FLW_SECRET_KEY') !== false && getenv('FLW_SECRET_KEY') !== '',
                   'wallet' => true,
                   // v12: USDT/USDC through ForgeLayer, on when FORGELAYER_API_KEY and FORGELAYER_WEBHOOK_SECRET are set
                   'forgelayer' => class_exists(\IqpBox\Services\ForgeLayerService::class) && \IqpBox\Services\ForgeLayerService::enabled()],
    'features' => [],
    // v12: exchange rates for "about $3.31" next to naira prices, and mobile-money currencies when switched on
    'currencies' => [],
    'mobile_money' => [],
    // v12 Later: partner services switched on (kind => partner name) and whether NIN checks are on
    'partners' => [],
    'identity' => false,
];
try {
    foreach (\IqpBox\Services\CurrencyService::rates() as $c => $r) {
        $m = \IqpBox\Services\CurrencyService::CURRENCIES[$c];
        $out['currencies'][$c] = ['name' => $m[0], 'symbol' => $m[1], 'decimals' => $m[2], 'rate' => $r['rate'], 'date' => $r['date']];
    }
    $out['mobile_money'] = \IqpBox\Services\CurrencyService::momoCurrencies();
    $out['partners'] = (object)\IqpBox\Services\PartnerService::enabled();
    $out['identity'] = \IqpBox\Services\IdentityService::enabled();
    $out['id_types'] = \IqpBox\Support\IdTypes::forApps();
} catch (\Throwable $e) { error_log('settings currencies: ' . $e->getMessage()); }
try {
    if (function_exists('dbTableExists') && dbTableExists('app_settings')) {
        $s = [];
        foreach (\DB::fetchAll('SELECT setting_key,setting_value FROM app_settings') as $r) { $s[$r['setting_key']] = $r['setting_value']; }
        if (!empty($s['site_name']))       $out['site_name'] = $s['site_name'];
        if (!empty($s['whatsapp_number']))  $out['whatsapp_number'] = $s['whatsapp_number'];
        if (!empty($s['contact_email']))    $out['contact_email'] = $s['contact_email'];
        foreach (['paystack','flutterwave','wallet'] as $g) {
            // an admin can switch a gateway off; switching on still needs the key
            if (isset($s['gateway_'.$g]) && $s['gateway_'.$g] !== '1') { $out['gateways'][$g] = false; }
        }
        // features still in development stay hidden until listed here (comma list in app_settings.features_enabled)
        $out['lang_checked'] = array_values(array_filter(explode(',', (string)($s['lang_checked'] ?? ''))));   // v13 A5
        $out['features'] = array_values(array_filter(array_map('trim', explode(',', (string)($s['features_enabled'] ?? '')))));
    }
} catch (\Throwable) {}
echo json_encode(['success'=>true,'settings'=>$out]);
