<?php

namespace IqpBox\Repositories;

use IqpBox\Services\CacheService;

/**
 * Consolidated admin dashboard stats — one round-trip instead of 20+ COUNT queries.
 */
final class DashboardStatsRepository
{
    private const CACHE_KEY = 'admin_dashboard_stats';
    private const CACHE_TTL = 60;

    public function getCached(): array
    {
        return CacheService::instance()->remember(self::CACHE_KEY, self::CACHE_TTL, fn (): array => $this->get());
    }

    public static function bustCache(): void
    {
        CacheService::instance()->delete(self::CACHE_KEY);
    }

    public function get(): array
    {
        $todayStart = date('Y-m-d 00:00:00');
        $todayEnd = date('Y-m-d 23:59:59');

        $core = \DB::fetch(
            'SELECT
                (SELECT COUNT(*) FROM users WHERE status = "active") AS users,
                (SELECT COUNT(*) FROM users WHERE role IN ("farmer","wholesaler") AND status = "active") AS farmers,
                (SELECT COUNT(*) FROM users WHERE role = "buyer" AND status = "active") AS buyers,
                (SELECT COUNT(*) FROM products WHERE status = "active") AS products,
                (SELECT COUNT(*) FROM products WHERE status = "pending") AS pending,
                (SELECT COUNT(*) FROM orders) AS orders,
                (SELECT COUNT(*) FROM orders WHERE created_at >= ? AND created_at <= ?) AS orders_today,
                (SELECT COALESCE(SUM(total),0) FROM orders WHERE status NOT IN ("cancelled","refunded") AND payment_status = "paid") AS revenue,
                (SELECT COALESCE(SUM(total),0) FROM orders WHERE status NOT IN ("cancelled","refunded")) AS revenue_all,
                (SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status = "paid") AS paid_revenue,
                (SELECT COUNT(*) FROM orders WHERE status IN ("pending","processing","shipped")) AS orders_pending,
                (SELECT COUNT(*) FROM orders WHERE status IN ("delivered","completed")) AS orders_delivered,
                (SELECT COUNT(*) FROM enquiries WHERE status = "new") AS enquiries,
                (SELECT COUNT(*) FROM newsletter_subscribers WHERE status = "active") AS subscribers,
                (SELECT COUNT(*) FROM price_alerts WHERE active = 1) AS alerts,
                (SELECT COUNT(*) FROM product_views WHERE viewed_at >= ? AND viewed_at <= ?) AS views_today',
            [$todayStart, $todayEnd, $todayStart, $todayEnd]
        ) ?: [];

        $stats = [
            'users' => (int)($core['users'] ?? 0),
            'farmers' => (int)($core['farmers'] ?? 0),
            'products' => (int)($core['products'] ?? 0),
            'pending' => (int)($core['pending'] ?? 0),
            'orders' => (int)($core['orders'] ?? 0),
            'orders_today' => (int)($core['orders_today'] ?? 0),
            'revenue' => (float)($core['revenue'] ?? 0),
            'revenue_all' => (float)($core['revenue_all'] ?? 0),
            // v15.4: IQP's own revenue is its commission (1% of what is released to sellers), not the value of sales
            'commission' => dbTableExists('wallet_ledger') ? (int)(\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE entry_type='COMMISSION'")['k'] ?? 0) / 100 : 0.0,
            'commission_due' => round((float)(\DB::fetch("SELECT COALESCE(SUM(amount_held),0) h FROM escrow_wallets WHERE status IN ('holding','partial_release')")['h'] ?? 0) * \IqpBox\Services\EscrowService::commissionPercent() / 100, 2),
            'commission_percent' => \IqpBox\Services\EscrowService::commissionPercent(),
            'enquiries' => (int)($core['enquiries'] ?? 0),
            'subscribers' => (int)($core['subscribers'] ?? 0),
            'alerts' => (int)($core['alerts'] ?? 0),
            'views_today' => (int)($core['views_today'] ?? 0),
            'rfqs_open' => 0,
            'disputes' => 0,
            'payouts' => 0,
            'escrow_open' => 0,
        ];

        if (dbTableExists('rfqs')) {
            $stats['rfqs_open'] = (int)(\DB::fetch('SELECT COUNT(*) AS n FROM rfqs WHERE status = "open"')['n'] ?? 0);
        }
        if (dbTableExists('disputes')) {
            $stats['disputes'] = (int)(\DB::fetch('SELECT COUNT(*) AS n FROM disputes WHERE status IN ("open","in_review")')['n'] ?? 0);
        }
        if (dbTableExists('seller_payouts')) {
            $stats['payouts'] = (int)(\DB::fetch('SELECT COUNT(*) AS n FROM seller_payouts WHERE status IN ("requested","processing")')['n'] ?? 0);
        }
        if (dbTableExists('escrow_wallets')) {
            $stats['escrow_open'] = (int)(\DB::fetch('SELECT COUNT(*) AS n FROM escrow_wallets WHERE status IN ("holding","partial_release","disputed")')['n'] ?? 0);
        }

        $paidRevenue = (float)($core['paid_revenue'] ?? 0);
        $expenseTotal = dbTableExists('finance_expenses')
            ? (float)(\DB::fetch('SELECT COALESCE(SUM(amount),0) AS n FROM finance_expenses')['n'] ?? 0)
            : 0.0;
        $payrollTotal = dbTableExists('payroll_runs')
            ? (float)(\DB::fetch('SELECT COALESCE(SUM(net_pay),0) AS n FROM payroll_runs')['n'] ?? 0)
            : 0.0;
        $cashflow = dbTableExists('finance_transactions')
            ? (float)(\DB::fetch('SELECT COALESCE(SUM(CASE WHEN type = "income" THEN amount WHEN type = "expense" THEN -amount ELSE 0 END),0) AS n FROM finance_transactions')['n'] ?? 0)
            : 0.0;
        $crmCount = dbTableExists('crm_contacts')
            ? (int)(\DB::fetch('SELECT COUNT(*) AS n FROM crm_contacts')['n'] ?? 0)
            : 0;
        $activeLeads = dbTableExists('crm_contacts')
            ? (int)(\DB::fetch('SELECT COUNT(*) AS n FROM crm_contacts WHERE type = "lead"')['n'] ?? 0)
            : 0;

        $phase18 = [
            'orders_total' => $stats['orders'],
            'active_products' => $stats['products'],
            'buyers' => (int)($core['buyers'] ?? 0),
            'suppliers' => $stats['farmers'],
            'crm_contacts' => $crmCount,
            'paid_revenue' => $paidRevenue,
            'expenses' => $expenseTotal,
            // v15.4: IQP's income is its commission; what buyers pay belongs to the sellers (and riders)
            'profit_estimate' => (float)$stats['commission'] - $expenseTotal - $payrollTotal,
            'cashflow' => $cashflow,
            'orders_today' => $stats['orders_today'],
            'orders_pending' => (int)($core['orders_pending'] ?? 0),
            'orders_delivered' => (int)($core['orders_delivered'] ?? 0),
            'active_leads' => $activeLeads,
        ];

        return [
            'stats' => $stats,
            'paidRevenue' => $paidRevenue,
            'expenseTotal' => $expenseTotal,
            'payrollTotal' => $payrollTotal,
            'cashflow' => $cashflow,
            'crmCount' => $crmCount,
            'activeLeads' => $activeLeads,
            'phase18' => $phase18,
        ];
    }
}
