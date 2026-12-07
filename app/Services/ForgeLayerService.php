<?php

namespace IqpBox\Services;

/**
 * Stablecoin payments through ForgeLayer (v12 Later phase).
 *
 * The buyer picks USDT or USDC and a network. The order's naira total is turned into dollars at the dated USD rate in
 * Admin → Currencies, plus FORGELAYER_FX_MARGIN percent (default 1), and fixed for 15 minutes. ForgeLayer issues a
 * deposit address for that order. The order is paid only when ForgeLayer sends a signed, fresh deposit_confirmed
 * webhook for the right token at that address, and the confirmed total reaches the amount. Part payments wait for a
 * top-up. A payment that arrives over an hour after the quote expired, a second payment, or the wrong token goes to staff.
 *
 * OFF unless FORGELAYER_API_KEY and FORGELAYER_WEBHOOK_SECRET are both set. API: https://api.forgelayer.io/v1, read from
 * ForgeLayer's own WooCommerce plugin because no public reference exists.
 */
final class ForgeLayerService
{
    public const API = 'https://api.forgelayer.io/v1';
    public const CHAINS = ['ethereum' => 'Ethereum (ERC-20)', 'bsc' => 'BNB Smart Chain (BEP-20)', 'tron' => 'Tron (TRC-20)'];
    public const SYMBOLS = ['USDT', 'USDC'];
    public const QUOTE_MINUTES = 15;
    public const LATE_GRACE_MINUTES = 60;   // confirmations can lag; after this a payment goes to staff
    /** @var callable|null fn(string $method, string $url, ?array $body): array{0:int,1:?array} — for tests */
    public static $http = null;

    public static function enabled(): bool
    {
        return trim((string)getenv('FORGELAYER_API_KEY')) !== '' && trim((string)getenv('FORGELAYER_WEBHOOK_SECRET')) !== '';
    }

    private static function margin(): float
    {
        $m = getenv('FORGELAYER_FX_MARGIN');
        return ($m === false || $m === '' || !is_numeric($m)) ? 1.0 : max(0.0, min(10.0, (float)$m));
    }

    /** Offered tokens: chain => SYMBOL => [contract, decimals]. Only USDT/USDC with a contract; cached for 6 hours. */
    public static function tokens(): array
    {
        $row = \DB::fetch("SELECT setting_value v, updated_at FROM app_settings WHERE setting_key='forgelayer_tokens'");
        $cached = $row ? json_decode((string)$row['v'], true) : null;
        if (is_array($cached) && isset($cached['at']) && $cached['at'] > time() - 6 * 3600) return $cached['tokens'];
        $out = [];
        foreach (array_keys(self::CHAINS) as $chain) {
            [$code, $res] = self::call('GET', '/tokens?chain=' . $chain, null);
            if ($code !== 200 || !is_array($res)) continue;
            $list = $res['data']['tokens'] ?? $res['data'] ?? [];
            if (!is_array($list)) continue;
            foreach ($list as $t) {
                $sym = strtoupper((string)($t['symbol'] ?? ''));
                $contract = (string)($t['contractAddress'] ?? $t['contract'] ?? $t['address'] ?? $t['tokenAddress'] ?? '');
                if (!in_array($sym, self::SYMBOLS, true) || $contract === '' || (isset($t['enabled']) && !$t['enabled'])) continue;
                $out[$chain][$sym] = [self::norm($contract), (int)($t['decimals'] ?? 6)];
            }
        }
        if ($out) {
            \DB::run('INSERT INTO app_settings (setting_key, setting_value) VALUES ("forgelayer_tokens", ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',
                [json_encode(['at' => time(), 'tokens' => $out])]);
        }
        return $out;
    }

    /** Dollar amount for a naira total, rounded up to the cent. Null when there is no USD rate. */
    public static function quoteUsd(float $naira): ?array
    {
        $usd = CurrencyService::rates()['USD'] ?? null;
        if (!$usd || $usd['rate'] <= 0) return null;
        $amount = ceil(round($naira / $usd['rate'] * (1 + self::margin() / 100) * 100, 6)) / 100;
        return ['amount' => sprintf('%.2f', $amount), 'rate' => (float)$usd['rate'], 'date' => $usd['date']];
    }

