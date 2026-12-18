<?php

namespace IqpBox\Services;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Security\Permission;
use IqpBox\Services\LoggerService;
use IqpBox\Validators\PaymentValidator;

final class PaymentVerifyService
{
    public function verify(array $post): void
    {
        verifyCsrf();

        if ($error = PaymentValidator::verify($post)) {
            JsonResponse::validationFailure($error);
        }

        $gateway = sanitize($post['gateway'] ?? '');
        $reference = sanitize($post['reference'] ?? '');
        $orderId = (int)($post['order_id'] ?? 0);

        // ── V5: server-side gateway enable gate (real gate; frontend hiding is UX only) ──
        $gwNorm = preg_replace('/[^a-z]/', '', strtolower($gateway));
        $gwMap = ['paystack'=>'paystack','flutterwave'=>'flutterwave','forgelayer'=>'forgelayer',
                  'usdt'=>'forgelayer','usdc'=>'forgelayer','crypto'=>'forgelayer','wallet'=>'wallet'];
        $gwKey = 'gateway_' . ($gwMap[$gwNorm] ?? $gwNorm);
        $gwEnabled = true;
        try {
            if (dbTableExists('app_settings')) {
                $row = \DB::fetch('SELECT setting_value FROM app_settings WHERE setting_key=?', [$gwKey]);
                if ($row !== null) { $gwEnabled = ($row['setting_value'] === '1'); }
            }
        } catch (\Throwable $e) { $gwEnabled = true; }
        if (!$gwEnabled) {
            JsonResponse::failure('This payment method is currently unavailable.', 400, [], ApiErrorCode::VALIDATION_FAILED);
        }

        $order = \DB::fetch('SELECT * FROM orders WHERE id=? AND buyer_id=?', [$orderId, auth()['id']]);
        if (!$order) {
            JsonResponse::failure('Order not found.', 404, [], ApiErrorCode::NOT_FOUND);
        }

        if ($order['payment_status'] === 'paid') {
            JsonResponse::success([
                'message' => 'Order already paid.',
                'order_id' => $orderId,
            ]);
        }

        $gw = strtolower($gateway);
        $isWallet = in_array($gw, ['wallet', 'iqpbox_wallet'], true);
        $total = (float)$order['total'];

        // External gateways are verified BEFORE we take a DB lock (network call).
        if (!$isWallet) {
            if ($gw === 'manual') {
                JsonResponse::failure('Bank-transfer payments are confirmed by an admin; they cannot be self-verified.', 402, [], ApiErrorCode::PAYMENT_FAILED);
            }
            if ($reference === '') {
                JsonResponse::validationFailure('Payment reference is required.');
            }
            if (!$this->verifyGateway($gw, $reference, $total)) {
                JsonResponse::failure('Payment could not be verified.', 402, [], ApiErrorCode::PAYMENT_FAILED);
            }
        }

        $res = self::settle($order, $gateway, $reference, (int)auth()['id']);
        if (!$res['ok'] && ($res['reason'] ?? '') === 'expired' && !in_array(strtolower($gateway), ['wallet', 'iqpbox_wallet'], true)) {
            // money was taken by the gateway for an order that can no longer be paid: one email, admin refunds in the gateway dashboard
            if (function_exists('notifyAdmin')) { notifyAdmin('Refund needed', "Order #{$order['order_ref']} was paid via {$gateway} (ref: {$reference}) after it expired, was cancelled or was refunded. Refund the buyer in the {$gateway} dashboard."); }
            JsonResponse::failure('This order expired or was cancelled before your payment arrived. We will refund you; please place a new order.', 409, [], ApiErrorCode::CONFLICT);
        }
        if (!$res['ok']) {
            JsonResponse::failure($res['message'], (int)($res['code'] ?? 402), [], ($res['code'] ?? 0) === 409 ? ApiErrorCode::CONFLICT : ApiErrorCode::PAYMENT_FAILED);
        }
        if (!empty($res['already'])) {
            JsonResponse::success(['message' => 'Order already paid.', 'order_id' => $orderId]);
        }

        JsonResponse::success([
            'message' => 'Payment verified successfully.',
            'order_id' => $orderId,
            'order_ref' => $order['order_ref'],
        ]);
    }

