<?php

namespace IqpBox\Services;

use IqpBox\Security\StaffAccess;

/**
 * v15.11 Two-person approvals. A staff admin's money or risk action (StaffAccess::needsApproval) is saved here instead of
 * being carried out; every CEO (superadmin) gets a notification; the CEO approves it (then the same admin form is replayed
 * as the CEO, so every normal check still runs) or declines it with a reason. Nobody approves their own request.
 */
final class AdminApprovalService
{
    public static function ready(): bool
    {
        return function_exists('dbTableExists') && dbTableExists('admin_approvals');
    }

    public static function request(array $staff, string $page, string $act, array $post): int
    {
        unset($post['csrf_token'], $post['_token']);
        $summary = mb_substr(StaffAccess::describe($page, $act, $post), 0, 255);
        $dupe = \DB::fetch("SELECT id FROM admin_approvals WHERE status='pending' AND page=? AND act=? AND payload=? LIMIT 1", [$page, $act, json_encode($post, JSON_UNESCAPED_UNICODE)]);
        if ($dupe) return (int)$dupe['id'];
        $id = (int)\DB::insert('INSERT INTO admin_approvals (page, act, summary, payload, requested_by) VALUES (?,?,?,?,?)',
            [$page, $act, $summary, json_encode($post, JSON_UNESCAPED_UNICODE), (int)$staff['id']]);
        foreach (\DB::fetchAll("SELECT id FROM users WHERE role='superadmin' AND LOWER(status)='active'") as $ceo) {
            if (function_exists('createNotification')) createNotification((int)$ceo['id'], 'system', 'Approval needed',
                ($staff['name'] ?? 'A staff member') . ' asks: ' . $summary, '/admin/?section=approvals');
        }
        if (function_exists('audit')) audit('approval.request', 'admin_approval', $id, null, ['act' => $act, 'summary' => $summary]);
        return $id;
    }

    public static function pendingCount(): int
    {
        if (!self::ready()) return 0;
        return (int)(\DB::fetch("SELECT COUNT(*) n FROM admin_approvals WHERE status='pending'")['n'] ?? 0);
    }

    public static function list(string $status = 'pending', int $limit = 100): array
    {
        if (!self::ready()) return [];
        $where = $status === 'all' ? '1=1' : 'a.status=?';
        return \DB::fetchAll("SELECT a.*, r.name requester, d.name decider FROM admin_approvals a LEFT JOIN users r ON r.id=a.requested_by
                              LEFT JOIN users d ON d.id=a.decided_by WHERE $where ORDER BY a.id DESC LIMIT " . max(1, min(500, $limit)), $status === 'all' ? [] : [$status]);
    }

    /** Staff see their own requests and how they were decided. */
    public static function mine(int $uid, int $limit = 30): array
    {
        if (!self::ready()) return [];
        return \DB::fetchAll('SELECT a.*, d.name decider FROM admin_approvals a LEFT JOIN users d ON d.id=a.decided_by WHERE a.requested_by=? ORDER BY a.id DESC LIMIT ' . max(1, min(200, $limit)), [$uid]);
    }

    /**
     * The CEO decides. Approve returns the saved form (page, act, payload) to replay; decline returns null.
     * Only one decision per request (the UPDATE … WHERE status='pending' makes a double click harmless).
     */
    public static function decide(array $ceo, int $id, bool $approve, string $note = ''): ?array
    {
        if (!StaffAccess::isCeo($ceo)) throw new \DomainException('Only the CEO decides approvals.');
        $a = \DB::fetch('SELECT * FROM admin_approvals WHERE id=?', [$id]);
        if (!$a) throw new \DomainException('Request not found.');
        if ($a['status'] !== 'pending') throw new \DomainException('This request was already ' . $a['status'] . '.');
        if ((int)$a['requested_by'] === (int)$ceo['id']) throw new \DomainException('You cannot approve your own request.');
        $note = trim(strip_tags($note));
        if (!$approve && mb_strlen($note) < 3) throw new \DomainException('Say why you decline, so the staff member knows.');
        if (\DB::run("UPDATE admin_approvals SET status=?, decided_by=?, decided_at=NOW(), note=? WHERE id=? AND status='pending'",
                [$approve ? 'approved' : 'declined', (int)$ceo['id'], $note !== '' ? mb_substr($note, 0, 255) : null, $id]) !== 1) {
            throw new \DomainException('This request was already decided.');
        }
        if (function_exists('createNotification')) createNotification((int)$a['requested_by'], 'system', $approve ? 'Approved by the CEO' : 'Declined by the CEO',
            $a['summary'] . ($note !== '' ? ' — ' . $note : ''), '/admin/?section=approvals');
        if (function_exists('audit')) audit($approve ? 'approval.approve' : 'approval.decline', 'admin_approval', $id, ['status' => 'pending'], ['status' => $approve ? 'approved' : 'declined', 'note' => $note]);
        if (!$approve) return null;
        return ['page' => (string)$a['page'], 'act' => (string)$a['act'], 'payload' => json_decode((string)$a['payload'], true) ?: [], 'requested_by' => (int)$a['requested_by']];
    }

    /** The staff member who asked may withdraw a request the CEO has not decided yet. */
    public static function cancel(array $staff, int $id): void
    {
        if (\DB::run("UPDATE admin_approvals SET status='cancelled', decided_at=NOW() WHERE id=? AND requested_by=? AND status='pending'", [$id, (int)$staff['id']]) !== 1) {
            throw new \DomainException('Only your own pending requests can be withdrawn.');
        }
    }
}
