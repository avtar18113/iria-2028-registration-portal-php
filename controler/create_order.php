<?php
/**
 * controler/create_order.php — creates a Razorpay order for the registration
 * in the session and opens Razorpay Checkout. Amount always comes from the DB.
 */
ob_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/razorpay.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reg_redirect('../check-out.php');
}

$srn = (int)($_SESSION['srn'] ?? 0);
$row = reg_fetch_row($conn, $srn);
if (!$row || strcasecmp((string)$row['email'], (string)($_SESSION['email'] ?? '')) !== 0) {
    reg_redirect('../index.php');
}
if (reg_is_paid($row)) {
    $_SESSION['status_srn'] = $srn;
    reg_redirect('../view-registration-status.php');
}

$amountInr = (int)$row['gtotal'];
if ($amountInr <= 0) {
    reg_flash('danger', 'There is no amount to pay for this registration.');
    reg_redirect('../check-out.php');
}

// Workshops chosen with the registration: still seats? then hold them again while paying
$pendingWs = reg_delegate_workshops($conn, $srn, ['pending']);
$pendingWs = array_values(array_filter($pendingWs, function ($w) { return $w['source'] === 'registration'; }));
if ($pendingWs) {
    $list = reg_workshop_list($conn, $srn);
    foreach ($pendingWs as $w) {
        $wid = (int)$w['workshop_id'];
        if (!isset($list[$wid]) || $list[$wid]['seats_left'] <= 0) {
            reg_flash('danger', '"' . $w['workshop_name'] . '" is now full. Please edit your registration and choose another workshop.');
            reg_redirect('../check-out.php');
        }
    }
    $hold = reg_hold_minutes();
    mysqli_query($conn, "UPDATE workshop_registrations SET hold_expires_at = NOW() + INTERVAL {$hold} MINUTE
        WHERE srn = {$srn} AND source = 'registration' AND status = 'pending'");
}

$order = rzp_create_order($amountInr * 100, 'REG-' . $srn . '-' . $row['refid'], [
    'srn'      => (string)$srn,
    'email'    => (string)$row['email'],
    'category' => (string)$row['regCat'],
]);

if (!$order['ok'] || empty($order['data']['id'])) {
    error_log('Razorpay order failed for srn ' . $srn . ': ' . $order['error']);
    reg_log_payment($conn, $srn, 'order_failed', null, null, $order['data'] ?: $order['error']);
    reg_flash('danger', 'Could not start the payment. Please try again in a moment.');
    reg_redirect('../check-out.php');
}

$orderId = (string)$order['data']['id'];
$oidEsc  = reg_esc($conn, $orderId);
mysqli_query($conn, "UPDATE registration SET razorpayOrderId = '{$oidEsc}', dateUpdated = NOW() WHERE srn = {$srn}");
reg_log_payment($conn, $srn, 'order_created', $orderId, null, ['amount' => $amountInr]);
$_SESSION['rzp_order_id'] = $orderId;

$checkout = [
    'key'         => RAZORPAY_KEY_ID,
    'amount'      => $amountInr * 100,
    'currency'    => 'INR',
    'name'        => CONF_NAME,
    'description' => CONF_NAME . ' Registration - ' . $row['regCat'],
    'order_id'    => $orderId,
    'prefill'     => [
        'name'    => trim($row['fname'] . ' ' . $row['lname']),
        'email'   => (string)$row['email'],
        'contact' => (string)$row['mobile'],
    ],
    'notes'       => ['srn' => (string)$srn],
    'theme'       => ['color' => '#0d3b66'],
];

$pageTitle   = 'Payment';
$heroTitle   = 'Secure Payment';
$heroCompact = true;
include __DIR__ . '/../header.php';
?>
<main class="max-w-md mx-auto px-4 py-10">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden text-center">
        <div class="px-6 pt-6 pb-4">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center mb-3"><i data-lucide="shield-check" class="w-7 h-7"></i></div>
            <h2 class="font-display text-xl font-extrabold text-slate-900">Complete your payment</h2>
            <p class="text-sm text-slate-500 mt-1"><?= reg_h(trim($row['title'] . '. ' . $row['fname'] . ' ' . $row['lname'])) ?> • <?= reg_h($row['regCat']) ?></p>
            <p class="font-display text-3xl font-extrabold text-emerald-700 mt-4">₹<?= number_format($amountInr) ?></p>
            <p class="text-[11px] text-slate-400">Inclusive of 18% GST</p>
        </div>
        <div class="px-6 pb-6 space-y-3">
            <div id="payMsg" class="hidden rounded-xl px-3.5 py-2.5 text-sm"></div>
            <button id="payBtn" class="w-full py-3.5 rounded-xl bg-gradient-to-r from-emerald-700 to-emerald-600 hover:from-emerald-800 text-white font-display font-bold flex items-center justify-center gap-2"><i data-lucide="lock" class="w-4 h-4"></i> Pay Now</button>
            <a href="../check-out.php" class="block text-sm font-semibold text-slate-500 hover:text-slate-800">Back to summary</a>
        </div>
    </div>
</main>

<form id="rzpDone" action="./verify_payment.php" method="POST" class="hidden">
    <input type="hidden" name="razorpay_payment_id">
    <input type="hidden" name="razorpay_order_id">
    <input type="hidden" name="razorpay_signature">
</form>

<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
<script>
(function () {
    var opts = <?= json_encode($checkout, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
    var msg = document.getElementById('payMsg');
    var tone = { info: 'bg-sky-50 text-sky-800 border border-sky-200', warning: 'bg-amber-50 text-amber-800 border border-amber-200', danger: 'bg-rose-50 text-rose-800 border border-rose-200' };
    function show(cls, text) { msg.className = 'rounded-xl px-3.5 py-2.5 text-sm ' + (tone[cls] || tone.info); msg.textContent = text; }

    opts.handler = function (r) {
        show('info', 'Payment received. Confirming, please do not close this page…');
        var f = document.getElementById('rzpDone');
        f.razorpay_payment_id.value = r.razorpay_payment_id;
        f.razorpay_order_id.value = r.razorpay_order_id;
        f.razorpay_signature.value = r.razorpay_signature;
        f.submit();
    };
    opts.modal = { ondismiss: function () { show('warning', 'Payment window closed. Click "Pay Now" to try again.'); } };

    var rzp = new Razorpay(opts);
    rzp.on('payment.failed', function (r) {
        show('danger', 'Payment failed: ' + ((r.error && r.error.description) || 'please try again.'));
    });
    document.getElementById('payBtn').onclick = function (e) { e.preventDefault(); rzp.open(); };
    rzp.open();
})();
</script>
<?php include __DIR__ . '/../footer.php'; ?>
