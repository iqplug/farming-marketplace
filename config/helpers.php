<?php

// ============================================================
// IQP FARMS — Global Helper Functions
// ============================================================

// Database
require_once __DIR__ . '/database.php';

// AI helpers
if (file_exists(__DIR__ . '/../app/Support/ai_helpers.php')) {
    require_once __DIR__ . '/../app/Support/ai_helpers.php';
}

// Modular application layer — load before session (SessionManager, SecurityHeaders, Router)
require_once __DIR__ . '/../app/bootstrap.php';

// ---- Session (secure cookies, timeout, regeneration support) ----
\IqpBox\Security\SessionManager::start();

// Security headers
\IqpBox\Security\SecurityHeaders::send();

// Full scan (Dec 2026): API fields are single values. A field sent as a list (name[]=x, or a JSON array/object) made
// 31 API actions fail with a server error instead of a clear message. Refuse it once, here, for every API request.
(function (): void {
    $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
    if (PHP_SAPI === 'cli' || !str_starts_with($script, '/api/') || str_starts_with($script, '/api/webhooks/')) return;
    $allowed = ['context' => 1, 'image' => 1];   // api/agent.php: page context and a photo, read as arrays on purpose
    $bad = null;
    // Also refuse ID-like numbers beyond the database's range (they crashed inserts with "out of range").
    $check = function ($arr) use (&$bad, $allowed) {
        foreach ((array)$arr as $k => $v) {
            if (is_array($v) && !isset($allowed[$k])) { $bad = (string)$k; return; }
            if (is_string($k) && preg_match('/(^id$|_id$|^since|^qty$|^page$|^limit$|^month$|^year$)/', $k) && is_scalar($v) && is_numeric($v) && abs((float)$v) > 2147483647) { $bad = $k; return; }
        }
    };
    $check($_GET); $check($_POST);
    if ($bad === null && str_contains((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json')) {
        $j = json_decode((string)file_get_contents('php://input'), true);
        if (is_array($j)) $check($j);
    }
    if ($bad !== null) {
        http_response_code(400); header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Field "' . mb_substr(preg_replace('/[^a-z0-9_]/i', '', $bad), 0, 40) . '" is not valid.', 'code' => 'VALIDATION_FAILED']);
        exit;
    }
})();

function sendSecurityHeaders(): void {
    \IqpBox\Security\SecurityHeaders::send();
}

// ---- Auth helpers ----
/**
 * The signed-in user, re-checked against the database once per request: a suspended or deleted account is signed
 * out on its next click, and a role change applies at once.
 */
function auth(): ?array {
    if (!empty($GLOBALS['__iqp_auth_loaded'])) {
        return authView($_SESSION['user'] ?? null);
    }
    $GLOBALS['__iqp_auth_loaded'] = true;
    $u = $_SESSION['user'] ?? null;
    if (!$u || empty($u['id'])) {
        return $u;
    }
    try {
        $row = \DB::fetch('SELECT id,name,email,role,status,avatar FROM users WHERE id=?', [(int)$u['id']]);
    } catch (\Throwable $e) {
        error_log('auth refresh skipped: ' . $e->getMessage());
        return authView($u);
    }
    if (!$row || strtolower((string)$row['status']) !== 'active') {
        unset($_SESSION['user'], $_SESSION['2fa_ok']);
        return null;
    }
    $_SESSION['user'] = array_merge($u, ['name' => $row['name'], 'email' => $row['email'], 'role' => $row['role'], 'avatar' => $row['avatar'] ?? ($u['avatar'] ?? null)]);
    return authView($_SESSION['user']);
}

/**
 * An admin who has not finished two-step sign-in is treated as an ordinary buyer everywhere (pages, APIs, world)
 * until the code is entered at /admin/2fa.php. Their real role is kept in role_actual.
 */
function authView(?array $u): ?array {
    // the code must have been passed by THIS account (a pass by another account in the same session does not count)
    if (!$u || !in_array((string)($u['role'] ?? ''), ['admin', 'superadmin'], true) || (int)($_SESSION['2fa_ok'] ?? 0) === (int)($u['id'] ?? -1)) {
        return $u;
    }
    static $required = null;
    $required ??= \IqpBox\Security\TwoFactor::required();
    if (!$required) {
        return $u;
    }
    return array_merge($u, ['role_actual' => $u['role'], 'role' => 'buyer', '2fa_pending' => true]);
}

/** Forget the per-request user check (tests, or after changing the signed-in user's own record). */
function authRefresh(): void {
    $GLOBALS['__iqp_auth_loaded'] = false;
}

function isLoggedIn(): bool {
    return isset(auth()['id']);
}

function isAdmin(): bool {
    return \IqpBox\Security\Permission::isAdmin();
}

function requireLogin(string $redirect = '/admin/index.php?tab=login'): void {
    if (!isLoggedIn()) {
        flash('error', 'Please sign in to continue.');
        redirect($redirect);
    }
}

function requireAdmin(string $redirect = '/admin/login.php'): void {
    requireLogin($redirect);
    if (!empty(auth()['2fa_pending'])) {
        redirect('/admin/2fa.php');
    }
    if (!isAdmin()) {
        flash('error', 'Admin access required.');
        redirect($redirect);
    }
}

// ---- Flash messages ----
function flash(string $type, string $msg): void {
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function getFlash(): array {
    $msgs = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $msgs;
}

// ---- Redirect ----
function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

// ---- Sanitize ----
function h(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function html(string $str): string {
    return h($str);
}

function sanitize(string $str): string {
    return trim(strip_tags($str));
}

// ---- CSRF ----
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrfToken() . '"/>';
}

function verifyCsrf(): void {
    $token = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($token === '' || !hash_equals(csrfToken(), $token)) {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $wantsJson = str_contains($uri, '/api/')
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
        if ($wantsJson) {
            \IqpBox\Http\ErrorHandler::forbidden('CSRF token mismatch.', true);
        }
        http_response_code(403);
        die('CSRF token mismatch. Please go back and try again.');
    }
}

// ---- Currency ----
function fmt(float $n): string {
    return '₦' . number_format($n, 2);
}

// ---- Stars ----
function stars(float $r): string {
    $full  = (int) $r;
    $empty = 5 - $full;
    return str_repeat('★', $full) . str_repeat('☆', $empty);
}

// ---- Slug ----
function slugify(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', $text);
    return trim($text, '-');
}

// ---- Order reference ----
function generateOrderRef(): string {
    return 'IQP-' . strtoupper(substr(md5(uniqid('', true)), 0, 8));
}

function getOrderByRef(string $ref): ?array {
    return \DB::fetch(
        'SELECT o.*, u.name AS buyer_name, u.email AS buyer_email FROM orders o
         LEFT JOIN users u ON u.id = o.buyer_id
         WHERE o.order_ref = ? LIMIT 1',
        [trim($ref)]
    );
}

function getOrderEvents(int $orderId): array {
    if (!dbTableExists('order_events')) {
        return [];
    }
    return \DB::fetchAll(
        'SELECT oe.*, u.name AS actor_name
         FROM order_events oe
         LEFT JOIN users u ON u.id = oe.actor_id
         WHERE oe.order_id = ?
         ORDER BY oe.created_at DESC',
        [$orderId]
    );
}

function getOrderShipments(int $orderId): array {
    if (!dbTableExists('ops_shipments')) {
        return [];
    }
    return \DB::fetchAll(
        'SELECT s.* FROM ops_shipments s
         WHERE s.order_id = ?
         ORDER BY s.created_at DESC',
        [$orderId]
    );
}

function getOrderNotifications(int $userId, int $limit = 50): array {
    if (!dbTableExists('order_events')) {
        return [];
    }
    return \DB::fetchAll(
        'SELECT oe.*, o.order_ref, o.buyer_id
         FROM order_events oe
         JOIN orders o ON o.id = oe.order_id
         WHERE o.buyer_id = ?
            OR o.id IN (SELECT order_id FROM order_items WHERE seller_id = ?)
         ORDER BY oe.created_at DESC
         LIMIT ?',
        [$userId, $userId, $limit]
    );
}

function getOrderNotificationCount(int $userId): int {
    if (!dbTableExists('order_events')) {
        return 0;
    }
    $row = \DB::fetch(
        'SELECT COUNT(*) AS n
         FROM order_events oe
         JOIN orders o ON o.id = oe.order_id
         WHERE o.buyer_id = ?
            OR o.id IN (SELECT order_id FROM order_items WHERE seller_id = ?)',
        [$userId, $userId]
    );
    return (int)($row['n'] ?? 0);
}

function formatOrderEvent(array $event): string {
    $payload = [];
    if (!empty($event['payload_json'])) {
        $decoded = json_decode($event['payload_json'], true);
        if (is_array($decoded)) {
            $payload = $decoded;
        }
    }
    switch ($event['event_type']) {
        case 'order_created':
            return 'Order was created and is now processing.';
        case 'order_status_changed':
            return 'Order status changed from ' . h($event['old_status'] ?? 'unknown') . ' to ' . h($event['new_status'] ?? 'unknown') . '.';
        case 'payment_status_changed':
            return 'Payment status updated from ' . h($event['old_status'] ?? 'unpaid') . ' to ' . h($event['new_status'] ?? 'paid') . '.';
        case 'escrow_wallet_initialized':
            return 'Escrow wallet initialized for ₦' . number_format((float)($payload['amount'] ?? 0), 2) . '.';
        case 'escrow_milestone_released':
            return 'Escrow milestone released: ₦' . number_format((float)($payload['amount'] ?? 0), 2) . '.';
        case 'shipment_created':
            return 'Shipment record created with carrier ' . h($payload['carrier'] ?? 'unknown') . ' and tracking ' . h($payload['tracking_number'] ?? 'n/a') . '.';
        case 'shipment_status_changed':
            return 'Shipment status updated from ' . h($event['old_status'] ?? 'pending') . ' to ' . h($event['new_status'] ?? 'pending') . '.';
        default:
            $label = str_replace('_', ' ', $event['event_type'] ?? 'update');
            return 'Order activity: ' . h(ucfirst($label)) . '.';
    }
}

function orderEventBadgeClass(string $eventType): string {
    return match ($eventType) {
        'order_created' => 'badge-paid',
        'order_status_changed' => 'badge-processing',
        'payment_status_changed' => 'badge-paid',
        'shipment_created', 'shipment_status_changed' => 'badge-delivered',
        'escrow_wallet_initialized', 'escrow_milestone_released' => 'badge-processing',
        default => 'badge-unpaid',
    };
}

function asset_url(string $path): string {
    $sep = str_contains($path, '?') ? '&' : '?';
    return $path . $sep . 'v=' . (defined('ASSET_VERSION') ? ASSET_VERSION : '1');
}

// ---- Pagination ----
function paginate(int $total, int $perPage, int $page): array {
    $pages   = (int) ceil($total / $perPage);
    $page    = max(1, min($page, $pages));
    $offset  = ($page - 1) * $perPage;
    return compact('pages', 'page', 'offset', 'perPage');
}

// ---- Upload image ----
function uploadImage(array $file, string $subDir = 'products'): ?string {
    $max = (int)(getenv('MAX_IMAGE_UPLOAD_BYTES') ?: 5 * 1024 * 1024);
    if (!\IqpBox\Security\UploadValidator::validateImage($file, $max)) {
        return null;
    }
    $imageMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    return uploadFile($file, $subDir, $imageMimes, $max);
}

// Generic file upload helper: performs finfo-based MIME checks, extension whitelist,
// size limits, safe filename generation and storage under UPLOAD_DIR.
function uploadFile(array $file, string $subDir, array $allowedMimes, int $maxBytes = 5242880): ?string {
    if (!isset($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) return null;

    if ($file['size'] > $maxBytes) return null;

    if (!\IqpBox\Security\UploadValidator::isSafeExtension($file['name'] ?? '')) return null;

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : mime_content_type($file['tmp_name']);
    if ($finfo) finfo_close($finfo);
    if (!in_array($mime, $allowedMimes, true)) return null;

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $ext = preg_replace('/[^a-z0-9]/', '', $ext);
    if ($ext === '') return null;

    // Map common MIME types to allowed extensions (fallback: accept provided ext)
    $mimeExts = [
        'image/jpeg' => ['jpg','jpeg'],
        'image/png'  => ['png'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
        'application/msword' => ['doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['docx'],
        'application/vnd.ms-excel' => ['xls'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['xlsx'],
        'text/plain' => ['txt'],
        'video/mp4' => ['mp4'],
        'video/webm' => ['webm'],
        'video/quicktime' => ['mov'],
    ];

    if (isset($mimeExts[$mime]) && !in_array($ext, $mimeExts[$mime], true)) {
        return null;
    }

    // Reject executable / PHP-like extensions explicitly
    $dangerous = ['php','php3','php4','php5','phtml','exe','sh','pl','cgi'];
    if (in_array($ext, $dangerous, true)) return null;

    $dir = rtrim(UPLOAD_DIR, '\\/') . DIRECTORY_SEPARATOR . trim($subDir, '\\/') . DIRECTORY_SEPARATOR;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) return null;

    $safeBase = preg_replace('/[^A-Za-z0-9_-]/', '_', pathinfo($file['name'], PATHINFO_FILENAME));
    $filename = $safeBase . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = $dir . $filename;

    if (!move_uploaded_file($file['tmp_name'], $dest)) return null;

    if (str_starts_with($mime, 'image/')) {
        \IqpBox\Security\ImageOptimizer::optimize($dest);
    }

    // return web-accessible path
    return 'uploads/' . trim($subDir, '\\/') . '/' . $filename;
}

// SEO meta helper: prints standardized title, description, Open Graph and Twitter tags
function seoMeta(string $title = '', string $description = '', ?string $image = null, ?string $url = null): void {
    $title = $title ?: SITE_NAME;
    $description = $description ?: (defined('SITE_DESCRIPTION') ? SITE_DESCRIPTION : SITE_NAME . ' — Agricultural marketplace and farm intelligence');
    $url = $url ?: (isset($_SERVER['REQUEST_URI']) ? SITE_URL . strtok($_SERVER['REQUEST_URI'], '?') : SITE_URL);
    $imageUrl = $image ? (str_starts_with($image, 'http') ? $image : SITE_URL . '/' . ltrim($image, '/')) : SITE_URL . '/assets/images/og-default.png';

    echo "<title>" . h($title) . "</title>\n";
    echo "<meta name=\"description\" content=\"" . h($description) . "\"/>\n";
    echo "<meta property=\"og:site_name\" content=\"" . h(SITE_NAME) . "\"/>\n";
    echo "<meta property=\"og:title\" content=\"" . h($title) . "\"/>\n";
    echo "<meta property=\"og:description\" content=\"" . h($description) . "\"/>\n";
    echo "<meta property=\"og:url\" content=\"" . h($url) . "\"/>\n";
    echo "<meta property=\"og:image\" content=\"" . h($imageUrl) . "\"/>\n";
    echo "<meta name=\"twitter:card\" content=\"summary_large_image\"/>\n";
    echo "<meta name=\"twitter:title\" content=\"" . h($title) . "\"/>\n";
    echo "<meta name=\"twitter:description\" content=\"" . h($description) . "\"/>\n";
    echo "<meta name=\"twitter:image\" content=\"" . h($imageUrl) . "\"/>\n";
}

// ---- Cart (DB-backed for logged-in users) ----
function cartCount(): int {
    if (!isLoggedIn()) return 0;
    $row = \DB::fetch(
        'SELECT COALESCE(SUM(qty),0) AS cnt FROM cart WHERE user_id = ?',
        [auth()['id']]
    );
    return (int)($row['cnt'] ?? 0);
}

function cartItems(): array {
    if (!isLoggedIn()) return [];
    return \DB::fetchAll(
        'SELECT c.qty, p.id, p.name, p.price, p.unit, p.image, p.stock,
                p.delivery_days, p.origin, u.name AS seller
         FROM cart c
         JOIN products p ON p.id = c.product_id
         JOIN users u    ON u.id = p.seller_id
         WHERE c.user_id = ? AND p.status = "active"
         ORDER BY c.added_at DESC',
        [auth()['id']]
    );
}

function cartTotal(array $items): float {
    return array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $items));
}

// ---- Log activity ----
function logActivity(string $action, string $detail = ''): void {
    $uid = auth()['id'] ?? null;
    $ip  = \IqpBox\Security\ClientIp::get();
    try {
        \DB::run(
            'INSERT INTO activity_log (user_id, action, detail, ip) VALUES (?,?,?,?)',
            [$uid, $action, $detail, $ip]
        );
    } catch (\Throwable) {
    }

    if (class_exists(\IqpBox\Services\LoggerService::class)) {
        $logger = \IqpBox\Services\LoggerService::get();
        $ctx = ['detail' => $detail, 'user_id' => $uid];
        if (function_exists('isAdmin') && isAdmin()) {
            $logger->adminAction($action, $ctx);
        } elseif (isset(auth()['role']) && in_array(auth()['role'], ['farmer', 'wholesaler'], true)) {
            $logger->sellerAction($action, $ctx);
        } else {
            $logger->info('activity', $action, $ctx);
        }
    }
}

function logger(): \IqpBox\Services\LoggerService {
    return \IqpBox\Services\LoggerService::get();
}

/**
 * Record an immutable audit trail entry (user, IP, timestamp, action, before, after).
 *
 * @param mixed $before Prior state snapshot
 * @param mixed $after  New state snapshot
 */
function audit(string $action, string $entityType, int|string|null $entityId, mixed $before = null, mixed $after = null): void {
    if (class_exists(\IqpBox\Services\AuditTrailService::class)) {
        \IqpBox\Services\AuditTrailService::get()->record($action, $entityType, $entityId, $before, $after);
    }
}

// ---- Rate limiting (simple, DB-free) ----
function rateLimit(string $key, int $max = 5, int $window = 60): bool {
    // Stored in the database (not the session), so clients that drop cookies are still limited.
    try {
        return \IqpBox\Security\RateLimiter::hit('legacy', $key, $max, $window);
    } catch (\Throwable $e) {
        error_log('rateLimit fallback: ' . $e->getMessage());
        return true;
    }
}

// ---- Current tab ----
function tab(): string {
    return preg_replace('/[^a-z]/', '', strtolower($_GET['tab'] ?? 'home'));
}

function activeTab(string $t): string {
    return tab() === $t ? 'active' : '';
}

// ---- Schema guards for optional advanced modules ----
/** v15.9: IQP's own money. Income is the commission on money released to sellers; rider bonuses and boosts are IQP costs
 *  (the rider fee and tips belong to the rider; the goods money belongs to the seller). */
function iqpIncome(): array {
    $comm = dbTableExists('wallet_ledger') ? (int)(\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE entry_type='COMMISSION'")['k'] ?? 0) / 100 : 0.0;
    $bonus = dbColumnExists('rider_jobs', 'bonus') ? (float)(\DB::fetch('SELECT COALESCE(SUM(bonus),0) b FROM rider_jobs WHERE earned_at IS NOT NULL')['b'] ?? 0) : 0.0;
    $riderFees = dbTableExists('rider_jobs') ? (float)(\DB::fetch('SELECT COALESCE(SUM(fee),0) f FROM rider_jobs WHERE earned_at IS NOT NULL')['f'] ?? 0) : 0.0;
    $tips = dbColumnExists('rider_jobs', 'tip') ? (float)(\DB::fetch('SELECT COALESCE(SUM(tip),0) t FROM rider_jobs')['t'] ?? 0) : 0.0;
    $due = dbTableExists('escrow_wallets') ? round((float)(\DB::fetch("SELECT COALESCE(SUM(amount_held),0) h FROM escrow_wallets WHERE status IN ('holding','partial_release')")['h'] ?? 0) * \IqpBox\Services\EscrowService::commissionPercent() / 100, 2) : 0.0;
    return ['commission' => round($comm, 2), 'commission_due' => $due, 'rider_bonuses' => round($bonus, 2), 'rider_fees' => round($riderFees, 2), 'tips' => round($tips, 2), 'net' => round($comm - $bonus, 2)];
}
/** v15.7: true when a column exists (cached 10 minutes, so a new migration is picked up soon after it runs). */
function dbColumnExists(string $table, string $column): bool {
    static $req = [];
    $k = $table . '.' . $column;
    if (isset($req[$k])) return $req[$k];
    $cached = cache_get('schema_col_' . $k, 600);
    if ($cached !== null) return $req[$k] = (bool)$cached;
    try {
        $row = \DB::fetch('SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $column]);
        $ok = ((int)($row['n'] ?? 0)) > 0;
        if ($ok) cache_set('schema_col_' . $k, $ok, 600);   // only remember "yes", so a missing column is checked again next time
        return $req[$k] = $ok;
    } catch (\Throwable $e) { return $req[$k] = false; }
}
function dbTableExists(string $table): bool {
    static $requestCache = [];
    if (isset($requestCache[$table])) {
        return $requestCache[$table];
    }

    $persistKey = 'schema_table_' . $table;
    $cached = cache_get($persistKey, 3600);
    if ($cached !== null) {
        return $requestCache[$table] = (bool)$cached;
    }

    try {
        $row = \DB::fetch(
            'SELECT COUNT(*) AS n
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
        $exists = ((int)($row['n'] ?? 0)) > 0;
        cache_set($persistKey, $exists, 3600);
        return $requestCache[$table] = $exists;
    } catch (Throwable $e) {
        return $requestCache[$table] = false;
    }
}

function hasAdvancedMarketplace(): bool {
    static $ready = null;
    if ($ready !== null) {
        return $ready;
    }
    $required = [
        'rfqs',
        'rfq_quotes',
        'offers',
        'seller_verification',
        'seller_payouts',
        'disputes',
        'escrow_wallets',
        'escrow_milestones',
        'order_events',
    ];
    foreach ($required as $table) {
        if (!dbTableExists($table)) {
            $ready = false;
            return false;
        }
    }
    $ready = true;
    return true;
}


// ---- Communications: Email, SMS, Telegram ----
function sendEmail(string $to, string $subject, string $body, bool $isHtml = false, ?string $from = null): bool {
    // Security audit (December 2026): a line break in an address or the subject could add mail headers (Bcc: …)
    // or SMTP commands. Contact-form subjects come from visitors, so strip them here for every caller.
    [$to, $subject] = [str_replace(["\r", "\n"], '', $to), str_replace(["\r", "\n"], ' ', $subject)];
    if ($from !== null) { $from = str_replace(["\r", "\n"], '', $from); }
    $host = parse_url(SITE_URL ?? '', PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? 'localhost');

    // SMTP settings from app_settings (admin-configurable), env as fallback
    $cfg = ['host'=>'','port'=>'465','secure'=>'ssl','user'=>'','pass'=>'','from'=>''];
    static $smtpCache = null;
    if ($smtpCache === null) {
        $smtpCache = [];
        try {
            if (function_exists('dbTableExists') && dbTableExists('app_settings')) {
                $rows = \DB::fetchAll("SELECT setting_key, setting_value FROM app_settings WHERE setting_key IN ('smtp_host','smtp_port','smtp_secure','smtp_user','smtp_pass','smtp_from')");
                foreach ($rows as $r) { $smtpCache[substr($r['setting_key'], 5)] = (string)$r['setting_value']; }
            }
        } catch (\Throwable $e) { /* settings unavailable — fall through */ }
    }
    foreach ($cfg as $k => $d) { $cfg[$k] = ($smtpCache[$k] ?? '') !== '' ? $smtpCache[$k] : (getenv('SMTP_' . strtoupper($k)) ?: $d); }

    $from = $from ?: ($cfg['from'] !== '' ? $cfg['from'] : ('IQP Farms Limited <noreply@' . $host . '>'));
    $ok = false; $err = '';

    if ($cfg['host'] !== '' && $cfg['user'] !== '' && $cfg['pass'] !== '') {
        // Minimal SMTP client (AUTH LOGIN, SSL:465 or STARTTLS:587)
        try {
            $port = (int)$cfg['port'] ?: 465;
            $ssl  = ($cfg['secure'] === 'ssl' || $port === 465);
            $fp = @stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . $cfg['host'] . ':' . $port, $en, $es, 12);
            if (!$fp) { throw new \RuntimeException('connect failed: ' . $es); }
            stream_set_timeout($fp, 12);
            $read = function () use ($fp): string { $out=''; while ($line = fgets($fp, 512)) { $out .= $line; if (isset($line[3]) && $line[3] === ' ') break; } return $out; };
            $say  = function (string $cmd, array $expect) use ($fp, $read): string { fwrite($fp, $cmd . "\r\n"); $r = $read(); if (!in_array((int)substr($r, 0, 3), $expect, true)) { throw new \RuntimeException(trim($cmd) . ' → ' . trim($r)); } return $r; };
            $read(); // banner
            $say('EHLO ' . $host, [250]);
            if (!$ssl) { $say('STARTTLS', [220]); stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT); $say('EHLO ' . $host, [250]); }
            $say('AUTH LOGIN', [334]);
            $say(base64_encode($cfg['user']), [334]);
            $say(base64_encode($cfg['pass']), [235]);
            $fromAddr = preg_match('/<([^>]+)>/', $from, $m) ? $m[1] : $from;
            $say('MAIL FROM:<' . $fromAddr . '>', [250]);
            $say('RCPT TO:<' . $to . '>', [250, 251]);
            $say('DATA', [354]);
            $hdr = 'From: ' . $from . "\r\n" . 'To: ' . $to . "\r\n" . 'Subject: ' . mb_encode_mimeheader($subject, 'UTF-8') . "\r\n"
                 . 'MIME-Version: 1.0' . "\r\n" . 'Content-Type: ' . ($isHtml ? 'text/html' : 'text/plain') . '; charset=UTF-8' . "\r\n"
                 . 'Date: ' . date('r') . "\r\n";
            $safeBody = preg_replace('/^\./m', '..', str_replace(["\r\n","\r"], "\n", $body));
            fwrite($fp, $hdr . "\r\n" . str_replace("\n", "\r\n", $safeBody) . "\r\n.\r\n");
            $r = $read();
            if ((int)substr($r, 0, 3) !== 250) { throw new \RuntimeException('DATA → ' . trim($r)); }
            fwrite($fp, "QUIT\r\n"); fclose($fp);
            $ok = true;
        } catch (\Throwable $e) {
            $err = 'smtp: ' . $e->getMessage();
            error_log('sendEmail ' . $err);
        }
    } else {
        // Fallback: PHP mail()
        $headers = "From: " . $from . "\r\n";
        $headers .= $isHtml ? "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n" : "Content-Type: text/plain; charset=UTF-8\r\n";
        try { $ok = mail($to, $subject, $body, $headers); if (!$ok) { $err = 'mail() returned false'; } }
        catch (\Throwable $e) { $err = 'mail(): ' . $e->getMessage(); error_log('sendEmail ' . $err); }
    }

    // Log every attempt (lazy table)
    try {
        \DB::run('CREATE TABLE IF NOT EXISTS email_log (id INT AUTO_INCREMENT PRIMARY KEY, to_email VARCHAR(190), subject VARCHAR(255), status VARCHAR(10), error VARCHAR(500) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX(created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        \DB::run('INSERT INTO email_log (to_email, subject, status, error) VALUES (?,?,?,?)', [$to, mb_substr($subject, 0, 255), $ok ? 'sent' : 'failed', $err !== '' ? mb_substr($err, 0, 500) : null]);
    } catch (\Throwable $e) { /* logging must never break sending */ }

    return $ok;
}
function notifySecurityAlert(string $subject, string $message): void {
    $alertEmail = getenv('ADMIN_EMAIL') ?: getenv('SUPPORT_EMAIL') ?: null;
    if ($alertEmail) {
        sendEmail($alertEmail, $subject, nl2br(h($message)), true);
    }
    $tgChat = getenv('TELEGRAM_ADMIN_CHAT_ID') ?: getenv('TELEGRAM_CHAT_ID') ?: null;
    if ($tgChat && getenv('TELEGRAM_BOT_TOKEN')) {
        sendTelegram($tgChat, "<b>" . h($subject) . "</b>\n" . h(strip_tags($message)));
    }
    if (getenv('SUPPORT_PHONE') && smsProvidersReady()) {
        sendSms(getenv('SUPPORT_PHONE'), strip_tags($subject . ' - ' . $message));
    }
}

/** Record that a scheduled job ran (Admin → Go-live checklist shows it). Never throws. */
function cronMark(string $job): void {
    try {
        \DB::run('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            ['cron_last_' . preg_replace('/[^a-z_]/', '', $job), date('Y-m-d H:i:s')]);
    } catch (\Throwable $e) { error_log('cronMark: ' . $e->getMessage()); }
}

/**
 * A phone number in the international form SMS providers need, or '' if it cannot be read with confidence.
 * $country is the ISO code of the user's country (default Nigeria); numbers typed with their +code keep it.
 */
function smsNumber(string $raw, ?string $country = null): string {
    return \IqpBox\Support\Phone::e164($raw, $country ?: 'NG');
}

/**
 * The number to text a user on: their account number when it is saved in international form, otherwise $fallback
 * (a number typed at checkout) read with the account's country. '' when there is nothing usable.
 */
function userSmsPhone(int $userId, string $fallback = ''): string {
    try {
        $u = \DB::fetch('SELECT phone, country FROM users WHERE id=?', [$userId]);
    } catch (\Throwable $e) { $u = null; }
    $own = (string)($u['phone'] ?? '');
    if (str_starts_with($own, '+')) return $own;
    $country = (string)($u['country'] ?? '') ?: 'NG';
    foreach ([$fallback, $own] as $raw) {
        if (trim($raw) !== '' && ($n = smsNumber($raw, $country)) !== '') return $n;
    }
    return '';
}

/** The .env settings each SMS provider needs. */
function smsProviderNeeds(string $provider): ?array {
    return ['twilio' => ['TWILIO_SID', 'TWILIO_TOKEN', 'TWILIO_FROM'], 'termii' => ['TERMII_API_KEY', 'TERMII_FROM'],
            'africastalking' => ['AT_USERNAME', 'AT_API_KEY'], 'vonage' => ['VONAGE_API_KEY', 'VONAGE_API_SECRET'],
            'nexmo' => ['VONAGE_API_KEY', 'VONAGE_API_SECRET']][strtolower($provider)] ?? null;
}

/** True when $provider is supported and all its settings are in .env. */
function smsProviderConfigured(string $provider): bool {
    $need = smsProviderNeeds($provider);
    if ($need === null || !function_exists('curl_init')) return false;
    foreach ($need as $k) if ((string)getenv($k) === '') return false;
    return true;
}

/**
 * v14.6: the providers named in .env (SMS_PROVIDER, then each SMS_PROVIDER_<country code>) that have their settings,
 * in that order, without repeats.
 */
function smsProvidersReady(): array {
    $named = [strtolower((string)(getenv('SMS_PROVIDER') ?: ''))];
    foreach (array_merge($_ENV, $_SERVER, getenv() ?: []) as $k => $v) {
        if (is_string($k) && preg_match('/^SMS_PROVIDER_\d{1,4}$/', $k) && is_string($v)) $named[] = strtolower(trim($v));
    }
    $out = [];
    foreach (array_unique(array_filter($named)) as $p) if (smsProviderConfigured($p)) $out[] = $p;
    return array_values($out);
}

/**
 * v14.6: the provider for a number. SMS_PROVIDER_<country code> wins (the longest matching code, up to 4 digits,
 * so SMS_PROVIDER_1514 can differ from SMS_PROVIDER_1); otherwise SMS_PROVIDER; otherwise twilio.
 */
function smsProviderFor(string $e164): string {
    $digits = ltrim($e164, '+');
    for ($len = min(4, strlen($digits)); $len >= 1; $len--) {
        $p = getenv('SMS_PROVIDER_' . substr($digits, 0, $len));
        if (is_string($p) && trim($p) !== '') return strtolower(trim($p));
    }
    return strtolower((string)(getenv('SMS_PROVIDER') ?: 'twilio'));
}

/**
 * Send a text message. The provider is chosen per number (smsProviderFor). If it refuses, the text is tried once more
 * through another provider that has its settings, unless SMS_FALLBACK=0. Passing $provider sends through that one only.
 * Every attempt is written to sms_log (Admin → Settings shows it). Never throws; returns true when a provider accepted it.
 * Requests give up after 10 seconds so a slow provider cannot hold up checkout.
 */
function sendSms(string $to, string $message, ?string $provider = null): bool {
    $num = smsNumber($to);
    if ($provider !== null && $provider !== '') return smsSendVia(strtolower($provider), $to, $message);
    $first = smsProviderFor($num !== '' ? $num : $to);
    if (smsSendVia($first, $to, $message)) return true;
    if ($num === '' || trim($message) === '' || (string)getenv('SMS_FALLBACK') === '0') return false;
    foreach (smsProvidersReady() as $other) {
        if ($other !== $first) return smsSendVia($other, $to, $message);
    }
    return false;
}

/** One attempt through one provider, logged to sms_log. */
function smsSendVia(string $provider, string $to, string $message): bool {
    $provider = strtolower($provider);
    $num = smsNumber($to);
    $message = trim($message);
    $err = '';
    $ok = false;
    $post = function (string $url, $body, array $headers = [], ?string $basicAuth = null) use (&$err): bool {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10]);
        if ($basicAuth !== null) curl_setopt($ch, CURLOPT_USERPWD, $basicAuth);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($code >= 200 && $code < 300) return true;
        $msg = '';
        if (is_string($res) && ($j = json_decode($res, true)) && is_array($j)) $msg = (string)($j['message'] ?? $j['error'] ?? $j['SMSMessageData']['Message'] ?? '');
        $err = $code ? "HTTP $code" . ($msg !== '' ? ': ' . $msg : '') : ('no response: ' . $cerr);
        return false;
    };
    try {
        if ($num === '') {
            $err = 'not a valid phone number';
        } elseif ($message === '') {
            $err = 'empty message';
        } elseif (!function_exists('curl_init')) {
            $err = 'the PHP cURL extension is off';
        } elseif ($provider === 'twilio') {
            $sid = (string)getenv('TWILIO_SID'); $token = (string)getenv('TWILIO_TOKEN'); $from = (string)getenv('TWILIO_FROM');
            if ($sid === '' || $token === '' || $from === '') {
                $err = 'missing in .env: ' . implode(', ', array_keys(array_filter(['TWILIO_SID' => $sid === '', 'TWILIO_TOKEN' => $token === '', 'TWILIO_FROM' => $from === ''])));
            } else {
                $base = rtrim((string)(getenv('TWILIO_API_BASE') ?: 'https://api.twilio.com'), '/');
                $ok = $post($base . '/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json',
                    http_build_query(['To' => $num, 'From' => $from, 'Body' => $message]), [], $sid . ':' . $token);
            }
        } elseif ($provider === 'termii') {
            // Termii: key and channel go in the JSON body; numbers without the plus (developers.termii.com/messaging-api)
            $key = (string)getenv('TERMII_API_KEY'); $from = (string)getenv('TERMII_FROM');
            if ($key === '' || $from === '') {
                $err = 'missing in .env: TERMII_API_KEY and TERMII_FROM';
            } else {
                $base = rtrim((string)(getenv('TERMII_BASE_URL') ?: 'https://api.ng.termii.com'), '/');
                $ok = $post($base . '/api/sms/send', json_encode(['api_key' => $key, 'to' => ltrim($num, '+'), 'from' => $from,
                    'sms' => $message, 'type' => 'plain', 'channel' => (string)(getenv('TERMII_CHANNEL') ?: 'dnd')]), ['Content-Type: application/json']);
            }
        } elseif ($provider === 'africastalking') {
            $user = (string)getenv('AT_USERNAME'); $key = (string)getenv('AT_API_KEY');
            if ($user === '' || $key === '') {
                $err = 'missing in .env: AT_USERNAME and AT_API_KEY';
            } else {
                $f = ['username' => $user, 'to' => $num, 'message' => $message];
                if ($af = getenv('AT_FROM')) $f['from'] = $af;
                $ok = $post('https://api.africastalking.com/version1/messaging', http_build_query($f), ['Accept: application/json', 'apikey: ' . $key]);
            }
        } elseif ($provider === 'vonage' || $provider === 'nexmo') {
            $key = (string)getenv('VONAGE_API_KEY'); $secret = (string)getenv('VONAGE_API_SECRET');
            if ($key === '' || $secret === '') {
                $err = 'missing in .env: VONAGE_API_KEY and VONAGE_API_SECRET';
            } else {
                $ok = $post('https://rest.nexmo.com/sms/json', http_build_query(['api_key' => $key, 'api_secret' => $secret,
                    'to' => ltrim($num, '+'), 'from' => getenv('VONAGE_FROM') ?: 'IQP Farms', 'text' => $message]));
            }
        } else {
            $err = 'unknown SMS_PROVIDER: ' . $provider;
        }
    } catch (\Throwable $e) {
        $err = 'error: ' . $e->getMessage();
        $ok = false;
    }
    if (!$ok && $err !== '') error_log('sendSms ' . $provider . ': ' . $err);
    try {
        \DB::run('CREATE TABLE IF NOT EXISTS sms_log (id INT AUTO_INCREMENT PRIMARY KEY, to_phone VARCHAR(20), body VARCHAR(480), provider VARCHAR(20), status VARCHAR(10), error VARCHAR(300) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, INDEX (created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        \DB::run('INSERT INTO sms_log (to_phone, body, provider, status, error) VALUES (?,?,?,?,?)',
            [$num !== '' ? $num : mb_substr(preg_replace('/[^0-9+]/', '', $to) ?? '', 0, 20), mb_substr($message, 0, 480), $provider, $ok ? 'sent' : 'failed', $ok ? null : mb_substr($err, 0, 300)]);
    } catch (\Throwable $e) { /* logging must never break sending */ }
    return $ok;
}

function sendTelegram(string $chatId, string $message): bool {
    $token = getenv('TELEGRAM_BOT_TOKEN');
    if (!$token || !$chatId) return false;
    $url = "https://api.telegram.org/bot{$token}/sendMessage";
    $post = ['chat_id'=>$chatId,'text'=>$message,'parse_mode'=>'HTML'];
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code >= 200 && $code < 300;
}

/**
 * Email (and Telegram) to staff. $message is plain text and is escaped here, because callers pass text that people typed
 * (RFQ titles, names, notes): sent as raw HTML it could carry links or hidden content into staff email (full scan, Dec 2026).
 * Pass $isHtml = true only for HTML the caller built and escaped itself.
 */
function notifyAdmin(string $subject, string $message, bool $isHtml = false): void {
    $adminEmail = getenv('ADMIN_EMAIL') ?: getenv('SUPPORT_EMAIL') ?: null;
    if ($adminEmail) {
        sendEmail($adminEmail, $subject, $isHtml ? $message : nl2br(h($message)), true);
    }
    $tgChat = getenv('TELEGRAM_ADMIN_CHAT_ID') ?: getenv('TELEGRAM_CHAT_ID') ?: null;
    if ($tgChat && getenv('TELEGRAM_BOT_TOKEN')) {
        // prefer telegram for immediate alerts
        sendTelegram($tgChat, "<b>" . h($subject) . "</b>\n" . h(strip_tags($message)));
    }
}

/** v15.1: address of the IQP Rider app (its own host). RIDER_URL in .env overrides it, e.g. for a staging copy. */
function riderUrl(string $path = ''): string {
    $base = rtrim((string)(getenv('RIDER_URL') ?: 'https://rider.iqpbox.com'), '/');
    return $base . '/' . ltrim($path, '/');
}

function createNotification(int $userId, string $type, string $title, string $message, ?string $link = null): void {
    try {
        if (!dbTableExists('notifications')) {
            return;
        }
        \DB::run(
            'INSERT INTO notifications (user_id, type, title, message, link) VALUES (?,?,?,?,?)',
            [$userId, $type, $title, $message, $link]
        );
        // v15.1: also a push to the phones / computers where the user turned notifications on
        \IqpBox\Services\PushService::queue($userId, $title, $message, $link, $type, in_array($type, ['order', 'payment', 'rider'], true) ? 'high' : 'normal');
    } catch (Throwable) {
    }
}

function createPaymentTransaction(int $orderId, int $userId, string $gateway, string $reference, float $amount, string $status = 'pending', ?array $payload = null): void {
    try {
        if (!dbTableExists('payment_transactions')) {
            return;
        }
        \DB::run(
            'INSERT INTO payment_transactions (order_id, user_id, gateway, reference, amount, status, payload_json) VALUES (?,?,?,?,?,?,?)',
            [$orderId, $userId, $gateway, $reference, $amount, $status, json_encode($payload ?: [])]
        );
    } catch (Throwable) {
    }
}

function calculateIqpScore(int $userId): int {
    try {
        $verifiedOrders = (int)(\DB::fetch('SELECT COUNT(*) AS n FROM orders WHERE buyer_id=? AND payment_status="paid"', [$userId])['n'] ?? 0);
        $ratingRows = \DB::fetch('SELECT AVG(rating) AS avg_rating FROM reviews WHERE user_id=?', [$userId]);
        $avgRating = (float)($ratingRows['avg_rating'] ?? 0);
        $responseTime = 95;
        $kycLevel = 1;
        $score = (int)round(($verifiedOrders * 40) + ($avgRating * 25 * 10) + ($responseTime * 20) + ($kycLevel * 15));
        return max(0, min(100, $score));
    } catch (Throwable) {
        return 0;
    }
}

// ---- Simple file cache (CacheService with optional Redis) ----
function cache_get(string $key, int $ttl = 300) {
    return \IqpBox\Services\CacheService::instance()->get($key, $ttl);
}

function cache_set(string $key, $value, int $ttl = 300): void {
    \IqpBox\Services\CacheService::instance()->set($key, $value, $ttl);
}

function cache_delete(string $key): void {
    \IqpBox\Services\CacheService::instance()->delete($key);
}

function cache_remember(string $key, int $ttl, callable $callback) {
    return \IqpBox\Services\CacheService::instance()->remember($key, $ttl, $callback);
}

function renderFlash(): void
{
    include dirname(__DIR__) . '/partials/flash.php';
}

/** Resolve a named route URL (Phase 3 router). */
function route(string $name): string {
    return \IqpBox\Routing\RouteRegistry::url($name);
}

/** Dispatch a named route through the middleware pipeline. */
function dispatchRoute(string $name): void {
    \IqpBox\Providers\AppServiceProvider::dispatch($name);
}

/** Append-only escrow ledger (KOBO). Types: HOLD, RELEASE, REFUND. One of each per order (idempotent). */
function ledgerEntry(string $type, int $orderId, int $buyerId, ?int $sellerId, float $amountNaira, string $note = ''): bool {
    try {
        // CREATE TABLE would silently end an open transaction, so only run it when the table is really missing.
        if (!dbTableExists('wallet_ledger')) \DB::run('CREATE TABLE IF NOT EXISTS wallet_ledger (
            id INT AUTO_INCREMENT PRIMARY KEY, entry_type VARCHAR(12) NOT NULL, order_id INT NOT NULL,
            buyer_id INT NOT NULL, seller_id INT NULL, amount_kobo BIGINT NOT NULL, note VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX(order_id), INDEX(buyer_id), INDEX(seller_id), INDEX(created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // One entry per order, type, seller and note (a seller gets one entry per released milestone).
        $noteKey = $note !== '' ? mb_substr($note, 0, 255) : null;
        if (\DB::fetch('SELECT id FROM wallet_ledger WHERE order_id = ? AND entry_type = ? AND seller_id <=> ? AND note <=> ?', [$orderId, $type, $sellerId, $noteKey])) { return true; }
        \DB::run('INSERT INTO wallet_ledger (entry_type, order_id, buyer_id, seller_id, amount_kobo, note) VALUES (?,?,?,?,?,?)',
            [$type, $orderId, $buyerId, $sellerId, (int)round($amountNaira * 100), $note !== '' ? mb_substr($note, 0, 255) : null]);
        return true;
    } catch (\Throwable $e) { error_log('ledgerEntry: ' . $e->getMessage()); return false; }
}

/**
 * Upload a photo OR short video for messaging / RFQ samples.
 * Images ≤ 8MB, videos ≤ 25MB (cPanel-safe). Returns ['path'=>..., 'type'=>'image'|'video'] or null.
 */
function uploadMedia(array $file, string $subDir = 'chat'): ?array {
    if (!isset($file['tmp_name']) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK) { return null; }
    $imageMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp'];
    $videoMimes = ['video/mp4', 'video/webm', 'video/quicktime'];
    $fi = new finfo(FILEINFO_MIME_TYPE);
    $mime = $fi->file($file['tmp_name']) ?: '';
    if (in_array($mime, $imageMimes, true)) {
        $max = 8 * 1024 * 1024;
        if (($file['size'] ?? PHP_INT_MAX) > $max) { return null; }
        $path = uploadFile($file, $subDir, $imageMimes, $max);
        return $path ? ['path' => $path, 'type' => 'image'] : null;
    }
    if (in_array($mime, $videoMimes, true)) {
        $max = 25 * 1024 * 1024;
        if (($file['size'] ?? PHP_INT_MAX) > $max) { return null; }
        $path = uploadFile($file, $subDir, $videoMimes, $max);
        return $path ? ['path' => $path, 'type' => 'video'] : null;
    }
    return null;
}

// ---- Product images: WebP sizes made by IqpBox\Services\ImageVariants (name-400.webp, -800, -1200) ----
function productImageSrcset(?string $imagePath): ?string {
    if (!is_string($imagePath) || $imagePath === '' || str_starts_with($imagePath, 'http') || str_contains($imagePath, '..')) return null;
    $rel = ltrim($imagePath, '/');
    $base = preg_replace('/\.[A-Za-z0-9]+$/', '', $rel);
    $root = dirname(__DIR__);
    $parts = [];
    foreach (glob($root . '/' . $base . '-[0-9]*.webp') ?: [] as $f) {
        if (preg_match('/-(\d+)\.webp$/', $f, $m)) $parts[(int)$m[1]] = '/' . $base . '-' . $m[1] . '.webp ' . $m[1] . 'w';
    }
    ksort($parts);
    return $parts ? implode(', ', $parts) : null;
}