    /**
     * Marks an order paid exactly once (row lock + unique gateway reference), debits the wallet when the gateway is the
     * wallet, opens escrow, notifies buyer and seller. Used by the client-side verify call, the gateway return page,
     * webhooks and the reconciliation job, so every path settles the same way.
     * @return array{ok:bool,already?:bool,code?:int,message:string}
     */
    public static function settle(array $order, string $gateway, string $reference, int $actorId = 0): array
    {
        $orderId = (int)$order['id'];
        $gw = strtolower($gateway);
        $isWallet = in_array($gw, ['wallet', 'iqpbox_wallet'], true);
        $total = (float)$order['total'];
            // Settle atomically: lock the order, reject replays, debit wallet (if used), mark paid, record the transaction.
            $pdo = \DB::conn();
            $pdo->beginTransaction();
            try {
                $locked = \DB::fetch('SELECT payment_status, status, expired_at FROM orders WHERE id=? FOR UPDATE', [$orderId]);
                if (($locked['payment_status'] ?? '') === 'paid') {
                    $pdo->rollBack();
                    return ['ok' => true, 'already' => true, 'message' => 'Order already paid.'];
                }
                $closed = ($locked['payment_status'] ?? '') !== 'unpaid'
                    || !in_array((string)($locked['status'] ?? ''), ['pending', 'processing'], true)
                    || !empty($locked['expired_at']);
                if ($closed) {
                    // The order expired, was cancelled or was refunded: it cannot take a payment.
                    $pdo->rollBack();
                    if ($isWallet) {
                        return ['ok' => false, 'reason' => 'expired', 'code' => 409, 'message' => 'This order expired or was cancelled, so nothing was charged. Please place a new order.'];
                    }
                    // Card/bank money did arrive. Record it; the caller decides how it is returned (intent: wallet credit).
                    if (dbTableExists('order_events')) {
                        \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                            [$orderId, $actorId ?: null, 'payment_after_expiry', $locked['payment_status'], $locked['payment_status'], json_encode(['gateway' => $gateway, 'reference' => $reference, 'amount' => $total])]);
                    }
                    return ['ok' => false, 'reason' => 'expired', 'code' => 409, 'message' => 'This order expired or was cancelled before the payment arrived. Please place a new order.'];
                }
                $hasTx = dbTableExists('payment_transactions');
                if ($isWallet) {
                    if (!self::debitWallet((int)$order['buyer_id'], $total)) {
                        $pdo->rollBack();
                        return ['ok' => false, 'code' => 402, 'message' => 'Insufficient wallet balance.'];
                    }
                    $reference = 'WALLET-' . $order['order_ref'];
                } elseif ($hasTx && \DB::fetch('SELECT id FROM payment_transactions WHERE gateway=? AND reference=? LIMIT 1', [$gw, $reference])) {
                    $pdo->rollBack();
                    return ['ok' => false, 'code' => 409, 'message' => 'This payment reference has already been used.'];
                }
                \DB::run('UPDATE orders SET payment_status="paid", status=IF(status="pending","processing",status) WHERE id=?', [$orderId]);
                if ($hasTx) {
                    \DB::run('INSERT INTO payment_transactions (order_id,user_id,gateway,reference,amount,currency,status) VALUES (?,?,?,?,?,"NGN","success")',
                        [$orderId, (int)$order['buyer_id'], $gw, $reference, $total]);
                }
                // One escrow per seller, created in the same transaction as the payment; never reset if it exists.
                if (hasAdvancedMarketplace()) {
                    \IqpBox\Services\EscrowService::openForOrder($orderId, $actorId);
                }
                $pdo->commit();
            } catch (\PDOException $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                if ($e->getCode() === '23000') { // unique (gateway,reference) race
                    return ['ok' => false, 'code' => 409, 'message' => 'This payment reference has already been used.'];
                }
                throw $e;
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                throw $e;
            }

