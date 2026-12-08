<?php

namespace IqpBox\Controllers\Api;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Services\PaymentGatewayService;

/** api/pay.php: start a payment (order, ad, wallet top-up), land back from the gateway, check status. */
final class PayController
{
    public function __construct(private PaymentGatewayService $pay = new PaymentGatewayService()) {}

    public function handle(string $action): void
    {
        try {
            match ($action) {
                'start'    => $this->start(),
                'return'   => $this->returned(),
                'status'   => $this->status(),
                'fake_pay' => $this->fakePay(),
                'momo_quote' => $this->momoQuote(),
                default    => JsonResponse::failure('Unknown action.', 400, [], ApiErrorCode::UNKNOWN_ACTION),
            };
        } catch (\InvalidArgumentException $e) {
            JsonResponse::validationFailure($e->getMessage());
        }
    }

    /** v12: what a mobile-money payment of this order will cost in the buyer's currency (same sum the payment page charges). */
    private function momoQuote(): void
    {
        $u = $this->user();
        $cur = strtoupper((string)($_GET['currency'] ?? ''));
        if (!isset(\IqpBox\Services\CurrencyService::momoCurrencies()[$cur])) throw new \InvalidArgumentException('Mobile money is not available for that currency.');
        $o = \DB::fetch('SELECT total FROM orders WHERE order_ref=? AND buyer_id=?', [(string)($_GET['order_ref'] ?? ''), (int)$u['id']]);
        $naira = $o ? (float)$o['total'] : (float)($_GET['amount'] ?? 0);
        if ($naira <= 0) throw new \InvalidArgumentException('Nothing to pay.');
        $r = \IqpBox\Services\CurrencyService::rates()[$cur];
        JsonResponse::success(['currency' => $cur, 'amount' => \IqpBox\Services\CurrencyService::momoCharge($naira, $cur), 'naira' => $naira, 'rate' => $r['rate'], 'rate_date' => $r['date']]);
    }

    private function user(): array
    {
        $u = auth();
        if (!$u) JsonResponse::failure('Please sign in.', 401, [], ApiErrorCode::AUTH_REQUIRED);
        return $u;
    }

    private function start(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') JsonResponse::failure('Method not allowed.', 405, [], ApiErrorCode::METHOD_NOT_ALLOWED);
        verifyCsrf();
        $u = $this->user();
        $purpose = (string)($_POST['purpose'] ?? '');
        $target = (int)($_POST['target_id'] ?? 0);
        if ($purpose === 'order' && $target <= 0 && !empty($_POST['order_ref'])) {
            $o = \DB::fetch('SELECT id FROM orders WHERE order_ref=? AND buyer_id=?', [(string)$_POST['order_ref'], (int)$u['id']]);
            $target = (int)($o['id'] ?? 0);
        }
        JsonResponse::success($this->pay->start($u, $purpose, $target, (string)($_POST['gateway'] ?? ''), (float)($_POST['amount'] ?? 0), (string)($_POST['return_to'] ?? ''), (string)($_POST['currency'] ?? 'NGN')));
    }

    /** The buyer's browser lands here from Paystack (?reference=) or Flutterwave (?tx_ref=&transaction_id=&status=). */
    private function returned(): void
    {
        $ref = (string)($_GET['reference'] ?? $_GET['trxref'] ?? $_GET['tx_ref'] ?? '');
        $ref = preg_match('/^[A-Z]{3}-[0-9A-F]{12}$/', $ref) ? $ref : '';
        $res = $ref !== '' ? $this->pay->confirm($ref, preg_replace('/\D/', '', (string)($_GET['transaction_id'] ?? '')), 'return') : ['ok' => false, 'status' => 'unknown', 'message' => 'Missing payment reference.'];
        $to = PaymentGatewayService::safeReturn((string)($res['intent']['return_to'] ?? '')) ?: '/orders';
        $sep = str_contains($to, '?') ? '&' : '?';
        $hash = ''; if (($p = strpos($to, '#')) !== false) { $hash = substr($to, $p); $to = substr($to, 0, $p); $sep = str_contains($to, '?') ? '&' : '?'; }
        header('Cache-Control: no-store');
        header('Location: ' . $to . $sep . 'pay=' . rawurlencode($res['status']) . '&pref=' . rawurlencode($ref) . $hash, true, 302);
        exit;
    }

    private function status(): void
    {
        $u = $this->user();
        $in = \DB::fetch('SELECT reference,gateway,purpose,target_id,amount,status,last_error,created_at,paid_at FROM payment_intents WHERE reference=? AND user_id=?', [(string)($_GET['ref'] ?? ''), (int)$u['id']]);
        if (!$in) JsonResponse::failure('Payment not found.', 404, [], ApiErrorCode::NOT_FOUND);
        if ($in['status'] === 'pending' && ($_GET['check'] ?? '') === '1') { $r = $this->pay->confirm($in['reference'], '', 'status'); $in['status'] = $r['status']; $in['message'] = $r['message']; }
        unset($in['last_error']);
        JsonResponse::success(['payment' => $in]);
    }

    /** Local testing only (PAYMENTS_FAKE_GATEWAY=1 and APP_ENV not production): a stand-in for the hosted payment page. */
    private function fakePay(): void
    {
        if (!PaymentGatewayService::fake()) JsonResponse::failure('Not found.', 404, [], ApiErrorCode::NOT_FOUND);
        $ref = (string)($_GET['ref'] ?? '');
        $in = \DB::fetch('SELECT * FROM payment_intents WHERE reference=?', [$ref]);
        if (!$in) JsonResponse::failure('Unknown reference.', 404, [], ApiErrorCode::NOT_FOUND);
        $meta = json_decode((string)$in['meta'], true) ?: []; $meta['fake_paid'] = true;
        \DB::run('UPDATE payment_intents SET meta=? WHERE id=?', [json_encode($meta), $in['id']]);
        header('Location: /api/pay.php?action=return&gw=' . $in['gateway'] . '&reference=' . rawurlencode($ref) . '&tx_ref=' . rawurlencode($ref), true, 302);
        exit;
    }
}
