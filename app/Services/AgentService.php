<?php

namespace IqpBox\Services;

/**
 * v13 A4: agents sell for farmers who have no smartphone. A signed-in user applies; staff approve them and set their
 * commission. An agent registers a farmer (name, phone, village, LGA, state, the farmer's spoken consent recorded with
 * the date), confirms the farmer's phone with the code texted to it, then lists produce, dispatches and records the
 * handover for that farmer. Payouts always go to the farmer's own bank account, whose name must match the farmer.
 * The agent's commission is a report for staff to pay by hand; it is never taken from the farmer's escrow.
 */
final class AgentService
{
    public const CONSENT = 'The farmer agreed that this agent lists produce and handles orders for them on IQP Farms, and that IQP keeps their name, phone and village.';

    public static function apply(int $userId, string $area): int
    {
        $area = trim($area);
        if (mb_strlen($area) < 3 || mb_strlen($area) > 120) throw new \DomainException('Say where you work (LGA and state).');
        $r = \DB::fetch('SELECT id FROM agents WHERE user_id=?', [$userId]);
        if ($r) return (int)$r['id'];
        $id = (int)\DB::insert('INSERT INTO agents (user_id, area) VALUES (?,?)', [$userId, $area]);
        if (function_exists('notifyAdmin')) notifyAdmin('Agent application', 'User ' . $userId . ' applied to be an agent in ' . $area . '. Approve in Admin → Agents.');
        return $id;
    }

    public static function approve(int $agentId, int $adminId, float $pct, string $status = 'approved'): void
    {
        if (!in_array($status, ['approved', 'suspended', 'pending'], true)) throw new \DomainException('Unknown status.');
        if ($pct < 0 || $pct > 20) throw new \DomainException('Commission must be 0 to 20 percent.');
        \DB::run('UPDATE agents SET status=?, commission_pct=?, approved_by=? WHERE id=?', [$status, round($pct, 2), $adminId, $agentId]);
        if (function_exists('audit')) audit('agent.' . $status, 'agent', (string)$agentId, null, ['pct' => $pct, 'by' => $adminId]);
    }

    public static function me(int $userId): ?array
    {
        return \DB::fetch('SELECT * FROM agents WHERE user_id=?', [$userId]) ?: null;
    }

    private static function approved(int $userId): array
    {
        $a = self::me($userId);
        if (!$a || $a['status'] !== 'approved') throw new \DomainException('Only approved agents can do this. Staff check each application.');
        return $a;
    }

    public static function normalPhone(string $p): string
    {
        $d = preg_replace('/\D/', '', $p);
        if (strlen($d) === 11 && $d[0] === '0') $d = '234' . substr($d, 1);
        if (!preg_match('/^234[789][01]\d{8}$/', $d)) throw new \DomainException('Enter a Nigerian mobile number, for example 0803 123 4567.');
        return '+' . $d;
    }

    public static function registerFarmer(int $agentUserId, array $in): int
    {
        $a = self::approved($agentUserId);
        $name = trim(preg_replace('/\s+/', ' ', (string)($in['name'] ?? '')));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 80) throw new \DomainException('Enter the farmer\'s full name.');
        $phone = self::normalPhone((string)($in['phone'] ?? ''));
        $village = mb_substr(trim((string)($in['village'] ?? '')), 0, 80); $lga = mb_substr(trim((string)($in['lga'] ?? '')), 0, 80); $state = mb_substr(trim((string)($in['state'] ?? '')), 0, 40);
        if ($village === '' || $lga === '' || $state === '') throw new \DomainException('Enter the village, LGA and state.');
        if (($in['consent'] ?? '') !== '1') throw new \DomainException('The farmer must agree first. Read them the consent and tick the box.');
        if (\DB::fetch('SELECT id FROM users WHERE phone=? OR phone=?', [$phone, '0' . substr($phone, 4)])) throw new \DomainException('That phone number already has an account.');
        $pdo = \DB::conn(); $pdo->beginTransaction();
        try {
            $fid = (int)\DB::insert('INSERT INTO users (name,email,password,role,status,verified,phone,country) VALUES (?,?,?,"farmer","active",0,?,"NG")',
                [$name, 'farmer-' . bin2hex(random_bytes(6)) . '@no-email.invalid', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $phone]);
            \DB::insert('INSERT INTO agent_farmers (agent_id,farmer_id,village,lga,state,consent_at,consent_text) VALUES (?,?,?,?,?,NOW(),?)', [(int)$a['id'], $fid, $village, $lga, $state, self::CONSENT]);
            $pdo->commit();
        } catch (\Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (function_exists('audit')) audit('agent.farmer_registered', 'user', (string)$fid, null, ['agent' => $agentUserId]);
        if (PhoneCodeService::smsReady()) { try { PhoneCodeService::issue($fid, 'verify'); } catch (\Throwable $e) { error_log('agent farmer code: ' . $e->getMessage()); } }
        return $fid;
    }

    /** The farmer reads the texted code to the agent; this confirms the phone is theirs. */
    public static function confirmFarmerPhone(int $agentUserId, int $farmerId, string $code): void
    {
        self::assertFarmer($agentUserId, $farmerId);
        if (!PhoneCodeService::verify($farmerId, 'verify', $code)) throw new \DomainException('That code is wrong or has expired. Send a new one.');
        \DB::run('UPDATE users SET phone_verified_at=NOW() WHERE id=?', [$farmerId]);
    }

    public static function resendFarmerCode(int $agentUserId, int $farmerId): void
    {
        self::assertFarmer($agentUserId, $farmerId);
        if (!PhoneCodeService::smsReady()) throw new \DomainException('Text messages are not set up on this site yet.');
        PhoneCodeService::issue($farmerId, 'verify');
    }