            if (dbTableExists('order_events')) {
                \DB::run(
                    'INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                    [$orderId, $actorId ?: null, 'payment_status_changed', $order['payment_status'], 'paid', json_encode(['gateway' => $gateway, 'reference' => $reference])]
                );
            }

            // ── V5: recompute every seller's IQPScore on a paid order ──
            try {
                require_once dirname(__DIR__, 2) . '/app/Services/IqpScoreService.php';
                foreach (\IqpBox\Services\EscrowService::sellerIds($orderId) as $sid) { \IqpBox\Services\IqpScoreService::computeFor($sid); }
            } catch (\Throwable $e) { error_log('iqpscore on payment: ' . $e->getMessage()); }

            // v15.1: tell online IQP Riders near each pickup that a paid delivery is waiting
            try { \IqpBox\Services\RiderService::announce($orderId); } catch (\Throwable $e) { error_log('rider announce: ' . $e->getMessage()); }

            notifyAdmin('Payment verified', "Order #{$order['order_ref']} paid via {$gateway} (ref: {$reference})");

            // Email + SMS the buyer on payment confirmation
            try {
                $bEmail = trim((string)($order['shipping_email'] ?? ''));
                $bPhone = userSmsPhone((int)$order['buyer_id'], (string)($order['shipping_phone'] ?? ''));
                $ordTotal = number_format((float)$order['total'], 2);
                if ($bEmail !== '' && function_exists('sendEmail')) {
                    $body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;background:#0f1f0f;color:#d1fae5;padding:24px;border-radius:12px">'
                        . '<h2 style="color:#22c55e;margin:0 0 12px">💳 Payment Confirmed</h2>'
                        . '<p>Your payment for order <b>' . htmlspecialchars((string)$order['order_ref']) . '</b> (₦' . $ordTotal . ') is confirmed via ' . htmlspecialchars($gateway) . '.</p>'
                        . '<p>Funds are held in escrow and release to the seller on delivery confirmation. The seller has been notified to begin processing.</p>'
                        . '<p style="color:#6b7280;font-size:12px;margin-top:18px">iQP Farms Limited · iqpbox.com · WhatsApp +234 814 855 9017</p></div>';
                    sendEmail($bEmail, "Payment confirmed — order {$order['order_ref']}", $body, true);
                }
                if ($bPhone !== '' && function_exists('sendSms')) {
                    sendSms($bPhone, "iQP Farms: payment confirmed for order {$order['order_ref']} (NGN {$ordTotal}). Funds held in escrow. Seller notified.");
                }
                WhatsAppService::orderUpdate((int)$order['buyer_id'], (string)$order['order_ref'], "Payment of NGN {$ordTotal} confirmed. It is held in escrow until you confirm delivery.");
            } catch (\Throwable $e) { error_log('payment email: ' . $e->getMessage()); }

            // Escrow ledger HOLD + notification, one per seller with that seller's share
            try {
                foreach (\IqpBox\Services\EscrowService::split((int)$order['id']) as $part) {
                    if (function_exists('ledgerEntry')) {
                        ledgerEntry('HOLD', (int)$order['id'], (int)$order['buyer_id'], $part['seller_id'], (float)$part['amount'], 'Payment confirmed via ' . $gateway . ' ' . $order['order_ref']);
                    }
                    self::textSellerPaid((string)$order['order_ref'], (int)$part['seller_id'], (float)$part['amount']);
                    if (function_exists('createNotification')) {
                        createNotification($part['seller_id'], 'order', 'New paid order',
                            'Order ' . $order['order_ref'] . ' is paid. Your share (₦' . number_format((float)$part['amount'], 2) . ') is held in escrow. Start processing now.', '/?tab=dashboard');
                    }
                }
            } catch (\Throwable $e) { error_log('paid seller notify: ' . $e->getMessage()); }

            // Notify the buyer in-app
            if (function_exists('createNotification')) {
                createNotification((int)$order['buyer_id'], 'payment', 'Payment confirmed', "Your payment for order #{$order['order_ref']} is confirmed. Funds held in escrow.", '/orders/' . rawurlencode((string)$order['order_ref']));
            }
            logActivity('payment_verified', "Order #{$orderId} via {$gateway}");
            LoggerService::get()->purchase((string)$order['order_ref'], [
                'order_id' => $orderId,
                'gateway' => $gateway,
                'reference' => $reference,
                'total' => $order['total'],
            ]);

