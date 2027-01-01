<?php

namespace IqpBox\Security;

/**
 * v15.11 Who on the admin team may see and do what.
 *
 * - The CEO (superadmin) sees everything and acts at once.
 * - Staff admins have an optional staff role (users.staff_role): support, operations, content or finance. It decides which
 *   admin sections they see. No role = every staff section (how it worked before v15.11).
 * - Some sections are for the CEO only (settings, go-live, audit trail, partner API keys, AI agents, approvals history).
 * - Money and risk actions by staff are not carried out: they become a request the CEO approves (AdminApprovalService).
 */
final class StaffAccess
{
    public const ROLES = [
        'support'    => ['Support', 'Orders, customers, messages, enquiries, reviews and disputes'],
        'operations' => ['Operations', 'Products, prices, sellers, riders, markets, quality and deliveries'],
        'content'    => ['Content', 'Blog, categories, languages, newsletter, Farm World and product listings'],
        'finance'    => ['Finance officer', 'Payouts, escrow, currencies, crypto, reports and KPIs (money moves still need the CEO)'],
    ];

    /** Admin sections (?section=…) and standalone admin pages (riders, world, crm, …) each staff role works in. */
    private const SECTIONS = [
        'support'    => ['orders', 'users', 'enquiries', 'reviews', 'disputes', 'rfqs', 'offers', 'alerts', 'crm', 'newsletter', 'riders', 'whatsapp', 'documents', 'sop'],
        'operations' => ['products', 'orders', 'prices', 'market', 'marketdays', 'coops', 'agents', 'quality', 'harvest', 'verifications', 'exportdocs', 'exportrules',
                         'inventory', 'riders', 'world', 'worldperf', 'worldresults', 'operations', 'partners', 'documents', 'sop'],
        'content'    => ['products', 'categories', 'blog', 'languages', 'newsletter', 'market', 'reviews', 'world', 'worldperf', 'worldresults', 'documents', 'sop'],
        'finance'    => ['orders', 'payouts', 'escrow', 'disputes', 'currencies', 'crypto', 'reports', 'finance', 'kpi', 'documents', 'sop'],
    ];

    /** Which admin section an index.php form action belongs to (a staff member may only post where they may look). */
    private const ACT_SECTION = [
        'save_settings' => 'settings', 'sms_test' => 'settings', 'email_test' => 'settings', 'ai_agent_save' => 'ai',
        'product_listing' => 'products', 'product_image' => 'products', 'product_status' => 'products', 'product_changes' => 'products',
        'product_bulk_price_approve' => 'products', 'product_price_approve' => 'products', 'delete_product' => 'products',
        'product_nafdac' => 'products', 'feature_product' => 'products',
        'market_day_schedule' => 'marketdays', 'market_day_cancel' => 'marketdays', 'coop_verify' => 'coops',
        'harvest_add' => 'harvest', 'harvest_delete' => 'harvest', 'export_review' => 'exportdocs', 'export_rule_save' => 'exportrules',
        'agent_update' => 'agents', 'quality_guide' => 'quality', 'quality_inspect' => 'quality', 'lang_checked' => 'languages',
        'api_key_create' => 'partners', 'api_key_revoke' => 'partners', 'partner_update' => 'partners',
        'crypto_resolve' => 'crypto', 'fx_rate' => 'currencies', 'price_check' => 'offers', 'offer_status' => 'offers',
        'review_visibility' => 'reviews', 'order_status' => 'orders', 'payment_status' => 'orders',
        'user_status' => 'users', 'user_role' => 'users', 'staff_role' => 'users',
        'delete_enquiry' => 'enquiries', 'mark_enquiry_read' => 'enquiries', 'update_market' => 'market', 'market_feed_run' => 'market', 'market_feed_decide' => 'market',
        'blog_save' => 'blog', 'blog_delete' => 'blog', 'add_category' => 'categories', 'toggle_category' => 'categories',
        'newsletter_export' => 'newsletter', 'send_newsletter' => 'newsletter', 'delete_alert' => 'alerts',
        'quote_status' => 'rfqs', 'dispute_status' => 'disputes', 'verification_level' => 'verifications',
        'payout_status' => 'payouts', 'escrow_milestone_status' => 'escrow', 'escrow_wallet_status' => 'escrow',
    ];

