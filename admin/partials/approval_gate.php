<?php
// v15.11 Included by an admin page right after verifyCsrf() with $act set and $gatePage = 'index' or 'riders'.
// 1. The CEO's decision on a request (approve → the saved staff form is replayed here as the CEO; decline → back).
// 2. A staff member's money or risk action → saved as a request for the CEO, not carried out.
// 3. A staff member withdrawing their own request.
use IqpBox\Security\StaffAccess;
use IqpBox\Services\AdminApprovalService as Approvals;

$__me = auth() ?? [];
if ($gatePage === 'index' && empty($__replaying) && $act !== '' && !StaffAccess::canAct($__me, $act)) {
    flash('error', 'That is not part of your role. Ask the CEO.');
    redirect('/admin/?section=dashboard');
}
if ($act === 'approval_decide' || $act === 'approval_cancel') {
    try {
        if ($act === 'approval_cancel') {
            Approvals::cancel($__me, (int)($_POST['approval_id'] ?? 0));
            flash('success', 'Request withdrawn.');
            redirect('/admin/?section=approvals');
        }
        $__ok = ($_POST['decision'] ?? '') === 'approve';
        $__run = Approvals::decide($__me, (int)($_POST['approval_id'] ?? 0), $__ok, (string)($_POST['note'] ?? ''));
    } catch (\DomainException $e) { flash('error', $e->getMessage()); redirect('/admin/?section=approvals'); }
    if (!$__run) { flash('success', 'Declined. The staff member was told why.'); redirect('/admin/?section=approvals'); }
    if ($__run['page'] !== $gatePage) {   // the form belongs to another admin page: hand it over with a one-time token
        $_SESSION['approval_replay'] = $__run;
        redirect($__run['page'] === 'riders' ? '/admin/riders.php?replay=1' : '/admin/?replay=1');
    }
    $_POST = $__run['payload'];
    $act = (string)$__run['act'];
    flash('success', 'Approved. Carried out now:');
} elseif (StaffAccess::needsApproval($__me, $gatePage, $act, $_POST) && Approvals::ready()) {
    Approvals::request($__me, $gatePage, $act, $_POST);
    flash('success', 'Sent to the CEO for approval. You will get a notification when it is decided.');
    redirect('/admin/?section=approvals');
}