        try { if (dbTableExists('gift_orders')) GiftService::onPaid($orderId); } catch (\Throwable $e) { error_log('gift on paid: ' . $e->getMessage()); }   // v13 C4
        return ['ok' => true, 'message' => 'Payment verified successfully.'];
    }

    /** Atomic wallet debit: succeeds only if the wallet is active and holds at least $amount. */
    public static function debitWallet(int $userId, float $amount): bool
    {
        if ($amount <= 0 || !dbTableExists('user_wallets')) {
            return false;
        }
        return \DB::run(
            'UPDATE user_wallets SET balance = balance - ?, updated_at = NOW() WHERE user_id = ? AND status = "active" AND balance >= ?',
            [$amount, $userId, $amount]
        ) === 1;
    }

    /** Paystack: success + same reference + NGN + amount (kobo) covers the order total. */
    public static function acceptPaystack(?array $resp, float $total, string $reference): bool
    {
        $d = $resp['data'] ?? null;
        if (!is_array($d) || ($d['status'] ?? '') !== 'success') { return false; }
        if (strcasecmp((string)($d['currency'] ?? ''), 'NGN') !== 0) { return false; }
        if ((string)($d['reference'] ?? '') !== $reference) { return false; }
        return (int)($d['amount'] ?? 0) >= (int)round($total * 100);
    }

    /** Flutterwave: successful + NGN + amount covers the order total. */
    public static function acceptFlutterwave(?array $resp, float $total, string $currency = 'NGN'): bool
    {
        $d = $resp['data'] ?? null;
        if (!is_array($d) || ($d['status'] ?? '') !== 'successful') { return false; }
        if (strcasecmp((string)($d['currency'] ?? ''), $currency) !== 0) { return false; }
        return round((float)($d['amount'] ?? 0), 2) >= round($total, 2);
    }

    public function verifyGateway(string $gateway, string $reference, float $total): bool
    {
        if ($gateway === 'paystack') {
            $secret = getenv('PAYSTACK_SECRET_KEY') ?: '';
            if ($secret === '') { return false; }
            $ch = curl_init('https://api.paystack.co/transaction/verify/' . rawurlencode($reference));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $secret], CURLOPT_TIMEOUT => 20]);
            $res = curl_exec($ch);
            curl_close($ch);
            return self::acceptPaystack(json_decode((string)$res, true) ?: null, $total, $reference);
        }

        if ($gateway === 'flutterwave') {
            $secret = getenv('FLW_SECRET_KEY') ?: '';
            if ($secret === '') { return false; }
            $ch = curl_init('https://api.flutterwave.com/v3/transactions/' . rawurlencode($reference) . '/verify');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $secret], CURLOPT_TIMEOUT => 20]);
            $res = curl_exec($ch);
            curl_close($ch);
            return self::acceptFlutterwave(json_decode((string)$res, true) ?: null, $total);
        }

        // forgelayer / nowpayments / anything else: no verifier implemented, so never auto-accept.
        return false;
    }

    /** Text a seller that their part of an order is paid (needs a phone number on their account and SMS set up). */
    public static function textSellerPaid(string $orderRef, int $sellerId, float $amount): void
    {
        try {
            WhatsAppService::orderUpdate($sellerId, $orderRef, 'Paid. Your share NGN ' . number_format($amount, 2) . ' is held in escrow. Please dispatch and add the waybill on iqpbox.com/dashboard.');
            $phone = userSmsPhone($sellerId);
            if ($phone === '' || !function_exists('sendSms')) {
                return;
            }
            sendSms($phone, "iQP Farms: order {$orderRef} is paid. Your share NGN " . number_format($amount, 2)
                . ' is held in escrow. Please dispatch and add the waybill: iqpbox.com/dashboard');
        } catch (\Throwable $e) {
            error_log('seller paid sms: ' . $e->getMessage());
        }
    }
}
