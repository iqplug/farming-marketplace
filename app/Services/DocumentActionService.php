<?php

namespace IqpBox\Services;

use IqpBox\Helpers\ActionGuard;
use IqpBox\Helpers\RedirectHelper;
use IqpBox\Repositories\DocumentRepository;
use IqpBox\Repositories\SopRepository;

final class DocumentActionService
{
    private const DOCUMENT_MIMES = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/webp',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/plain',
    ];

    private const SOP_MIMES = [
        'application/pdf', 'image/jpeg', 'image/png', 'image/webp',
        'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'text/plain',
    ];

    public function __construct(
        private DocumentRepository $documents = new DocumentRepository(),
        private SopRepository $sops = new SopRepository(),
    ) {
    }

    public function uploadDocument(array $post, array $files): void
    {
        ActionGuard::requireTable('documents', 'Document module not installed.', '/admin/documents.php');
        $title = sanitize($post['title'] ?? '');
        if ($title === '') {
            flash('error', 'Document title required.');
            RedirectHelper::afterPost('/admin/documents.php');
        }
        $path = uploadFile($files['document'] ?? [], 'documents', self::DOCUMENT_MIMES, 10 * 1024 * 1024);
        if (!$path) {
            flash('error', 'Document upload failed.');
            RedirectHelper::afterPost('/admin/documents.php');
        }
        $this->documents->create([
            'doc_type' => sanitize($post['doc_type'] ?? 'other'),
            'title' => $title,
            'reference' => sanitize($post['reference'] ?? ''),
            'description' => sanitize($post['description'] ?? ''),
            'expires_at' => sanitize($post['expires_at'] ?? '') ?: null,
        ], (int)auth()['id'], $path);
        flash('success', 'Document uploaded.');
        RedirectHelper::afterPost('/admin/documents.php');
    }

    public function createSop(array $post, array $files): void
    {
        ActionGuard::requireTable('sop_documents', 'SOP module not installed.', '/admin/sop-library.php');
        $title = sanitize($post['title'] ?? '');
        if ($title === '') {
            flash('error', 'SOP title required.');
            RedirectHelper::afterPost('/admin/sop-library.php');
        }
        $path = uploadFile($files['sop_file'] ?? [], 'sops', self::SOP_MIMES, 10 * 1024 * 1024);
        if (!$path) {
            flash('error', 'SOP file upload failed.');
            RedirectHelper::afterPost('/admin/sop-library.php');
        }
        $version = sanitize($post['version'] ?? '1.0');
        $data = [
            'category' => sanitize($post['category'] ?? 'General'),
            'title' => $title,
            'version' => $version,
            'summary' => sanitize($post['summary'] ?? ''),
            'effective_date' => sanitize($post['effective_date'] ?? '') ?: null,
            'review_date' => sanitize($post['review_date'] ?? '') ?: null,
        ];
        $sopId = (int)$this->sops->createDocument($data, (int)auth()['id'], $path);
        if (dbTableExists('sop_versions')) {
            $this->sops->addInitialVersion($sopId, $data, (int)auth()['id'], $path);
        }
        flash('success', 'SOP created.');
        RedirectHelper::afterPost('/admin/sop-library.php');
    }

    public function uploadSopVersion(array $post, array $files): void
    {
        ActionGuard::requireTable('sop_versions', 'SOP versions not available.', '/admin/sop-library.php');
        $sopId = (int)($post['sop_id'] ?? 0);
        $path = uploadFile($files['sop_file'] ?? [], 'sops', self::SOP_MIMES, 10 * 1024 * 1024);
        if ($sopId <= 0 || !$path) {
            flash('error', 'SOP version upload failed.');
            RedirectHelper::afterPost('/admin/sop-library.php');
        }
        $version = sanitize($post['version'] ?? '1.0');
        $this->sops->createVersion([
            'version' => $version,
            'title' => sanitize($post['title'] ?? 'Updated SOP'),
            'summary' => sanitize($post['summary'] ?? ''),
            'notes' => sanitize($post['notes'] ?? ''),
        ], $sopId, (int)auth()['id'], $path);
        $this->sops->updateDocumentVersion($sopId, $version, $path);
        flash('success', 'SOP version uploaded.');
        RedirectHelper::afterPost('/admin/sop-library.php?selected_sop=' . $sopId);
    }

    public function approveSop(array $post): void
    {
        ActionGuard::requireTable('sop_documents', 'SOP module not installed.', '/admin/sop-library.php');
        $sopId = (int)($post['sop_id'] ?? 0);
        $this->sops->approve($sopId, (int)auth()['id']);
        flash('success', 'SOP approved.');
        RedirectHelper::afterPost('/admin/sop-library.php?selected_sop=' . $sopId);
    }

    public function recordSopTraining(array $post): void
    {
        ActionGuard::requireTable('sop_training_records', 'SOP training not available.', '/admin/sop-library.php');
        $this->sops->recordTraining([
            'sop_id' => (int)($post['sop_id'] ?? 0),
            'user_id' => (int)($post['user_id'] ?? 0),
            'status' => sanitize($post['status'] ?? 'completed'),
            'remarks' => sanitize($post['remarks'] ?? ''),
        ], (int)auth()['id']);
        flash('success', 'Training record saved.');
        RedirectHelper::afterPost('/admin/sop-library.php');
    }

    public function recordSopCompliance(array $post): void
    {
        ActionGuard::requireTable('sop_compliance_audits', 'SOP compliance not available.', '/admin/sop-library.php');
        $this->sops->recordCompliance([
            'sop_id' => (int)($post['sop_id'] ?? 0),
            'result' => sanitize($post['result'] ?? 'pass'),
            'notes' => sanitize($post['notes'] ?? ''),
            'follow_up_by' => (int)($post['follow_up_by'] ?? 0) ?: null,
        ], (int)auth()['id']);
        flash('success', 'Compliance audit recorded.');
        RedirectHelper::afterPost('/admin/sop-library.php');
    }
}
