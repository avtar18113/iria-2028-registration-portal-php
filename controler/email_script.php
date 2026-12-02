<?php
/**
 * controler/email_script.php — ADMIN ONLY: resend a confirmation email.
 *
 *   ?srn=123&key=<ADMIN_KEY>               registration confirmation
 *   ?srn=123&key=<ADMIN_KEY>&addon=45      add-on payment confirmation (order id 45)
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
if ($addonId > 0) {
    $order = reg_addon_fetch($conn, $addonId);
    if (!$order || (int)$order['srn'] !== $srn || $order['payment_status'] !== 'paid') {
        http_response_code(404);
        exit('No paid add-on order ' . $addonId . ' for this registration.');
    }
    $sent = reg_send_addon_confirmation($conn, $order);
    exit(($sent ? 'Add-on confirmation sent to ' : 'FAILED to send add-on confirmation to ') . $row['email']);
}

$sent = reg_send_confirmation($conn, $row);
exit(($sent ? 'Confirmation sent to ' : 'FAILED to send confirmation to ') . $row['email'] . ' (' . $row['rid'] . ')');
