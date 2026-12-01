<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>422 — Unprocessable Entity | IQP Farms</title>
  <link rel="stylesheet" href="/assets/css/main.min.css?v=20260707"/>
</head>
<body class="error-page">
  <main class="error-page__box" role="main">
    <h1 class="error-page__code">422</h1>
    <p class="error-page__msg"><?= htmlspecialchars($errorMessage ?? 'The submitted data contains errors. Please check the form below.', ENT_QUOTES, 'UTF-8') ?></p>
    <?php if (!empty($errors)): ?>
      <div class="error-list" style="margin-top:1.5rem;text-align:left;max-width:500px;margin-left:auto;margin-right:auto;">
        <ul style="list-style:none;padding:0;">
          <?php foreach ((array)$errors as $field => $error): ?>
            <li style="margin-bottom:0.5rem;padding:0.75rem;background:#fee;border-radius:4px;">
              <strong><?= htmlspecialchars($field, ENT_QUOTES, 'UTF-8') ?>:</strong>
              <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <p style="margin-top:1.5rem;"><a href="javascript:history.back()">Go Back</a></p>
  </main>
</body>
</html>
