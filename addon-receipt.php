<?php
/**
 * addon-receipt.php — printable receipt for an add-on payment
 * (session of the delegate, or ?id=..&ref=<ref_token> link from the email).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/addons.php';

$order = reg_addon_fetch($conn, (int)($_GET['id'] ?? 0));
$allowed = $order && (
    (int)($_SESSION['status_srn'] ?? 0) === (int)$order['srn']
    || hash_equals((string)$order['ref_token'], (string)($_GET['ref'] ?? ''))
);
if (!$allowed || $order['payment_status'] !== 'paid') {
    http_response_code(404);
    exit('Receipt not found.');
}
$row   = reg_fetch_row($conn, (int)$order['srn']);
$items = reg_addon_items($conn, (int)$order['id']);
$isUsd = ($order['currency'] ?? 'INR') === 'USD';

$pageTitle   = 'Receipt ' . $order['order_no'];
$heroTitle   = 'Add-on Receipt';
$heroCompact = true;
include __DIR__ . '/header.php';
?>
<main class="max-w-3xl mx-auto px-4 sm:px-6 py-8">
    <div class="flex justify-end mb-4 no-print">
        <button onclick="window.print()" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold"><i data-lucide="printer" class="w-4 h-4"></i> Print / Save as PDF</button>
    </div>
    <article class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden print-plain">
        <div class="hero-pattern text-white px-6 py-5 flex items-center justify-between gap-4" style="-webkit-print-color-adjust:exact;print-color-adjust:exact;">
            <div>
                <p class="font-display text-xl font-extrabold"><?= reg_h(CONF_NAME) ?></p>
                <p class="text-xs text-emerald-100"><?= reg_h(CONF_EDITION) ?> • <?= reg_h(CONF_DATES_SHORT) ?> • <?= reg_h(CONF_VENUE) ?></p>
            </div>
            <div class="text-right">
                <p class="text-[10px] uppercase tracking-wider text-amber-300 font-bold">Add-on Payment Receipt</p>
                <p class="font-mono font-bold"><?= reg_h($order['order_no']) ?></p>
            </div>
        </div>
        <div class="p-6 grid grid-cols-1 sm:grid-cols-2 gap-x-8 gap-y-3 text-sm">
            <div><p class="text-xs text-slate-500">Delegate</p><p class="font-semibold text-slate-900"><?= reg_h(trim($row['title'] . '. ' . $row['fname'] . ' ' . $row['lname'])) ?></p></div>
            <div><p class="text-xs text-slate-500">Registration ID</p><p class="font-semibold text-slate-900"><?= reg_h($row['rid']) ?></p></div>
            <div><p class="text-xs text-slate-500">Email</p><p class="font-semibold text-slate-900 break-all"><?= reg_h($row['email']) ?></p></div>
            <div><p class="text-xs text-slate-500">Date</p><p class="font-semibold text-slate-900"><?= reg_h(date('d M Y, h:i A', strtotime((string)$order['paid_at']))) ?></p></div>
        </div>
        <div class="px-6 pb-6">
            <table class="w-full text-sm border border-slate-200">
                <thead><tr class="bg-slate-100 text-slate-700"><th class="text-left px-4 py-2.5">Description</th><th class="text-right px-4 py-2.5">Amount (<?= $isUsd ? 'USD' : 'INR' ?>)</th></tr></thead>
                <tbody>
                    <?php foreach (reg_addon_fee_rows($order, $items) as [$label, $amount, $bold]) { ?>
                        <tr class="border-t border-slate-100 <?= $bold ? 'font-bold text-slate-900 bg-slate-50' : 'text-slate-700' ?>">
                            <td class="px-4 py-2.5"><?= reg_h($label) ?></td><td class="px-4 py-2.5 text-right whitespace-nowrap"><?= reg_h($amount) ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
            <div class="mt-5 grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3"><p class="text-xs text-emerald-700">Amount Paid</p><p class="font-display font-extrabold text-emerald-800 text-lg">INR <?= number_format((int)$order['total_inr']) ?></p></div>
                <div class="rounded-xl bg-slate-50 border border-slate-200 p-3"><p class="text-xs text-slate-500">Transaction ID</p><p class="font-mono text-xs font-semibold text-slate-900 break-all"><?= reg_h($order['razorpay_payment_id']) ?></p></div>
            </div>
            <p class="text-[11px] text-slate-400 mt-6">Computer-generated receipt; no signature required. Queries: <?= reg_h(HELPDESK_EMAIL) ?> • <?= reg_h(HELPDESK_PHONE) ?></p>
        </div>
    </article>
</main>
<?php include __DIR__ . '/footer.php'; ?>
