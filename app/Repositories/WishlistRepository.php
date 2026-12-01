<?php

namespace IqpBox\Repositories;

final class WishlistRepository
{
    /** @return list<int> */
    public function productIdsForUser(int $userId): array
    {
        if (!dbTableExists('wishlist')) {
            return [];
        }
        $rows = \DB::fetchAll('SELECT product_id FROM wishlist WHERE user_id=?', [$userId]);
        return array_map(static fn (array $r): int => (int)$r['product_id'], $rows);
    }

    public function findEntry(int $userId, int $productId): ?array
    {
        return \DB::fetch('SELECT id FROM wishlist WHERE user_id=? AND product_id=?', [$userId, $productId]);
    }

    public function add(int $userId, int $productId): void
    {
        \DB::insert('INSERT INTO wishlist (user_id,product_id) VALUES (?,?)', [$userId, $productId]);
    }

    public function remove(int $id): void
    {
        \DB::run('DELETE FROM wishlist WHERE id=?', [$id]);
    }
}
