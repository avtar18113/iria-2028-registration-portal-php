<?php
/**
 * admin/login.php — sign in to the admin portal.
 * 5 wrong passwords lock the account for 15 minutes.
 */
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/_layout.php';

if (adm_user()) {
    adm_redirect('index.php');
}

$next = (string)($_GET['next'] ?? $_POST['next'] ?? 'index.php');
if (!preg_match('/^[a-z0-9_-]+\.php(\?[^\s<>"]*)?$/i', $next)) {
    $next = 'index.php';   // only pages inside admin/
}

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    adm_check_csrf();
    $email    = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if (!reg_rate_limit('adm_login', 20, 900)) {
        $error = 'Too many login attempts. Please wait 15 minutes.';
    } else {
        $e   = reg_esc($conn, $email);
        $res = mysqli_query($conn, "SELECT * FROM admin_users WHERE LOWER(email) = '{$e}' LIMIT 1");
        $row = $res ? mysqli_fetch_assoc($res) : null;

        if ($row && !empty($row['locked_until']) && strtotime($row['locked_until']) > time()) {
            $mins  = (int)ceil((strtotime($row['locked_until']) - time()) / 60);
            $error = "This account is locked after too many wrong passwords. Try again in {$mins} minute(s).";
        } elseif ($row && (int)$row['is_active'] === 1 && password_verify($password, $row['password_hash'])) {
            $id = (int)$row['id'];
            $ip = reg_esc($conn, adm_ip());
            $rehash = password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)
                ? ", password_hash = '" . reg_esc($conn, password_hash($password, PASSWORD_DEFAULT)) . "'" : '';
            mysqli_query($conn, "UPDATE admin_users SET failed_attempts = 0, locked_until = NULL,
                                 last_login_at = NOW(), last_login_ip = '{$ip}'{$rehash} WHERE id = {$id}");
            $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM admin_users WHERE id = {$id}"));
            adm_login_session($row);
            adm_log('login', null, 'Logged in');
            adm_redirect((int)$row['must_change_password'] === 1 ? 'change-password.php' : $next);
        } else {
            if ($row) {
                $id    = (int)$row['id'];
                $fails = (int)$row['failed_attempts'] + 1;
                $lock  = $fails >= ADM_MAX_ATTEMPTS ? ', locked_until = NOW() + INTERVAL ' . ADM_LOCK_MINUTES . ' MINUTE, failed_attempts = 0' : ", failed_attempts = {$fails}";
                mysqli_query($conn, "UPDATE admin_users SET id = id{$lock} WHERE id = {$id}");
            }
            $error = ($row && (int)$row['is_active'] !== 1) ? 'This account is blocked. Please contact the administrator.' : 'Wrong email or password.';
        }
    }
}

adm_page_start('Admin Login');
?>
<div class="min-h-[80vh] flex items-center justify-center">
    <div class="w-full max-w-sm">
        <div class="text-center mb-6">
            <img src="<?= adm_h(defined('CONF_LOGO_URL') ? CONF_LOGO_URL : '') ?>" alt="" class="w-20 h-20 mx-auto rounded-full bg-white p-1 shadow" onerror="this.style.display='none'">
            <h1 class="font-display text-2xl font-bold text-slate-900 mt-3"><?= adm_h(CONF_NAME) ?></h1>
            <p class="text-sm text-slate-500">Registration Admin Portal</p>
        </div>
        <form method="post" class="bg-white rounded-2xl border border-slate-200 shadow-sm p-6 space-y-4" autocomplete="on">
            <?= adm_csrf_field() ?>
            <input type="hidden" name="next" value="<?= adm_h($next) ?>">
            <?php if ($error !== '') { ?>
                <div class="bg-rose-50 border border-rose-200 text-rose-700 text-sm rounded-lg px-3 py-2"><?= adm_h($error) ?></div>
            <?php } ?>
            <div>
                <label class="adm-label" for="email">Email</label>
                <input class="adm-input" type="email" id="email" name="email" value="<?= adm_h($email) ?>" required autofocus autocomplete="username">
            </div>
            <div>
                <label class="adm-label" for="password">Password</label>
                <input class="adm-input" type="password" id="password" name="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="adm-btn w-full justify-center bg-slate-900 hover:bg-slate-800 text-white py-2.5"><i data-lucide="log-in" class="w-4 h-4"></i>Sign in</button>
        </form>
    </div>
</div>
<?php adm_page_end();
