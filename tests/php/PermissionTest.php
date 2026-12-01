<?php
use IqpBox\Security\Permission;
$u = fn(int $id, string $role, string $status = 'active') => ['id' => $id, 'role' => $role, 'status' => $status];
return [
    'admin cannot promote a buyer to admin' => function () use ($u) {
        t_equal(Permission::canManageUser($u(1, 'admin'), $u(2, 'buyer'), 'admin'), false, 'promote');
        t_equal(Permission::canManageUser($u(1, 'admin'), $u(2, 'buyer'), 'farmer'), true, 'buyer->farmer');
    },
    'admin cannot suspend or change a superadmin or another admin' => function () use ($u) {
        t_equal(Permission::canManageUser($u(1, 'admin'), $u(2, 'superadmin')), false, 'superadmin target');
        t_equal(Permission::canManageUser($u(1, 'admin'), $u(3, 'admin')), false, 'admin target');
    },
    'nobody manages themselves' => function () use ($u) {
        t_equal(Permission::canManageUser($u(1, 'superadmin'), $u(1, 'superadmin'), 'buyer'), false, 'self');
    },
    'superadmin cannot demote the last active superadmin' => function () use ($u) {
        $f = t_db_reset_fixture();
        \DB::run("UPDATE users SET status='suspended' WHERE role='superadmin' AND id<>?", [$f['superadmin']]);
        $other = (int)\DB::insert("INSERT INTO users (name,email,password,role,status) VALUES ('Second Super', ?, 'x', 'superadmin', 'active')", ['t-super2-' . bin2hex(random_bytes(3)) . '@test.local']);
        // two active: may demote one
        t_equal(Permission::canManageUser($u($f['superadmin'], 'superadmin'), $u($other, 'superadmin'), 'admin'), true, 'two supers');
        \DB::run('UPDATE users SET status="suspended" WHERE id=?', [$f['superadmin']]);
        // acting super is suspended, other is the last active: cannot be demoted
        t_equal(Permission::canManageUser($u($f['superadmin'], 'superadmin'), $u($other, 'superadmin'), 'admin'), false, 'last super');
        \DB::run('DELETE FROM users WHERE id=?', [$other]);
        t_db_reset_fixture();
    },
    'can(): crm, settings, mark paid' => function () {
        $_SESSION['user'] = ['id' => 999999, 'role' => 'superadmin'];
        t_equal(Permission::roleOf(['role' => 'superadmin']), 'superadmin', 'roleOf');
        t_equal(Permission::canFor(['role' => 'admin'], 'crm.access'), true, 'admin crm');
        t_equal(Permission::canFor(['role' => 'superadmin'], 'crm.access'), true, 'super crm');
        t_equal(Permission::canFor(['role' => 'admin'], 'settings.edit'), false, 'admin settings');
        t_equal(Permission::canFor(['role' => 'admin'], 'payment.mark_paid'), false, 'admin mark paid');
        t_equal(Permission::canFor(['role' => 'superadmin'], 'payment.mark_paid'), true, 'super mark paid');
        unset($_SESSION['user']);
    },
    'auth() signs out a suspended user on the next request' => function () {
        $f = t_db_reset_fixture();
        $_SESSION['user'] = ['id' => $f['admin'], 'role' => 'admin', 'name' => 'x'];
        \DB::run('UPDATE users SET status="suspended" WHERE id=?', [$f['admin']]);
        authRefresh();
        t_equal(auth(), null, 'signed out');
        \DB::run('UPDATE users SET status="active" WHERE id=?', [$f['admin']]);
    },
    'auth() picks up a role change at once' => function () {
        $f = t_db_reset_fixture();
        $_SESSION['user'] = ['id' => $f['admin'], 'role' => 'admin', 'name' => 'x'];
        \DB::run('UPDATE users SET role="buyer" WHERE id=?', [$f['admin']]);
        authRefresh();
        t_equal(auth()['role'] ?? null, 'buyer', 'role');
        \DB::run('UPDATE users SET role="admin" WHERE id=?', [$f['admin']]);
        unset($_SESSION['user']); authRefresh();
    },
];
