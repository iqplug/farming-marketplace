<?php

namespace IqpBox\Validators;

final class MarketplaceValidator
{
    public static function productId(array $input): ?string
    {
        $id = (int)($input['id'] ?? $input['product_id'] ?? 0);
        if ($id <= 0) {
            return 'Valid product id is required.';
        }
        return null;
    }

    public static function cartAdd(array $input): ?string
    {
        if (self::productId($input) !== null) {
            return 'Valid product_id is required.';
        }
        $qty = (int)($input['qty'] ?? 1);
        if ($qty < 1 || $qty > 100000) {
            return 'Quantity must be between 1 and 100000.';
        }
        return null;
    }

    public static function cartUpdate(array $input): ?string
    {
        if (self::productId($input) !== null) {
            return 'Valid product_id is required.';
        }
        return null;
    }

    /** @return array{error:?string,shipping:array<string,string>} */
    public static function checkout(array $input, array $user): array
    {
        $shipping = [
            'name' => sanitize($input['name'] ?? $user['name'] ?? ''),
            'email' => sanitize($input['email'] ?? $user['email'] ?? ''),
            'phone' => sanitize($input['phone'] ?? $user['phone'] ?? ''),
            'address' => sanitize($input['address'] ?? ''),
            'notes' => sanitize($input['notes'] ?? ''),
        ];
        // v15.0 IQP Rider: the buyer's pin and the sellers they chose a rider for (checked again when the order is made)
        $lat = $input['drop_lat'] ?? null; $lng = $input['drop_lng'] ?? null;
        if (is_numeric($lat) && is_numeric($lng)) { $shipping['drop_lat'] = (float)$lat; $shipping['drop_lng'] = (float)$lng; }
        $rs = $input['rider_sellers'] ?? [];
        if (is_string($rs)) $rs = $rs === '' ? [] : explode(',', $rs);
        $shipping['rider_sellers'] = array_values(array_filter(array_map('intval', (array)$rs), fn($v) => $v > 0));
        $ps = $input['pickup_sellers'] ?? [];   // v15.2 "I'll collect it myself"
        if (is_string($ps)) $ps = $ps === '' ? [] : explode(',', $ps);
        $shipping['pickup_sellers'] = array_values(array_filter(array_map('intval', (array)$ps), fn($v) => $v > 0));
        if ($shipping['name'] === '' || $shipping['email'] === '' || $shipping['address'] === '') {
            return ['error' => 'Name, email, and delivery address are required.', 'shipping' => $shipping];
        }
        if (!filter_var($shipping['email'], FILTER_VALIDATE_EMAIL)) {
            return ['error' => 'Valid email is required.', 'shipping' => $shipping];
        }
        $gateway = sanitize($input['gateway'] ?? 'wallet');
        $allowed = ['wallet', 'manual', 'iqpbox_wallet', 'paystack', 'flutterwave', 'momo', 'forgelayer', 'nowpayments'];
        if (!in_array($gateway, $allowed, true)) {
            return ['error' => 'Invalid payment gateway.', 'shipping' => $shipping];
        }
        return ['error' => null, 'shipping' => $shipping, 'gateway' => $gateway];
    }

    public static function orderRef(array $input): ?string
    {
        $ref = trim((string)($input['ref'] ?? ''));
        if ($ref === '' || strlen($ref) > 64) {
            return 'Order reference is required.';
        }
        return null;
    }
}
