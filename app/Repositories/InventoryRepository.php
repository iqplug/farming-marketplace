<?php

namespace IqpBox\Repositories;

final class InventoryRepository
{
    public function createAdjustment(array $data, int $userId): void
    {
        \DB::insert(
            'INSERT INTO inventory_adjustments (product_id,location_id,user_id,change_qty,reason,notes) VALUES (?,?,?,?,?,?)',
            [
                $data['product_id'],
                $data['location_id'],
                $userId,
                $data['change_qty'],
                $data['reason'],
                $data['notes'],
            ]
        );
    }
}
