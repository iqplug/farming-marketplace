<?php

namespace IqpBox\Repositories;

final class DocumentRepository
{
    public function create(array $data, int $userId, string $path): void
    {
        \DB::insert(
            'INSERT INTO documents (user_id,type,title,reference,description,filename,filepath,expires_at) VALUES (?,?,?,?,?,?,?,?)',
            [
                $userId,
                $data['doc_type'],
                $data['title'],
                $data['reference'],
                $data['description'],
                basename($path),
                $path,
                $data['expires_at'],
            ]
        );
    }
}