    public static function canAct(?array $u, string $act): bool
    {
        if (in_array($act, ['approval_decide', 'approval_cancel'], true)) return true;
        $sec = self::ACT_SECTION[$act] ?? null;
        return $sec === null ? self::isCeo($u) || self::staffRole($u) === '' : self::canSection($u, $sec);
    }

    /** Only the CEO opens these, whatever the staff role. */
    public const CEO_SECTIONS = ['settings', 'golive', 'logs', 'ai', 'business', 'financeos', 'hr'];

    /** Everyone on the admin team sees these. */
    private const ALWAYS = ['dashboard', 'approvals'];

    public static function isCeo(?array $u): bool
    {
        return ($u['role'] ?? '') === 'superadmin';
    }

    public static function staffRole(?array $u): string
    {
        if (!$u) return '';
        if (array_key_exists('staff_role', $u)) $r = (string)$u['staff_role'];
        else {
            try { $r = (string)(\DB::fetch('SELECT staff_role FROM users WHERE id=?', [(int)($u['id'] ?? 0)])['staff_role'] ?? ''); } catch (\Throwable) { $r = ''; }
        }
        return isset(self::ROLES[$r]) ? $r : '';
    }

    public static function canSection(?array $u, string $section): bool
    {
        if (!$u || !in_array($u['role'] ?? '', ['admin', 'superadmin'], true)) return false;
        if (self::isCeo($u)) return true;
        if (in_array($section, self::ALWAYS, true)) return true;
        if (in_array($section, self::CEO_SECTIONS, true)) return false;
        $r = self::staffRole($u);
        return $r === '' || in_array($section, self::SECTIONS[$r], true);
    }

    /** For a standalone admin page: show a plain "not for your role" page and stop. */
    public static function guardPage(string $section): void
    {
        $u = function_exists('auth') ? auth() : null;
        if (self::canSection($u, $section)) return;
        http_response_code(403);
        echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Not for your role</title>'
            . '<div style="font-family:system-ui,sans-serif;max-width:520px;margin:12vh auto;padding:24px;border:1px solid #E2E6DF;border-radius:14px">'
            . '<h1 style="font-size:22px;color:#0D4D2C">This page is not part of your role</h1>'
            . '<p>Ask the CEO if you need it. Your work is on the admin dashboard.</p>'
            . '<p><a href="/admin/" style="color:#12633A;font-weight:700">← Back to the admin dashboard</a></p></div>';
        exit;
    }

    /**
     * Does this action by this user need the CEO's approval? Only for staff (the CEO acts at once), only for actions that
     * move money or open the platform to outsiders.
     */
    public static function needsApproval(?array $u, string $page, string $act, array $post): bool
    {
        if (!$u || self::isCeo($u)) return false;
        $s = (string)($post['status'] ?? '');
        if ($page === 'riders') return $act === 'bonus' || $act === 'rates';
        return match ($act) {
            'payout_status' => in_array($s, ['processing', 'paid'], true),
            'escrow_wallet_status' => in_array($s, ['released', 'refunded'], true),
            'escrow_milestone_status' => $s === 'released',
            'dispute_status' => in_array($s, ['resolved_buyer', 'resolved_seller'], true),
            'api_key_create', 'fx_rate', 'crypto_resolve', 'user_role' => true,
            'payment_status' => true,
            'order_status' => $s === 'refunded',
            default => false,
        };
    }