    /** Issue (or reuse) a deposit address for the buyer's unpaid order. Throws DomainException with a message for the buyer. */
    public static function start(int $buyerId, string $orderRef, string $chain, string $symbol): array
    {
        if (!self::enabled()) throw new \DomainException('Crypto payments are not switched on.');
        $chain = strtolower(trim($chain)); $symbol = strtoupper(trim($symbol));
        if (!isset(self::CHAINS[$chain]) || !in_array($symbol, self::SYMBOLS, true)) throw new \DomainException('Pick USDT or USDC on a listed network.');
        $o = \DB::fetch('SELECT id, buyer_id, total, status, payment_status, expired_at FROM orders WHERE order_ref=?', [$orderRef]);
        if (!$o || (int)$o['buyer_id'] !== $buyerId) throw new \DomainException('Order not found.');
        if ($o['payment_status'] !== 'unpaid' || !in_array($o['status'], ['pending', 'processing'], true) || !empty($o['expired_at'])) {
            throw new \DomainException('This order cannot take a payment.');
        }
        $tok = self::tokens()[$chain][$symbol] ?? null;
        if (!$tok) throw new \DomainException($symbol . ' on ' . self::CHAINS[$chain] . ' is not available right now.');
        $live = \DB::fetch("SELECT * FROM crypto_payments WHERE order_id=? AND chain=? AND symbol=? AND status IN ('pending','partial') AND expires_at > NOW() ORDER BY id DESC LIMIT 1",
            [(int)$o['id'], $chain, $symbol]);
        if ($live) return self::view($live);
        $q = self::quoteUsd((float)$o['total']);
        if (!$q) throw new \DomainException('No dollar rate is set, so crypto cannot be quoted.');
        [$code, $res] = self::call('POST', '/addresses', ['chain' => $chain, 'label' => 'IQP order ' . $orderRef, 'userRef' => 'order-' . $o['id'] . '-' . bin2hex(random_bytes(3))]);
        $addr = (string)($res['data']['address'] ?? '');
        if ($code < 200 || $code >= 300 || !self::validAddress($chain, $addr)) {
            error_log('forgelayer address: HTTP ' . $code);
            throw new \DomainException('Could not get a payment address. Please try again in a minute.');
        }
        $id = (int)\DB::insert('INSERT INTO crypto_payments (order_id,buyer_id,chain,symbol,token_contract,address,address_id,amount_expected,naira,usd_rate,expires_at) VALUES (?,?,?,?,?,?,?,?,?,?, NOW() + INTERVAL ' . self::QUOTE_MINUTES . ' MINUTE)',
            [(int)$o['id'], $buyerId, $chain, $symbol, $tok[0], self::norm($addr), (string)($res['data']['id'] ?? ''), $q['amount'], (float)$o['total'], $q['rate']]);
        return self::view(\DB::fetch('SELECT * FROM crypto_payments WHERE id=?', [$id]));
    }

    /** Latest crypto payment for the buyer's order (for the status poll). */
    public static function status(int $buyerId, string $orderRef): ?array
    {
        $r = \DB::fetch('SELECT c.* FROM crypto_payments c JOIN orders o ON o.id=c.order_id WHERE o.order_ref=? AND c.buyer_id=? ORDER BY c.id DESC LIMIT 1', [$orderRef, $buyerId]);
        return $r ? self::view($r) : null;
    }

    private static function view(array $r): array
    {
        return ['address' => $r['address'], 'chain' => $r['chain'], 'network' => self::CHAINS[$r['chain']] ?? $r['chain'], 'symbol' => $r['symbol'],
            'amount' => sprintf('%.2f', (float)$r['amount_expected']), 'received' => rtrim(rtrim(sprintf('%.6f', (float)$r['amount_received']), '0'), '.'),
            'naira' => (float)$r['naira'], 'usd_rate' => (float)$r['usd_rate'], 'status' => $r['status'],
            'expires_at' => date('c', strtotime((string)$r['expires_at'])), 'seconds_left' => max(0, strtotime((string)$r['expires_at']) - time())];
    }

