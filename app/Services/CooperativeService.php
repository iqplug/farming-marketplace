<?php

namespace IqpBox\Services;

/**
 * v13 C3: cooperatives. A farmer creates a cooperative (staff verify it, for example against its registration number);
 * other farmers ask to join and the cooperative's admin approves them. The cooperative has one combined stock list and
 * one RFQ inbox, and its admin's Farm World stall is the cooperative hall. Every member still sells under their own
 * account, so each member's orders, escrow and payouts stay separate.
 */
final class CooperativeService
{
    private static function farmer(int $uid): void
    {
        $u = \DB::fetch('SELECT role FROM users WHERE id=?', [$uid]);
        if (!$u || !in_array($u['role'], ['farmer', 'wholesaler', 'seller'], true)) throw new \DomainException('Cooperatives are for farmers and sellers.');
    }

    public static function create(int $adminId, string $name, string $state, string $regNo = ''): int
    {
        self::farmer($adminId);
        $name = trim($name); $state = trim($state);
        if (mb_strlen($name) < 4 || mb_strlen($name) > 100 || $state === '') throw new \DomainException('Enter the cooperative\'s name and state.');
        if (\DB::fetch("SELECT id FROM cooperative_members WHERE user_id=? AND status IN ('pending','approved')", [$adminId])) throw new \DomainException('You are already in a cooperative.');
        $id = (int)\DB::insert('INSERT INTO cooperatives (name, state, admin_user_id, registration_no) VALUES (?,?,?,?)', [$name, mb_substr($state, 0, 40), $adminId, mb_substr(trim($regNo), 0, 60) ?: null]);
        \DB::insert("INSERT INTO cooperative_members (cooperative_id, user_id, status) VALUES (?,?,'approved')", [$id, $adminId]);
        if (function_exists('notifyAdmin')) notifyAdmin('Cooperative to verify', $name . ' (' . $state . ') asked to be verified. Admin → Cooperatives.');
        return $id;
    }

    public static function verify(int $staffId, int $coopId, bool $ok = true): void
    {
        \DB::run('UPDATE cooperatives SET verified_at=' . ($ok ? 'NOW()' : 'NULL') . ', verified_by=? WHERE id=?', [$staffId, $coopId]);
    }

    public static function requestJoin(int $uid, int $coopId): void
    {
        self::farmer($uid);
        $c = \DB::fetch('SELECT id, verified_at, admin_user_id FROM cooperatives WHERE id=?', [$coopId]);
        if (!$c) throw new \DomainException('Cooperative not found.');
        if (!$c['verified_at']) throw new \DomainException('This cooperative is not verified yet.');
        if (\DB::fetch("SELECT id FROM cooperative_members WHERE user_id=? AND status IN ('pending','approved')", [$uid])) throw new \DomainException('You are already in a cooperative.');
        \DB::run("INSERT INTO cooperative_members (cooperative_id, user_id, status) VALUES (?,?,'pending') ON DUPLICATE KEY UPDATE cooperative_id=VALUES(cooperative_id), status='pending'", [$coopId, $uid]);
        if (function_exists('createNotification')) createNotification((int)$c['admin_user_id'], 'coop', 'A farmer asked to join', 'Approve or decline them in Dashboard → Cooperative.', '/dashboard#coop');
    }

    /** The cooperative's admin approves or declines a member. */
    public static function decide(int $adminId, int $coopId, int $memberId, bool $approve): void
    {
        if (!\DB::fetch('SELECT id FROM cooperatives WHERE id=? AND admin_user_id=?', [$coopId, $adminId])) throw new \DomainException('Cooperative not found.');
        if (\DB::run("UPDATE cooperative_members SET status=? WHERE cooperative_id=? AND user_id=? AND status='pending'", [$approve ? 'approved' : 'left', $coopId, $memberId]) !== 1) throw new \DomainException('Request not found.');
    }

