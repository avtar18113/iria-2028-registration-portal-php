<?php

/**
 * view-registration-status.php — shows the delegate's registration
 * (after payment, or after check-registration-status.php).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/addons.php';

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

    <?php
    $addonOrders = $paid ? reg_addon_orders_paid($conn, (int)$row['srn']) : [];
    $slotsLeft   = reg_accompany_slots_left($row);
    $canAddAcc   = $paid && reg_accompany_addon_enabled() && reg_active_slab() && $slotsLeft > 0;
    $canAddWs    = $paid && reg_workshops_after_registration();
    ?>
    <?php if ($paid) { ?>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center shrink-0"><i data-lucide="user-plus" class="w-5 h-5"></i></div>
                <div class="flex-1">
                    <p class="font-display font-bold text-slate-900">Accompanying persons</p>
                    <p class="text-xs text-slate-500 mt-0.5"><?= (int)$row['total_accompany'] ?> of <?= (int)$REG_MAX_ACCOMPANY ?> added. The fee of the slab running on the day you pay applies.</p>
                    <?php if ($canAddAcc) { ?>
                        <a href="add-ons.php?add=accompany" class="mt-3 inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-sm font-bold"><i data-lucide="plus" class="w-4 h-4"></i> Add Accompanying Person</a>
                    <?php } elseif ($slotsLeft <= 0) { ?>
                        <p class="mt-2 text-xs font-semibold text-slate-500">Maximum reached.</p>
                    <?php } else { ?>
                        <p class="mt-2 text-xs font-semibold text-slate-500">Not open right now.</p>
                    <?php } ?>
                </div>
            </div>
            <div class="rounded-2xl border <?= $canAddWs ? 'border-emerald-200 bg-white' : 'border-sky-200 bg-sky-50' ?> p-5 flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0"><i data-lucide="presentation" class="w-5 h-5"></i></div>
                <div class="flex-1">
                    <p class="font-display font-bold text-slate-900">Workshops
                        <?php if (reg_workshop_is_tester()) { ?><span class="ml-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-fuchsia-100 text-fuchsia-800">TEST MODE</span><?php } ?>
                    </p>
                    <?php if ($canAddWs) { ?>
                        <p class="text-xs text-slate-500 mt-0.5">Book pre-conference workshops while seats last.</p>
                        <a href="add-ons.php?add=workshops" class="mt-3 inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-bold"><i data-lucide="calendar-plus" class="w-4 h-4"></i> Book Workshops</a>
                    <?php } else { ?>
                        <p class="text-xs text-sky-900 mt-0.5">Workshop registration is not open yet. You will be able to book workshops here once it opens.</p>
                    <?php } ?>
                </div>
            </div>
        </div>

        <?php if ($addonOrders) { ?>
            <section class="space-y-4">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i data-lucide="receipt" class="w-5 h-5"></i></div>
                    <div>
                        <h2 class="font-display text-lg font-bold text-slate-900">Add-on Payments</h2>
                        <p class="text-xs text-slate-500">Accompanying persons and workshops added after registration</p>
                    </div>
                </div>
                <?php foreach ($addonOrders as $ao) {
                    $aoItems = reg_addon_items($conn, (int)$ao['id']);
                    $aoUsd   = ($ao['currency'] ?? 'INR') === 'USD'; ?>
                    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
                        <div class="px-5 py-3.5 bg-slate-900 text-white flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <i data-lucide="file-check-2" class="w-4 h-4 text-gold"></i>
                                <span class="font-display font-bold text-sm"><?= reg_h($ao['order_no']) ?></span>
                                <span class="text-[11px] text-slate-300">• Paid <?= reg_h(date('d M Y, h:i A', strtotime((string)$ao['paid_at']))) ?></span>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-white/15 text-amber-300"><?= $aoUsd ? 'USD ($)' : 'INR (₹)' ?></span>
                                <a target="_blank" href="<?= reg_h(reg_addon_receipt_url($ao)) ?>" class="inline-flex items-center gap-1 text-xs font-semibold text-white hover:text-amber-300"><i data-lucide="download" class="w-3.5 h-3.5"></i> Receipt</a>
                            </div>
                        </div>
                        <div class="p-5 space-y-2.5 text-sm">
                            <?php foreach (reg_addon_fee_rows($ao, $aoItems) as [$l, $a, $bold]) { ?>
                                <div class="flex justify-between gap-3 <?= $bold ? 'pt-2.5 border-t border-dashed border-slate-200 font-bold text-slate-900' : 'text-slate-600' ?>">
                                    <span><?= reg_h($l) ?></span>
                                    <span class="<?= $bold ? 'font-display text-emerald-700' : 'font-semibold text-slate-900' ?> whitespace-nowrap"><?= reg_h($a) ?></span>
                                </div>
                            <?php } ?>
                            <?php if (!empty($ao['razorpay_payment_id'])) { ?>
                                <p class="pt-1 text-[11px] text-slate-400">Transaction ID: <span class="font-mono"><?= reg_h($ao['razorpay_payment_id']) ?></span></p>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>
            </section>
        <?php } ?>
    <?php } ?>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5 flex flex-wrap items-center gap-3">
        <?php if ($paid) { ?>
            <a target="_blank" href="<?= reg_h(reg_receipt_url($row)) ?>" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold"><i data-lucide="download" class="w-4 h-4"></i> Download / Print Receipt</a>
            <?php $waGroup = reg_wa_group_for_row($conn, $row);
            if ($waGroup) { ?>
                <a target="_blank" rel="noopener" href="<?= reg_h($waGroup['invite_link']) ?>" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#25D366] hover:brightness-95 text-white text-sm font-semibold"><i data-lucide="message-circle" class="w-4 h-4"></i> Join Delegate WhatsApp Group</a>
            <?php } ?>
        <?php } ?>
        <a href="logout.php" class="ml-auto inline-flex items-center gap-1.5 text-sm font-semibold text-slate-500 hover:text-slate-800"><i data-lucide="log-out" class="w-4 h-4"></i> Logout</a>
    </div>
</main>
<?php include __DIR__ . '/footer.php'; ?>