<?php
// Shared admin header bar (every admin page). $adminTopMinimal = true for sign-in pages (brand only).
$__u = function_exists('auth') ? auth() : null;
?>
<header class="admin-top" role="banner">
  <a class="brand" href="/admin/"><img src="/assets/images/logo-80.webp" srcset="/assets/images/logo-80.webp 1x, /assets/images/logo-160.webp 2x" alt="" width="36" height="32"> IQP Farms Limited <small>Admin</small></a>
  <?php if (empty($adminTopMinimal) && $__u): ?>
    <a href="/admin/">Dashboard</a>
    <?php if (\IqpBox\Security\StaffAccess::canSection($__u, 'world')): ?><a href="/admin/world.php">Farm World</a><?php endif; ?>
    <?php if (\IqpBox\Security\StaffAccess::canSection($__u, 'riders')): ?><a href="/admin/riders.php">Riders</a><?php endif; ?>
    <a href="/" target="_blank" rel="noopener">View site</a>
    <form method="POST" action="/admin/logout.php"><input type="hidden" name="csrf_token" value="<?= h(csrfToken()) ?>"><button type="submit">Sign out</button></form>
  <?php else: ?>
    <a href="/">Back to the site</a>
  <?php endif; ?>
</header>
<script src="/assets/js/admin-fit.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/assets/js/admin-fit.js') ?>" defer></script>
<script src="/assets/js/admin-motion.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/assets/js/admin-motion.js') ?>" defer></script>
<script src="/assets/js/admin-ui.js?v=<?= @filemtime(dirname(__DIR__, 2) . '/assets/js/admin-ui.js') ?>" defer></script>
