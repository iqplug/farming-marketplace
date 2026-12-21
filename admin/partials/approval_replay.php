<?php
// v15.11 An approved request handed over from another admin page (see approval_gate.php): run it once, as the CEO.
if (($_GET['replay'] ?? '') === '1' && !empty($_SESSION['approval_replay']) && \IqpBox\Security\StaffAccess::isCeo(auth())
    && ($_SESSION['approval_replay']['page'] ?? '') === $gatePage) {
    $__run = $_SESSION['approval_replay']; unset($_SESSION['approval_replay']);
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = $__run['payload'];
    $_POST['act'] = (string)$__run['act'];
    $__replaying = true;
    flash('success', 'Approved. Carried out now:');
}
