<?php

namespace IqpBox\Services;

/**
 * Card / bank payments through Paystack and Flutterwave using their hosted pages (redirect flow, no third-party
 * scripts on our pages, so the strict Content-Security-Policy stays as it is).
 *
 * Every payment is a row in payment_intents. It is settled exactly once, by whichever arrives first:
 *   - the buyer returning from the gateway (api/pay.php?action=return),
 *   - the signed webhook (api/webhooks/paystack.php, api/webhooks/flutterwave.php),
 *   - the reconciliation job (cron/reconcile_payments.php, every 10 minutes).
 * Value is only given after re-verifying the transaction with the gateway (status, currency, amount, reference).
 */
final class PaymentGatewayService
{
    public const PURPOSES = ['order', 'ad_board', 'ad_promo', 'wallet_topup'];
    private const PREFIX = ['order' => 'ORD', 'ad_board' => 'ADB', 'ad_promo' => 'ADP', 'wallet_topup' => 'TOP'];
    public const TOPUP_MIN = 100;
    public const TOPUP_MAX = 1000000;

    /** Test hook: callable(string $method, string $url, array $headers, ?array $json): array{0:int,1:?array}. */
    public static $http = null;

    /* ───────────────────────── start a payment ───────────────────────── */
    /** @return array{paid?:bool,redirect?:string,reference?:string,message:string} */
    public function start(array $user, string $purpose, int $targetId, string $gateway, float $amountIn = 0, string $returnTo = '', string $currency = 'NGN'): array
    {
        if (!in_array($purpose, self::PURPOSES, true)) throw new \InvalidArgumentException('Unknown payment purpose.');
        $gateway = strtolower(trim($gateway));
        // v12: mobile money = Flutterwave, charged in the buyer's currency (CurrencyService); the order stays in naira
        $momo = null;
        if ($gateway === 'momo') {
            $currency = strtoupper(trim($currency));
            if (!isset(CurrencyService::momoCurrencies()[$currency])) throw new \InvalidArgumentException('Mobile money is not available for that currency.');
            $momo = $currency; $gateway = 'flutterwave';
        }
        // v13 C4: a gift order paid by card abroad in USD, GBP, EUR or CAD through Flutterwave; the order stays in naira
        $fxCard = false;
        if ($gateway === 'card_fx') {
            $currency = strtoupper(trim($currency));
            if ($purpose !== 'order' || !GiftService::isGift($targetId)) throw new \InvalidArgumentException('Foreign-currency card payment is for gift orders.');
            if (!in_array($currency, GiftService::CURRENCIES, true)) throw new \InvalidArgumentException('Pay in USD, GBP, EUR or CAD.');
            $momo = $currency; $fxCard = true; $gateway = 'flutterwave';
        }
        if (!in_array($gateway, ['wallet', 'paystack', 'flutterwave'], true)) throw new \InvalidArgumentException('Choose wallet, Paystack or Flutterwave.');
        if (!self::gatewayEnabled($gateway)) throw new \InvalidArgumentException('This payment method is currently unavailable.');
        $uid = (int)$user['id'];
        [$amount, $label, $order] = $this->resolve($uid, $purpose, $targetId, $amountIn);
        $returnTo = self::safeReturn($returnTo);

        if ($gateway === 'wallet') {
            if ($purpose === 'wallet_topup') throw new \InvalidArgumentException('Top up with Paystack or Flutterwave.');
            $ref = self::newRef($purpose);
            if ($purpose === 'order') {
                $res = PaymentVerifyService::settle($order, 'wallet', '', $uid);
                if (!$res['ok']) throw new \InvalidArgumentException($res['message']);
                return ['paid' => true, 'message' => 'Paid from your wallet.'];
            }
            if (!WalletService::debit($uid, $amount, 'ad_payment', $ref, $label)) throw new \InvalidArgumentException('Your wallet balance is too low for this (₦' . number_format($amount, 2) . ').');
            \DB::insert('INSERT INTO payment_intents (reference,gateway,purpose,target_id,user_id,amount,status,paid_at,return_to,meta) VALUES (?,?,?,?,?,?,"paid",NOW(),?,?)',
                [$ref, 'wallet', $purpose, $targetId, $uid, $amount, $returnTo ?: null, json_encode(['label' => $label])]);
            $r = $this->fulfil($purpose, $targetId, $uid, $amount, $ref);
            return ['paid' => true, 'reference' => $ref, 'message' => $r];
        }

        $secret = self::secret($gateway);
        if ($secret === '' && !self::fake()) throw new \InvalidArgumentException(ucfirst($gateway) . ' is not set up on this site yet (the secret key is missing).');
        $ref = self::newRef($purpose);
        $meta = ['label' => $label];
        if ($momo && $fxCard) {
            try { $giftCharge = GiftService::charge($amount, $momo); } catch (\DomainException $e) { throw new \InvalidArgumentException($e->getMessage()); }
            $meta += ['charge_currency' => $momo, 'charge_amount' => $giftCharge,
                      'fx_rate' => CurrencyService::rates()[$momo]['rate'], 'fx_date' => CurrencyService::rates()[$momo]['date'], 'gift' => true];
        } elseif ($momo) {
            $meta += ['charge_currency' => $momo, 'charge_amount' => CurrencyService::momoCharge($amount, $momo),
                      'fx_rate' => CurrencyService::rates()[$momo]['rate'], 'fx_date' => CurrencyService::rates()[$momo]['date']];
        }
        \DB::insert('INSERT INTO payment_intents (reference,gateway,purpose,target_id,user_id,amount,return_to,meta) VALUES (?,?,?,?,?,?,?,?)',
            [$ref, $gateway, $purpose, $targetId, $uid, $amount, $returnTo ?: null, json_encode($meta)]);
        $cb = self::siteUrl() . '/api/pay.php?action=return&gw=' . $gateway;
        $email = (string)($user['email'] ?? '');
        if ($email === '') { $row = \DB::fetch('SELECT email,name,phone FROM users WHERE id=?', [$uid]); $email = (string)($row['email'] ?? ''); $user = array_merge($row ?: [], $user); }
        if ($gateway === 'paystack') {
            [$code, $j] = $this->http('POST', 'https://api.paystack.co/transaction/initialize', ['Authorization: Bearer ' . $secret], [
                'email' => $email, 'amount' => (int)round($amount * 100), 'currency' => 'NGN', 'reference' => $ref, 'callback_url' => $cb,
                'metadata' => ['purpose' => $purpose, 'target_id' => $targetId, 'label' => $label]]);
            $url = (string)($j['data']['authorization_url'] ?? '');
        } else {
            $fw = $momo ? ['amount' => $meta['charge_amount'], 'currency' => $momo, 'payment_options' => $fxCard ? 'card' : CurrencyService::option($momo)]
                        : ['amount' => round($amount, 2), 'currency' => 'NGN'];
            [$code, $j] = $this->http('POST', 'https://api.flutterwave.com/v3/payments', ['Authorization: Bearer ' . $secret], $fw + [
                'tx_ref' => $ref, 'redirect_url' => $cb,
                'customer' => ['email' => $email, 'name' => (string)($user['name'] ?? ''), 'phonenumber' => (string)($user['phone'] ?? '')],
                'meta' => ['purpose' => $purpose, 'target_id' => $targetId], 'customizations' => ['title' => 'IQP Farms', 'description' => mb_substr($label, 0, 90)]]);
            $url = (string)($j['data']['link'] ?? '');
        }
        if ($url === '' || !preg_match('#^https?://#', $url)) {
            \DB::run('UPDATE payment_intents SET status="failed", last_error=? WHERE reference=?', [mb_substr('init failed: HTTP ' . $code . ' ' . (string)($j['message'] ?? ''), 0, 255), $ref]);
            throw new \InvalidArgumentException('The payment page could not be opened. Please try again or use another method.');
        }
        return ['redirect' => $url, 'reference' => $ref, 'message' => 'Opening ' . ucfirst($gateway) . '…'];
    }

