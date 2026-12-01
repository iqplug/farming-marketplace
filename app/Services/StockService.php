<?php

namespace IqpBox\Services;

/** Gives stock back when an order is cancelled, refunded or expires. Each order returns its stock once. */
final class StockService
{
    /** Call inside the caller's transaction. Returns false if this order's stock was already returned. */
    public static function returnForOrder(int $orderId): bool
    {
        if (\DB::run('UPDATE orders SET stock_returned_at=NOW() WHERE id=? AND stock_returned_at IS NULL', [$orderId]) !== 1) {
            return false;
        }
        foreach (\DB::fetchAll('SELECT product_id, qty FROM order_items WHERE order_id=? AND product_id IS NOT NULL', [$orderId]) as $i) {
            \DB::run('UPDATE products SET stock = stock + ? WHERE id=?', [(int)$i['qty'], (int)$i['product_id']]);
        }
        return true;
    }
}
