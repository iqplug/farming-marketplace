<?php

namespace IqpBox\Services;

/**
 * Partner services (v12 Later phase). IQP does not lend, store or inspect goods itself. Each service below is a request
 * that IQP passes, with the user's consent, to one named partner by email; the partner decides and deals with the user.
 * Staff record the outcome in Admin → Partners and the user sees it. Each is OFF until PARTNER_<KIND>_NAME and
 * PARTNER_<KIND>_EMAIL are set in .env (for example PARTNER_CASH_ADVANCE_NAME="Lender Ltd").
 *
 *  - pay_later     buyer: ask the partner to pay an unpaid order of at least ₦20,000 now and collect from the buyer later
 *  - cash_advance  seller: ask for an advance of up to half of the escrow released to them in the last 90 days
 *  - storage       seller: ask for warehouse space for a product
 *  - inspection    buyer or seller: ask for a quality inspection of an order before it ships
 */
final class PartnerService
{
    public const KINDS = [
        'pay_later' => 'Pay later', 'cash_advance' => 'Cash advance', 'storage' => 'Storage', 'inspection' => 'Quality inspection',
    ];
    public const PAY_LATER_MIN = 20000;
    /** @var callable|null fn(string $url, string $body, array $headers): int — for tests */
    public static $http = null;

    /** kind => partner name, only for kinds that are switched on. */
    public static function enabled(): array
    {
        $out = [];
        foreach (array_keys(self::KINDS) as $k) {
            $n = trim((string)getenv('PARTNER_' . strtoupper($k) . '_NAME')); $e = trim((string)getenv('PARTNER_' . strtoupper($k) . '_EMAIL'));
            if ($n !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) $out[$k] = $n;
        }
        return $out;
    }

