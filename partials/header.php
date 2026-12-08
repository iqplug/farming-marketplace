<?php
/** Shared header for legacy PHP pages */
if (!function_exists('h')) {
    require_once dirname(__DIR__) . '/config/helpers.php';
}
$currentUser = auth();
?>
<a href="#main" class="skip-link">Skip to content</a>
<header class="site-header" role="banner">
  <a href="/" class="site-header__brand">
    <img src="/assets/images/logo-80.webp" srcset="/assets/images/logo-80.webp 1x, /assets/images/logo-160.webp 2x" alt="" width="40" height="36" loading="lazy" decoding="async" style="border-radius:8px;object-fit:contain" onerror="this.style.display='none'"/>
    <span>IQP Farms Limited</span>
  </a>
  <nav class="site-header__nav" aria-label="Main navigation">
    <a href="/">Home</a>
    <a href="/index.html">Marketplace</a>
    <a href="/contact.php">Contact</a>
    <?php if ($currentUser): ?>
      <a href="/index.html" aria-current="page"><?= h($currentUser['name']) ?></a>
    <?php else: ?>
      <a href="/index.html">Sign In</a>
    <?php endif; ?>
  </nav>
</header>
