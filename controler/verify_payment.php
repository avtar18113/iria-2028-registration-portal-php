<?php
/**
 * controler/verify_payment.php — Razorpay Checkout posts here after a successful payment.
 * Checks the signature (and the payment amount with the Razorpay API), marks the
 * registration paid, generates the Registration ID and sends the confirmation email.
 */
ob_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/razorpay.php';
require_once __DIR__ . '/../includes/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reg_redirect('../index.php');
}

$paymentId = trim((string)($_POST['razorpay_payment_id'] ?? ''));
$orderId   = trim((string)($_POST['razorpay_order_id'] ?? ''));
$signature = trim((string)($_POST['razorpay_signature'] ?? ''));

// Find the registration by the order id (works even if the session was lost)
$oidEsc = reg_esc($conn, $orderId);
$res = mysqli_query($conn, "SELECT srn FROM registration WHERE razorpayOrderId = '{$oidEsc}' AND del = 0 LIMIT 1");
$srn = ($res && ($r = mysqli_fetch_assoc($res))) ? (int)$r['srn'] : 0;
if ($srn === 0 && $orderId !== '') {
    $res = mysqli_query($conn, "SELECT srn FROM payment_logs WHERE event = 'order_created' AND order_id = '{$oidEsc}' ORDER BY id DESC LIMIT 1");
    $srn = ($res && ($r = mysqli_fetch_assoc($res))) ? (int)$r['srn'] : 0;
}
$row = reg_fetch_row($conn, $srn);

if (!$row || !rzp_verify_signature($orderId, $paymentId, $signature)) {
    reg_log_payment($conn, $srn, 'signature_failed', $orderId ?: null, $paymentId ?: null, $_POST);
    reg_flash('danger', 'We could not verify your payment. If money was deducted, it will be confirmed automatically or refunded. Please contact the registration desk with your payment ID: ' . $paymentId);
    reg_redirect('../check-out.php');
}

// Double-check amount + status with Razorpay (skipped only if the API is unreachable)
$check = rzp_fetch_payment($paymentId);
if ($check['ok']) {
    $p = $check['data'];
    $amountOk = (int)($p['amount'] ?? 0) === (int)$row['gtotal'] * 100;
    $statusOk = in_array($p['status'] ?? '', ['captured', 'authorized'], true);
    $orderOk  = ($p['order_id'] ?? '') === $orderId;
    if (!$amountOk || !$statusOk || !$orderOk) {
        reg_log_payment($conn, $srn, 'payment_mismatch', $orderId, $paymentId, $p);
        reg_flash('danger', 'Your payment could not be matched to this registration. Please contact the registration desk with payment ID ' . $paymentId . '.');
        reg_redirect('../check-out.php');
    }
} else {
    reg_log_payment($conn, $srn, 'payment_fetch_failed', $orderId, $paymentId, $check['error']);
}

$result = reg_mark_paid($conn, $srn, ['method' => 'Razorpay', 'order_id' => $orderId, 'payment_id' => $paymentId]);
reg_log_payment($conn, $srn, 'paid_callback', $orderId, $paymentId, ['newly_paid' => $result['newly_paid']]);

if ($result['row'] && $result['newly_paid']) {
    reg_send_confirmation($conn, $result['row']);
    reg_wa_send_confirmation($conn, $result['row']);   // WhatsApp (if enabled)
}

$_SESSION['status_srn'] = $srn;
unset($_SESSION['rzp_order_id']);
reg_flash('success', 'Payment successful! Your registration is confirmed. A confirmation email has been sent to ' . $row['email'] . '.');
reg_redirect('../view-registration-status.php');