    /** Most a seller can ask for: half of the escrow released to them in the last 90 days. */
    public static function advanceLimit(int $sellerId): float
    {
        $k = (int)(\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE entry_type='RELEASE' AND seller_id=? AND created_at >= NOW() - INTERVAL 90 DAY", [$sellerId])['k'] ?? 0);
        return floor($k / 2) / 100;
    }

    public static function request(int $uid, string $kind, array $in): int
    {
        $on = self::enabled();
        if (!isset(self::KINDS[$kind]) || !isset($on[$kind])) throw new \DomainException('This service is not available yet.');
        $u = \DB::fetch('SELECT id, name, email, phone, role FROM users WHERE id=? AND status="active"', [$uid]);
        if (!$u) throw new \DomainException('Sign in first.');
        $seller = in_array($u['role'], SellerProductService::SELLER_ROLES, true);
        $amount = null; $orderId = null; $details = [];
        if ($kind === 'cash_advance') {
            if (!$seller) throw new \DomainException('Cash advances are for sellers.');
            $amount = round((float)($in['amount'] ?? 0), 2); $limit = self::advanceLimit($uid);
            if ($limit < 1000) throw new \DomainException('You can ask once you have sold through IQP: up to half of what escrow released to you in the last 90 days.');
            if ($amount < 1000 || $amount > $limit) throw new \DomainException('You can ask for ₦1,000 up to ₦' . number_format($limit, 2) . '.');
            $details = ['purpose' => mb_substr(trim((string)($in['purpose'] ?? '')), 0, 200), 'released_90d' => $limit * 2];
        } elseif ($kind === 'pay_later' || $kind === 'inspection') {
            $o = \DB::fetch('SELECT o.id, o.order_ref, o.total, o.payment_status, o.status, o.buyer_id FROM orders o WHERE o.order_ref=?', [trim((string)($in['order'] ?? ''))]);
            $isSeller = $o && \DB::fetch('SELECT id FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1', [$o['id'], $uid]);
            if (!$o || ((int)$o['buyer_id'] !== $uid && !($kind === 'inspection' && $isSeller))) throw new \DomainException('Order not found.');
            if ($kind === 'pay_later') {
                if ($o['payment_status'] !== 'unpaid' || !in_array($o['status'], ['pending', 'processing'], true)) throw new \DomainException('Only an unpaid order can use pay later.');
                if ((float)$o['total'] < self::PAY_LATER_MIN) throw new \DomainException('Pay later is for orders of ₦' . number_format(self::PAY_LATER_MIN) . ' or more.');
                $amount = (float)$o['total'];
            } elseif (in_array($o['status'], ['delivered', 'cancelled', 'refunded'], true)) {
                throw new \DomainException('This order can no longer be inspected.');
            }
            $orderId = (int)$o['id']; $details = ['order_ref' => $o['order_ref'], 'total' => (float)$o['total']];
        } elseif ($kind === 'storage') {
            if (!$seller) throw new \DomainException('Storage is for sellers.');
            $p = \DB::fetch('SELECT id, name, unit FROM products WHERE id=? AND seller_id=?', [(int)($in['product_id'] ?? 0), $uid]);
            $qty = (int)($in['qty'] ?? 0); $weeks = (int)($in['weeks'] ?? 0); $where = mb_substr(trim((string)($in['location'] ?? '')), 0, 80);
            if (!$p) throw new \DomainException('Pick one of your products.');
            if ($qty < 1 || $weeks < 1 || $weeks > 52 || $where === '') throw new \DomainException('Enter the quantity, the number of weeks (1 to 52) and where the goods are.');
            $details = ['product' => $p['name'], 'qty' => $qty, 'unit' => $p['unit'], 'weeks' => $weeks, 'location' => $where];
        }
        if (($in['consent'] ?? '') !== '1') throw new \DomainException('Tick the box to agree that IQP shares these details with ' . $on[$kind] . '.');
        if (\DB::fetch("SELECT id FROM partner_requests WHERE user_id=? AND kind=? AND status='sent' AND (order_id <=> ?)", [$uid, $kind, $orderId])) {
            throw new \DomainException('You already have a request waiting for an answer.');
        }
        $id = (int)\DB::insert('INSERT INTO partner_requests (kind,user_id,order_id,amount,details_json,partner) VALUES (?,?,?,?,?,?)',
            [$kind, $uid, $orderId, $amount, json_encode($details), $on[$kind]]);
        $to = trim((string)getenv('PARTNER_' . strtoupper($kind) . '_EMAIL'));
        $rows = ['Request' => self::KINDS[$kind] . ' #' . $id, 'Name' => $u['name'], 'Email' => $u['email'], 'Phone' => (string)$u['phone']]
            + ($amount !== null ? ['Amount' => '₦' . number_format($amount, 2)] : []) + array_map(fn($v) => is_scalar($v) ? (string)$v : json_encode($v), $details);
        $body = '<p>A customer of IQP Farms (iqpbox.com) asked for your service and agreed that we share these details with you.</p><table>';
        foreach ($rows as $k => $v) $body .= '<tr><td><b>' . htmlspecialchars((string)$k) . '</b></td><td>' . htmlspecialchars((string)$v) . '</td></tr>';
        $body .= '</table><p>Please contact the customer directly, and reply to this email with your decision so IQP staff can record it.</p>';
        try { if (function_exists('sendEmail')) sendEmail($to, 'IQP Farms: ' . self::KINDS[$kind] . ' request #' . $id, $body, true); } catch (\Throwable $e) { error_log('partner email: ' . $e->getMessage()); }
        self::postWebhook($kind, $id, $u, $amount, $details);
        if (function_exists('audit')) audit('partner.request', 'partner_request', (string)$id, null, ['kind' => $kind]);
        return $id;
    }

    /** v13 A7: optional signed JSON copy of the request to the partner's own system. */
    private static function postWebhook(string $kind, int $id, array $u, ?float $amount, array $details): void
    {
        $K = 'PARTNER_' . strtoupper($kind);
        $url = trim((string)getenv($K . '_WEBHOOK')); $secret = trim((string)getenv($K . '_SECRET'));
        if (!str_starts_with($url, 'https://') || strlen($secret) < 16) return;
        $site = rtrim((string)(getenv('SITE_URL') ?: 'https://iqpbox.com'), '/');
        $body = json_encode(['request_id' => $id, 'kind' => $kind, 'created_at' => date('c'), 'user' => ['name' => $u['name'], 'email' => $u['email'], 'phone' => (string)$u['phone']],
            'amount' => $amount, 'currency' => 'NGN', 'details' => $details, 'callback_url' => $site . '/api/webhooks/partner.php'], JSON_UNESCAPED_SLASHES);
        $h = ['Content-Type' => 'application/json', 'X-IQP-Signature' => 'sha256=' . hash_hmac('sha256', $body, $secret)];
        try {
            if (is_callable(self::$http)) { (self::$http)($url, $body, $h); return; }
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
                CURLOPT_HTTPHEADER => array_map(fn($k, $v) => "$k: $v", array_keys($h), $h)]);
            curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($code < 200 || $code >= 300) error_log("partner webhook $kind #$id: HTTP $code");
        } catch (\Throwable $e) { error_log('partner webhook: ' . $e->getMessage()); }
    }

    /** v13 A7: the partner answers {request_id, kind, status, note}, signed with that kind's PARTNER_<KIND>_SECRET. Returns [http code, message]. */
    public static function callback(string $raw, string $sig): array
    {
        $p = json_decode($raw, true);
        $kind = is_array($p) ? (string)($p['kind'] ?? '') : '';
        if (!isset(self::KINDS[$kind])) return [400, 'unknown kind'];
        $secret = trim((string)getenv('PARTNER_' . strtoupper($kind) . '_SECRET'));
        $sig = str_starts_with($sig, 'sha256=') ? substr($sig, 7) : $sig;
        if (strlen($secret) < 16 || $sig === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), strtolower($sig))) return [401, 'bad signature'];
        $id = (int)($p['request_id'] ?? 0); $status = (string)($p['status'] ?? '');
        if (!in_array($status, ['approved', 'declined', 'done'], true)) return [400, 'status must be approved, declined or done'];
        if (!\DB::fetch('SELECT id FROM partner_requests WHERE id=? AND kind=?', [$id, $kind])) return [404, 'request not found'];
        self::staffUpdate($id, $status, mb_substr(trim((string)($p['note'] ?? '')), 0, 255), 0);
        return [200, 'recorded'];
    }

    public static function mine(int $uid): array
    {
        return \DB::fetchAll('SELECT id, kind, amount, partner, status, staff_note, details_json, created_at, updated_at FROM partner_requests WHERE user_id=? ORDER BY id DESC LIMIT 50', [$uid]);
    }

    public static function staffUpdate(int $id, string $status, string $note, int $adminId): void
    {
        if (!in_array($status, ['sent', 'approved', 'declined', 'done', 'withdrawn'], true)) throw new \DomainException('Unknown status.');
        $r = \DB::fetch('SELECT * FROM partner_requests WHERE id=?', [$id]);
        if (!$r) throw new \DomainException('Request not found.');
        \DB::run('UPDATE partner_requests SET status=?, staff_note=? WHERE id=?', [$status, mb_substr(trim($note), 0, 255) ?: null, $id]);
        if (function_exists('createNotification')) createNotification((int)$r['user_id'], 'partner', self::KINDS[$r['kind']] . ': ' . $status, $r['partner'] . ' — ' . ($note !== '' ? $note : 'status changed to ' . $status) . '.', '/dashboard#partners');
        if (function_exists('audit')) audit('partner.update', 'partner_request', (string)$id, null, ['status' => $status, 'by' => $adminId]);
    }

    public static function all(int $limit = 200): array
    {
        return \DB::fetchAll('SELECT r.*, u.name, u.email, o.order_ref FROM partner_requests r JOIN users u ON u.id=r.user_id LEFT JOIN orders o ON o.id=r.order_id ORDER BY r.status="sent" DESC, r.id DESC LIMIT ' . max(1, min(500, $limit)));
    }
}
