<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1"/>
  <title>401 — Unauthorized | IQP Farms</title>
  <link rel="stylesheet" href="/assets/css/main.min.css?v=20260707"/>
</head>
<body class="error-page">
  <main class="error-page__box" role="main">
    <h1 class="error-page__code">401</h1>
    <p class="error-page__msg"><?= htmlspecialchars($errorMessage ?? 'Authentication required. Please sign in to continue.', ENT_QUOTES, 'UTF-8') ?></p>
    <p><a href="/admin/login.php">Sign In</a></p>
  </main>
</body>
</html>
