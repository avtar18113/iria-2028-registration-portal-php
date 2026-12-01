<?php
/**
 * registration_confirmation_email_template.php
 *
 * Builds the confirmation email for a PAID (or complimentary) registration.
 * Used by controler/email_script.php after payment AND by the admin
 * "resend confirmation" action — both go through reg_send_confirmation()
 * in includes/mailer.php, so the email is always identical.
 */
require_once __DIR__ . '/includes/registration_helpers.php';

if (!function_exists('reg_confirmation_email_subject')) {

    function reg_confirmation_email_subject(array $row): string
    {
        $rid = trim((string)($row['rid'] ?? ''));
        return (defined('CONF_NAME') ? CONF_NAME : 'IRIA 2028') . ' Conference Registration Confirmation' . ($rid !== '' && $rid !== '0' ? ' - ' . $rid : '');
    }

    function reg_confirmation_email_html(array $row, string $sitepath, string $regPath): string
    {
        $td  = "style='padding:6px 8px;border:1px solid #ddd;'";
        $th  = "style='padding:8px;border:1px solid #ddd;background:#f2f2f2;text-align:center;'";
        $regPath = rtrim($regPath, '/');

        $name = trim(($row['title'] ?? '') . ' ' . ($row['fname'] ?? '') . ' ' . ($row['lname'] ?? ''));
        $rid  = (string)($row['rid'] ?? '');

        // ---------------- Registration details
        $details = [
            'Registration ID'       => ($rid !== '' && $rid !== '0') ? $rid : '-',
            'Name'                  => $name,
            'Email'                 => $row['email'] ?? '',
            'Mobile / WhatsApp'     => reg_display_mobile($row),
            'Country'               => $row['country'] ?? '',
            'Registration Type'     => $row['regTyp'] ?? '',
            'Registration Category' => $row['regCat'] ?? '',
        ];
        if (!empty($row['membership_no'])) {
            $details['Membership No.'] = $row['membership_no'];
        }

        $detailRows = '';
        foreach ($details as $k => $v) {
            $detailRows .= "<tr><td {$td}>" . reg_h($k) . "</td><td {$td}>" . reg_h($v) . '</td></tr>';
        }

        // ---------------- Accompanying persons
        $accRows = '';
        $i = 1;
        for ($n = 1; $n <= 3; $n++) {
            $an = trim((string)($row["a{$n}name"] ?? ''));
            if ($an === '') {
                continue;
            }
            $accRows .= "<tr><td {$td}>" . $i++ . '. ' . reg_h($an) . "</td><td {$td}>" . reg_h($row["a{$n}age"] ?? '') . '</td></tr>';
        }
        $accTable = $accRows === '' ? '' : "
            <tr><td colspan='2' {$th}><strong>Accompanying Persons</strong></td></tr>
            <tr><td {$td}><strong>Name</strong></td><td {$td}><strong>Age</strong></td></tr>
            {$accRows}";

        // ---------------- Fees
        $feeRows = '';
        foreach (reg_fee_rows($row) as [$label, $amount, $bold]) {
            $l = reg_h($label);
            $a = reg_h($amount);
            $feeRows .= $bold
                ? "<tr><td {$td}><strong>{$l}</strong></td><td {$td}><strong>{$a}</strong></td></tr>"
                : "<tr><td {$td}>{$l}</td><td {$td}>{$a}</td></tr>";
        }

        // ---------------- Payment
        $gtotal = (int)($row['gtotal'] ?? 0);
        $mode   = (string)($row['payment_mode'] ?? '');
        if ($mode === 'UPI') {
            $txn = (string)($row['utr_id'] ?? '');
        } elseif ($mode === 'Cash') {
            $txn = '';
        } else {
            $txn = (string)($row['razorpay_payment_id'] ?? '');
        }
        $paidText = $gtotal > 0 ? 'INR ' . number_format($gtotal) : 'Complimentary';
        $paidAt   = !empty($row['paid_at']) ? date('d M Y, h:i A', strtotime((string)$row['paid_at'])) : '';

        $payment = "Amount Paid: <strong>" . reg_h($paidText) . "</strong><br>"
                 . ($gtotal > 0 ? "Payment Mode: <strong>" . reg_h($mode) . "</strong><br>" : '')
                 . "Payment Status: <strong>" . reg_h($row['p_status'] ?? '') . "</strong>"
                 . ($txn !== '' ? "<br>Transaction ID: <strong>" . reg_h($txn) . "</strong>" : '')
                 . ($paidAt !== '' ? "<br>Payment Date: <strong>" . reg_h($paidAt) . "</strong>" : '');

        $srn         = (int)($row['srn'] ?? 0);
        $receiptUrl  = $regPath . '/receipt.php?srn=' . $srn . '&ref=' . rawurlencode((string)($row['refid'] ?? ''));
        $headerImage = $regPath . '/assets/img/iria_header.jpg';
        $conf        = defined('CONF_NAME') ? CONF_NAME : 'IRIA 2028';

        return "
<table cellpadding='5' border='0' width='700' style='font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;'>
  <tr><td>
    <a href='" . reg_h($sitepath) . "' target='_blank'><img src='" . reg_h($headerImage) . "' width='700' alt='" . reg_h($conf) . "' style='display:block;border:0;'></a>
  </td></tr>
  <tr><td>Dear " . reg_h($name) . ",<br><br>Thank you for registering for the <strong>" . reg_h($conf) . " Conference</strong>. Your registration details are below.</td></tr>
  <tr><td>
    <table cellspacing='0' cellpadding='0' width='100%' style='border-collapse:collapse;'>
      <tr><td colspan='2' {$th}><strong>Registration Details</strong></td></tr>
      {$detailRows}
      {$accTable}
      <tr><td colspan='2' {$th}><strong>Fee Details</strong></td></tr>
      {$feeRows}
    </table>
  </td></tr>
  <tr><td>{$payment}</td></tr>
  <tr><td><strong>Download E-receipt:</strong> <a href='" . reg_h($receiptUrl) . "'>Click Here</a></td></tr>
  <tr><td style='background:#fff8e1;padding:10px;'>
    <strong>Workshops:</strong> Workshop registration will open soon. As a registered delegate you will be able to book workshops once it opens; we will inform you by email.<br>
    <strong>Accompanying persons:</strong> you can add accompanying persons later (maximum 3 in total); the fee of the slab running at that time will apply.
  </td></tr>
  <tr><td><strong>Join the WhatsApp Group:</strong> <a href='https://chat.whatsapp.com/KoliYhkt0gjLcMoTR17Zzc'>IRIA 2028 Delegate Group</a></td></tr>
  <tr><td>
    <br><strong>Regards,<br>" . reg_h($conf) . "<br>Conference Secretariat:</strong><br>
    Mahajan Imaging &amp; Labs, C-6/8, Safdarjung Development Area, New Delhi-110016<br>
    Email: iriadelhi2028@gmail.com<br><br>
    <strong>For Registration Queries:</strong><br>
    Vyas +91 98212 79003<br>
    Email: registration@concepttc.com
  </td></tr>
</table>";
    }
}
