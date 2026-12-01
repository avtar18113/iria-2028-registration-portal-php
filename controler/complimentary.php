<?php
/**
 * controler/complimentary.php — confirms a free (Emeritus) registration.
 * Allowed only for a verified Emeritus member whose total is 0.
 */
ob_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/mailer.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reg_redirect('../check-out.php');
}

$srn = (int)($_SESSION['srn'] ?? 0);
$row = reg_fetch_row($conn, $srn);
if (!$row || strcasecmp((string)$row['email'], (string)($_SESSION['email'] ?? '')) !== 0) {
    reg_redirect('../index.php');
}

$isEmeritus = ($row['member_type'] ?? '') === 'EM'
           && $row['regCat'] === $REG_CATEGORIES['india']['emeritus']['label']
           && (int)$row['verified_member_id'] === 1;

if (!$isEmeritus || (int)$row['gtotal'] !== 0) {
    reg_flash('danger', 'This registration is not eligible for complimentary confirmation.');
    reg_redirect('../check-out.php');
}

$result = reg_mark_paid($conn, $srn, ['method' => 'Complimentary']);
reg_log_payment($conn, $srn, 'complimentary', null, null, ['newly_paid' => $result['newly_paid']]);
if ($result['row'] && $result['newly_paid']) {
    reg_send_confirmation($conn, $result['row']);
}

$_SESSION['status_srn'] = $srn;
reg_flash('success', 'Your complimentary registration is confirmed. A confirmation email has been sent to ' . $row['email'] . '.');
reg_redirect('../view-registration-status.php');
