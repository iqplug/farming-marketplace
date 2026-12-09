<?php
use IqpBox\Services\AiAgentService as A;
// v14 Phase 3: the agent reads real data through tools, keeps the system prompt on the server, only proposes actions,
// and does them through the site's own services when the person confirms. The Anthropic API is replaced by a fake here.
function t_agent_user(string $role): array { $f = t_db_reset_fixture(); $id = $f[$role]; $u = \DB::fetch('SELECT id, name, role FROM users WHERE id=?', [$id]); return [$u, $f]; }
function t_agent_reset(): void { A::$http = null; \DB::run("DELETE FROM ai_usage WHERE who LIKE 'u:%' OR who LIKE 'v:%' OR who LIKE 'ip:%' OR who LIKE 'site:%'"); \DB::run("DELETE FROM app_settings WHERE setting_key LIKE 'ai_%'"); }
return [
    'a tool call runs on the server with real data and the answer cites its web sources' => function () {
        [$u, $f] = t_agent_user('buyer'); t_agent_reset();
        $seen = [];
        A::$http = function (array $req) use (&$seen) {
            $seen[] = $req;
            if (count($seen) === 1) {
                t_assert(str_contains($req['system'], 'IQP Farms assistant') && str_contains($req['system'], 'Bola Buyer'), 'server system prompt names the person');
                t_assert(in_array('web_search', array_column($req['tools'], 'name'), true), 'web search offered');
                t_assert(in_array('propose_action', array_column($req['tools'], 'name'), true), 'signed-in people can get action cards');
                return ['stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 100, 'output_tokens' => 20],
                        'content' => [['type' => 'tool_use', 'id' => 'tu1', 'name' => 'search_products', 'input' => ['query' => 'Test sellerA item']]]];
            }
            $res = json_decode($req['messages'][count($req['messages']) - 1]['content'][0]['content'], true);
            t_assert(count($res['products']) >= 1 && str_starts_with($res['products'][0]['name'], 'Test sellerA item'), 'tool result holds the real product');
            return ['stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 150, 'output_tokens' => 40, 'server_tool_use' => ['web_search_requests' => 1]],
                    'content' => [['type' => 'text', 'text' => 'Test sellerA item 0 is ₦650/kg.', 'citations' => [['type' => 'web_search_result_location', 'url' => 'https://example.org/cassava', 'title' => 'Cassava report']]]]];
        };
        try {
            $r = A::chat($u, 'abcdef0123456789', 'cheapest test item?', null, ['page' => 'home']);
            t_equal($r['reply'], 'Test sellerA item 0 is ₦650/kg.', 'final text returned');
            t_equal($r['sources'], [['Cassava report', 'https://example.org/cassava']], 'citations become sources');
            t_equal(count($seen), 2, 'two rounds');
            $use = \DB::fetch("SELECT requests, input_tokens, output_tokens, web_searches FROM ai_usage WHERE day=CURDATE() AND who=?", ['u:' . $u['id']]);
            t_equal(array_map('intval', array_values($use)), [1, 250, 60, 1], 'usage counted once per question');
            $conv = \DB::fetch('SELECT user_id, messages FROM ai_conversations WHERE id=?', [$r['conversation_id']]);
            t_equal(count(json_decode($conv['messages'], true)), 2, 'conversation saved as text');
        } finally { t_agent_reset(); }
    },
    'visitors get no action tool, no orders tool, and a daily limit' => function () {
        t_agent_reset();
        \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('ai_daily_visitor','1') ON DUPLICATE KEY UPDATE setting_value='1'");
        A::$http = function (array $req) {
            $names = array_column($req['tools'], 'name');
            t_assert(!in_array('propose_action', $names, true) && !in_array('my_orders', $names, true), 'no private tools for visitors');
            return ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Hello']]];
        };
        try {
            A::chat(null, '0123456789abcdef', 'hi', null);
            $msg = ''; try { A::chat(null, '0123456789abcdef', 'again', null); } catch (\DomainException $e) { $msg = $e->getMessage(); }
            t_assert(str_contains($msg, 'Sign in'), 'second question over the limit asks to sign in');
        } finally { t_agent_reset(); }
    },
    'an action is only a proposal until confirmed, then runs through the cart service' => function () {
        [$u, $f] = t_agent_user('buyer'); t_agent_reset();
        $pid = $f['products']['sellerA'][0];
        \DB::run('DELETE FROM cart WHERE user_id=?', [$u['id']]);
        $acts = []; $client = [];
        $r = A::runTool('propose_action', ['kind' => 'add_to_cart', 'params' => ['product_id' => $pid, 'qty' => 3]], $u, null, $acts, $client);
        t_assert(!empty($r['action_id']) && count($acts) === 1, 'card created');
        t_assert(str_contains($acts[0]['summary'], '₦1,950'), 'card shows the total');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM cart WHERE user_id=?', [$u['id']])['n'], 0, 'nothing in the cart before confirm');
        $other = \DB::fetch('SELECT id, name, role FROM users WHERE id=?', [$f['sellerB']]);
        $msg = ''; try { A::decide($other, (int)$r['action_id'], true); } catch (\DomainException $e) { $msg = $e->getMessage(); }
        t_assert(str_contains($msg, 'not found'), 'someone else cannot confirm it');
        $d = A::decide($u, (int)$r['action_id'], true);
        t_equal($d['status'], 'done', 'done after confirm');
        t_equal((int)\DB::fetch('SELECT qty q FROM cart WHERE user_id=? AND product_id=?', [$u['id'], $pid])['q'], 3, 'in the cart');
        $msg = ''; try { A::decide($u, (int)$r['action_id'], true); } catch (\DomainException $e) { $msg = $e->getMessage(); }
        t_assert(str_contains($msg, 'already done'), 'cannot run twice');
        \DB::run('DELETE FROM cart WHERE user_id=?', [$u['id']]);
    },
    'cancel does nothing; bad proposals are refused with a reason' => function () {
        [$u, $f] = t_agent_user('buyer'); $acts = []; $client = [];
        $r = A::runTool('propose_action', ['kind' => 'set_price_alert', 'params' => ['product_id' => $f['products']['sellerA'][1], 'target_price' => 1500]], $u, null, $acts, $client);
        t_equal(A::decide($u, (int)$r['action_id'], false)['status'], 'cancelled', 'cancelled');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM price_alerts WHERE user_id=? AND product_id=?', [$u['id'], $f['products']['sellerA'][1]])['n'], 0, 'no alert saved');
        t_assert(isset(A::runTool('propose_action', ['kind' => 'pay_now', 'params' => []], $u, null, $acts, $client)['error']), 'no payment action exists');
        t_assert(isset(A::runTool('propose_action', ['kind' => 'post_rfq', 'params' => ['title' => 'x', 'qty' => 1]], $u, null, $acts, $client)['error']), 'incomplete RFQ refused');
        t_assert(isset(A::runTool('propose_action', ['kind' => 'draft_listing', 'params' => ['name' => 'Yam']], $u, null, $acts, $client)['error']), 'buyers cannot list');
        t_assert(isset(A::runTool('propose_action', ['kind' => 'add_to_cart', 'params' => ['product_id' => 99999999, 'qty' => 1]], null, null, $acts, $client)['error']), 'visitor cannot propose');
    },
    'export rules and walk_to tools answer from the database' => function () {
        $acts = []; $client = [];
        $r = A::runTool('export_rules', ['destination' => 'Mali'], null, null, $acts, $client);
        t_assert(str_contains($r['destination'] ?? '', 'AES') || str_contains($r['destination'] ?? '', 'Sahel'), 'Mali maps to the AES rule');
        t_equal($r['checked_by_iqp_staff'], 'not yet', 'unchecked rules say so');
        $f = t_db_reset_fixture(); $s = \DB::fetch('SELECT id FROM world_stalls WHERE seller_id=?', [$f['sellerA']]);
        $w = A::runTool('walk_to', ['stall_id' => (int)$s['id'], 'label' => 'Amaka'], null, null, $acts, $client);
        t_assert(!empty($w['ok']) && $client[0]['stall_id'] === (int)$s['id'], 'walk_to goes back to the page, not done on the server');
        t_assert(isset(A::runTool('walk_to', ['stall_id' => 99999999], null, null, $acts, $client)['error']), 'unknown stall');
    },
    'a confirmed request for quotes is posted through RfqService with the same rules as the site' => function () {
        [$u] = t_agent_user('buyer'); $acts = []; $client = [];
        \DB::run("DELETE FROM rfqs WHERE buyer_id=? AND title LIKE 'Agent test%'", [$u['id']]);
        \IqpBox\Security\RateLimiter::clear('legacy', 'rfq_create_' . $u['id']);
        $r = A::runTool('propose_action', ['kind' => 'post_rfq', 'params' => ['title' => 'Agent test: 5 MT dried cassava chips', 'qty' => 5, 'unit' => 'MT', 'description' => 'Sun-dried chips, clean, bagged in 50 kg sacks.', 'delivery_state' => 'Oyo']], $u, null, $acts, $client);
        t_equal((int)\DB::fetch("SELECT COUNT(*) n FROM rfqs WHERE buyer_id=? AND title LIKE 'Agent test%'", [$u['id']])['n'], 0, 'not posted yet');
        A::decide($u, (int)$r['action_id'], true);
        $row = \DB::fetch("SELECT quantity, unit, status, delivery_state FROM rfqs WHERE buyer_id=? AND title LIKE 'Agent test%'", [$u['id']]);
        t_equal([(float)$row['quantity'], $row['unit'], $row['status'], $row['delivery_state']], [5.0, 'MT', 'open', 'Oyo'], 'posted as open RFQ');
        \DB::run("DELETE FROM rfqs WHERE buyer_id=? AND title LIKE 'Agent test%'", [$u['id']]);
    },
    'a visitor cannot get more questions by clearing cookies: the same address is capped (checkup F-03)' => function () {
        t_agent_reset();
        \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('ai_daily_visitor','1') ON DUPLICATE KEY UPDATE setting_value='1'");
        A::$http = fn(array $req) => ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Hi']]];
        try {
            foreach (['aaaaaaaaaaaaaaa1', 'aaaaaaaaaaaaaaa2', 'aaaaaaaaaaaaaaa3'] as $v) A::chat(null, $v, 'hi', null, [], null, 'ip:test-one');
            $msg = ''; try { A::chat(null, 'aaaaaaaaaaaaaaa4', 'hi', null, [], null, 'ip:test-one'); } catch (\DomainException $e) { $msg = $e->getMessage(); }
            t_assert(str_contains($msg, 'Sign in'), 'a fourth new cookie from the same address is refused (3 x the per-visitor limit)');
            A::chat(null, 'aaaaaaaaaaaaaaa5', 'hi', null, [], null, 'ip:test-two');   // another address still works
        } finally { t_agent_reset(); }
    },
    'visitor questions stop for the whole site at the daily total (checkup F-03)' => function () {
        t_agent_reset();
        \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('ai_daily_visitor_total','2') ON DUPLICATE KEY UPDATE setting_value='2'");
        A::$http = fn(array $req) => ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Hi']]];
        try {
            A::chat(null, 'bbbbbbbbbbbbbbb1', 'hi', null, [], null, 'ip:a'); A::chat(null, 'bbbbbbbbbbbbbbb2', 'hi', null, [], null, 'ip:b');
            $msg = ''; try { A::chat(null, 'bbbbbbbbbbbbbbb3', 'hi', null, [], null, 'ip:c'); } catch (\DomainException $e) { $msg = $e->getMessage(); }
            t_assert(str_contains($msg, 'Sign in'), 'third visitor question of the day is refused');
            [$u] = t_agent_user('buyer'); A::chat($u, 'bbbbbbbbbbbbbbb4', 'hi', null, [], null, 'ip:c');   // signed-in people are not affected
        } finally { t_agent_reset(); }
    },
];
