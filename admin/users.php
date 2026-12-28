<?php
/** admin/users.php — Admin creates Admin / Manager accounts, blocks them, resets passwords. */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$me = adm_require('users');

$strong = function (string $p): bool { return strlen($p) >= 10 && preg_match('/[A-Za-z]/', $p) && preg_match('/\d/', $p); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adm_check_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id     = (int)($_POST['id'] ?? 0);

    if ($action === 'create') {
        $name  = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 100));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $role  = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'manager';
        $pass  = (string)($_POST['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            adm_flash('danger', 'Enter a name and a valid email.');
        } elseif (!$strong($pass)) {
            adm_flash('danger', 'The password needs at least 10 characters, with letters and numbers.');
        } else {
            $e = reg_esc($conn, $email);
            if (mysqli_num_rows(mysqli_query($conn, "SELECT id FROM admin_users WHERE LOWER(email) = '{$e}'")) > 0) {
                adm_flash('danger', 'A user with this email already exists.');
            } else {
                $h = reg_esc($conn, password_hash($pass, PASSWORD_DEFAULT));
                $n = reg_esc($conn, $name);
                $by = (int)$me['id'];
                mysqli_query($conn, "INSERT INTO admin_users (name, email, password_hash, role, must_change_password, created_by)
                                     VALUES ('{$n}', '{$e}', '{$h}', '{$role}', 1, {$by})");
                adm_log('user_create', null, "Created {$role} {$email}");
                adm_flash('success', "User {$email} created as {$role}. They must set their own password at first login.");
            }
        }
        adm_redirect('users.php');
    }

    $target = $id > 0 ? mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM admin_users WHERE id = {$id}")) : null;
    if (!$target) {
        adm_flash('danger', 'User not found.');
        adm_redirect('users.php');
    }
    $isMe = (int)$target['id'] === (int)$me['id'];
    $activeAdmins = (int)mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) AS n FROM admin_users WHERE role = 'admin' AND is_active = 1"))['n'];
    $lastAdmin = $target['role'] === 'admin' && (int)$target['is_active'] === 1 && $activeAdmins <= 1;

    if ($action === 'toggle') {
        if ($isMe) {
            adm_flash('danger', 'You cannot block yourself.');
        } elseif ($lastAdmin) {
            adm_flash('danger', 'This is the last active admin. Make another admin first.');
        } else {
            $new = (int)$target['is_active'] === 1 ? 0 : 1;
            mysqli_query($conn, "UPDATE admin_users SET is_active = {$new}, failed_attempts = 0, locked_until = NULL WHERE id = {$id}");
            adm_log($new ? 'user_unblock' : 'user_block', null, ($new ? 'Unblocked ' : 'Blocked ') . $target['email']);
            adm_flash('success', $target['email'] . ($new ? ' can log in again.' : ' is blocked.'));
        }
    } elseif ($action === 'role') {
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'manager';
        if ($isMe) {
            adm_flash('danger', 'You cannot change your own role.');
        } elseif ($lastAdmin && $role !== 'admin') {
            adm_flash('danger', 'This is the last active admin.');
        } else {
            mysqli_query($conn, "UPDATE admin_users SET role = '{$role}' WHERE id = {$id}");
            adm_log('user_role', null, "Role of {$target['email']}: {$target['role']} → {$role}");
            adm_flash('success', "{$target['email']} is now {$role}.");
        }
    } elseif ($action === 'reset') {
        $pass = (string)($_POST['password'] ?? '');
        if (!$strong($pass)) {
            adm_flash('danger', 'The password needs at least 10 characters, with letters and numbers.');
        } else {
            $h = reg_esc($conn, password_hash($pass, PASSWORD_DEFAULT));
            mysqli_query($conn, "UPDATE admin_users SET password_hash = '{$h}', must_change_password = 1, failed_attempts = 0, locked_until = NULL WHERE id = {$id}");
            adm_log('user_reset_password', null, 'Reset password of ' . $target['email']);
            adm_flash('success', 'Password reset for ' . $target['email'] . '. They must change it at next login.' . ($isMe ? ' Please log in again.' : ''));
        }
    }
    adm_redirect('users.php');
}

