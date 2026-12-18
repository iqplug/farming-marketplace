<?php

namespace IqpBox\Services;

/**
 * Seller payouts (v12 Next phase).
 * - Balance: the seller's released escrow (RELEASE ledger entries) plus IQP Rider fees earned (v15.0), minus payouts
 *   that are requested, processing or paid.
 * - Account: a Nigerian bank account (10-digit NUBAN). With PAYSTACK_SECRET_KEY set, the account name is fetched from
 *   the bank (Paystack "resolve account"), so a seller cannot type someone else's name.
 * - Manual payouts (default): the seller asks, staff pay and mark it in Admin → Payouts.
 * - Automatic payouts: only when PAYOUTS_AUTO=1 and a Paystack key are set (Paystack must have enabled Transfers on the
 *   account). cron/payouts.php sends each opted-in seller's whole balance; Paystack's transfer webhook marks it paid or
 *   rejected (a rejected payout's money returns to the balance).
 */
final class PayoutService
{
    /** Paystack bank codes for common Nigerian banks, used when Paystack's live list is not available (no key). */
    public const BANKS = [
        '044' => 'Access Bank', '023' => 'Citibank Nigeria', '050' => 'Ecobank Nigeria', '070' => 'Fidelity Bank', '011' => 'First Bank of Nigeria',
        '214' => 'First City Monument Bank', '00103' => 'Globus Bank', '058' => 'Guaranty Trust Bank', '030' => 'Heritage Bank', '301' => 'Jaiz Bank',
        '082' => 'Keystone Bank', '50211' => 'Kuda Bank', '50515' => 'Moniepoint MFB', '999992' => 'OPay', '999991' => 'PalmPay',
        '076' => 'Polaris Bank', '101' => 'Providus Bank', '221' => 'Stanbic IBTC Bank', '068' => 'Standard Chartered Bank', '232' => 'Sterling Bank',
        '032' => 'Union Bank of Nigeria', '033' => 'United Bank For Africa', '215' => 'Unity Bank', '035' => 'Wema Bank', '057' => 'Zenith Bank',
    ];

    public static function autoEnabled(): bool
    {
        return getenv('PAYOUTS_AUTO') === '1' && PaymentGatewayService::secret('paystack') !== '';
    }

    public static function minimum(): float
    {
        return max(100.0, (float)(getenv('PAYOUT_MIN') ?: 1000));
    }

