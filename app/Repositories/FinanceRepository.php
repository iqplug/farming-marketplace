<?php

namespace IqpBox\Repositories;

final class FinanceRepository
{
    public function createTransaction(array $data, int $createdBy): void
    {
        \DB::insert(
            'INSERT INTO finance_transactions (type,reference,amount,category,description,status,created_by) VALUES (?,?,?,?,?,?,?)',
            [
                $data['type'],
                $data['reference'],
                $data['amount'],
                $data['category'],
                $data['description'],
                $data['status'],
                $createdBy,
            ]
        );
    }
}
