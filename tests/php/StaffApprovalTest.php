<?php
// v15.11 CEO-only tools, staff roles and two-person approvals (app/Security/StaffAccess.php, AdminApprovalService.php).
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Security\StaffAccess as SA;
use IqpBox\Services\AdminApprovalService as AP;

if (!function_exists('sa_users')) {
    function sa_users(): array {
        $mk = function (string $email, string $role, ?string $staff) {
            $u = \DB::fetch('SELECT id FROM users WHERE email=?', [$email]);
            $id = $u ? (int)$u['id'] : (int)\DB::insert("INSERT INTO users (name,email,password,role,status) VALUES (?,?,?,?, 'active')", [ucfirst(strtok($email, '@')), $email, password_hash('x', PASSWORD_DEFAULT), $role]);
            \DB::run('UPDATE users SET role=?, staff_role=?, status="active" WHERE id=?', [$role, $staff, $id]);
            return \DB::fetch('SELECT * FROM users WHERE id=?', [$id]);
        };
        return ['ceo' => $mk('sa-ceo@test.local', 'superadmin', null), 'support' => $mk('sa-support@test.local', 'admin', 'support'),
                'finance' => $mk('sa-fin@test.local', 'admin', 'finance'), 'all' => $mk('sa-all@test.local', 'admin', null)];
    }
}

return [
    'the CEO sees every section; staff see only their role, never the CEO-only pages' => function () {
        $u = sa_users();
        foreach (['settings', 'logs', 'payouts', 'blog', 'business'] as $s) t_assert(SA::canSection($u['ceo'], $s), "CEO sees $s");
        t_assert(SA::canSection($u['support'], 'disputes'), 'support sees disputes');
        t_assert(!SA::canSection($u['support'], 'payouts'), 'support does not see payouts');
        t_assert(SA::canSection($u['finance'], 'payouts'), 'finance sees payouts');
        t_assert(!SA::canSection($u['finance'], 'blog'), 'finance does not see the blog');
        foreach (['settings', 'golive', 'logs', 'ai'] as $s) t_assert(!SA::canSection($u['all'], $s), "no staff sees $s");
        t_assert(SA::canSection($u['all'], 'blog') && SA::canSection($u['all'], 'payouts'), 'a staff admin without a role keeps all staff work');
        t_assert(SA::canSection($u['support'], 'dashboard') && SA::canSection($u['support'], 'approvals'), 'everyone sees dashboard and approvals');
        t_assert(!SA::canAct($u['support'], 'payout_status') && SA::canAct($u['finance'], 'payout_status'), 'posting follows the role too');
    },
    'money moves by staff wait for the CEO; small steps and CEO actions go through at once' => function () {
        $u = sa_users();
        t_assert(SA::needsApproval($u['finance'], 'index', 'payout_status', ['status' => 'paid']), 'staff marking a payout paid needs approval');
        t_assert(!SA::needsApproval($u['finance'], 'index', 'payout_status', ['status' => 'rejected']), 'rejecting a payout does not');
        t_assert(SA::needsApproval($u['all'], 'index', 'escrow_wallet_status', ['status' => 'refunded']), 'escrow refund needs approval');
        t_assert(SA::needsApproval($u['all'], 'index', 'dispute_status', ['status' => 'resolved_buyer']), 'deciding a money dispute needs approval');
        t_assert(!SA::needsApproval($u['all'], 'index', 'dispute_status', ['status' => 'under_review']), 'moving a dispute to review does not');
        t_assert(SA::needsApproval($u['all'], 'riders', 'bonus', []), 'rider bonus settings need approval');
        t_assert(!SA::needsApproval($u['ceo'], 'index', 'payout_status', ['status' => 'paid']), 'the CEO acts at once');
    },
    'a request is saved once, the CEO is notified, approves or declines with a reason, only once' => function () {
        $u = sa_users();
        \DB::run("DELETE FROM admin_approvals WHERE requested_by IN (?,?)", [(int)$u['finance']['id'], (int)$u['all']['id']]);
        $post = ['act' => 'fx_rate', 'code' => 'USD', 'rate' => '1500', 'source' => 'CBN', 'csrf_token' => 'secret'];
        $before = (int)\DB::fetch("SELECT COUNT(*) n FROM notifications WHERE user_id=? AND title='Approval needed'", [(int)$u['ceo']['id']])['n'];
        $id = AP::request($u['finance'], 'index', 'fx_rate', $post);
        t_equal(AP::request($u['finance'], 'index', 'fx_rate', $post), $id, 'the same request twice is one request');
        $row = \DB::fetch('SELECT * FROM admin_approvals WHERE id=?', [$id]);
        t_assert(!str_contains((string)$row['payload'], 'secret'), 'the CSRF token is not kept');
        t_assert(str_contains((string)$row['summary'], 'USD') && str_contains((string)$row['summary'], '1500'), 'plain summary: ' . $row['summary']);
        t_assert((int)\DB::fetch("SELECT COUNT(*) n FROM notifications WHERE user_id=? AND title='Approval needed'", [(int)$u['ceo']['id']])['n'] > $before, 'the CEO got a notification');
        v13_throws(fn() => AP::decide($u['all'], $id, true), 'Only the CEO');
        v13_throws(fn() => AP::decide($u['ceo'], $id, false, ''), 'Say why');
        $run = AP::decide($u['ceo'], $id, true);
        t_equal($run['act'], 'fx_rate', 'approve hands back the form to carry out');
        t_equal($run['payload']['rate'], '1500', 'with what the staff member sent');
        v13_throws(fn() => AP::decide($u['ceo'], $id, true), 'already');
        $id2 = AP::request($u['all'], 'index', 'crypto_resolve', ['act' => 'crypto_resolve', 'id' => '9', 'do' => 'confirm']);
        t_equal(AP::decide($u['ceo'], $id2, false, 'Not this one'), null, 'declined: nothing to carry out');
        t_equal(\DB::fetch('SELECT status FROM admin_approvals WHERE id=?', [$id2])['status'], 'declined', 'status declined');
        $id3 = AP::request($u['all'], 'index', 'fx_rate', ['act' => 'fx_rate', 'code' => 'GHS', 'rate' => '100']);
        v13_throws(fn() => AP::cancel($u['finance'], $id3), 'Only your own');
        AP::cancel($u['all'], $id3);
        t_equal(\DB::fetch('SELECT status FROM admin_approvals WHERE id=?', [$id3])['status'], 'cancelled', 'withdrawn by the asker');
    },

    'summaries for the CEO name the real order, payout and amount' => function () {
        $o = \DB::fetch('SELECT id, order_ref, total FROM orders ORDER BY id DESC LIMIT 1');
        if ($o) {
            $d = SA::describe('index', 'order_status', ['oid' => $o['id'], 'status' => 'refunded']);
            t_assert(str_contains($d, (string)$o['order_ref']) && str_contains($d, number_format((float)$o['total'], 2)), $d);
        }
        $p = \DB::fetch('SELECT id, amount FROM seller_payouts ORDER BY id DESC LIMIT 1');
        if ($p) t_assert(str_contains(SA::describe('index', 'payout_status', ['pid' => $p['id'], 'status' => 'paid']), number_format((float)$p['amount'], 2)), 'payout amount shown');
    },
];