    public static function leave(int $uid): void
    {
        $m = \DB::fetch("SELECT m.cooperative_id, c.admin_user_id FROM cooperative_members m JOIN cooperatives c ON c.id=m.cooperative_id WHERE m.user_id=? AND m.status IN ('pending','approved')", [$uid]);
        if (!$m) throw new \DomainException('You are not in a cooperative.');
        if ((int)$m['admin_user_id'] === $uid) throw new \DomainException('The admin cannot leave. Ask IQP staff to hand it over.');
        \DB::run("UPDATE cooperative_members SET status='left' WHERE user_id=?", [$uid]);
    }

    public static function members(int $coopId): array
    {
        return \DB::fetchAll("SELECT u.id, u.name, m.status, m.created_at FROM cooperative_members m JOIN users u ON u.id=m.user_id WHERE m.cooperative_id=? AND m.status IN ('pending','approved') ORDER BY m.status, u.name", [$coopId]);
    }

    public static function stock(int $coopId): array
    {
        return \DB::fetchAll("SELECT p.id, p.name, p.slug, p.price, p.unit, p.stock, p.seller_id, u.name AS member FROM products p JOIN cooperative_members m ON m.user_id=p.seller_id AND m.status='approved' AND m.cooperative_id=?
            JOIN users u ON u.id=p.seller_id WHERE p.status='active' ORDER BY p.name", [$coopId]);
    }

    /** Open RFQs any approved member could quote on, without repeats. */
    public static function rfqs(int $coopId): array
    {
        $seen = []; $out = [];
        foreach (\DB::fetchAll("SELECT user_id FROM cooperative_members WHERE cooperative_id=? AND status='approved'", [$coopId]) as $m) {
            foreach (TradeService::matching((int)$m['user_id']) as $r) { $k = (int)($r['id'] ?? 0); if ($k && !isset($seen[$k])) { $seen[$k] = 1; $out[] = $r; } }
        }
        return $out;
    }

    public static function mine(int $uid): ?array
    {
        $m = \DB::fetch("SELECT c.*, m.status AS my_status FROM cooperative_members m JOIN cooperatives c ON c.id=m.cooperative_id WHERE m.user_id=? AND m.status IN ('pending','approved')", [$uid]);
        if (!$m) return null;
        $m['is_admin'] = (int)$m['admin_user_id'] === $uid;
        if ($m['my_status'] === 'approved') { $m['members'] = self::members((int)$m['id']); $m['stock'] = self::stock((int)$m['id']); $m['rfqs'] = $m['is_admin'] ? self::rfqs((int)$m['id']) : []; }
        return $m;
    }

    public static function verifiedList(): array
    {
        return \DB::fetchAll("SELECT c.id, c.name, c.state, (SELECT COUNT(*) FROM cooperative_members m WHERE m.cooperative_id=c.id AND m.status='approved') AS members FROM cooperatives c WHERE c.verified_at IS NOT NULL ORDER BY c.name");
    }

    public static function all(): array
    {
        return \DB::fetchAll("SELECT c.*, u.name AS admin_name, u.email AS admin_email, (SELECT COUNT(*) FROM cooperative_members m WHERE m.cooperative_id=c.id AND m.status='approved') AS members FROM cooperatives c JOIN users u ON u.id=c.admin_user_id ORDER BY c.verified_at IS NULL DESC, c.id DESC");
    }

    /** stall id => cooperative, for Farm World halls in a city. */
    public static function hallsForCity(int $cityId): array
    {
        return \DB::fetchAll("SELECT c.id, c.name, (SELECT COUNT(*) FROM cooperative_members m WHERE m.cooperative_id=c.id AND m.status='approved') AS members,
                (SELECT s.id FROM world_stalls s JOIN world_markets mk ON mk.id=s.market_id WHERE s.seller_id=c.admin_user_id AND mk.city_id=? ORDER BY s.id LIMIT 1) AS stall_id
            FROM cooperatives c WHERE c.verified_at IS NOT NULL HAVING stall_id IS NOT NULL", [$cityId]);
    }
}
