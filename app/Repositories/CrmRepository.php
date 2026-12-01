<?php

namespace IqpBox\Repositories;

final class CrmRepository
{
    public function createContact(array $data, int $createdBy): void
    {
        \DB::insert(
            'INSERT INTO crm_contacts (name,company,email,phone,type,pipeline_stage,source,status,created_by) VALUES (?,?,?,?,?,?,?,?,?)',
            [
                $data['name'],
                $data['company'],
                $data['email'],
                $data['phone'],
                $data['type'],
                $data['pipeline_stage'],
                $data['source'],
                'active',
                $createdBy,
            ]
        );
    }

    public function findContact(int $id): ?array
    {
        return \DB::fetch('SELECT * FROM crm_contacts WHERE id=?', [$id]);
    }

    public function addFollowup(int $contactId, int $userId, string $dueAt, string $note): void
    {
        \DB::insert(
            'INSERT INTO crm_followups (contact_id,user_id,due_at,note) VALUES (?,?,?,?)',
            [$contactId, $userId, $dueAt, $note]
        );
    }

    public function addNote(int $contactId, int $userId, string $note): void
    {
        \DB::insert(
            'INSERT INTO crm_notes (contact_id,user_id,note) VALUES (?,?,?)',
            [$contactId, $userId, $note]
        );
    }

    public function completeFollowup(int $followupId): void
    {
        \DB::run(
            'UPDATE crm_followups SET completed=1, completed_at=NOW() WHERE id=?',
            [$followupId]
        );
    }

    public function logWhatsApp(int $contactId, int $userId, string $message): void
    {
        \DB::insert(
            'INSERT INTO crm_logs (contact_id,user_id,channel,direction,message,status) VALUES (?,?,?,?,?,"sent")',
            [$contactId, $userId, 'whatsapp', 'outgoing', $message]
        );
    }

    public function logCommunication(int $contactId, int $userId, array $data): void
    {
        \DB::insert(
            'INSERT INTO crm_logs (contact_id,user_id,channel,direction,subject,message,status) VALUES (?,?,?,?,?,?,"logged")',
            [
                $contactId,
                $userId,
                $data['channel'],
                $data['direction'],
                $data['subject'],
                $data['message'],
            ]
        );
    }
}
