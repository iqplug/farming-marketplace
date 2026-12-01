<?php
// IQP FARMS — Public settings (safe subset) for frontend
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
$out = [
    'site_name' => 'IQP Farms Limited',
    'whatsapp_number' => '2348148559017',
    'contact_email' => 'admin@iqpbox.com',
    'gateways' => ['paystack'=>true,'flutterwave'=>true,'forgelayer'=>true,'wallet'=>true],
];
try {
    if (function_exists('dbTableExists') && dbTableExists('app_settings')) {
        $s = [];
        foreach (\DB::fetchAll('SELECT setting_key,setting_value FROM app_settings') as $r) { $s[$r['setting_key']] = $r['setting_value']; }
        if (!empty($s['site_name']))       $out['site_name'] = $s['site_name'];
        if (!empty($s['whatsapp_number']))  $out['whatsapp_number'] = $s['whatsapp_number'];
        if (!empty($s['contact_email']))    $out['contact_email'] = $s['contact_email'];
        foreach (['paystack','flutterwave','forgelayer','wallet'] as $g) {
            if (isset($s['gateway_'.$g])) { $out['gateways'][$g] = $s['gateway_'.$g] === '1'; }
        }
    }
} catch (\Throwable) {}
echo json_encode(['success'=>true,'settings'=>$out]);
