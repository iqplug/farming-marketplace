<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>500 — Internal Server Error | IQP Farms</title>
  <link rel="stylesheet" href="/assets/css/main.min.css?v=20260707"/>
</head>
<body class="error-page">
  <main class="error-page__box" role="main">
    <h1 class="error-page__code">500</h1>
    <p class="error-page__msg"><?= htmlspecialchars($errorMessage ?? 'An unexpected error occurred. Our team has been notified. Please try again later.', ENT_QUOTES, 'UTF-8') ?></p>
    <?php $isDev = $isDev ?? false; $exception = $exception ?? null; ?>
    <?php if ($isDev && $exception): ?>
      <details style="margin-top:1.5rem;padding:1rem;background:#f5f5f5;border-radius:4px;text-align:left;">
        <summary style="cursor:pointer;font-weight:bold;">Debug Details</summary>
        <pre style="margin-top:1rem;overflow:auto;font-size:0.85rem;white-space:pre-wrap;">
<?= htmlspecialchars($exception->getMessage() . "\n\n" . $exception->getTraceAsString(), ENT_QUOTES, 'UTF-8') ?>
        </pre>
      </details>
    <?php endif; ?>
    <p style="margin-top:1.5rem;"><a href="/">Return to marketplace</a></p>
  </main>
</body>
</html>
