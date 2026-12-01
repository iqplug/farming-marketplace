<?php

namespace IqpBox\Repositories;

final class OfferRepository
{
    public function create(
        int $productId,
        int $buyerId,
        int $sellerId,
        int $qty,
        float $offerPrice,
        string $note,
        int $expiresDays
    ): void {
        \DB::insert(
            'INSERT INTO offers (product_id,buyer_id,seller_id,qty,offer_price,note,status,expires_at) VALUES (?,?,?,?,?,?,"pending",DATE_ADD(NOW(), INTERVAL ? DAY))',
            [$productId, $buyerId, $sellerId, $qty, $offerPrice, $note, $expiresDays]
        );
    }
}