    /**
     * Handle a ForgeLayer webhook. Returns [http code, result]. Results: bad_signature, bad_request, stale, ignored,
     * duplicate, unknown_address, asset_mismatch, partial, paid, late_review, duplicate_payment.
     */
    public static function webhook(string $raw, array $headers): array
    {
        $secret = trim((string)getenv('FORGELAYER_WEBHOOK_SECRET'));
        $sig = '';
        foreach ($headers as $k => $v) if (strtolower((string)$k) === 'x-webhook-signature') $sig = trim((string)$v);
        if (str_starts_with($sig, 'sha256=')) $sig = substr($sig, 7);
        if ($secret === '' || $sig === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), strtolower($sig))) return [401, 'bad_signature'];
        $p = json_decode($raw, true);
        if (!is_array($p)) return [400, 'bad_request'];
        $ts = $p['createdAt'] ?? $p['timestamp'] ?? ($p['data']['createdAt'] ?? null);
        $t = is_numeric($ts) ? (int)$ts : (is_string($ts) ? strtotime($ts) : false);
        if (!$t || abs(time() - $t) > 300) return [400, 'stale'];
        if (($p['event'] ?? '') !== 'deposit_confirmed') return [200, 'ignored'];
        $d = is_array($p['data'] ?? null) ? $p['data'] : [];
        $addr = self::norm((string)($d['address'] ?? ''));
        $tx = trim((string)($d['txHash'] ?? $d['txid'] ?? $d['tx_hash'] ?? ''));
        $amount = $d['amount'] ?? $d['balance'] ?? null;
        if ($addr === '' || $tx === '' || !is_numeric($amount) || (float)$amount <= 0) return [400, 'bad_request'];
        $amount = round((float)$amount, 6);
        $asset = self::norm((string)($d['asset'] ?? ''));
        $type = strtolower((string)($d['type'] ?? ''));

        $pdo = \DB::conn();
        $pdo->beginTransaction();
        try {
            $row = \DB::fetch('SELECT * FROM crypto_payments WHERE address=? FOR UPDATE', [$addr]);
            try {
                $depId = (int)\DB::insert('INSERT INTO crypto_deposits (crypto_payment_id,tx_hash,address,asset,amount,result) VALUES (?,?,?,?,?,"received")',
                    [$row['id'] ?? null, mb_substr($tx, 0, 120), $addr, mb_substr($asset, 0, 80), $amount]);
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') { $pdo->rollBack(); return [200, 'duplicate']; }
                throw $e;
            }
            $mark = fn(string $res) => \DB::run('UPDATE crypto_deposits SET result=? WHERE id=?', [$res, $depId]);
            if (!$row) { $mark('unknown_address'); $pdo->commit(); return [200, 'unknown_address']; }
            if ($type !== 'token' || $asset !== $row['token_contract']) {
                $mark('asset_mismatch'); $pdo->commit();
                notifyAdmin('Crypto: wrong token received', "Address {$addr} for order id {$row['order_id']} received {$amount} of " . ($asset ?: 'the native coin') . " (tx {$tx}), not {$row['symbol']}. Return it by hand.");
                return [200, 'asset_mismatch'];
            }
            $order = \DB::fetch('SELECT * FROM orders WHERE id=?', [(int)$row['order_id']]);
            if ($row['status'] === 'paid' || ($order['payment_status'] ?? '') === 'paid') {
                $mark('duplicate_payment'); $pdo->commit();
                notifyAdmin('Crypto: extra payment', "Order id {$row['order_id']} was already paid, and {$amount} {$row['symbol']} more arrived (tx {$tx}). Return it by hand.");
                return [200, 'duplicate_payment'];
            }
            $received = round((float)$row['amount_received'] + $amount, 6);
            $late = strtotime((string)$row['expires_at']) + self::LATE_GRACE_MINUTES * 60 < time();
            $status = $late ? 'late_review' : ($received + 1e-9 >= (float)$row['amount_expected'] ? 'paid' : 'partial');
            \DB::run('UPDATE crypto_payments SET amount_received=?, status=?, tx_hash=? WHERE id=?', [$received, $status, mb_substr($tx, 0, 120), (int)$row['id']]);
            $mark($status === 'paid' ? 'counted' : $status);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        if ($status === 'late_review') {
            notifyAdmin('Crypto: late payment', "Order id {$row['order_id']}: {$received} {$row['symbol']} arrived after the price quote expired (tx {$tx}). Check the rate and accept or return it in Admin → Crypto.");
            return [200, 'late_review'];
        }
        if ($status === 'partial') return [200, 'partial'];
        $res = PaymentVerifyService::settle($order, 'forgelayer', 'FL-' . $tx);
        if (empty($res['ok'])) {
            \DB::run("UPDATE crypto_payments SET status='late_review' WHERE id=?", [(int)$row['id']]);
            notifyAdmin('Crypto: payment needs staff', "Order id {$row['order_id']}: {$received} {$row['symbol']} arrived but the order could not be marked paid (" . ($res['message'] ?? '') . '). Return it or settle by hand.');
            return [200, 'late_review'];
        }
        if ($received - (float)$row['amount_expected'] >= 1) {
            notifyAdmin('Crypto: overpaid', "Order id {$row['order_id']} was overpaid: {$received} {$row['symbol']} for {$row['amount_expected']}. Return the difference by hand.");
        }
        return [200, 'paid'];
    }

    /** Staff accept a late payment (order is settled) or mark it as returned. */
    public static function staffResolve(int $id, string $action, int $adminId): string
    {
        $row = \DB::fetch('SELECT * FROM crypto_payments WHERE id=?', [$id]);
        if (!$row || $row['status'] !== 'late_review') throw new \DomainException('Only payments waiting for staff can be resolved.');
        if ($action === 'returned') {
            \DB::run("UPDATE crypto_payments SET status='returned' WHERE id=?", [$id]);
            if (function_exists('audit')) audit('crypto.returned', 'crypto_payment', (string)$id, null, ['by' => $adminId]);
            return 'Marked as returned to the buyer.';
        }
        if ($action !== 'accept') throw new \DomainException('Unknown action.');
        if ((float)$row['amount_received'] + 1e-9 < (float)$row['amount_expected']) throw new \DomainException('Less than the quoted amount arrived.');
        $order = \DB::fetch('SELECT * FROM orders WHERE id=?', [(int)$row['order_id']]);
        $res = PaymentVerifyService::settle($order, 'forgelayer', 'FL-' . $row['tx_hash'], $adminId);
        if (empty($res['ok'])) throw new \DomainException((string)($res['message'] ?? 'Could not settle the order.'));
        \DB::run("UPDATE crypto_payments SET status='paid' WHERE id=?", [$id]);
        if (function_exists('audit')) audit('crypto.accepted', 'crypto_payment', (string)$id, null, ['by' => $adminId]);
        return 'Order marked paid.';
    }

    /** Latest crypto payments for Admin → Crypto. */
    public static function ledger(int $limit = 100): array
    {
        return \DB::fetchAll('SELECT c.*, o.order_ref, o.payment_status, (SELECT COUNT(*) FROM crypto_deposits d WHERE d.crypto_payment_id=c.id) deposits
            FROM crypto_payments c JOIN orders o ON o.id=c.order_id ORDER BY c.id DESC LIMIT ' . max(1, min(500, $limit)));
    }

    public static function validAddress(string $chain, string $a): bool
    {
        return match ($chain) {
            'ethereum', 'bsc' => (bool)preg_match('/^0x[a-fA-F0-9]{40}$/', $a),
            'tron' => (bool)preg_match('/^T[1-9A-HJ-NP-Za-km-z]{33}$/', $a),
            default => false,
        };
    }

    /** 0x addresses are case-insensitive: store lowercase. Tron addresses are case-sensitive: keep as is. */
    private static function norm(string $a): string
    {
        $a = trim($a);
        return strncasecmp($a, '0x', 2) === 0 ? strtolower($a) : $a;
    }

    /** @return array{0:int,1:?array} */
    private static function call(string $method, string $path, ?array $body): array
    {
        $url = self::API . $path;
        if (is_callable(self::$http)) return (self::$http)($method, $url, $body);
        if (PaymentGatewayService::fake()) return self::fakeHttp($method, $url);
        $ch = curl_init($url);
        $h = ['Authorization: Bearer ' . trim((string)getenv('FORGELAYER_API_KEY')), 'Accept: application/json'];
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8];
        if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = json_encode($body); $h[] = 'Content-Type: application/json'; }
        $opt[CURLOPT_HTTPHEADER] = $h; curl_setopt_array($ch, $opt);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode((string)$res, true) ?: null];
    }

    /** Local fake mode (PAYMENTS_FAKE_GATEWAY=1): made-up addresses that receive nothing. */
    private static function fakeHttp(string $method, string $url): array
    {
        if (str_contains($url, '/tokens?chain=ethereum')) return [200, ['success' => true, 'data' => ['tokens' => [
            ['symbol' => 'USDT', 'contractAddress' => '0xdac17f958d2ee523a2206206994597c13d831ec7', 'decimals' => 6],
            ['symbol' => 'USDC', 'contractAddress' => '0xa0b86991c6218b36c1d19d4a2e9eb0ce3606eb48', 'decimals' => 6]]]]];
        if (str_contains($url, '/tokens?chain=tron')) return [200, ['success' => true, 'data' => ['tokens' => [
            ['symbol' => 'USDT', 'contractAddress' => 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t', 'decimals' => 6]]]]];
        if (str_ends_with($url, '/addresses')) return [201, ['success' => true, 'data' => ['id' => 'fake_' . bin2hex(random_bytes(4)), 'address' => '0x' . bin2hex(random_bytes(20))]]];
        return [404, null];
    }
}
