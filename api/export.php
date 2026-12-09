<?php
// v13 C6 export readiness (app/Services/ExportService.php).
// GET ?action=readiness&product_id=N (anyone) | ?action=mine (seller)     POST action=upload product_id destination doc_type expires_on + file
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\ExportService as EX;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    if ($action === 'readiness') $out(['success' => true, 'destinations' => array_map(fn($d) => ['code' => $d, 'name' => EX::DESTINATIONS[$d]], EX::readiness((int)($_GET['product_id'] ?? 0)))]);
    if ($action === 'rules') { header('Cache-Control: public, max-age=600'); $out(['success' => true, 'rules' => \IqpBox\Services\ExportRuleService::all(), 'etariff' => 'https://etariff.au-afcfta.org']); }
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    if ($action === 'file') {   // the seller who uploaded it, or staff
        $d = \DB::fetch('SELECT seller_id, file FROM export_documents WHERE id=?', [(int)($_GET['id'] ?? 0)]);
        $role = (string)(auth()['role'] ?? '');
        if (!$d || ((int)$d['seller_id'] !== $uid && !in_array($role, ['admin', 'superadmin'], true))) $out(['success' => false, 'message' => 'Not found.'], 404);
        $path = realpath(dirname(__DIR__) . '/' . $d['file']); $base = realpath(dirname(__DIR__) . '/uploads/export');
        if (!$path || !$base || !str_starts_with($path, $base . DIRECTORY_SEPARATOR)) $out(['success' => false, 'message' => 'Not found.'], 404);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
        header_remove('Content-Type'); header('Content-Type: ' . $mime); header('Content-Disposition: inline; filename="export-document-' . (int)$_GET['id'] . '.' . pathinfo($path, PATHINFO_EXTENSION) . '"');
        header('X-Content-Type-Options: nosniff'); readfile($path); exit;
    }
    if ($action === 'table') {   // the seller's own product: documents needed, approved and missing per destination
        $pid = (int)($_GET['product_id'] ?? 0); $own = \DB::fetch('SELECT id FROM products WHERE id=? AND seller_id=?', [$pid, $uid]);
        if (!$own) { http_response_code(404); $out(['success' => false, 'message' => 'Product not found.']); }
        $out(['success' => true, 'rows' => EX::readinessTable($pid), 'types' => EX::TYPES]);
    }
    if ($action === 'mine') $out(['success' => true, 'documents' => EX::mine($uid), 'destinations' => EX::DESTINATIONS, 'types' => EX::TYPES]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('export', (string)$uid, 30, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour.'], 429);
    if ($action === 'upload') {
        $f = !empty($_FILES['file']['name']) ? uploadFile($_FILES['file'], 'export', ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], 8 * 1024 * 1024) : null;
        if (!$f) $out(['success' => false, 'message' => 'Send a PDF or a photo of the document, under 8 MB.'], 422);
        EX::upload($uid, (int)($_POST['product_id'] ?? 0), (string)($_POST['destination'] ?? ''), (string)($_POST['doc_type'] ?? ''), $f, (string)($_POST['expires_on'] ?? '') ?: null);
        $out(['success' => true, 'message' => 'Uploaded. IQP staff will check it.']);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/export: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
