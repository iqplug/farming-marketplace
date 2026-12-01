<?php
/** Flash messages — include after header, before main content. */
if (!function_exists('getFlash')) {
    return;
}
foreach (getFlash() as $flash):
    $type = in_array($flash['type'], ['success', 'error', 'info', 'warning'], true)
        ? $flash['type']
        : 'info';
?>
<div class="flash flash-<?= h($type) ?>" role="alert" aria-live="polite"><?= h($flash['msg']) ?></div>
<?php endforeach; ?>
