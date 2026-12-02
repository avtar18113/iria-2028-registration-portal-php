<?php
/**
 * partials/razorpay_checkout.php — payment page that opens Razorpay Checkout.
 * Expects: $checkout (options array), $amountInr (int), $verifyUrl, $backUrl,
 *          $payTitle, $paySubtitle. Included from files in controler/.
 */
$pageTitle   = 'Payment';
$heroTitle   = 'Secure Payment';
$heroCompact = true;
include __DIR__ . '/../header.php';
?>
<main class="max-w-md mx-auto px-4 py-10">
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden text-center">
        <div class="px-6 pt-6 pb-4">
            <div class="w-14 h-14 mx-auto rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center mb-3"><i data-lucide="shield-check" class="w-7 h-7"></i></div>
            <h2 class="font-display text-xl font-extrabold text-slate-900"><?= reg_h($payTitle) ?></h2>
            <p class="text-sm text-slate-500 mt-1"><?= reg_h($paySubtitle) ?></p>
            <p class="font-display text-3xl font-extrabold text-emerald-700 mt-4">₹<?= number_format($amountInr) ?></p>
            <p class="text-[11px] text-slate-400">Inclusive of 18% GST</p>
        </div>
        <div class="px-6 pb-6 space-y-3">
            <div id="payMsg" class="hidden rounded-xl px-3.5 py-2.5 text-sm"></div>
            <button id="payBtn" class="w-full py-3.5 rounded-xl bg-gradient-to-r from-emerald-700 to-emerald-600 hover:from-emerald-800 text-white font-display font-bold flex items-center justify-center gap-2"><i data-lucide="lock" class="w-4 h-4"></i> Pay Now</button>
            <a href="<?= reg_h($backUrl) ?>" class="block text-sm font-semibold text-slate-500 hover:text-slate-800">Cancel and go back</a>
        </div>
    </div>
</main>

<form id="rzpDone" action="<?= reg_h($verifyUrl) ?>" method="POST" class="hidden">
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
    rzp.on('payment.failed', function (r) { show('danger', 'Payment failed: ' + ((r.error && r.error.description) || 'please try again.')); });
    document.getElementById('payBtn').onclick = function (e) { e.preventDefault(); rzp.open(); };
    rzp.open();
})();
</script>
<?php include __DIR__ . '/../footer.php'; ?>