    /** v15.4: IQP commission taken from this seller so far (naira). */
    public static function commissionPaid(int $sellerId): float
    {
        return dbTableExists('wallet_ledger') ? (int)(\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE entry_type='COMMISSION' AND seller_id=?", [$sellerId])['k'] ?? 0) / 100 : 0.0;
    }

    /** Naira the seller can be paid now. */
    public static function balance(int $sellerId): float
    {
        $released = dbTableExists('wallet_ledger')
            ? (int)(\DB::fetch("SELECT COALESCE(SUM(CASE entry_type WHEN 'RELEASE' THEN amount_kobo WHEN 'COMMISSION' THEN -amount_kobo ELSE 0 END),0) k FROM wallet_ledger WHERE entry_type IN ('RELEASE','COMMISSION') AND seller_id=?", [$sellerId])['k'] ?? 0) : 0;   // v15.4: minus IQP's commission
        $out = (int)round((float)(\DB::fetch("SELECT COALESCE(SUM(amount),0) a FROM seller_payouts WHERE seller_id=? AND status IN ('requested','processing','paid')", [$sellerId])['a'] ?? 0) * 100);
        $released += RiderService::earnedKobo($sellerId);   // v15.0: IQP Rider fees earned (riders withdraw through the same flow)
        return max(0, $released - $out) / 100;
    }

    /** Banks to choose from: Paystack's live list when a key is set (cached a day), else the built-in list. */
    public static function banks(): array
    {
        if (PaymentGatewayService::secret('paystack') !== '') {
            $c = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='paystack_banks'");
            $cached = $c ? json_decode((string)$c['v'], true) : null;
            if (is_array($cached) && ($cached['at'] ?? 0) > time() - 86400 && !empty($cached['banks'])) return $cached['banks'];
            [$code, $j] = self::http('GET', 'https://api.paystack.co/bank?country=nigeria&perPage=100', null);
            if ($code === 200 && !empty($j['data'])) {
                $banks = [];
                foreach ($j['data'] as $b) if (!empty($b['code']) && !empty($b['name']) && ($b['active'] ?? true)) $banks[(string)$b['code']] = (string)$b['name'];
                asort($banks);
                \DB::run('INSERT INTO app_settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', ['paystack_banks', json_encode(['at' => time(), 'banks' => $banks])]);
                return $banks;
            }
        }
        $b = self::BANKS; asort($b); return $b;
    }

    public static function account(int $sellerId): ?array
    {
        return \DB::fetch('SELECT * FROM seller_payout_accounts WHERE seller_id=?', [$sellerId]) ?: null;
    }

    /** Save the seller's bank account. With a Paystack key the bank supplies the account name. */
    public static function saveAccount(int $sellerId, array $in): array
    {
        $num = preg_replace('/\D/', '', (string)($in['account_number'] ?? '')) ?? '';
        $bank = (string)($in['bank_code'] ?? '');
        $banks = self::banks();
        if (!isset($banks[$bank])) throw new \DomainException('Choose your bank from the list.');
        if (strlen($num) !== 10) throw new \DomainException('A Nigerian account number has 10 digits.');
        $name = trim((string)($in['account_name'] ?? '')); $verified = null; $recipient = null;
        if (PaymentGatewayService::secret('paystack') !== '') {
            [$code, $j] = self::http('GET', 'https://api.paystack.co/bank/resolve?account_number=' . $num . '&bank_code=' . rawurlencode($bank), null);
            if ($code !== 200 || empty($j['data']['account_name'])) throw new \DomainException('The bank could not find that account number. Check it and try again.');
            $name = (string)$j['data']['account_name']; $verified = date('Y-m-d H:i:s');
        } elseif (mb_strlen($name) < 3) {
            throw new \DomainException('Enter the name on the account exactly as the bank has it.');
        }
        $auto = !empty($in['auto_payout']);
        if (self::autoEnabled() && $verified) {
            [$code, $j] = self::http('POST', 'https://api.paystack.co/transferrecipient', ['type' => 'nuban', 'name' => $name, 'account_number' => $num, 'bank_code' => $bank, 'currency' => 'NGN']);
            if (!in_array($code, [200, 201], true) || empty($j['data']['recipient_code'])) throw new \DomainException('Paystack could not set up payments to this account. Try again later.');
            $recipient = (string)$j['data']['recipient_code'];
        }
        \DB::run('INSERT INTO seller_payout_accounts (seller_id, method, country, currency, bank_code, bank_name, account_number, account_name, recipient_code, auto_payout, verified_at)
                  VALUES (?, "bank", "NG", "NGN", ?, ?, ?, ?, ?, ?, ?)
                  ON DUPLICATE KEY UPDATE bank_code=VALUES(bank_code), bank_name=VALUES(bank_name), account_number=VALUES(account_number), account_name=VALUES(account_name),
                    recipient_code=VALUES(recipient_code), auto_payout=VALUES(auto_payout), verified_at=VALUES(verified_at)',
            [$sellerId, $bank, $banks[$bank], $num, mb_substr($name, 0, 160), $recipient, $auto ? 1 : 0, $verified]);
        if (function_exists('audit')) audit('payout_account.save', 'user', $sellerId, null, ['bank' => $banks[$bank], 'last4' => substr($num, -4), 'verified' => (bool)$verified]);
        return self::account($sellerId);
    }

    /** The seller asks to be paid. Returns the payout id. */
    public static function request(int $sellerId, float $amount, bool $auto = false): int
    {
        $a = self::account($sellerId);
        if (!$a) throw new \DomainException('Add your bank account first.');
        $amount = round($amount, 2);
        if ($amount < self::minimum()) throw new \DomainException('Payouts must be at least ₦' . number_format(self::minimum()) . '.');
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            \DB::fetch('SELECT id FROM users WHERE id=? FOR UPDATE', [$sellerId]);   // one request at a time per seller
            $bal = self::balance($sellerId);
            if ($amount > $bal + 0.001) throw new \DomainException('You can be paid at most ₦' . number_format($bal, 2) . ' now; you asked for more than that.');
            $ref = 'PO-' . strtoupper(bin2hex(random_bytes(6)));
            $id = (int)\DB::insert('INSERT INTO seller_payouts (seller_id, amount, bank_name, bank_code, account_name, account_number, status, reference, method, auto) VALUES (?,?,?,?,?,?,"requested",?,"bank",?)',
                [$sellerId, $amount, $a['bank_name'], $a['bank_code'], $a['account_name'], $a['account_number'], $ref, $auto ? 1 : 0]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        return $id;
    }

    public static function history(int $sellerId, int $limit = 20): array
    {
        return \DB::fetchAll('SELECT id, amount, status, reference, bank_name, RIGHT(account_number,4) last4, failure_reason, auto, created_at, processed_at
                              FROM seller_payouts WHERE seller_id=? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)), [$sellerId]);
    }