    public static function assertFarmer(int $agentUserId, int $farmerId): array
    {
        $a = self::approved($agentUserId);
        $l = \DB::fetch('SELECT * FROM agent_farmers WHERE agent_id=? AND farmer_id=? AND ended_at IS NULL', [(int)$a['id'], $farmerId]);
        if (!$l) throw new \DomainException('That is not one of your farmers.');
        return $l;
    }

    public static function farmers(int $agentUserId): array
    {
        $a = self::approved($agentUserId);
        return \DB::fetchAll("SELECT u.id, u.name, u.phone, u.phone_verified_at, f.village, f.lga, f.state, f.consent_at,
                (SELECT COUNT(*) FROM products p WHERE p.seller_id=u.id AND p.status IN ('active','pending')) AS products,
                (SELECT COUNT(DISTINCT oi.order_id) FROM order_items oi JOIN orders o ON o.id=oi.order_id WHERE oi.seller_id=u.id AND o.payment_status='paid' AND o.status IN ('processing','shipped')) AS open_orders
            FROM agent_farmers f JOIN users u ON u.id=f.farmer_id WHERE f.agent_id=? AND f.ended_at IS NULL ORDER BY u.name", [(int)$a['id']]);
    }

    public static function listProduct(int $agentUserId, int $farmerId, array $in, ?string $image): int
    {
        self::assertFarmer($agentUserId, $farmerId);
        $pid = SellerProductService::create($farmerId, 'farmer', $in, $image);
        \DB::run('UPDATE products SET listed_by_agent=? WHERE id=?', [$agentUserId, $pid]);
        return $pid;
    }

    public static function farmerOrders(int $agentUserId, int $farmerId): array
    {
        self::assertFarmer($agentUserId, $farmerId);
        return \DB::fetchAll("SELECT o.order_ref, o.status, o.payment_status, o.created_at, NULL AS shipping_state, SUM(oi.subtotal) AS total, GROUP_CONCAT(CONCAT(oi.qty, ' ', oi.unit, ' ', oi.product_name) SEPARATOR ', ') AS items
            FROM orders o JOIN order_items oi ON oi.order_id=o.id AND oi.seller_id=? WHERE o.payment_status='paid' GROUP BY o.id ORDER BY o.id DESC LIMIT 50", [$farmerId]);
    }

    public static function dispatchFor(int $agentUserId, int $farmerId, string $ref, string $waybill, ?string $photo): void
    {
        self::assertFarmer($agentUserId, $farmerId);
        TradeService::dispatch($ref, $farmerId, $waybill, $photo);
    }

    public static function handoverFor(int $agentUserId, int $farmerId, string $ref, string $code, ?string $photo, ?float $lat, ?float $lng, ?int $acc): string
    {
        self::assertFarmer($agentUserId, $farmerId);
        return HandoverService::confirm($ref, $farmerId, $agentUserId, $code, $photo, $lat, $lng, $acc);
    }

    /** The bank account must be in the farmer's own name (at least half of the farmer's name words on the account). */
    public static function saveFarmerBank(int $agentUserId, int $farmerId, array $in): array
    {
        self::assertFarmer($agentUserId, $farmerId);
        $farmer = (string)\DB::fetch('SELECT name FROM users WHERE id=?', [$farmerId])['name'];
        $before = PayoutService::account($farmerId);
        $acc = PayoutService::saveAccount($farmerId, $in);
        if (IdentityService::nameScore($farmer, [(string)($acc['account_name'] ?? '')]) < 50) {
            if ($before) {
                \DB::run('UPDATE seller_payout_accounts SET bank_code=?, bank_name=?, account_number=?, account_name=?, recipient_code=?, verified_at=? WHERE seller_id=?',
                    [$before['bank_code'] ?? null, $before['bank_name'] ?? null, $before['account_number'] ?? null, $before['account_name'] ?? null, $before['recipient_code'] ?? null, $before['verified_at'] ?? null, $farmerId]);
            } else {
                \DB::run('DELETE FROM seller_payout_accounts WHERE seller_id=?', [$farmerId]);
            }
            throw new \DomainException('The account name does not match the farmer\'s name. Payouts can only go to the farmer\'s own account.');
        }
        if (function_exists('audit')) audit('agent.farmer_bank', 'user', (string)$farmerId, null, ['agent' => $agentUserId]);
        return $acc;
    }

    /** Escrow released to this agent's farmers since each was registered, and the agreed commission on it. */
    public static function commission(int $agentUserId): array
    {
        $a = self::me($agentUserId);
        if (!$a) return ['released' => 0.0, 'commission' => 0.0, 'pct' => 0.0];
        $k = (int)\DB::fetch("SELECT COALESCE(SUM(l.amount_kobo),0) k FROM wallet_ledger l JOIN agent_farmers f ON f.farmer_id=l.seller_id AND f.agent_id=?
                              WHERE l.entry_type='RELEASE' AND l.created_at >= f.created_at AND (f.ended_at IS NULL OR l.created_at <= f.ended_at)", [(int)$a['id']])['k'];
        $released = (float)($k / 100);
        return ['released' => $released, 'pct' => (float)$a['commission_pct'], 'commission' => round($released * (float)$a['commission_pct'] / 100, 2)];
    }

    public static function all(): array
    {
        return \DB::fetchAll('SELECT a.*, u.name, u.email, u.phone, (SELECT COUNT(*) FROM agent_farmers f WHERE f.agent_id=a.id AND f.ended_at IS NULL) AS farmers FROM agents a JOIN users u ON u.id=a.user_id ORDER BY a.status="pending" DESC, a.id DESC');
    }
}
