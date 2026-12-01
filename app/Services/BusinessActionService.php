<?php

namespace IqpBox\Services;

use IqpBox\Helpers\ActionGuard;
use IqpBox\Helpers\RedirectHelper;
use IqpBox\Repositories\FinanceRepository;
use IqpBox\Repositories\InventoryRepository;
use IqpBox\Repositories\OperationsRepository;
use IqpBox\Repositories\KpiRepository;
use IqpBox\Repositories\ProductRepository;

final class BusinessActionService
{
    public function __construct(
        private FinanceRepository $finance = new FinanceRepository(),
        private InventoryRepository $inventory = new InventoryRepository(),
        private OperationsRepository $operations = new OperationsRepository(),
        private KpiRepository $kpi = new KpiRepository(),
        private ProductRepository $products = new ProductRepository(),
    ) {
    }

    public function createFinanceTransaction(array $post): void
    {
        ActionGuard::requireTable('finance_transactions', 'Finance module not installed.', '/admin/finance.php');
        $this->finance->createTransaction([
            'type' => sanitize($post['type'] ?? 'income'),
            'reference' => sanitize($post['reference'] ?? ''),
            'amount' => (float)($post['amount'] ?? 0),
            'category' => sanitize($post['category'] ?? ''),
            'description' => sanitize($post['description'] ?? ''),
            'status' => sanitize($post['status'] ?? 'posted'),
        ], (int)auth()['id']);
        flash('success', 'Finance transaction recorded.');
        RedirectHelper::afterPost('/admin/finance.php');
    }

    public function createInventoryAdjustment(array $post): void
    {
        ActionGuard::requireTable('inventory_adjustments', 'Inventory module not installed.', '/admin/inventory.php');
        $productId = (int)($post['product_id'] ?? 0);
        $changeQty = (int)($post['change_qty'] ?? 0);
        if ($productId <= 0) {
            flash('error', 'Select a product.');
            RedirectHelper::afterPost('/admin/inventory.php');
        }
        $beforeProduct = \DB::fetch('SELECT id,name,stock,price FROM products WHERE id=?', [$productId]);
        $this->inventory->createAdjustment([
            'product_id' => $productId,
            'location_id' => (int)($post['location_id'] ?? 0) ?: null,
            'change_qty' => $changeQty,
            'reason' => sanitize($post['reason'] ?? ''),
            'notes' => sanitize($post['notes'] ?? ''),
        ], (int)auth()['id']);
        if ($changeQty !== 0) {
            $this->products->adjustStock($productId, $changeQty);
        }
        $afterProduct = \DB::fetch('SELECT id,name,stock,price FROM products WHERE id=?', [$productId]);
        if (function_exists('audit')) {
            audit('inventory.update', 'product', $productId, $beforeProduct, $afterProduct);
        }
        flash('success', 'Inventory adjustment saved.');
        RedirectHelper::afterPost('/admin/inventory.php');
    }

    public function createOpsTask(array $post): void
    {
        ActionGuard::requireTable('ops_tasks', 'Operations module not installed.', '/admin/operations.php');
        $this->operations->createTask([
            'title' => sanitize($post['title'] ?? 'Untitled task'),
            'description' => sanitize($post['description'] ?? ''),
            'assignee_id' => (int)($post['assignee_id'] ?? 0) ?: null,
            'priority' => sanitize($post['priority'] ?? 'medium'),
            'due_date' => sanitize($post['due_date'] ?? '') ?: null,
        ], (int)auth()['id']);
        flash('success', 'Task created.');
        RedirectHelper::afterPost('/admin/operations.php');
    }

    public function createOpsShipment(array $post): void
    {
        ActionGuard::requireTable('ops_shipments', 'Shipments module not available.', '/admin/operations.php');
        $orderId = (int)($post['order_id'] ?? 0);
        if ($orderId <= 0) {
            flash('error', 'Valid order ID required.');
            RedirectHelper::afterPost('/admin/operations.php');
        }
        $this->operations->createShipment([
            'order_id' => $orderId,
            'carrier' => sanitize($post['carrier'] ?? ''),
            'tracking_number' => sanitize($post['tracking_number'] ?? ''),
            'status' => sanitize($post['status'] ?? 'pending'),
        ]);
        flash('success', 'Shipment recorded.');
        RedirectHelper::afterPost('/admin/operations.php');
    }

    public function createComplianceCheck(array $post): void
    {
        ActionGuard::requireTable('compliance_checks', 'Compliance module not available.', '/admin/operations.php');
        $this->operations->createComplianceCheck([
            'title' => sanitize($post['title'] ?? 'Compliance check'),
            'description' => sanitize($post['description'] ?? ''),
            'status' => sanitize($post['status'] ?? 'pending'),
            'due_date' => sanitize($post['due_date'] ?? '') ?: null,
            'owner_id' => (int)($post['owner_id'] ?? 0) ?: null,
        ]);
        flash('success', 'Compliance check logged.');
        RedirectHelper::afterPost('/admin/operations.php');
    }

    public function createKpiMetric(array $post): void
    {
        ActionGuard::requireTable('kpi_metrics', 'KPI module not available.', '/admin/kpi.php');
        $this->kpi->createMetric([
            'metric_key' => sanitize($post['metric_key'] ?? ''),
            'metric_name' => sanitize($post['metric_name'] ?? ''),
            'value_decimal' => ($post['value_decimal'] ?? '') !== '' ? (float)$post['value_decimal'] : null,
            'value_text' => sanitize($post['value_text'] ?? ''),
            'target_decimal' => ($post['target_decimal'] ?? '') !== '' ? (float)$post['target_decimal'] : null,
            'period' => sanitize($post['period'] ?? ''),
        ]);
        flash('success', 'KPI metric saved.');
        RedirectHelper::afterPost('/admin/kpi.php');
    }
}