    /** Automatic run (cron/payouts.php): pay each opted-in seller's whole balance, and send any requested payouts. */
    public static function runAuto(): array
    {
        if (!self::autoEnabled()) return ['skipped' => 'off', 'sent' => 0, 'failed' => 0];
        $n = ['skipped' => '', 'sent' => 0, 'failed' => 0];
        foreach (\DB::fetchAll('SELECT seller_id FROM seller_payout_accounts WHERE auto_payout=1 AND recipient_code IS NOT NULL AND verified_at IS NOT NULL') as $a) {
            $bal = self::balance((int)$a['seller_id']);
            if ($bal >= self::minimum()) { try { self::request((int)$a['seller_id'], floor($bal * 100) / 100, true); } catch (\DomainException $e) { error_log('auto payout: ' . $e->getMessage()); } }
        }
        $due = \DB::fetchAll("SELECT p.*, a.recipient_code FROM seller_payouts p JOIN seller_payout_accounts a ON a.seller_id=p.seller_id
                              WHERE p.status='requested' AND a.recipient_code IS NOT NULL AND a.account_number=p.account_number ORDER BY p.id LIMIT 50");
        foreach ($due as $p) {
            // claim it first so two runs can never send the same payout twice
            if (\DB::run("UPDATE seller_payouts SET status='processing', processed_at=NOW() WHERE id=? AND status='requested'", [$p['id']]) !== 1) continue;
            [$code, $j] = self::http('POST', 'https://api.paystack.co/transfer', ['source' => 'balance', 'amount' => (int)round((float)$p['amount'] * 100),
                'recipient' => $p['recipient_code'], 'reference' => $p['reference'], 'reason' => 'IQP Farms payout ' . $p['reference']]);
            if (in_array($code, [200, 201], true) && !empty($j['status'])) {
                \DB::run('UPDATE seller_payouts SET transfer_code=? WHERE id=?', [mb_substr((string)($j['data']['transfer_code'] ?? ''), 0, 64) ?: null, $p['id']]);
                $n['sent']++;
            } else {
                $why = mb_substr((string)($j['message'] ?? ('HTTP ' . $code)), 0, 255);
                \DB::run("UPDATE seller_payouts SET status='rejected', failure_reason=? WHERE id=?", [$why, $p['id']]);
                $n['failed']++;
            }
        }
        return $n;
    }

    /** Paystack transfer.success / transfer.failed / transfer.reversed (from the signed webhook). */
    public static function onTransferEvent(string $event, array $d): string
    {
        $ref = (string)($d['reference'] ?? '');
        $p = $ref !== '' ? \DB::fetch('SELECT * FROM seller_payouts WHERE reference=?', [$ref]) : null;
        if (!$p) return 'unknown payout';
        if ($event === 'transfer.success') {
            $ok = \DB::run("UPDATE seller_payouts SET status='paid', processed_at=NOW() WHERE id=? AND status IN ('requested','processing')", [$p['id']]);
            if ($ok && function_exists('createNotification')) createNotification((int)$p['seller_id'], 'payout', 'Payout sent', '₦' . number_format((float)$p['amount'], 2) . ' was sent to your bank account.', '/dashboard#payouts');
            return $ok ? 'paid' : 'no change';
        }
        if ($event === 'transfer.failed' || $event === 'transfer.reversed') {
            $why = mb_substr((string)($d['reason'] ?? $d['message'] ?? ($event === 'transfer.reversed' ? 'Reversed by the bank' : 'Transfer failed')), 0, 255);
            $ok = \DB::run("UPDATE seller_payouts SET status='rejected', failure_reason=? WHERE id=? AND status IN ('requested','processing')", [$why, $p['id']]);
            if ($ok && function_exists('createNotification')) createNotification((int)$p['seller_id'], 'payout', 'Payout did not go through', 'The bank returned your payout (' . $why . '). The money is back in your balance.', '/dashboard#payouts');
            return $ok ? 'rejected' : 'no change';
        }
        return 'ignored';
    }

    /** Local testing only (PAYMENTS_FAKE_GATEWAY=1, never in production): a pretend Paystack for accounts and transfers. */
    private static function fakeHttp(string $method, string $url, ?array $json): array
    {
        if (str_contains($url, '/bank/resolve')) {
            preg_match('/account_number=(\d{10})/', $url, $m);
            return isset($m[1]) && $m[1] !== '0000000000' ? [200, ['status' => true, 'data' => ['account_name' => 'TEST ACCOUNT ' . substr($m[1], -4)]]] : [422, ['status' => false, 'message' => 'Could not resolve account name']];
        }
        if (str_contains($url, '/transferrecipient')) return [201, ['status' => true, 'data' => ['recipient_code' => 'RCP_FAKE' . substr((string)($json['account_number'] ?? ''), -4)]]];
        if (str_ends_with($url, '/transfer')) return [200, ['status' => true, 'data' => ['status' => 'pending', 'transfer_code' => 'TRF_FAKE' . substr((string)($json['reference'] ?? ''), -6)]]];
        return [404, null];                                              // bank list: use the built-in list
    }

    /** @return array{0:int,1:?array} */
    private static function http(string $method, string $url, ?array $json): array
    {
        $headers = ['Authorization: Bearer ' . PaymentGatewayService::secret('paystack')];
        if (is_callable(PaymentGatewayService::$http)) return (PaymentGatewayService::$http)($method, $url, $headers, $json);
        if (PaymentGatewayService::fake()) return self::fakeHttp($method, $url, $json);
        $ch = curl_init($url);
        $h = array_merge($headers, ['Accept: application/json']);
        $opt = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10];
        if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = json_encode($json); $h[] = 'Content-Type: application/json'; }
        $opt[CURLOPT_HTTPHEADER] = $h; curl_setopt_array($ch, $opt);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode((string)$res, true) ?: null];
    }
}
