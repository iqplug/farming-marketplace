<?php
// v13 A4: agents sell for farmers without smartphones. Staff approve agents; an agent registers a farmer with recorded
// consent, lists and dispatches for them; the money always goes to the farmer's own account.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\AgentService as AG;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$fresh = function () {
    $i = t_db_reset_fixture();
    \DB::run('DELETE af FROM agent_farmers af JOIN agents a ON a.id=af.agent_id WHERE a.user_id IN (?,?)', [$i['buyer'], $i['sellerB']]);
    \DB::run('DELETE FROM agents WHERE user_id IN (?,?)', [$i['buyer'], $i['sellerB']]);
    return $i;
};
$phone = fn() => '+23480' . random_int(10000000, 99999999);
return [
    'an agent must be approved before registering farmers; consent is required; a used phone is refused' => function () use ($fresh, $phone) {
        $i = $fresh(); $a = (int)$i['buyer'];
        $aid = AG::apply($a, 'Saki West, Oyo');
        v13_throws(fn() => AG::registerFarmer($a, ['name' => 'Musa Bello', 'phone' => $phone(), 'village' => 'Ogboro', 'lga' => 'Saki West', 'state' => 'Oyo', 'consent' => '1']), 'approved');
        AG::approve($aid, 1, 2.5);
        v13_throws(fn() => AG::registerFarmer($a, ['name' => 'Musa Bello', 'phone' => $phone(), 'village' => 'Ogboro', 'lga' => 'Saki West', 'state' => 'Oyo']), 'agree');
        $p = $phone();
        $fid = AG::registerFarmer($a, ['name' => 'Musa Bello', 'phone' => $p, 'village' => 'Ogboro', 'lga' => 'Saki West', 'state' => 'Oyo', 'consent' => '1']);
        $u = \DB::fetch('SELECT role, phone FROM users WHERE id=?', [$fid]); t_equal([$u['role'], $u['phone']], ['farmer', $p], 'farmer account');
        t_assert((bool)\DB::fetch('SELECT consent_at FROM agent_farmers WHERE farmer_id=?', [$fid])['consent_at'], 'consent recorded');
        v13_throws(fn() => AG::registerFarmer($a, ['name' => 'Other', 'phone' => $p, 'village' => 'X', 'lga' => 'Y', 'state' => 'Oyo', 'consent' => '1']), 'already');
        t_equal(count(AG::farmers($a)), 1, 'listed');
    },
    'only the farmer\'s own agent acts for them; bank account name must match the farmer' => function () use ($fresh, $phone, $env) {
        $i = $fresh(); $a = (int)$i['buyer'];
        AG::approve(AG::apply($a, 'Saki'), 1, 0);
        $fid = AG::registerFarmer($a, ['name' => 'Aisha Lawal', 'phone' => $phone(), 'village' => 'V', 'lga' => 'L', 'state' => 'Oyo', 'consent' => '1']);
        AG::approve(AG::apply((int)$i['sellerB'], 'Elsewhere'), 1, 0);
        v13_throws(fn() => AG::assertFarmer((int)$i['sellerB'], $fid), 'not one of your farmers');
        $off = ['PAYSTACK_SECRET_KEY' => null];
        v13_throws(fn() => $env($off, fn() => AG::saveFarmerBank($a, $fid, ['bank_code' => array_key_first(\IqpBox\Services\PayoutService::banks()), 'account_number' => '0123456789', 'account_name' => 'Agent Person'])), 'match');
        $env($off, fn() => AG::saveFarmerBank($a, $fid, ['bank_code' => array_key_first(\IqpBox\Services\PayoutService::banks()), 'account_number' => '0123456789', 'account_name' => 'LAWAL AISHA']));
        t_equal(\IqpBox\Services\PayoutService::account($fid)['account_name'] ?? '', 'LAWAL AISHA', 'saved on the farmer');
    },
    'commission report: the agreed percent of what escrow released to the agent\'s farmers' => function () use ($fresh, $phone) {
        $i = $fresh(); $a = (int)$i['buyer'];
        AG::approve(AG::apply($a, 'Saki'), 1, 5);
        $fid = AG::registerFarmer($a, ['name' => 'Ngozi Eze', 'phone' => $phone(), 'village' => 'V', 'lga' => 'L', 'state' => 'Enugu', 'consent' => '1']);
        ledgerEntry('RELEASE', 0, (int)$i['sellerB'], $fid, 100000, 'AG release ' . $fid);
        $c = AG::commission($a); t_equal($c['released'], 100000.0, 'released'); t_equal($c['commission'], 5000.0, '5%');
    },
];
