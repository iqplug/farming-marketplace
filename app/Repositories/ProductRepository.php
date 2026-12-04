<?php

namespace IqpBox\Repositories;

final class ProductRepository
{
    /** @return list<array> */
    public function listActive(int $limit = 100, ?string $search = null, ?string $category = null, ?string $listingType = null): array
    {
        try {
            $where = ['p.status = "active"'];
            $params = [];
            if ($search !== null && $search !== '') {
                $where[] = '(p.name LIKE ? OR p.origin LIKE ? OR p.description LIKE ?)';
                $term = '%' . $search . '%';
                $params = array_merge($params, [$term, $term, $term]);
            }
            if ($category !== null && $category !== '') {
                $where[] = 'c.name LIKE ?';
                $params[] = '%' . $category . '%';
            }
            if ($listingType !== null && $listingType !== '') {
                $where[] = 'p.listing_type = ?';
                $params[] = $listingType;
            }
            $params[] = $limit;

            return \DB::fetchAll(
                'SELECT p.*, u.name AS seller_name, c.name AS category_name
                 FROM products p
                 JOIN users u ON u.id = p.seller_id
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE ' . implode(' AND ', $where) . '
                 ORDER BY p.created_at DESC
                 LIMIT ?',
                $params
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** Active products in one category, matched by id (a name LIKE would put "Vegetables & Fruits" under "Fruits"). */
    public function listActiveInCategory(int $categoryId, int $limit = 200): array
    {
        try {
            return \DB::fetchAll(
                'SELECT p.*, u.name AS seller_name, c.name AS category_name
                 FROM products p
                 JOIN users u ON u.id = p.seller_id
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE p.status = "active" AND p.category_id = ?
                 ORDER BY p.created_at DESC
                 LIMIT ?',
                [$categoryId, $limit]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function findDetail(int $productId): ?array
    {
        try {
            $product = \DB::fetch(
                'SELECT p.*, u.name AS seller_name, c.name AS category_name
                 FROM products p
                 JOIN users u ON u.id = p.seller_id
                 LEFT JOIN categories c ON c.id = p.category_id
                 WHERE p.id = ? AND p.status = "active"',
                [$productId]
            );
            if (!$product) {
                return null;
            }
            // v12: visible, verified reviews only, reviewer's first name only, with the seller's reply
            $reviews = dbTableExists('reviews') ? \IqpBox\Services\ReviewService::forProduct($productId) : [];
            $product['reviews'] = $reviews;
            // v12: the latest researched or staff-checked market price, with its source (estimates are not shown)
            try { $mp = dbTableExists('price_records') ? \IqpBox\Services\PriceRecordService::latest(false, $productId) : []; } catch (\Throwable $e) { $mp = []; }
            $product['market_price'] = $mp ? ['price' => (float)$mp[0]['market_price'], 'unit' => $mp[0]['unit'], 'source' => $mp[0]['source_title'] ?: $mp[0]['basis'],
                'url' => $mp[0]['source_url'], 'date' => $mp[0]['source_date'], 'confidence' => $mp[0]['confidence']] : null;
            return $product;
        } catch (\Throwable) {
            return null;
        }
    }

    public function findIdBySlug(string $slug): ?int
    {
        try {
            $row = \DB::fetch('SELECT id FROM products WHERE slug = ? AND status = "active"', [$slug]);
            return $row ? (int)$row['id'] : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function findActive(int $productId): ?array
    {
        try {
            return \DB::fetch('SELECT id,stock,moq,status,seller_id,price FROM products WHERE id=?', [$productId]);
        } catch (\Throwable) {
            return null;
        }
    }

    public function findActiveForOffer(int $productId): ?array
    {
        try {
            return \DB::fetch('SELECT id,seller_id,price FROM products WHERE id=? AND status="active"', [$productId]);
        } catch (\Throwable) {
            return null;
        }
    }

    public function adjustStock(int $productId, int $changeQty): void
    {
        try {
            \DB::run('UPDATE products SET stock = GREATEST(0, stock + ?) WHERE id=?', [$changeQty, $productId]);
        } catch (\Throwable) {
        }
    }
}