    /** One plain line for the CEO's approvals list. */
    public static function describe(string $page, string $act, array $p): string
    {
        $id = fn(string $k) => (int)($p[$k] ?? 0);
        $money = fn($v) => '₦' . number_format((float)$v, 2);
        try {
            switch ($page . ':' . $act) {
                case 'index:payout_status':
                    $r = \DB::fetch('SELECT p.amount, u.name FROM seller_payouts p LEFT JOIN users u ON u.id=p.seller_id WHERE p.id=?', [$id('pid')]);
                    return 'Payout #' . $id('pid') . ' to ' . ($r['name'] ?? 'seller') . ' (' . $money($r['amount'] ?? 0) . ') → ' . ($p['status'] ?? '') . (!empty($p['reference']) ? ', ref ' . $p['reference'] : '');
                case 'index:escrow_wallet_status':
                    $r = \DB::fetch('SELECT w.order_id, w.amount_held, o.order_ref FROM escrow_wallets w LEFT JOIN orders o ON o.id=w.order_id WHERE w.id=?', [$id('wid')]);
                    return ($p['status'] === 'refunded' ? 'Refund buyer' : 'Release to seller') . ': escrow for order ' . ($r['order_ref'] ?? ('#' . ($r['order_id'] ?? '?'))) . ' (' . $money($r['amount_held'] ?? 0) . ')';
                case 'index:escrow_milestone_status':
                    $r = \DB::fetch('SELECT m.amount, m.title FROM escrow_milestones m WHERE m.id=?', [$id('mid')]);
                    return 'Release escrow milestone "' . ($r['title'] ?? '#' . $id('mid')) . '" (' . $money($r['amount'] ?? 0) . ')';
                case 'index:dispute_status':
                    return 'Decide dispute #' . $id('did') . ': ' . ($p['status'] === 'resolved_buyer' ? 'buyer wins (refund)' : 'seller wins (release)') . (!empty($p['resolution_note']) ? ' — "' . mb_substr((string)$p['resolution_note'], 0, 80) . '"' : '');
                case 'index:payment_status':
                    $r = \DB::fetch('SELECT order_ref, total FROM orders WHERE id=?', [$id('oid')]);
                    return 'Mark order ' . ($r['order_ref'] ?? '#' . $id('oid')) . ' as paid by hand (' . $money($r['total'] ?? 0) . ')' . (!empty($p['reason']) ? ' — "' . mb_substr((string)$p['reason'], 0, 80) . '"' : '') . (!empty($p['reference']) ? ', ref ' . $p['reference'] : '');
                case 'index:order_status':
                    $r = \DB::fetch('SELECT order_ref, total FROM orders WHERE id=?', [$id('oid')]);
                    return 'Refund order ' . ($r['order_ref'] ?? '#' . $id('oid')) . ' (' . $money($r['total'] ?? 0) . ')';
                case 'index:api_key_create':
                    return 'New partner API key "' . mb_substr((string)($p['name'] ?? ''), 0, 60) . '" with access: ' . implode(', ', array_map('strval', (array)($p['scopes'] ?? [])));
                case 'index:fx_rate':
                    return 'Exchange rate ' . strtoupper((string)($p['code'] ?? '')) . ' = ' . ($p['rate'] ?? '') . (!empty($p['source']) ? ' (source: ' . mb_substr((string)$p['source'], 0, 60) . ')' : '');
                case 'index:crypto_resolve':
                    return 'Crypto payment #' . $id('id') . ': ' . ($p['do'] ?? '');
                case 'index:user_role':
                    $r = \DB::fetch('SELECT name, role FROM users WHERE id=?', [$id('uid')]);
                    return 'Change ' . ($r['name'] ?? 'user') . ' from ' . ($r['role'] ?? '?') . ' to ' . ($p['role'] ?? '');
                case 'riders:bonus':
                    return 'Change rider bonus and shift settings (rush ' . ($p['rush_pct'] ?? '?') . '%, daily target ' . ($p['daily_jobs'] ?? '?') . ' jobs for ' . $money($p['daily_bonus'] ?? 0) . ')';
                case 'riders:rates':
                    return 'Change rider delivery rates';
            }
        } catch (\Throwable) {
        }
        return $page . ': ' . $act;
    }
}
