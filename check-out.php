<?php
/**
 * check-out.php (root folder) — registration summary + Pay Now / Final Submit.
 * Reached from controler/registration-ccreg.php after a successful save.
 */
ob_start();
require_once __DIR__ . '/db.php';

$email = (string)($_SESSION['email'] ?? '');
if ($email === '') {
    header('Location: index.php');
    exit;
}
$emailEsc = reg_esc($conn, $email);
$srn      = (int)($_SESSION['srn'] ?? 0);
$where    = $srn > 0 ? "srn = {$srn} AND email = '{$emailEsc}'" : "email = '{$emailEsc}'";

$res = mysqli_query($conn, "SELECT * FROM registration WHERE del = 0 AND {$where} ORDER BY srn DESC LIMIT 1");
$row = $res ? mysqli_fetch_assoc($res) : null;
if (!$row) {
    header('Location: index.php');
    exit;
}

$isInternational = ($row['regTyp'] ?? '') === 'International' || ($row['currency'] ?? '') === 'USD';
$formPage   = $isInternational ? 'international.php' : 'index.php';
$gtotal     = (int)$row['gtotal'];
$paid       = strtolower((string)$row['p_status']) === 'success';
$isEmeritus = ($row['member_type'] ?? '') === 'EM'
           && $row['regCat'] === $REG_CATEGORIES['india']['emeritus']['label'];

if (!$paid && $gtotal <= 0 && !$isEmeritus) {
    $_SESSION['error'] = 'Your registration fee could not be calculated. Please submit the form again.';
    header('Location: ' . $formPage);
    exit;
}

if ($paid) {
    $_SESSION['status_srn'] = (int)$row['srn'];
    reg_redirect('view-registration-status.php');
}

$flash    = reg_take_flash();
$fullname = trim($row['fname'] . ' ' . $row['lname']);
$_SESSION['fullname'] = $fullname;
$_SESSION['email']    = $row['email'];
$_SESSION['gtotal']   = $gtotal;
$_SESSION['price']    = $gtotal;     // INR amount used by create_order.php
$_SESSION['mobile']   = $row['mobile'];
$_SESSION['srn']      = (int)$row['srn'];

$pageTitle   = 'Registration Summary';
$heroTitle   = 'Review & Pay';
$heroCompact = true;
include __DIR__ . '/header.php';
?>
<main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
    <?php include __DIR__ . '/partials/flash.php'; ?>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-amber-600">Step 3 of 3 • Payment</p>
            <h2 class="font-display text-2xl font-extrabold text-slate-900">Review your registration</h2>
            <p class="text-sm text-slate-500">Check the details below, then complete the payment to confirm your seat.</p>
        </div>
        <span class="inline-flex items-center gap-1.5 self-start text-xs font-bold px-3 py-1.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200">
            <i data-lucide="clock" class="w-3.5 h-3.5"></i> Payment pending
        </span>
    </div>

    <?php include __DIR__ . '/partials/registration_summary.php'; ?>

    <div class="rounded-xl bg-sky-50 border border-sky-200 px-4 py-3 text-xs text-sky-900 flex items-start gap-2">
        <i data-lucide="calendar-clock" class="w-4 h-4 shrink-0 mt-0.5"></i>
        <span><strong>Workshops</strong> will open later — you can book them after registering. <?= $isInternational ? 'International fees are collected in INR at the rate shown.' : '' ?></span>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-4">
        <a href="<?= reg_h($formPage) ?>" class="inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 text-sm font-semibold text-slate-700 hover:bg-slate-50">
            <i data-lucide="pencil" class="w-4 h-4"></i> Edit details
        </a>
        <?php if ($gtotal <= 0 && $isEmeritus) { ?>
            <form action="./controler/complimentary.php" method="POST" class="m-0">
                <button type="submit" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-3.5 rounded-xl bg-gradient-to-r from-emerald-700 to-emerald-600 hover:from-emerald-800 text-white font-display font-bold shadow-lg shadow-emerald-900/15">
                    <i data-lucide="check-circle-2" class="w-5 h-5"></i> Confirm Complimentary Registration
                </button>
            </form>
        <?php } else { ?>
            <form action="./controler/create_order.php" method="POST" class="m-0">
                <button type="submit" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-3.5 rounded-xl bg-gradient-to-r from-emerald-700 to-emerald-600 hover:from-emerald-800 text-white font-display font-bold shadow-lg shadow-emerald-900/15">
                    <i data-lucide="lock" class="w-4 h-4"></i> Pay ₹<?= number_format($gtotal) ?> Securely <i data-lucide="arrow-right" class="w-4 h-4"></i>
                </button>
                <p class="text-center text-[11px] text-slate-400 mt-2">UPI • Cards • Net Banking • Wallets — powered by Razorpay</p>
            </form>
        <?php } ?>
    </div>
</main>
<?php include __DIR__ . '/footer.php'; ?>
