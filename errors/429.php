<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>429 — Too Many Requests | IQP Farms</title>
  <link rel="stylesheet" href="/assets/css/main.min.css?v=20260707"/>
</head>
<body class="error-page">
  <main class="error-page__box" role="main">
    <h1 class="error-page__code">429</h1>
    <p class="error-page__msg"><?= htmlspecialchars($errorMessage ?? 'Too many requests. Please try again in a few moments.', ENT_QUOTES, 'UTF-8') ?></p>
    <p><a href="/">Return to marketplace</a></p>
  </main>
</body>
</html>
