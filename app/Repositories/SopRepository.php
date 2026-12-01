<?php

namespace IqpBox\Repositories;

final class SopRepository
{
    public function createDocument(array $data, int $creatorId, string $path): string
    {
        return \DB::insert(
            'INSERT INTO sop_documents (creator_id,category,title,version,status,summary,filename,filepath,effective_date,review_date) VALUES (?,?,?,?,?,?,?,?,?,?)',
            [
                $creatorId,
                $data['category'],
                $data['title'],
                $data['version'],
                'draft',
                $data['summary'],
                basename($path),
                $path,
                $data['effective_date'],
                $data['review_date'],
            ]
        );
    }

    public function createVersion(array $data, int $sopId, int $uploadedBy, string $path): void
    {
        \DB::insert(
            'INSERT INTO sop_versions (sop_id,version,title,summary,filename,filepath,uploaded_by,notes) VALUES (?,?,?,?,?,?,?,?)',
            [
                $sopId,
                $data['version'],
                $data['title'],
                $data['summary'],
                basename($path),
                $path,
                $uploadedBy,
                $data['notes'],
            ]
        );
    }

    public function addInitialVersion(int $sopId, array $data, int $uploadedBy, string $path): void
    {
        \DB::insert(
            'INSERT INTO sop_versions (sop_id,version,title,summary,filename,filepath,uploaded_by) VALUES (?,?,?,?,?,?,?)',
            [$sopId, $data['version'], $data['title'], $data['summary'], basename($path), $path, $uploadedBy]
        );
    }

    public function updateDocumentVersion(int $sopId, string $version, string $path): void
    {
        \DB::run(
            'UPDATE sop_documents SET version=?, filepath=?, filename=?, updated_at=NOW() WHERE id=?',
            [$version, $path, basename($path), $sopId]
        );
    }

    public function approve(int $sopId, int $approverId): void
    {
        \DB::run(
            'UPDATE sop_documents SET status="approved", approved_by=?, approved_at=NOW() WHERE id=?',
            [$approverId, $sopId]
        );
    }

    public function recordTraining(array $data, int $defaultUserId): void
    {
        \DB::insert(
            'INSERT INTO sop_training_records (sop_id,user_id,status,remarks) VALUES (?,?,?,?)',
            [
                $data['sop_id'],
                $data['user_id'] ?: $defaultUserId,
                $data['status'],
                $data['remarks'],
            ]
        );
    }

    public function recordCompliance(array $data, int $auditorId): void
    {
        \DB::insert(
            'INSERT INTO sop_compliance_audits (sop_id,auditor_id,result,notes,follow_up_by) VALUES (?,?,?,?,?)',
            [
                $data['sop_id'],
                $auditorId,
                $data['result'],
                $data['notes'],
                $data['follow_up_by'],
            ]
        );
    }
}