$users = adm_all('SELECT * FROM admin_users ORDER BY role, name');
adm_page_start('Admin Users', 'users');
?>
<div class="grid xl:grid-cols-3 gap-5 items-start">
    <section class="xl:col-span-2 bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
        <table class="adm-table w-full">
            <thead><tr><th>User</th><th>Role</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u) {
                $locked = !empty($u['locked_until']) && strtotime($u['locked_until']) > time(); ?>
                <tr>
                    <td><div class="font-semibold"><?= adm_h($u['name']) ?><?= (int)$u['id'] === (int)$me['id'] ? ' <span class="text-[10px] text-slate-400">(you)</span>' : '' ?></div><div class="text-xs text-slate-500"><?= adm_h($u['email']) ?></div></td>
                    <td>
                        <form method="post" class="flex gap-1"><?= adm_csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <select name="role" class="adm-input !py-1 !text-xs" onchange="this.form.submit()" <?= (int)$u['id'] === (int)$me['id'] ? 'disabled' : '' ?>>
                                <option value="manager"<?= $u['role'] === 'manager' ? ' selected' : '' ?>>Manager</option>
                                <option value="admin"<?= $u['role'] === 'admin' ? ' selected' : '' ?>>Admin</option>
                            </select></form>
                    </td>
                    <td class="text-xs"><?= (int)$u['is_active'] === 1 ? '<span class="text-emerald-700 font-semibold">Active</span>' : '<span class="text-rose-600 font-semibold">Blocked</span>' ?>
                        <?= $locked ? '<div class="text-amber-700">Locked (wrong passwords)</div>' : '' ?><?= (int)$u['must_change_password'] === 1 ? '<div class="text-slate-500">Must set password</div>' : '' ?></td>
                    <td class="text-xs text-slate-500 whitespace-nowrap"><?= $u['last_login_at'] ? adm_h(date('d M Y, H:i', strtotime($u['last_login_at']))) . '<div>' . adm_h($u['last_login_ip']) . '</div>' : 'Never' ?></td>
                    <td class="whitespace-nowrap">
                        <?php if ((int)$u['id'] !== (int)$me['id']) { ?>
                        <form method="post" class="inline" data-confirm="<?= (int)$u['is_active'] === 1 ? 'Block' : 'Unblock' ?> <?= adm_h($u['email']) ?>?"><?= adm_csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                            <button class="text-xs font-semibold <?= (int)$u['is_active'] === 1 ? 'text-rose-600' : 'text-emerald-700' ?> hover:underline"><?= (int)$u['is_active'] === 1 ? 'Block' : 'Unblock' ?></button></form>
                        <?php } ?>
                        <details class="inline-block ml-2 align-top"><summary class="text-xs font-semibold text-slate-600 cursor-pointer hover:underline">Reset password</summary>
                            <form method="post" class="mt-2 flex gap-1"><?= adm_csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                <input type="text" name="password" class="adm-input !py-1 !text-xs" placeholder="Temporary password" minlength="10" required autocomplete="off">
                                <button class="adm-btn !py-1 !px-2 bg-slate-900 text-white !text-xs">Set</button></form></details>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
        </div>
    </section>

    <section class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
        <h2 class="font-display font-bold text-slate-900">Add User</h2>
        <form method="post" class="mt-3 space-y-3"><?= adm_csrf_field() ?><input type="hidden" name="action" value="create">
            <div><label class="adm-label">Name</label><input name="name" class="adm-input" required maxlength="100"></div>
            <div><label class="adm-label">Email</label><input type="email" name="email" class="adm-input" required></div>
            <div><label class="adm-label">Role</label><select name="role" class="adm-input"><option value="manager">Manager — view, export, resend email</option><option value="admin">Admin — everything</option></select></div>
            <div><label class="adm-label">Temporary password</label><input type="text" name="password" class="adm-input" required minlength="10" autocomplete="off">
                <p class="text-[11px] text-slate-500 mt-1">At least 10 characters, letters and numbers. They set their own at first login.</p></div>
            <button class="adm-btn bg-slate-900 hover:bg-slate-800 text-white"><i data-lucide="user-plus" class="w-4 h-4"></i>Create user</button>
        </form>
    </section>
</div>
<?php adm_page_end();
