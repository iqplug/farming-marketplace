<?php

namespace IqpBox\Services;

use IqpBox\Helpers\ActionGuard;
use IqpBox\Helpers\RedirectHelper;
use IqpBox\Repositories\CrmRepository;

final class CrmActionService
{
    public function __construct(
        private CrmRepository $crm = new CrmRepository(),
    ) {
    }

    public function createContact(array $post): void
    {
        ActionGuard::requireTable('crm_contacts', 'CRM module not installed.', '/admin/crm.php');
        $name = sanitize($post['name'] ?? '');
        if (strlen($name) < 2) {
            flash('error', 'Contact name is required.');
            RedirectHelper::afterPost('/admin/crm.php');
        }
        $this->crm->createContact([
            'name' => $name,
            'company' => sanitize($post['company'] ?? ''),
            'email' => sanitize($post['email'] ?? ''),
            'phone' => sanitize($post['phone'] ?? ''),
            'type' => sanitize($post['type'] ?? 'lead'),
            'pipeline_stage' => sanitize($post['pipeline_stage'] ?? 'lead'),
            'source' => sanitize($post['source'] ?? ''),
        ], (int)auth()['id']);
        flash('success', 'CRM contact created.');
        RedirectHelper::afterPost('/admin/crm.php');
    }

    public function addFollowup(array $post): void
    {
        ActionGuard::requireTable('crm_followups', 'CRM follow-ups not available.', '/admin/crm.php');
        $contactId = (int)($post['contact_id'] ?? 0);
        $dueAt = sanitize($post['due_at'] ?? '');
        if ($contactId <= 0 || $dueAt === '') {
            flash('error', 'Contact and due date required.');
            RedirectHelper::afterPost('/admin/crm.php');
        }
        $this->crm->addFollowup($contactId, (int)auth()['id'], $dueAt, sanitize($post['note'] ?? ''));
        flash('success', 'Follow-up scheduled.');
        RedirectHelper::afterPost('/admin/crm.php?contact_id=' . $contactId);
    }

    public function addNote(array $post): void
    {
        ActionGuard::requireTable('crm_notes', 'CRM notes not available.', '/admin/crm.php');
        $contactId = (int)($post['contact_id'] ?? 0);
        $note = sanitize($post['note'] ?? '');
        if ($contactId <= 0 || $note === '') {
            flash('error', 'Note content required.');
            RedirectHelper::afterPost('/admin/crm.php');
        }
        $this->crm->addNote($contactId, (int)auth()['id'], $note);
        flash('success', 'Note saved.');
        RedirectHelper::afterPost('/admin/crm.php?contact_id=' . $contactId);
    }

    public function completeFollowup(array $post): void
    {
        ActionGuard::requireTable('crm_followups', 'CRM follow-ups not available.', '/admin/crm.php');
        $this->crm->completeFollowup((int)($post['followup_id'] ?? 0));
        flash('success', 'Follow-up marked complete.');
        RedirectHelper::afterPost('/admin/crm.php');
    }

    public function sendWhatsapp(array $post): void
    {
        ActionGuard::requireTable('crm_logs', 'CRM logging not available.', '/admin/crm.php');
        $contactId = (int)($post['contact_id'] ?? 0);
        $message = sanitize($post['message'] ?? '');
        $contact = $this->crm->findContact($contactId);
        if (!$contact) {
            flash('error', 'Contact not found.');
            RedirectHelper::afterPost('/admin/crm.php');
        }
        $this->crm->logWhatsApp($contactId, (int)auth()['id'], $message);
        $phone = preg_replace('/[^0-9+]/', '', (string)($contact['phone'] ?? ''));
        if ($phone !== '') {
            redirect('https://wa.me/' . ltrim($phone, '+') . '?text=' . rawurlencode($message));
        }
        flash('success', 'WhatsApp action logged.');
        RedirectHelper::afterPost('/admin/crm.php?contact_id=' . $contactId);
    }

    public function logCommunication(array $post): void
    {
        ActionGuard::requireTable('crm_logs', 'CRM logging not available.', '/admin/crm.php');
        $contactId = (int)($post['contact_id'] ?? 0);
        $this->crm->logCommunication($contactId, (int)auth()['id'], [
            'channel' => sanitize($post['channel'] ?? 'email'),
            'direction' => sanitize($post['direction'] ?? 'outgoing'),
            'subject' => sanitize($post['subject'] ?? ''),
            'message' => sanitize($post['message'] ?? ''),
        ]);
        flash('success', 'Communication logged.');
        RedirectHelper::afterPost('/admin/crm.php?contact_id=' . $contactId);
    }
}
