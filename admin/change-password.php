<?php
/** admin/change-password.php — every user can change their own password. */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

$u = adm_require('view');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adm_check_csrf();
    $current = (string)($_POST['current'] ?? '');
    $new     = (string)($_POST['new'] ?? '');
    $again   = (string)($_POST['again'] ?? '');

    if (!password_verify($current, $u['password_hash'])) {
        $errors[] = 'Your current password is wrong.';
    }
    if (strlen($new) < 10 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
        $errors[] = 'The new password needs at least 10 characters, with letters and numbers.';
    }
    if ($new !== $again) {
        $errors[] = 'The two new passwords do not match.';
    }
    if ($new !== '' && $new === $current) {
        $errors[] = 'Choose a password different from the current one.';
    }
    if (!$errors) {
        $hash = reg_esc($conn, password_hash($new, PASSWORD_DEFAULT));
        $id   = (int)$u['id'];
        mysqli_query($conn, "UPDATE admin_users SET password_hash = '{$hash}', must_change_password = 0 WHERE id = {$id}");
        $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM admin_users WHERE id = {$id}"));
        adm_login_session($row);   // keep this session valid with the new password
        adm_log('change_password', null, 'Changed own password');
        adm_flash('success', 'Your password has been changed.');
        adm_redirect('index.php');
    }
}

adm_page_start('Change Password');
?>
<div class="max-w-md">
    <?php if ((int)$u['must_change_password'] === 1) { ?>
        <div class="mb-4 bg-amber-50 border border-amber-200 text-amber-900 text-sm rounded-xl px-4 py-3">Please set your own password before using the portal.</div>
    <?php } ?>
    <form method="post" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4">
        <?= adm_csrf_field() ?>
        <?php foreach ($errors as $e) { ?>
            <div class="bg-rose-50 border border-rose-200 text-rose-700 text-sm rounded-lg px-3 py-2"><?= adm_h($e) ?></div>
        <?php } ?>
        <div><label class="adm-label" for="current">Current password</label><input class="adm-input" type="password" id="current" name="current" required autocomplete="current-password"></div>
        <div><label class="adm-label" for="new">New password</label><input class="adm-input" type="password" id="new" name="new" required minlength="10" autocomplete="new-password">
            <p class="text-[11px] text-slate-500 mt-1">At least 10 characters, with letters and numbers.</p></div>
        <div><label class="adm-label" for="again">New password again</label><input class="adm-input" type="password" id="again" name="again" required minlength="10" autocomplete="new-password"></div>
        <button type="submit" class="adm-btn bg-slate-900 hover:bg-slate-800 text-white"><i data-lucide="save" class="w-4 h-4"></i>Save password</button>
    </form>
</div>
<?php adm_page_end();
