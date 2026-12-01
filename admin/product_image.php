<?php
// IQP FARMS — Admin product photo upload (JSON, fetch-friendly)
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');

if (!isLoggedIn() || !isAdmin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Admin access required.']);
    exit;
}
$token = $_POST['csrf_token'] ?? '';
if (!hash_equals(csrfToken(), (string)$token)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'message' => 'Session expired — refresh the page and try again.']);
    exit;
}

$pid = (int)($_POST['product_id'] ?? 0);
if ($pid <= 0) {
    echo json_encode(['success' => false, 'message' => 'Missing product id.']);
    exit;
}
if (empty($_FILES['image_file']['name'])) {
    $err = $_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE;
    $why = ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE)
        ? 'File exceeds the server upload limit.'
        : 'No file reached the server — try a smaller image.';
    echo json_encode(['success' => false, 'message' => $why]);
    exit;
}

$path = uploadImage($_FILES['image_file'], 'products');
if (!$path) {
    $why = !is_writable(rtrim(UPLOAD_DIR, '/'))
        ? 'Uploads folder is not writable — set permissions to 755 in cPanel.'
        : 'File rejected — use a real JPG, PNG or WebP under 5MB.';
    echo json_encode(['success' => false, 'message' => $why]);
    exit;
}

\DB::run('UPDATE products SET image_path = ? WHERE id = ?', [$path, $pid]);
\IqpBox\Services\ImageVariants::make(dirname(__DIR__) . '/' . ltrim($path, '/'));   // WebP 400/800/1200 for srcset
if (function_exists('audit')) { audit('product.image', 'products', $pid, null, ['path' => $path]); }

echo json_encode(['success' => true, 'url' => '/' . ltrim($path, '/'), 'message' => 'Photo uploaded.']);
