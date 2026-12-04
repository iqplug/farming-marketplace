<?php
// Public blog API. GET ?action=list | ?action=get&slug=<slug>
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405); header('Allow: GET');
    echo json_encode(['success' => false, 'message' => 'Use GET.']); exit;
}
$repo = new \IqpBox\Repositories\BlogRepository();
$action = (string)($_GET['action'] ?? 'list');
$fmt = fn(array $r) => [
    'slug' => $r['slug'], 'title' => $r['title'], 'excerpt' => $r['excerpt'], 'category' => $r['category'],
    'date' => $r['published_at'] ? date('j M Y', strtotime($r['published_at'])) : null,
] + (isset($r['body']) ? ['body' => $r['body']] : []);
if ($action === 'get') {
    $slug = (string)($_GET['slug'] ?? '');
    $post = preg_match('/^[a-z0-9-]{1,160}$/', $slug) ? $repo->findPublished($slug) : null;
    if (!$post) { http_response_code(404); echo json_encode(['success' => false, 'message' => 'Post not found.']); exit; }
    echo json_encode(['success' => true, 'post' => $fmt($post)]); exit;
}
echo json_encode(['success' => true, 'posts' => array_map($fmt, $repo->listPublished())]);
