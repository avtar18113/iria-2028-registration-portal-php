<?php
/**
 * receipt.php — printable payment receipt.
 * Open with the delegate's session, or with ?srn=..&ref=<refid> (link in the email).
 */
require_once __DIR__ . '/db.php';

$srn = (int)($_GET['srn'] ?? ($_SESSION['status_srn'] ?? 0));
$row = reg_fetch_row($conn, $srn);

$allowed = $row && (
    (int)($_SESSION['status_srn'] ?? 0) === $srn
    || hash_equals((string)$row['refid'], (string)($_GET['ref'] ?? ''))
);
if (!$allowed || !reg_is_paid($row)) {
    http_response_code(404);
    exit('Receipt not found.');
}

$name   = trim($row['title'] . ' ' . $row['fname'] . ' ' . $row['lname']);
$paidAt = !empty($row['paid_at']) ? date('d M Y, h:i A', strtotime((string)$row['paid_at'])) : '';
$gtotal = (int)$row['gtotal'];

$isUsd       = ($row['currency'] ?? 'INR') === 'USD';
$pageTitle   = 'Receipt ' . $row['rid'];
$heroTitle   = 'Payment Receipt';
$heroCompact = true;
include __DIR__ . '/header.php';
?>
<main class="max-w-3xl mx-auto px-4 sm:px-6 py-8">
    <div class="flex justify-end gap-2 mb-4 no-print">
        <button onclick="window.print()" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold"><i data-lucide="printer" class="w-4 h-4"></i> Print / Save as PDF</button>
    </div>

    <article class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden print-plain">
        <div class="hero-pattern text-white px-6 py-5 flex items-center justify-between gap-4" style="-webkit-print-color-adjust:exact;print-color-adjust:exact;">
            <div>
                <p class="font-display text-xl font-extrabold"><?= reg_h(CONF_NAME) ?></p>
                <p class="text-xs text-emerald-100"><?= reg_h(CONF_EDITION) ?> • <?= reg_h(CONF_DATES_SHORT) ?> • <?= reg_h(CONF_VENUE) ?></p>
            </div>
            <div class="text-right">
                <p class="text-[10px] uppercase tracking-wider text-amber-300 font-bold"><?= $gtotal > 0 ? 'Payment Receipt' : 'Registration Confirmation' ?></p>
                <p class="font-mono font-bold text-lg"><?= reg_h($row['rid']) ?></p>
            </div>
        </div>

        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 text-sm">
            <div><p class="text-xs text-slate-500">Delegate</p><p class="font-semibold text-slate-900"><?= reg_h($name) ?></p></div>
            <div><p class="text-xs text-slate-500">Date</p><p class="font-semibold text-slate-900"><?= reg_h($paidAt) ?></p></div>
            <div><p class="text-xs text-slate-500">Email</p><p class="font-semibold text-slate-900 break-all"><?= reg_h($row['email']) ?></p></div>
            <div><p class="text-xs text-slate-500">Mobile</p><p class="font-semibold text-slate-900"><?= reg_h(reg_display_mobile($row)) ?></p></div>
            <div class="sm:col-span-2"><p class="text-xs text-slate-500">Address</p><p class="font-semibold text-slate-900"><?= reg_h(trim($row['address'] . ', ' . $row['city'] . ', ' . $row['state'] . ' - ' . $row['pincode'] . ', ' . $row['country'], ' ,-')) ?></p></div>
            <div><p class="text-xs text-slate-500">Registration Type</p><p class="font-semibold text-slate-900"><?= reg_h($row['regTyp']) ?></p></div>
            <div><p class="text-xs text-slate-500">Category</p><p class="font-semibold text-slate-900"><?= reg_h($row['regCat']) ?></p></div>
            <?php if (!empty($row['membership_no'])) { ?>
                <div><p class="text-xs text-slate-500">Membership No.</p><p class="font-semibold text-slate-900"><?= reg_h($row['membership_no']) ?></p></div>
            <?php } ?>
            <?php for ($i = 1; $i <= 3; $i++) { if (trim((string)$row["a{$i}name"]) !== '') { ?>
                <div><p class="text-xs text-slate-500">Accompanying Person <?= $i ?></p><p class="font-semibold text-slate-900"><?= reg_h($row["a{$i}name"]) ?><?= $row["a{$i}age"] !== '' ? ' (' . reg_h($row["a{$i}age"]) . ')' : '' ?></p></div>
            <?php } } ?>
            <?php foreach (reg_delegate_workshops($conn, (int)$row['srn'], ['paid']) as $w) { if ($w['source'] !== 'registration') { continue; } ?>
                <div><p class="text-xs text-slate-500">Workshop</p><p class="font-semibold text-slate-900"><?= reg_h($w['workshop_name']) ?> <span class="text-xs font-normal text-slate-500">(<?= reg_h(reg_workshop_when($w)) ?>)</span></p></div>
            <?php } ?>
        </div>

        <div class="px-6 pb-6">
            <table class="w-full text-sm border border-slate-200 rounded-xl overflow-hidden">
                <thead><tr class="bg-slate-100 text-slate-700"><th class="text-left px-4 py-2.5">Description</th><th class="text-right px-4 py-2.5">Amount (<?= $isUsd ? 'USD' : 'INR' ?>)</th></tr></thead>
                <tbody>
                    <?php foreach (reg_fee_rows($row) as [$label, $amount, $bold]) { ?>
                        <tr class="border-t border-slate-100 <?= $bold ? 'font-bold text-slate-900 bg-slate-50' : 'text-slate-700' ?>">
                            <td class="px-4 py-2.5"><?= reg_h($label) ?></td><td class="px-4 py-2.5 text-right whitespace-nowrap"><?= reg_h($amount) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>

            <div class="mt-5 grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3"><p class="text-xs text-emerald-700">Amount Paid</p><p class="font-display font-extrabold text-emerald-800 text-lg"><?= $gtotal > 0 ? 'INR ' . number_format($gtotal) : 'Complimentary' ?></p></div>
                <?php if ($gtotal > 0) { ?>
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3"><p class="text-xs text-slate-500">Payment Mode</p><p class="font-semibold text-slate-900"><?= reg_h($row['payment_mode']) ?></p></div>
                    <div class="rounded-xl bg-slate-50 border border-slate-200 p-3"><p class="text-xs text-slate-500">Transaction ID</p><p class="font-mono text-xs font-semibold text-slate-900 break-all"><?= reg_h($row['razorpay_payment_id']) ?></p></div>
                <?php } ?>
            </div>
            <p class="text-[11px] text-slate-400 mt-6">This is a computer-generated receipt and does not need a signature. Queries: <?= reg_h(HELPDESK_EMAIL) ?> • <?= reg_h(HELPDESK_PHONE) ?></p>
        </div>
    </article>
</main>
<?php include __DIR__ . '/footer.php'; ?>
