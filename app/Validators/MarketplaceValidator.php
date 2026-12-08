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
