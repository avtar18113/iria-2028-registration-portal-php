<?php
/**
 * view-registration-status.php — shows the delegate's registration
 * (after payment, or after check-registration-status.php).
 */
require_once __DIR__ . '/db.php';

$srn = (int)($_SESSION['status_srn'] ?? 0);
$row = reg_fetch_row($conn, $srn);
if (!$row) {
    reg_redirect('check-registration-status.php');
}

$paid  = reg_is_paid($row);
$flash = reg_take_flash();

if (!$paid && isset($_GET['pay'])) {
    // Continue an unpaid registration
    $_SESSION['email'] = $row['email'];
    $_SESSION['srn']   = (int)$row['srn'];
    reg_redirect('check-out.php');
}

$pageTitle   = 'Registration Status';
$heroTitle   = $paid ? 'Registration Confirmed' : 'Registration Status';
$heroCompact = true;
include __DIR__ . '/header.php';
?>
<main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
    <?php include __DIR__ . '/partials/flash.php'; ?>

    <?php if ($paid) { ?>
        <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-emerald-700 to-emerald-600 text-white p-6 shadow-lg">
            <div class="absolute -right-10 -top-10 w-40 h-40 rounded-full bg-white/10"></div>
            <div class="relative flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="flex items-center gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-white/15 flex items-center justify-center"><i data-lucide="party-popper" class="w-7 h-7 text-amber-300"></i></div>
                    <div>
                        <p class="text-emerald-100 text-xs font-semibold uppercase tracking-wider">You are registered</p>
                        <p class="font-display text-2xl font-extrabold">Registration ID: <?= reg_h($row['rid']) ?></p>
                        <p class="text-emerald-100 text-sm">See you at <?= reg_h(CONF_VENUE) ?> • <?= reg_h(CONF_DATES_SHORT) ?></p>
                    </div>
                </div>
                <span class="self-start sm:self-center inline-flex items-center gap-1.5 text-xs font-bold px-3 py-1.5 rounded-full bg-white text-emerald-800"><i data-lucide="check" class="w-3.5 h-3.5"></i> Confirmed</span>
            </div>
        </div>
    <?php } else { ?>
        <div class="rounded-2xl border border-amber-200 bg-amber-50 p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <div class="w-11 h-11 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center"><i data-lucide="clock" class="w-6 h-6"></i></div>
                <div>
                    <p class="font-display font-bold text-slate-900">Payment pending</p>
                    <p class="text-sm text-slate-600">Your details are saved. Complete the payment to confirm your registration.</p>
                </div>
            </div>
            <a href="view-registration-status.php?pay=1" class="inline-flex items-center justify-center gap-2 px-6 py-3 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-bold text-sm"><i data-lucide="lock" class="w-4 h-4"></i> Complete Payment</a>
        </div>
    <?php } ?>

    <?php include __DIR__ . '/partials/registration_summary.php'; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="rounded-2xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900 flex items-start gap-3">
            <i data-lucide="presentation" class="w-5 h-5 shrink-0"></i>
            <div><p class="font-bold">Workshops</p><p class="text-xs mt-0.5">Workshop registration is not open yet. You will be able to book workshops here once it opens.</p></div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 text-sm text-slate-700 flex items-start gap-3">
            <i data-lucide="users" class="w-5 h-5 text-emerald-700 shrink-0"></i>
            <div><p class="font-bold">Accompanying persons</p><p class="text-xs mt-0.5 text-slate-500">You can add accompanying persons later (maximum <?= (int)$REG_MAX_ACCOMPANY ?> in total). The fee of the slab running at that time applies.</p></div>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-wrap items-center gap-3">
        <?php if ($paid) { ?>
            <a target="_blank" href="<?= reg_h(reg_receipt_url($row)) ?>" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold"><i data-lucide="download" class="w-4 h-4"></i> Download / Print Receipt</a>
            <form method="POST" action="controler/email_script.php" class="m-0">
                <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl border border-slate-300 hover:bg-slate-50 text-sm font-semibold text-slate-700"><i data-lucide="send" class="w-4 h-4"></i> Resend Confirmation Email</button>
            </form>
            <?php if (defined('WHATSAPP_GROUP_URL') && WHATSAPP_GROUP_URL !== '') { ?>
                <a target="_blank" rel="noopener" href="<?= reg_h(WHATSAPP_GROUP_URL) ?>" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#25D366] hover:brightness-95 text-white text-sm font-semibold"><i data-lucide="message-circle" class="w-4 h-4"></i> Join Delegate WhatsApp Group</a>
            <?php } ?>
        <?php } ?>
        <a href="logout.php" class="ml-auto inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><i data-lucide="log-out" class="w-4 h-4"></i> Logout</a>
    </div>
</main>
<?php include __DIR__ . '/footer.php'; ?>
