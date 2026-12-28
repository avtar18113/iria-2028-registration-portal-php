<?php
require_once __DIR__ . '/includes/registration_helpers.php';

if (!function_exists('reg_confirmation_email_subject')) {

    function reg_confirmation_email_subject(array $row): string
    {
        $rid = trim((string)($row['rid'] ?? ''));
        return (defined('CONF_NAME') ? CONF_NAME : 'IRIA') . ' Conference Registration Confirmation' . ($rid !== '' && $rid !== '0' ? ' - ' . $rid : '');
    }

    function reg_confirmation_email_html(array $row, string $sitepath, string $regPath): string
    {
        $td  = "style='padding:6px 8px;border:1px solid #ddd;'";
        $th  = "style='padding:8px;border:1px solid #ddd;background:#e8f8fa;color:#072f6b;text-align:center;'";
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

        // ---------------- Workshops (reg_send_confirmation() puts them in $row['_workshops'])
        $wsTable = '';
        if (!empty($row['_workshops'])) {
            $wsTable = "<tr><td colspan='2' {$th}><strong>Workshops</strong></td></tr>";
            foreach ($row['_workshops'] as $w) {
                $wsTable .= "<tr><td {$td}>" . reg_h($w['workshop_name']) . "</td><td {$td}>" . reg_h(reg_workshop_when($w)) . '</td></tr>';
            }
        }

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
        $conf        = defined('CONF_NAME') ? CONF_NAME : 'IRIA';

        return "
<table cellpadding='5' border='0' width='700' style='font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;'>
  <tr><td style='background:#0b4fa2;background-image:linear-gradient(135deg,#0b4fa2 0%,#072f6b 100%);padding:18px 20px;border-bottom:4px solid #f7941d;'>
    <table cellpadding='0' cellspacing='0' border='0' width='100%'><tr>
      <td width='76'><a href='" . reg_h($sitepath) . "' target='_blank'><img src='" . reg_h(defined('CONF_LOGO_URL') ? CONF_LOGO_URL : '') . "' width='64' height='64' alt='" . reg_h($conf) . "' style='display:block;border:0;border-radius:50%;background:#fff;'></a></td>
      <td style='color:#ffffff;font-family:Arial,Helvetica,sans-serif;'>
        <div style='font-size:22px;font-weight:bold;font-family:Georgia,serif;'>" . reg_h($conf) . "</div>
        <div style='font-size:12px;color:#ffe7a3;letter-spacing:1px;text-transform:uppercase;'>" . reg_h(defined('CONF_EDITION') ? CONF_EDITION : '') . "</div>
        <div style='font-size:12px;color:#c9eef2;'>" . reg_h((defined('CONF_DATES') ? CONF_DATES : '') . ' • ' . (defined('CONF_VENUE') ? CONF_VENUE : '')) . "</div>
      </td></tr></table>
  </td></tr>
  <tr><td>Dear " . reg_h($name) . ",<br><br>Thank you for registering for the <strong>" . reg_h($conf) . " Conference</strong>. Your registration details are below.</td></tr>
  <tr><td>
    <table cellspacing='0' cellpadding='0' width='100%' style='border-collapse:collapse;'>
      <tr><td colspan='2' {$th}><strong>Registration Details</strong></td></tr>
      {$detailRows}
      {$accTable}
      {$wsTable}
      <tr><td colspan='2' {$th}><strong>Fee Details</strong></td></tr>
      {$feeRows}
    </table>
  </td></tr>
  <tr><td>{$payment}</td></tr>
  <tr><td><strong>Download E-receipt:</strong> <a href='" . reg_h($receiptUrl) . "'>Click Here</a></td></tr>
  <tr><td style='background:#fff8e1;padding:10px;'>
    <strong>Workshops:</strong> " . (!empty($row['_workshops']) ? 'your workshops are listed above. You can book more from your registration status page while seats are available.' : 'workshop registration will open soon. As a registered delegate you can book workshops from your registration status page once it opens; we will inform you by email.') . "<br>
    <strong>Accompanying persons:</strong> you can add accompanying persons later (maximum 3 in total); the fee of the slab running at that time will apply.
  </td></tr>
  " . (!empty($row['_wa_group']['invite_link']) ? "<tr><td style='padding:12px 10px;background:#e9fbf0;border:1px solid #bfe9cf;'><strong>Join the Delegate WhatsApp Group:</strong> <a href='" . reg_h($row['_wa_group']['invite_link']) . "' style='color:#128c4a;font-weight:bold;'>" . reg_h($row['_wa_group']['group_name'] ?? ($conf . ' Delegate Group')) . "</a><br><span style='font-size:12px;color:#555;'>Conference updates and announcements are shared in this group.</span></td></tr>" : '') . "
  <tr><td>
    <br><strong>Regards,<br>" . reg_h($conf) . " Conference Secretariat</strong><br>
    " . nl2br(reg_h(defined('SECRETARIAT_ADDRESS') ? SECRETARIAT_ADDRESS : '')) . "<br><br>
    <strong>For Registration Queries:</strong><br>
    " . reg_h(defined('HELPDESK_PHONE') ? HELPDESK_PHONE : '') . "<br>
    Email: " . reg_h(defined('HELPDESK_EMAIL') ? HELPDESK_EMAIL : '') . "
  </td></tr>
</table>";
    }

    function reg_addon_email_subject(array $order): string
    {
        return (defined('CONF_NAME') ? CONF_NAME : 'IRIA') . ' — Add-on Payment Confirmation ' . $order['order_no'];
    }

    /** Confirmation for extra accompanying persons / workshops booked after registration. */
    function reg_addon_email_html(array $order, array $items, array $row, string $sitepath, string $regPath): string
    {
        $td   = "style='padding:6px 8px;border:1px solid #ddd;'";
        $th   = "style='padding:8px;border:1px solid #ddd;background:#e8f8fa;color:#072f6b;text-align:center;'";
        $conf = defined('CONF_NAME') ? CONF_NAME : 'IRIA';
        $regPath = rtrim($regPath, '/');
        $name = trim(($row['title'] ?? '') . '. ' . ($row['fname'] ?? '') . ' ' . ($row['lname'] ?? ''));

        $feeRows = '';
        foreach (reg_addon_fee_rows($order, $items) as [$label, $amount, $bold]) {
            $feeRows .= $bold
                ? "<tr><td {$td}><strong>" . reg_h($label) . "</strong></td><td {$td}><strong>" . reg_h($amount) . '</strong></td></tr>'
                : "<tr><td {$td}>" . reg_h($label) . "</td><td {$td}>" . reg_h($amount) . '</td></tr>';
        }
        $receipt = $regPath . '/addon-receipt.php?id=' . (int)$order['id'] . '&ref=' . rawurlencode((string)$order['ref_token']);
        $paidAt  = !empty($order['paid_at']) ? date('d M Y, h:i A', strtotime((string)$order['paid_at'])) : '';

        return "
<table cellpadding='5' border='0' width='700' style='font-family:Arial,Helvetica,sans-serif;font-size:14px;color:#222;'>
  <tr><td style='background:#0b4fa2;background-image:linear-gradient(135deg,#0b4fa2 0%,#072f6b 100%);padding:18px 20px;border-bottom:4px solid #f7941d;'>
    <table cellpadding='0' cellspacing='0' border='0' width='100%'><tr>
      <td width='76'><a href='" . reg_h($sitepath) . "' target='_blank'><img src='" . reg_h(defined('CONF_LOGO_URL') ? CONF_LOGO_URL : '') . "' width='64' height='64' alt='" . reg_h($conf) . "' style='display:block;border:0;border-radius:50%;background:#fff;'></a></td>
      <td style='color:#ffffff;font-family:Arial,Helvetica,sans-serif;'>
        <div style='font-size:22px;font-weight:bold;font-family:Georgia,serif;'>" . reg_h($conf) . "</div>
        <div style='font-size:12px;color:#ffe7a3;letter-spacing:1px;text-transform:uppercase;'>" . reg_h(defined('CONF_EDITION') ? CONF_EDITION : '') . "</div>
        <div style='font-size:12px;color:#c9eef2;'>" . reg_h((defined('CONF_DATES') ? CONF_DATES : '') . ' • ' . (defined('CONF_VENUE') ? CONF_VENUE : '')) . "</div>
      </td></tr></table>
  </td></tr>
  <tr><td>Dear " . reg_h($name) . ",<br><br>Thank you. Your payment for the following add-ons to registration <strong>" . reg_h($row['rid'] ?? '') . "</strong> is confirmed.</td></tr>
  <tr><td>
    <table cellspacing='0' cellpadding='0' width='100%' style='border-collapse:collapse;'>
      <tr><td colspan='2' {$th}><strong>Order " . reg_h($order['order_no']) . "</strong></td></tr>
      {$feeRows}
    </table>
  </td></tr>
  <tr><td>Amount Paid: <strong>INR " . number_format((int)$order['total_inr']) . "</strong><br>Transaction ID: <strong>" . reg_h($order['razorpay_payment_id'] ?? '') . "</strong>" . ($paidAt !== '' ? "<br>Payment Date: <strong>" . reg_h($paidAt) . "</strong>" : '') . "</td></tr>
  <tr><td><strong>Download Receipt:</strong> <a href='" . reg_h($receipt) . "'>Click Here</a></td></tr>
  <tr><td><br><strong>Regards,<br>" . reg_h($conf) . " Conference Secretariat</strong><br>
    For queries: " . reg_h(defined('HELPDESK_EMAIL') ? HELPDESK_EMAIL : '') . " • " . reg_h(defined('HELPDESK_PHONE') ? HELPDESK_PHONE : '') . "</td></tr>
</table>";
    }
}
