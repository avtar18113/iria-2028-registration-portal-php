<?php
/**
 * controler/email_script.php — resend the confirmation email.
 *
 *   POST (from view-registration-status.php)  -> the delegate in the session
 *   GET  ?srn=123&ref=REFID                    -> admin / support resend (ref must match)
 *
 * The email itself is built in registration_confirmation_email_template.php.
 */
ob_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/mailer.php';

$fromStatusPage = $_SERVER['REQUEST_METHOD'] === 'POST';

if ($fromStatusPage) {
    $srn = (int)($_SESSION['status_srn'] ?? 0);
    $row = reg_fetch_row($conn, $srn);
} else {
    $srn = (int)($_GET['srn'] ?? 0);
    $row = reg_fetch_row($conn, $srn);
    if ($row && !hash_equals((string)$row['refid'], (string)($_GET['ref'] ?? ''))) {
        $row = null;
    }
}

if (!$row || !reg_is_paid($row)) {
    if ($fromStatusPage) {
        reg_flash('danger', 'No confirmed registration found to email.');
        reg_redirect('../view-registration-status.php');
    }
    http_response_code(404);
    exit('No confirmed registration found.');
}

if (!reg_rate_limit('resend_' . $srn, 3, 3600)) {
    $msg = 'The confirmation email was already sent several times. Please check your spam folder, or try again in an hour.';
} else {
    $msg = reg_send_confirmation($conn, $row)
        ? 'Confirmation email sent to ' . $row['email'] . '.'
        : 'The email could not be sent right now. Please try again later or contact the registration desk.';
}

if ($fromStatusPage) {
    reg_flash(strpos($msg, 'sent to') !== false ? 'success' : 'warning', $msg);
    reg_redirect('../view-registration-status.php');
}
echo reg_h($msg);
