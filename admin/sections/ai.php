<?php
// Admin section: ai (included by admin/index.php; shares its variables)
      $aiEnabled = function_exists('isClaudeConfigured') && isClaudeConfigured();
      $aiHint = $aiEnabled ? 'Claude is configured and ready.' : 'Claude is not configured. Add ANTHROPIC_API_KEY to the .env file outside public_html and make sure the PHP cURL extension is on.';
    ?>
    <div class="page-title">🤖 AI Tools</div>
    <div class="card" style="margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div>
          <h2 style="color:#1B1D1A">AI Integration Status</h2>
          <p style="color:#0D4D2C;max-width:760px;">Use AI-powered marketplace copy, strategy, and advisory tools from the admin console.</p>
        </div>
        <span class="badge <?= $aiEnabled ? 'badge-green' : 'badge-red' ?>"><?= $aiEnabled ? 'Connected' : 'Not connected' ?></span>
      </div>
      <p style="margin-top:16px;color:#0D4D2C"><?= h($aiHint) ?></p>
      <p style="margin-top:8px;color:#5E655C;font-size:13px">AI endpoint: <?= h(CLAUDE_API_URL) ?></p>
      <a href="../admin/ai.php" class="btn btn-blue btn-sm" style="margin-top:14px;">Open AI Workspace</a>
    </div>

<?php
// v14 Phase 3: the IQP assistant (chat on every page and in Farm World).
$aiS = fn($k, $d = '') => \IqpBox\Services\AiAgentService::setting($k, $d);
$aiUsage = \IqpBox\Services\AiAgentService::usage(14);
$aiActs = \DB::fetchAll("SELECT a.id, a.kind, a.summary, a.status, a.result, a.created_at, u.name FROM ai_actions a JOIN users u ON u.id=a.user_id ORDER BY a.id DESC LIMIT 30");
?>
<div class="card" style="margin-bottom:20px" id="assistant">
  <h2 style="color:#1B1D1A">IQP assistant</h2>
  <p style="color:#0D4D2C;max-width:780px">The chat button on every page and the guide in Farm World. It reads products, checked prices, the harvest calendar, weather, export rules, haulage loads, deals and (for signed-in people) their own orders. It can search the web and shows its sources. It can only <b>propose</b> adding to cart, a price alert, a request for quotes or a listing for review; nothing happens until the person presses Confirm. It cannot pay, release escrow or move money.</p>
  <form method="POST" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:12px;margin-top:12px">
    <?= csrfField() ?><input type="hidden" name="act" value="ai_agent_save">
    <label>Model<input name="ai_model" class="admin-input" style="width:100%" value="<?= h($aiS('ai_model', 'claude-sonnet-4-6')) ?>"></label>
    <label>Questions a day (signed in)<input name="ai_daily_user" type="number" min="1" max="1000" class="admin-input" style="width:100%" value="<?= h($aiS('ai_daily_user', '40')) ?>"></label>
    <label>Questions a day (visitors, 0 = off)<input name="ai_daily_visitor" type="number" min="0" max="200" class="admin-input" style="width:100%" value="<?= h($aiS('ai_daily_visitor', '8')) ?>"></label>
    <label>Visitor questions a day from one address<input name="ai_daily_visitor_ip" type="number" min="0" max="2000" class="admin-input" style="width:100%" value="<?= h($aiS('ai_daily_visitor_ip', (string)(\IqpBox\Services\AiAgentService::dailyLimit(false) * 3))) ?>"></label>
    <label>Visitor questions a day, whole site<input name="ai_daily_visitor_total" type="number" min="0" max="100000" class="admin-input" style="width:100%" value="<?= h($aiS('ai_daily_visitor_total', '200')) ?>"></label>
    <label>Web search<select name="ai_web_search" class="admin-input" style="width:100%"><option value="1" <?= $aiS('ai_web_search', '1') === '1' ? 'selected' : '' ?>>On</option><option value="0" <?= $aiS('ai_web_search', '1') === '0' ? 'selected' : '' ?>>Off</option></select></label>
    <label>Price per million input tokens (USD)<input name="ai_price_in" class="admin-input" style="width:100%" value="<?= h($aiS('ai_price_in', '')) ?>" placeholder="from Anthropic's pricing page"></label>
    <label>Price per million output tokens (USD)<input name="ai_price_out" class="admin-input" style="width:100%" value="<?= h($aiS('ai_price_out', '')) ?>" placeholder="from Anthropic's pricing page"></label>
    <label>Price per 1,000 web searches (USD)<input name="ai_price_search" class="admin-input" style="width:100%" value="<?= h($aiS('ai_price_search', '')) ?>" placeholder="from Anthropic's pricing page"></label>
    <div style="align-self:end"><button class="btn btn-green">Save</button></div>
  </form>
  <p style="color:#5E655C;font-size:13px;margin-top:8px">Costs below are estimates from the prices you enter here; your Anthropic console shows the real bill. Conversations are deleted after 90 days. Visitors who clear their cookies are still counted by a coded form of their internet address (the address itself is not stored).</p>
</div>
<div class="card" style="margin-bottom:20px">
  <h3>Use, last 14 days</h3>
  <?php if (!$aiUsage): ?><p style="color:#5E655C">No questions yet.</p><?php else: ?>
  <table class="admin-table"><tr><th>Day</th><th>Questions</th><th>People</th><th>Input tokens</th><th>Output tokens</th><th>Web searches</th><th>Estimated cost</th></tr>
  <?php foreach ($aiUsage as $r): ?><tr><td><?= h($r['day']) ?></td><td><?= (int)$r['requests'] ?></td><td><?= (int)$r['people'] ?></td><td><?= number_format((int)$r['input_tokens']) ?></td><td><?= number_format((int)$r['output_tokens']) ?></td><td><?= (int)$r['web_searches'] ?></td><td><?= $r['cost_usd'] === null ? 'enter prices above' : '$' . number_format($r['cost_usd'], 2) ?></td></tr><?php endforeach; ?>
  </table><?php endif; ?>
</div>
<div class="card" style="margin-bottom:20px">
  <h3>Recent action cards</h3>
  <?php if (!$aiActs): ?><p style="color:#5E655C">None yet.</p><?php else: ?>
  <table class="admin-table"><tr><th>When</th><th>Who</th><th>Action</th><th>Card</th><th>Status</th><th>Result</th></tr>
  <?php foreach ($aiActs as $a): ?><tr><td><?= h($a['created_at']) ?></td><td><?= h($a['name']) ?></td><td><?= h(\IqpBox\Services\AiAgentService::KINDS[$a['kind']] ?? $a['kind']) ?></td><td><?= h($a['summary']) ?></td><td><?= h($a['status']) ?></td><td><?= h((string)$a['result']) ?></td></tr><?php endforeach; ?>
  </table><?php endif; ?>
</div>
<?php