    /** Amount, a human label, and (for orders) the order row; also checks ownership and that it still needs paying. */
    private function resolve(int $uid, string $purpose, int $targetId, float $amountIn): array
    {
        if ($purpose === 'order') {
            $o = \DB::fetch('SELECT * FROM orders WHERE id=? AND buyer_id=?', [$targetId, $uid]);
            if (!$o) throw new \InvalidArgumentException('Order not found.');
            if (($o['payment_status'] ?? '') === 'paid') throw new \InvalidArgumentException('This order is already paid.');
            return [(float)$o['total'], 'Order ' . $o['order_ref'], $o];
        }
        if ($purpose === 'wallet_topup') {
            $a = round($amountIn, 2);
            if ($a < self::TOPUP_MIN || $a > self::TOPUP_MAX) throw new \InvalidArgumentException('Top-up must be between ₦' . number_format(self::TOPUP_MIN) . ' and ₦' . number_format(self::TOPUP_MAX) . '.');
            return [$a, 'Wallet top-up', null];
        }
        $q = AdService::payable($purpose, $targetId, $uid);
        return [(float)$q['amount'], (string)$q['label'], null];
    }

    /* ───────────────────────── confirm (return page, webhook, reconcile) ───────────────────────── */
    /** @return array{ok:bool,status:string,message:string,intent?:array} */
    public function confirm(string $reference, string $gatewayTxn = '', string $source = 'return'): array
    {
        $in = \DB::fetch('SELECT * FROM payment_intents WHERE reference=?', [$reference]);
        if (!$in) return ['ok' => false, 'status' => 'unknown', 'message' => 'Unknown payment reference.'];
        if ($in['status'] === 'paid') return ['ok' => true, 'status' => 'paid', 'message' => 'Already confirmed.', 'intent' => $in];
        if (!in_array($in['status'], ['pending', 'failed', 'expired'], true)) return ['ok' => false, 'status' => $in['status'], 'message' => 'Payment is being processed.', 'intent' => $in];
        [$ok, $txn, $why, $hardFail] = $this->verifyRemote($in, $gatewayTxn);
        if (!$ok) {
            \DB::run('UPDATE payment_intents SET attempts=attempts+1, last_error=?' . ($hardFail ? ', status="failed"' : '') . ' WHERE id=? AND status<>"paid"', [mb_substr($source . ': ' . $why, 0, 255), $in['id']]);
            return ['ok' => false, 'status' => $hardFail ? 'failed' : 'pending', 'message' => $hardFail ? 'The payment did not go through.' : 'Payment not confirmed yet.', 'intent' => $in];
        }
        // claim it: only one of return/webhook/reconcile wins
        $claimed = \DB::run('UPDATE payment_intents SET status="settling", gateway_txn=? WHERE id=? AND status IN ("pending","failed","expired")', [$txn ?: null, $in['id']]) === 1;
        if (!$claimed) return ['ok' => true, 'status' => 'paid', 'message' => 'Already confirmed.', 'intent' => $in];
        try {
            $msg = $this->fulfil($in['purpose'], (int)$in['target_id'], (int)$in['user_id'], (float)$in['amount'], $in['reference'], $in['gateway']);
            \DB::run('UPDATE payment_intents SET status="paid", paid_at=NOW(), last_error=NULL WHERE id=?', [$in['id']]);
            LoggerService::get()->info('payments', 'payment_confirmed', ['ref' => $reference, 'purpose' => $in['purpose'], 'source' => $source]);
            return ['ok' => true, 'status' => 'paid', 'message' => $msg, 'intent' => $in];
        } catch (\Throwable $e) {
            // money was received but fulfilment failed: never lose it. Credit the wallet and flag for admin.
            \DB::run('UPDATE payment_intents SET status="paid", paid_at=NOW(), last_error=? WHERE id=?', [mb_substr('fulfil failed, wallet credited: ' . $e->getMessage(), 0, 255), $in['id']]);
            WalletService::credit((int)$in['user_id'], (float)$in['amount'], 'refund', $in['reference'], 'Could not apply payment ' . $in['reference'] . '; credited to wallet');
            if (function_exists('notifyAdmin')) notifyAdmin('Payment needs attention', "Payment {$reference} was received but could not be applied ({$e->getMessage()}). The amount was credited to the user's wallet.");
            return ['ok' => true, 'status' => 'paid', 'message' => 'Payment received. It could not be applied, so the amount was added to your wallet.', 'intent' => $in];
        }
    }

