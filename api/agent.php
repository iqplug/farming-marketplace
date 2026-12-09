<?php
// ============================================================
// IQP FARMS — v14 AI agent (AiAgentService)
// GET  ?action=status                         → is it on, how many questions are left today
// POST {action:chat, text, conversation_id?, context?, image?{media_type,data}}
// POST {action:confirm|cancel, id}             → the person decides on an action card (signed in)
// The system prompt lives only on the server. Nothing is done for the person until they confirm a card.
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\AiAgentService as Agent;
header('Content-Type: application/json');
header('Cache-Control: no-store');

$in = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    $_POST['csrf_token'] = $_POST['csrf_token'] ?? ($in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    verifyCsrf();
}
$action = (string)($in['action'] ?? ($_GET['action'] ?? 'status'));
$user = auth();
// A random code in a cookie tells visitors apart for the daily limit; no IP address is stored.
$visitor = (string)($_COOKIE['iqp_v'] ?? '');
if (!preg_match('/^[a-f0-9]{16}$/', $visitor)) {
    $visitor = bin2hex(random_bytes(8));
    setcookie('iqp_v', $visitor, ['expires' => time() + 86400 * 365, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
}
$who = $user ? 'u:' . (int)$user['id'] : 'v:' . $visitor;
// Visitors are also counted per address, so clearing cookies does not reset their allowance (checkup F-03).
// Only a salted hash is kept, never the address itself.
$ipKey = 'ip:' . substr(hash_hmac('sha256', \IqpBox\Security\ClientIp::get(), (string)(getenv('APP_KEY') ?: 'iqp')), 0, 16);
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };

try {
    if ($action === 'status') {
        $limit = Agent::dailyLimit((bool)$user);
        if (!$user) $limit = min($limit, max(0, Agent::ipLimit() - Agent::usedToday($ipKey) + Agent::usedToday($who)));
        $out(['success' => true, 'enabled' => Agent::enabled() && Agent::dailyLimit((bool)$user) > 0, 'signed_in' => (bool)$user, 'left_today' => max(0, $limit - Agent::usedToday($who)), 'web_search' => Agent::webSearchOn()]);
    }
    if ($method !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    if (!rateLimit('agent:' . $who, 12, 60) || (!$user && !rateLimit('agent:' . $ipKey, 20, 60))) $out(['success' => false, 'message' => 'Slow down a little and try again in a minute.'], 429);

    if ($action === 'chat') {
        $ctx = array_map(fn($v) => mb_substr(trim((string)$v), 0, 120), array_intersect_key((array)($in['context'] ?? []), array_flip(['page', 'product', 'order', 'city'])));
        $image = null;
        if (!empty($in['image']['data'])) {
            $mt = (string)($in['image']['media_type'] ?? '');
            if (!in_array($mt, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) $out(['success' => false, 'message' => 'Send a JPG, PNG or WebP photo.'], 422);
            $raw = base64_decode((string)$in['image']['data'], true);
            if ($raw === false || strlen($raw) > 4 * 1024 * 1024) $out(['success' => false, 'message' => 'The photo must be under 4 MB.'], 422);
            $info = @getimagesizefromstring($raw);
            if (!$info || $info['mime'] !== $mt) $out(['success' => false, 'message' => 'That file is not a photo.'], 422);
            $image = ['media_type' => $mt, 'data' => base64_encode($raw)];
        }
        $r = Agent::chat($user, $visitor, (string)($in['text'] ?? ''), isset($in['conversation_id']) ? (int)$in['conversation_id'] : null, $ctx, $image, $ipKey);
        $limit = Agent::dailyLimit((bool)$user);
        $out(['success' => true, 'left_today' => max(0, $limit - Agent::usedToday($who))] + $r);
    }
    if ($action === 'confirm' || $action === 'cancel') {
        if (!$user) $out(['success' => false, 'message' => 'Sign in first.'], 401);
        $out(['success' => true] + Agent::decide($user, (int)($in['id'] ?? 0), $action === 'confirm'));
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('api/agent: ' . $e->getMessage());
    $out(['success' => false, 'message' => str_starts_with($e->getMessage(), "The assistant") ? $e->getMessage() : 'Something went wrong. Try again.'], 500);
}
