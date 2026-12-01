<?php

namespace IqpBox\Repositories;

final class CartRepository
{
    /** @return list<array> */
    public function getItems(int $userId): array
    {
        return \DB::fetchAll(
            'SELECT c.qty, p.id, p.name, p.price, p.unit, p.image, p.image_path, p.stock, p.moq, p.origin, u.name AS seller
             FROM cart c
             JOIN products p ON p.id = c.product_id
             JOIN users u ON u.id = p.seller_id
             WHERE c.user_id = ? AND p.status = "active"
             ORDER BY c.added_at DESC',
            [$userId]
        );
    }

    public function countItems(int $userId): int
    {
        $row = \DB::fetch('SELECT COALESCE(SUM(qty),0) AS n FROM cart WHERE user_id=?', [$userId]);
        return (int)($row['n'] ?? 0);
    }

    public function clear(int $userId): void
    {
        \DB::run('DELETE FROM cart WHERE user_id=?', [$userId]);
    }

    public function addOrIncrement(int $userId, int $productId, int $qty): void
    {
        \DB::run(
            'INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE qty = qty + VALUES(qty)',
            [$userId, $productId, $qty]
        );
    }

    public function updateQty(int $userId, int $productId, int $qty): void
    {
        \DB::run(
            'UPDATE cart SET qty=? WHERE user_id=? AND product_id=?',
            [$qty, $userId, $productId]
        );
    }

    public function removeItem(int $userId, int $productId): void
    {
        \DB::run('DELETE FROM cart WHERE user_id=? AND product_id=?', [$userId, $productId]);
    }
}