    /** Ask the gateway. Returns [ok, gatewayTxnId, reason, hardFail]. */
    private function verifyRemote(array $in, string $txn): array
    {
        $secret = self::secret($in['gateway']); $amount = (float)$in['amount']; $ref = $in['reference'];
        if ($secret === '' && !self::fake()) return [false, '', 'secret key missing', false];
        if ($in['gateway'] === 'paystack') {
            [$code, $j] = $this->http('GET', 'https://api.paystack.co/transaction/verify/' . rawurlencode($ref), ['Authorization: Bearer ' . $secret], null);
            $st = (string)($j['data']['status'] ?? '');
            if (PaymentVerifyService::acceptPaystack($j, $amount, $ref)) return [true, (string)($j['data']['id'] ?? ''), '', false];
            return [false, '', 'paystack ' . ($st ?: 'HTTP ' . $code), $st === 'failed'];
        }
        if ($in['gateway'] === 'flutterwave') {
            $byRef = 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=' . rawurlencode($ref);
            [$code, $j] = $this->http('GET', $txn !== '' && ctype_digit($txn) ? 'https://api.flutterwave.com/v3/transactions/' . $txn . '/verify' : $byRef, ['Authorization: Bearer ' . $secret], null);
            // an id that does not belong to this tx_ref (or a lookup miss) falls back to the reference lookup
            if ((string)($j['data']['tx_ref'] ?? '') !== $ref && $txn !== '') [$code, $j] = $this->http('GET', $byRef, ['Authorization: Bearer ' . $secret], null);
            $st = (string)($j['data']['status'] ?? '');
            if ((string)($j['data']['tx_ref'] ?? '') !== $ref) return [false, '', 'flutterwave tx_ref mismatch or HTTP ' . $code, false];
            $m = json_decode((string)($in['meta'] ?? ''), true) ?: [];
            $ok = !empty($m['charge_currency'])
                ? PaymentVerifyService::acceptFlutterwave($j, (float)$m['charge_amount'], (string)$m['charge_currency'])   // mobile money in the buyer's currency
                : PaymentVerifyService::acceptFlutterwave($j, $amount);
            if ($ok) return [true, (string)($j['data']['id'] ?? $txn), '', false];
            return [false, '', 'flutterwave ' . ($st ?: 'HTTP ' . $code), $st === 'failed'];
        }
        return [false, '', 'unsupported gateway', false];
    }

