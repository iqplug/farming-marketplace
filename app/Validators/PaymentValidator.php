<?php

namespace IqpBox\Validators;

final class PaymentValidator
{
    public static function verify(array $input): ?string
    {
        $gateway = sanitize($input['gateway'] ?? '');
        $reference = sanitize($input['reference'] ?? '');
        $orderId = (int)($input['order_id'] ?? 0);

        // Wallet payments have no external reference (the server generates one); every other gateway requires it.
        $isWallet = in_array(strtolower($gateway), ['wallet', 'iqpbox_wallet'], true);
        if ($gateway === '' || $orderId <= 0 || (!$isWallet && $reference === '')) {
            return 'gateway, reference, and order_id are required.';
        }
        if (strlen($reference) > 128) {
            return 'Invalid payment reference.';
        }
        $allowed = ['paystack', 'flutterwave', 'wallet', 'manual', 'iqpbox_wallet', 'forgelayer', 'nowpayments'];
        if (!in_array(strtolower($gateway), $allowed, true)) {
            return 'Unsupported payment gateway.';
        }
        return null;
    }
}
