<?php

namespace IqpBox\Controllers;

use IqpBox\Helpers\ActionGuard;
use IqpBox\Helpers\RedirectHelper;
use IqpBox\Services\BusinessActionService;
use IqpBox\Services\CrmActionService;
use IqpBox\Services\DocumentActionService;
use IqpBox\Services\HrActionService;
use IqpBox\Services\ImportActionService;
use IqpBox\Services\MarketplaceActionService;

final class ProcessController
{
    private const PUBLIC_ACTIONS = [
        'add_to_cart',
        'toggle_wishlist',
        'submit_offer',
    ];

    public function __construct(
        private MarketplaceActionService $marketplace = new MarketplaceActionService(),
        private ImportActionService $import = new ImportActionService(),
        private CrmActionService $crm = new CrmActionService(),
        private HrActionService $hr = new HrActionService(),
        private BusinessActionService $business = new BusinessActionService(),
        private DocumentActionService $documents = new DocumentActionService(),
    ) {
    }

    public function handle(string $action, array $post, array $files): void
    {
        if ($action === '') {
            flash('error', 'No action specified.');
            RedirectHelper::afterPost('/');
        }

        $public = in_array($action, self::PUBLIC_ACTIONS, true);
        if (!$public) ActionGuard::requireAdmin();
        try {
            if ($public) { $this->dispatchPublic($action, $post, $files); return; }
            $this->dispatchAdmin($action, $post, $files);
        } catch (\PDOException $e) {
            // Full scan (Dec 2026): a value too long, out of range, or pointing at a record that no longer exists made these
            // forms show a server error. The database refuses it either way; tell the person what to check instead.
            $state = (string)($e->errorInfo[0] ?? $e->getCode());
            if (!in_array($state, ['22001', '22003', '23000', '22007', 'HY000'], true)) throw $e;
            error_log('process ' . $action . ': ' . $e->getMessage());
            flash('error', 'Not saved: a value is too long or too large, or it refers to something that no longer exists. Check the form and try again.');
            RedirectHelper::afterPost($public ? '/' : '/admin/');
        }

        flash('error', 'Unknown action: ' . $action);
        RedirectHelper::afterPost('/admin/');
    }

    private function dispatchPublic(string $action, array $post, array $files): void
    {
        match ($action) {
            'add_to_cart' => $this->marketplace->addToCart($post),
            'toggle_wishlist' => $this->marketplace->toggleWishlist($post),
            'submit_offer' => $this->marketplace->submitOffer($post),
            default => null,
        };
    }

    private function dispatchAdmin(string $action, array $post, array $files): void
    {
        match ($action) {
            'import_excel_csv' => $this->import->importCsv($post, $files),
            'create_crm_contact' => $this->crm->createContact($post),
            'add_crm_followup' => $this->crm->addFollowup($post),
            'add_crm_note' => $this->crm->addNote($post),
            'complete_crm_followup' => $this->crm->completeFollowup($post),
            'send_crm_whatsapp' => $this->crm->sendWhatsapp($post),
            'log_crm_communication' => $this->crm->logCommunication($post),
            'create_employee' => $this->hr->createEmployee($post),
            'create_timesheet' => $this->hr->createTimesheet($post),
            'create_payroll_run' => $this->hr->createPayrollRun($post),
            'create_finance_transaction' => $this->business->createFinanceTransaction($post),
            'create_inventory_adjustment' => $this->business->createInventoryAdjustment($post),
            'create_ops_task' => $this->business->createOpsTask($post),
            'create_ops_shipment' => $this->business->createOpsShipment($post),
            'create_compliance_check' => $this->business->createComplianceCheck($post),
            'create_kpi_metric' => $this->business->createKpiMetric($post),
            'upload_document' => $this->documents->uploadDocument($post, $files),
            'create_sop' => $this->documents->createSop($post, $files),
            'upload_sop_version' => $this->documents->uploadSopVersion($post, $files),
            'approve_sop' => $this->documents->approveSop($post),
            'record_sop_training' => $this->documents->recordSopTraining($post),
            'record_sop_compliance' => $this->documents->recordSopCompliance($post),
            default => null,
        };
    }
}
