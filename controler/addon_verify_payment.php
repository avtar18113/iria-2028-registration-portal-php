<?php
/**
 * controler/addon_verify_payment.php — Razorpay Checkout posts here after paying for add-ons.
 */
ob_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/addons.php';
require_once __DIR__ . '/../includes/razorpay.php';
require_once __DIR__ . '/../includes/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reg_redirect('../view-registration-status.php');
}

$paymentId = trim((string)($_POST['razorpay_payment_id'] ?? ''));
$orderId   = trim((string)($_POST['razorpay_order_id'] ?? ''));
$signature = trim((string)($_POST['razorpay_signature'] ?? ''));

$res   = mysqli_query($conn, "SELECT * FROM addon_orders WHERE razorpay_order_id = '" . reg_esc($conn, $orderId) . "' LIMIT 1");
$order = $res ? mysqli_fetch_assoc($res) : null;
$srn   = $order ? (int)$order['srn'] : 0;

if (!$order || !rzp_verify_signature($orderId, $paymentId, $signature)) {
    reg_log_payment($conn, $srn, 'addon_signature_failed', $orderId ?: null, $paymentId ?: null, $_POST);
    reg_flash('danger', 'We could not verify your payment. If money was deducted it will be confirmed automatically or refunded. Payment ID: ' . $paymentId);
    reg_redirect($srn ? '../view-registration-status.php' : '../check-registration-status.php');
}

$check = rzp_fetch_payment($paymentId);
if ($check['ok']) {
    $p = $check['data'];
    if ((int)($p['amount'] ?? 0) !== (int)$order['total_inr'] * 100
        || !in_array($p['status'] ?? '', ['captured', 'authorized'], true)
        || ($p['order_id'] ?? '') !== $orderId) {
        reg_log_payment($conn, $srn, 'addon_payment_mismatch', $orderId, $paymentId, $p);
        reg_flash('danger', 'Your payment could not be matched to this order. Please contact the registration desk with payment ID ' . $paymentId . '.');
        reg_redirect('../view-registration-status.php');
    }
} else {
    reg_log_payment($conn, $srn, 'addon_payment_fetch_failed', $orderId, $paymentId, $check['error']);
}

$result = reg_addon_mark_paid($conn, (int)$order['id'], ['payment_id' => $paymentId]);
reg_log_payment($conn, $srn, 'addon_paid_callback', $orderId, $paymentId, ['newly_paid' => $result['newly_paid']]);
if ($result['order'] && $result['newly_paid']) {
    reg_send_addon_confirmation($conn, $result['order']);
    reg_wa_send_addon($conn, $result['order']);   // WhatsApp (if enabled)
}

$_SESSION['status_srn'] = $srn;
reg_flash('success', 'Payment successful! Your add-ons are confirmed and a receipt has been emailed to you.');
reg_redirect('../view-registration-status.php');
