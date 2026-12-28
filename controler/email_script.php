<?php
/**
 * controler/email_script.php — ADMIN ONLY: resend a confirmation email.
 *
 *   ?srn=123&key=<ADMIN_KEY>               registration confirmation
 *   ?srn=123&key=<ADMIN_KEY>&addon=45      add-on payment confirmation (order id 45)
 *   add &wa=1  to also resend the WhatsApp message (&wa=only for WhatsApp only)
 *
 * Delegates cannot trigger this (no button on their pages). Confirmation emails are
 * sent automatically after payment by verify_payment.php / addon_verify_payment.php.
 */
ob_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/addons.php';

header('Content-Type: text/plain; charset=utf-8');

$key = (string)($_GET['key'] ?? $_POST['key'] ?? '');
if (!defined('ADMIN_KEY') || ADMIN_KEY === '' || ADMIN_KEY === 'change-this-admin-key' || !hash_equals(ADMIN_KEY, $key)) {
    http_response_code(403);
    exit('Not allowed.');
}

$srn = (int)($_GET['srn'] ?? $_POST['srn'] ?? 0);
$row = reg_fetch_row($conn, $srn);
if (!$row || !reg_is_paid($row)) {
    http_response_code(404);
    exit('No confirmed registration found for srn ' . $srn . '.');
}

$addonId = (int)($_GET['addon'] ?? $_POST['addon'] ?? 0);
$wa      = (string)($_GET['wa'] ?? '');
$wa      = $wa === 'only' ? 'only' : ($wa === '1' ? '1' : '');
if ($addonId > 0) {
    $order = reg_addon_fetch($conn, $addonId);
    if (!$order || (int)$order['srn'] !== $srn || $order['payment_status'] !== 'paid') {
        http_response_code(404);
        exit('No paid add-on order ' . $addonId . ' for this registration.');
    }
    $out = [];
    if ($wa !== 'only') {
        $sent  = reg_send_addon_confirmation($conn, $order);
        $out[] = ($sent ? 'Add-on confirmation sent to ' : 'FAILED to send add-on confirmation to ') . $row['email'];
    }
    if ($wa !== '') {
        $out[] = reg_wa_send_addon($conn, $order, true) ? 'WhatsApp sent to ' . $row['mobile'] : 'WhatsApp NOT sent (see whatsapp_logs; is WA_ENABLED on and the template active?)';
    }
    exit(implode("\n", $out));
}

$out = [];
if ($wa !== 'only') {
    $sent  = reg_send_confirmation($conn, $row);
    $out[] = ($sent ? 'Confirmation sent to ' : 'FAILED to send confirmation to ') . $row['email'] . ' (' . $row['rid'] . ')';
}
if ($wa !== '') {
    $out[] = reg_wa_send_confirmation($conn, $row, true) ? 'WhatsApp sent to ' . $row['mobile'] : 'WhatsApp NOT sent (see whatsapp_logs; is WA_ENABLED on and the template active?)';
}
exit(implode("\n", $out));
