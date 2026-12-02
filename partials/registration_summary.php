<?php
/**
 * partials/registration_summary.php — delegate details + accompanying + fee card.
 * Expects $row (registration row). Optional $summaryTitle.
 */
$__isUsd = ($row['currency'] ?? 'INR') === 'USD';
$__name  = trim($row['title'] . '. ' . $row['fname'] . ' ' . $row['lname']);
$__paid  = reg_is_paid($row);
$__details = [
    ['user', 'Name', $__name],
    ['mail', 'Email', $row['email']],
    ['phone', 'Mobile / WhatsApp', reg_display_mobile($row)],
    ['map-pin', 'City / Country', trim($row['city'] . ', ' . $row['country'], ', ')],
    ['globe-2', 'Registration Type', $row['regTyp']],
    ['ticket', 'Category', $row['regCat']],
];
if (!empty($row['membership_no'])) {
    $__details[] = ['badge-check', 'Membership No.', $row['membership_no']];
}
if ($__paid) {
    $__details[] = ['hash', 'Registration ID', $row['rid']];
    if (!empty($row['razorpay_payment_id'])) {
        $__details[] = ['credit-card', 'Transaction ID', $row['razorpay_payment_id']];
    }
    if (!empty($row['paid_at'])) {
        $__details[] = ['calendar-check', 'Payment Date', date('d M Y, h:i A', strtotime((string)$row['paid_at']))];
    }
}
$__ws  = isset($conn) ? reg_delegate_workshops($conn, (int)$row['srn'], $__paid ? ['paid'] : ['pending', 'paid']) : [];
$__acc = [];
for ($__i = 1; $__i <= 3; $__i++) {
    if (trim((string)$row["a{$__i}name"]) !== '') {
        $__acc[] = [$row["a{$__i}name"], $row["a{$__i}age"]];
    }
}
?>
<div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
    <section class="lg:col-span-3 bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 bg-slate-50/60 flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center"><i data-lucide="id-card" class="w-5 h-5"></i></div>
            <h2 class="font-display text-lg font-bold text-slate-900"><?= reg_h($summaryTitle ?? 'Delegate Details') ?></h2>
        </div>
        <dl class="divide-y divide-slate-100">
            <?php foreach ($__details as [$__icon, $__label, $__value]) { ?>
                <div class="px-6 py-3 flex items-start gap-3 text-sm">
                    <i data-lucide="<?= $__icon ?>" class="w-4 h-4 text-slate-400 mt-0.5 shrink-0"></i>
                    <dt class="w-40 shrink-0 text-slate-500"><?= reg_h($__label) ?></dt>
                    <dd class="font-semibold text-slate-900 break-all"><?= reg_h($__value) ?></dd>
                </div>
            <?php } ?>
        </dl>
        <?php if ($__acc) { ?>
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50/40">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Accompanying Persons</p>
                <ul class="space-y-1.5">
                    <?php foreach ($__acc as $__n => [$__an, $__aa]) { ?>
                        <li class="flex items-center gap-2 text-sm"><span class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-800 text-xs font-bold flex items-center justify-center"><?= $__n + 1 ?></span><span class="font-medium text-slate-800"><?= reg_h($__an) ?></span><?php if ($__aa !== '') { ?><span class="text-slate-400 text-xs">(<?= reg_h($__aa) ?> yrs)</span><?php } ?></li>
                    <?php } ?>
                </ul>
            </div>
        <?php } ?>
        <?php if ($__ws) { ?>
            <div class="px-6 py-4 border-t border-slate-100">
                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">Workshops</p>
                <ul class="space-y-2">
                    <?php foreach ($__ws as $__w) { ?>
                        <li class="flex items-start gap-2 text-sm">
                            <i data-lucide="presentation" class="w-4 h-4 text-emerald-700 mt-0.5 shrink-0"></i>
                            <span><span class="font-semibold text-slate-800"><?= reg_h($__w['workshop_name']) ?></span>
                                <span class="block text-xs text-slate-500"><?= reg_h(reg_workshop_when($__w)) ?><?= $__w['status'] === 'pending' ? ' • seat held while you pay' : '' ?></span></span>
                        </li>
                    <?php } ?>
                </ul>
            </div>
        <?php } ?>
    </section>

    <section class="lg:col-span-2 bg-white rounded-2xl border border-slate-200/90 shadow-sm overflow-hidden self-start">
        <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
            <div class="flex items-center gap-2"><i data-lucide="receipt" class="w-4 h-4 text-amber-400"></i><h3 class="font-display font-bold text-sm">Fee Summary</h3></div>
            <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-white/15 text-amber-300"><?= $__isUsd ? 'USD ($)' : 'INR (₹)' ?></span>
        </div>
        <div class="p-5 space-y-2.5 text-sm">
            <?php foreach (reg_fee_rows($row) as [$__l, $__a, $__b]) { ?>
                <div class="flex justify-between gap-3 <?= $__b ? 'pt-2.5 border-t border-dashed border-slate-200 font-bold text-slate-900' : 'text-slate-600' ?>">
                    <span><?= reg_h($__l) ?></span>
                    <span class="<?= $__b ? 'font-display text-emerald-700' : 'font-semibold text-slate-900' ?> whitespace-nowrap"><?= reg_h($__a) ?></span>
                </div>
            <?php } ?>
        </div>
    </section>
</div>
