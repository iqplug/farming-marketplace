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
