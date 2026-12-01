<?php
/**
 * check-registration-status.php — delegate looks up their registration
 * with the registered email + mobile number (both must match).
 */
require_once __DIR__ . '/db.php';

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email  = strtolower(trim((string)($_POST['email'] ?? '')));
    $mobile = preg_replace('/\D+/', '', (string)($_POST['mobile'] ?? ''));

    if (!reg_rate_limit('status_lookup', 10, 600)) {
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($mobile) < 7) {
        $error = 'Please enter your registered email and mobile number.';
    } else {
        $e = reg_esc($conn, $email);
        $m = reg_esc($conn, substr($mobile, -10));
        $res = mysqli_query($conn, "SELECT srn FROM registration
            WHERE del = 0 AND email = '{$e}' AND RIGHT(mobile, 10) = RIGHT('{$m}', 10)
            ORDER BY (p_status = 'success') DESC, srn DESC LIMIT 1");
        $r = $res ? mysqli_fetch_assoc($res) : null;
        if ($r) {
            session_regenerate_id(true);
            $_SESSION['status_srn'] = (int)$r['srn'];
            reg_redirect('view-registration-status.php');
        }
        $error = 'No registration found with this email and mobile number.';
    }
}

$pageTitle   = 'Check Registration Status';
$heroTitle   = 'Registration Status';
$heroCompact = true;
include __DIR__ . '/header.php';
?>
<main class="max-w-xl mx-auto px-4 sm:px-6 py-10">
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        <div class="px-6 py-5 border-b border-slate-100 bg-slate-50/60 flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i data-lucide="search-check" class="w-5 h-5"></i></div>
            <div>
                <h2 class="font-display text-lg font-bold text-slate-900">Check Registration Status</h2>
                <p class="text-xs text-slate-500">Use the email and mobile number you registered with.</p>
            </div>
        </div>
        <form method="POST" class="p-6 space-y-4" autocomplete="on">
            <?php if ($error !== '') { ?>
                <div class="flex items-start gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-sm text-rose-800">
                    <i data-lucide="alert-octagon" class="w-4 h-4 mt-0.5 shrink-0"></i><span><?= reg_h($error) ?></span>
                </div>
            <?php } ?>
            <div>
                <label for="email" class="field-label">Registered Email <span class="req">*</span></label>
                <div class="relative">
                    <i data-lucide="mail" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                    <input type="email" name="email" id="email" class="field pl-10" value="<?= reg_h($email) ?>" placeholder="doctor@hospital.org" required>
                </div>
            </div>
            <div>
                <label for="mobile" class="field-label">Registered Mobile <span class="req">*</span></label>
                <div class="relative">
                    <i data-lucide="phone" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2"></i>
                    <input type="tel" name="mobile" id="mobile" class="field pl-10" maxlength="16" placeholder="Mobile number (last 10 digits are enough)" required>
                </div>
            </div>
            <button type="submit" class="w-full py-3 rounded-xl bg-gradient-to-r from-emerald-700 to-emerald-600 hover:from-emerald-800 text-white font-display font-bold flex items-center justify-center gap-2">
                <i data-lucide="arrow-right-circle" class="w-5 h-5"></i> View My Registration
            </button>
            <p class="text-center text-xs text-slate-500">Not registered yet?
                <a href="index.php" class="font-semibold text-emerald-700">Indian form</a> •
                <a href="international.php" class="font-semibold text-emerald-700">International form</a>
            </p>
        </form>
    </div>
</main>
<?php include __DIR__ . '/footer.php'; ?>
