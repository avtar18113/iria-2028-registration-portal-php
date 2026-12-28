<?php
/**
 * controler/razorpay-webhook.php
 * Razorpay Dashboard > Webhooks > URL: https://<your-domain>/controler/razorpay-webhook.php
 * Events: payment.captured, order.paid   Secret: RAZORPAY_WEBHOOK_SECRET in config.php
 *
 * Confirms registrations whose delegate paid but closed the browser before returning.
 */
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/razorpay.php';
require_once __DIR__ . '/../includes/mailer.php';

$raw = (string)file_get_contents('php://input');
$sig = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');

if (!rzp_verify_webhook($raw, $sig)) {
    http_response_code(400);
    exit('invalid signature');
}

$event   = json_decode($raw, true) ?: [];
$name    = (string)($event['event'] ?? '');
$payment = $event['payload']['payment']['entity'] ?? [];

if (!in_array($name, ['payment.captured', 'order.paid'], true) || empty($payment['order_id'])) {
    http_response_code(200);
    exit('ignored');
}

$orderId   = (string)$payment['order_id'];
$paymentId = (string)($payment['id'] ?? '');
$oidEsc    = reg_esc($conn, $orderId);

$res = mysqli_query($conn, "SELECT srn FROM registration WHERE razorpayOrderId = '{$oidEsc}' AND del = 0 LIMIT 1");
$srn = ($res && ($r = mysqli_fetch_assoc($res))) ? (int)$r['srn'] : 0;
if ($srn === 0) {
    $res = mysqli_query($conn, "SELECT srn FROM payment_logs WHERE event = 'order_created' AND order_id = '{$oidEsc}' ORDER BY id DESC LIMIT 1");
    $srn = ($res && ($r = mysqli_fetch_assoc($res))) ? (int)$r['srn'] : 0;
}
$row = reg_fetch_row($conn, $srn);

// Add-on order (extra accompanying persons / workshops after registration)?
if (!$row) {
    require_once __DIR__ . '/../includes/addons.php';
    $ar = mysqli_query($conn, "SELECT * FROM addon_orders WHERE razorpay_order_id = '{$oidEsc}' LIMIT 1");
    $addon = $ar ? mysqli_fetch_assoc($ar) : null;
    if ($addon) {
        if ((int)($payment['amount'] ?? 0) !== (int)$addon['total_inr'] * 100) {
            reg_log_payment($conn, (int)$addon['srn'], 'addon_webhook_amount_mismatch', $orderId, $paymentId, $raw);
            http_response_code(200);
            exit('amount mismatch');
        }
        $res2 = reg_addon_mark_paid($conn, (int)$addon['id'], ['payment_id' => $paymentId]);
        reg_log_payment($conn, (int)$addon['srn'], 'addon_paid_webhook', $orderId, $paymentId, ['newly_paid' => $res2['newly_paid']]);
        if ($res2['order'] && $res2['newly_paid']) {
            reg_send_addon_confirmation($conn, $res2['order']);
            reg_wa_send_addon($conn, $res2['order']);   // WhatsApp (if enabled)
        }
        http_response_code(200);
        exit('ok');
    }
}

if (!$row) {
    reg_log_payment($conn, 0, 'webhook_unmatched', $orderId, $paymentId, $raw);
    http_response_code(200);
    exit('no registration');
}

if ((int)($payment['amount'] ?? 0) !== (int)$row['gtotal'] * 100) {
    reg_log_payment($conn, $srn, 'webhook_amount_mismatch', $orderId, $paymentId, $raw);
    http_response_code(200);
    exit('amount mismatch');
}

$result = reg_mark_paid($conn, $srn, ['method' => 'Razorpay', 'order_id' => $orderId, 'payment_id' => $paymentId]);
reg_log_payment($conn, $srn, 'paid_webhook', $orderId, $paymentId, ['newly_paid' => $result['newly_paid']]);
if ($result['row'] && $result['newly_paid']) {
    reg_send_confirmation($conn, $result['row']);
    reg_wa_send_confirmation($conn, $result['row']);   // WhatsApp (if enabled)
}

http_response_code(200);
echo 'ok';
