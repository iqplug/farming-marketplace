<?php
// Digital Asset Links for the Android app (v12, docs/PHONE_APP.md). Served at /.well-known/assetlinks.json.
// Lets the IQP Farms Android app (a Trusted Web Activity) open iqpbox.com full screen, without a browser bar.
// Empty list until ANDROID_PACKAGE (e.g. com.iqpbox.app) and ANDROID_CERT_SHA256 (the signing key's SHA-256
// fingerprint, AA:BB:...; several allowed, comma-separated) are set in .env.
require_once dirname(__DIR__) . '/config/env.php';
header('Content-Type: application/json'); header('Cache-Control: public, max-age=3600');
$pkg = trim((string)getenv('ANDROID_PACKAGE'));
$fps = array_values(array_filter(array_map('trim', explode(',', strtoupper((string)getenv('ANDROID_CERT_SHA256')))), fn($f) => preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $f)));
if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $pkg) || !$fps) { echo '[]'; exit; }
echo json_encode([['relation' => ['delegate_permission/common.handle_all_urls'],
    'target' => ['namespace' => 'android_app', 'package_name' => $pkg, 'sha256_cert_fingerprints' => $fps]]], JSON_UNESCAPED_SLASHES);
