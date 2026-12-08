<?php
// WhatsApp order updates (v12 Next): off without keys, only to users who opted in, logged, never throws.
use IqpBox\Services\WhatsAppService as WA;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$on = ['WHATSAPP_TOKEN' => 'test-token', 'WHATSAPP_PHONE_ID' => '1234567890'];
$buyer = function () { $id = t_db_reset_fixture()['buyer']; \DB::run("UPDATE users SET phone='+2348031234567', whatsapp_opt_in=0 WHERE id=?", [$id]); return $id; };
return [
    'nothing is sent while WhatsApp is not set up' => function () use ($env, $buyer) {
        $id = $buyer(); \DB::run('UPDATE users SET whatsapp_opt_in=1 WHERE id=?', [$id]); $called = false;
        WA::$http = function () use (&$called) { $called = true; return [200, ['messages' => [['id' => 'x']]]]; };
        try { t_equal($env(['WHATSAPP_TOKEN' => null, 'WHATSAPP_PHONE_ID' => null], fn() => WA::orderUpdate($id, 'ORD-1', 'Paid')), 'skipped', 'off'); }
        finally { WA::$http = null; }
        t_assert(!$called, 'no request made');
    },
    'only users who switched updates on get them, as the approved template' => function () use ($env, $on, $buyer) {
        $id = $buyer(); $sent = null;
        WA::$http = function ($url, $p) use (&$sent) { $sent = [$url, $p]; return [200, ['messages' => [['id' => 'wamid.1']]]]; };
        try {
            t_equal($env($on, fn() => WA::orderUpdate($id, 'ORD-1', 'Paid')), 'skipped', 'not opted in');
            WA::setOptIn($id, true);
            t_equal($env($on, fn() => WA::orderUpdate($id, 'ORD-1', 'Paid')), 'sent', 'sent');
        } finally { WA::$http = null; }
        t_equal($sent[1]['to'], '2348031234567', 'number without +'); t_equal($sent[1]['template']['name'], 'order_update', 'template');
        t_equal(array_column($sent[1]['template']['components'][0]['parameters'], 'text'), ['ORD-1', 'Paid'], 'variables');
        t_assert(str_contains($sent[0], '/1234567890/messages'), 'phone id in url');
        $log = \DB::fetch('SELECT to_phone, status FROM whatsapp_log ORDER BY id DESC LIMIT 1');
        t_equal([$log['to_phone'], $log['status']], ['***4567', 'sent'], 'logged, number masked');
    },
    'a WhatsApp failure is logged and does not throw' => function () use ($env, $on, $buyer) {
        $id = $buyer(); WA::setOptIn($id, true);
        WA::$http = function () { throw new \RuntimeException('network down'); };
        try { t_equal($env($on, fn() => WA::orderUpdate($id, 'ORD-2', 'Shipped')), 'failed', 'failed'); } finally { WA::$http = null; }
        WA::$http = fn() => [400, ['error' => ['message' => 'Template not approved']]];
        try { t_equal($env($on, fn() => WA::orderUpdate($id, 'ORD-2', 'Shipped')), 'failed', 'api error'); } finally { WA::$http = null; }
        t_equal(\DB::fetch('SELECT error FROM whatsapp_log ORDER BY id DESC LIMIT 1')['error'], 'Template not approved', 'reason kept');
    },
    'you cannot switch updates on without a phone number' => function () use ($buyer) {
        $id = $buyer(); \DB::run("UPDATE users SET phone=NULL WHERE id=?", [$id]);
        $threw = false; try { WA::setOptIn($id, true); } catch (\DomainException $e) { $threw = true; } t_assert($threw, 'refused');
        \DB::run("UPDATE users SET whatsapp_opt_in=0 WHERE id=?", [$id]);
    },
];
