<?php

namespace IqpBox\Repositories;

final class OperationsRepository
{
    public function createTask(array $data, int $createdBy): void
    {
        \DB::insert(
            'INSERT INTO ops_tasks (title,description,assignee_id,priority,due_date,created_by) VALUES (?,?,?,?,?,?)',
            [
                $data['title'],
                $data['description'],
                $data['assignee_id'],
                $data['priority'],
                $data['due_date'],
                $createdBy,
            ]
        );
    }

    public function createShipment(array $data): void
    {
        \DB::insert(
            'INSERT INTO ops_shipments (order_id,carrier,tracking_number,status) VALUES (?,?,?,?)',
            [$data['order_id'], $data['carrier'], $data['tracking_number'], $data['status']]
        );
    }

    public function createComplianceCheck(array $data): void
    {
        \DB::insert(
            'INSERT INTO compliance_checks (title,description,status,due_date,owner_id) VALUES (?,?,?,?,?)',
            [
                $data['title'],
                $data['description'],
                $data['status'],
                $data['due_date'],
                $data['owner_id'],
            ]
        );
    }
}