    /** Give value for a confirmed payment. Must be safe to call once per reference (callers guarantee that). */
    private function fulfil(string $purpose, int $targetId, int $uid, float $amount, string $ref, string $gw = 'wallet'): string
    {
        if ($purpose === 'order') {
            $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$targetId]);
            if (!$o) throw new \RuntimeException('order missing');
            $res = PaymentVerifyService::settle($o, $gw, $ref, 0);
            if (!$res['ok']) throw new \RuntimeException($res['message']);
            return 'Order ' . $o['order_ref'] . ' is paid. Funds are held in escrow until delivery.';
        }
        if ($purpose === 'wallet_topup') { WalletService::credit($uid, $amount, 'topup', $ref, 'Wallet top-up'); return '₦' . number_format($amount, 2) . ' added to your wallet.'; }
        return AdService::paid($purpose, $targetId, $uid, $amount, $ref);
    }

    /* ───────────────────────── webhooks ───────────────────────── */
    /** @return array{0:int,1:string} HTTP status + short result */
    public function webhook(string $gateway, string $raw, array $headers): array
    {
        $h = array_change_key_case($headers, CASE_LOWER);
        if ($gateway === 'paystack') {
            $secret = self::secret('paystack');
            $sig = (string)($h['x-paystack-signature'] ?? '');
            if ($secret === '' || $sig === '' || !hash_equals(hash_hmac('sha512', $raw, $secret), $sig)) return [401, 'bad signature'];
        } elseif ($gateway === 'flutterwave') {
            $hash = (string)(getenv('FLW_SECRET_HASH') ?: '');
            $sig = (string)($h['verif-hash'] ?? '');
            if ($hash === '' || $sig === '' || !hash_equals($hash, $sig)) return [401, 'bad signature'];
        } else return [404, 'unknown gateway'];
        $j = json_decode($raw, true);
        if (!is_array($j)) return [400, 'bad json'];
        $event = (string)($j['event'] ?? $j['event.type'] ?? ''); $d = is_array($j['data'] ?? null) ? $j['data'] : [];
        $ref = (string)($gateway === 'paystack' ? ($d['reference'] ?? '') : ($d['tx_ref'] ?? $d['txRef'] ?? ''));
        $key = mb_substr($event . ':' . (string)($d['id'] ?? $ref), 0, 128);
        try {
            \DB::insert('INSERT INTO payment_events (gateway,event_key,event_type,reference,signature_ok,payload) VALUES (?,?,?,?,1,?)', [$gateway, $key, mb_substr($event, 0, 64), mb_substr($ref, 0, 64) ?: null, mb_substr($raw, 0, 60000)]);
        } catch (\PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1062) return [200, 'duplicate'];
            throw $e;
        }
        $result = 'ignored';
        $isCharge = ($gateway === 'paystack' && $event === 'charge.success') || ($gateway === 'flutterwave' && $event === 'charge.completed');
        if ($isCharge && $ref !== '') { $r = $this->confirm($ref, (string)($d['id'] ?? ''), 'webhook'); $result = $r['status']; }
        // v12: seller payouts sent through Paystack Transfers (PayoutService)
        if ($gateway === 'paystack' && in_array($event, ['transfer.success', 'transfer.failed', 'transfer.reversed'], true)) $result = PayoutService::onTransferEvent($event, $d);
        \DB::run('UPDATE payment_events SET result=? WHERE gateway=? AND event_key=?', [$result, $gateway, $key]);
        return [200, $result];
    }

    /* ───────────────────────── reconciliation ───────────────────────── */
    public function reconcile(): array
    {
        $n = ['checked' => 0, 'paid' => 0, 'expired' => 0];
        foreach (\DB::fetchAll('SELECT reference FROM payment_intents WHERE status="pending" AND gateway<>"wallet" AND created_at < NOW() - INTERVAL 10 MINUTE AND created_at > NOW() - INTERVAL 48 HOUR ORDER BY id LIMIT 100') as $r) {
            $n['checked']++; $res = $this->confirm($r['reference'], '', 'reconcile'); if ($res['status'] === 'paid') $n['paid']++;
        }
        $n['expired'] = \DB::run('UPDATE payment_intents SET status="expired" WHERE status="pending" AND created_at <= NOW() - INTERVAL 48 HOUR');
        $n['holds_released'] = AdService::releaseExpiredHolds();
        return $n;
    }

    /* ───────────────────────── helpers ───────────────────────── */
    public static function secret(string $gw): string { return (string)(getenv($gw === 'paystack' ? 'PAYSTACK_SECRET_KEY' : 'FLW_SECRET_KEY') ?: ''); }
    public static function gatewayEnabled(string $gw): bool
    {
        try { if (dbTableExists('app_settings')) { $r = \DB::fetch('SELECT setting_value FROM app_settings WHERE setting_key=?', ['gateway_' . $gw]); if ($r !== null) return $r['setting_value'] === '1'; } } catch (\Throwable $e) {}
        return true;
    }
    public static function newRef(string $purpose): string { return self::PREFIX[$purpose] . '-' . strtoupper(bin2hex(random_bytes(6))); }
    public static function siteUrl(): string
    {
        $u = rtrim((string)(getenv('SITE_URL') ?: ''), '/');
        if ($u === '') { $https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off'); $u = ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'); }
        return $u;
    }
    /** Only same-site relative paths, so the return page can never be used as an open redirect. */
    public static function safeReturn(string $p): string
    {
        $p = trim($p);
        if ($p === '' || $p[0] !== '/' || str_starts_with($p, '//') || preg_match('/[\r\n\\\\]/', $p)) return '';
        return mb_substr($p, 0, 250);
    }
    /** Local testing only: simulated gateway, never active in production. */
    public static function fake(): bool { return getenv('PAYMENTS_FAKE_GATEWAY') === '1' && (getenv('APP_ENV') ?: 'production') !== 'production'; }

    private function http(string $method, string $url, array $headers, ?array $json): array
    {
        if (is_callable(self::$http)) return (self::$http)($method, $url, $headers, $json);
        if (self::fake()) return $this->fakeHttp($method, $url, $json);
        $ch = curl_init($url);
        $h = array_merge($headers, ['Accept: application/json']);
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10];
        if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = json_encode($json); $h[] = 'Content-Type: application/json'; }
        $opt[CURLOPT_HTTPHEADER] = $h; curl_setopt_array($ch, $opt);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode((string)$res, true) ?: null];
    }
    /** Simulated gateway: hosted page = api/pay.php?action=fake_pay; verify reports success once that page was "paid". */
    private function fakeHttp(string $method, string $url, ?array $json): array
    {
        if ($method === 'POST') { $ref = (string)($json['reference'] ?? $json['tx_ref'] ?? '');
            $link = self::siteUrl() . '/api/pay.php?action=fake_pay&ref=' . rawurlencode($ref);
            return [200, ['status' => true, 'data' => ['authorization_url' => $link, 'link' => $link]]]; }
        preg_match('#(?:verify/|tx_ref=)([A-Z]{3}-[0-9A-F]+)#', $url, $m); $ref = $m[1] ?? '';
        $in = $ref ? \DB::fetch('SELECT * FROM payment_intents WHERE reference=?', [$ref]) : null;
        $paid = $in && str_contains((string)$in['meta'], '"fake_paid":true');
        $fm = $in ? (json_decode((string)$in['meta'], true) ?: []) : [];
        $data = ['status' => $paid ? ($in['gateway'] === 'paystack' ? 'success' : 'successful') : 'pending', 'currency' => $fm['charge_currency'] ?? 'NGN', 'reference' => $ref, 'tx_ref' => $ref, 'id' => 900000 + (int)($in['id'] ?? 0),
            'amount' => $in ? ($in['gateway'] === 'paystack' ? (int)round($in['amount'] * 100) : (float)($fm['charge_amount'] ?? $in['amount'])) : 0];
        return [200, ['status' => 'success', 'data' => $data]];
    }
}
