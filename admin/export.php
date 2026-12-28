<?php
/**
 * admin/export.php — CSV of the filtered registrations (opens in Excel).
 * Same filters as the list; Success only by default.
 */
require_once __DIR__ . '/_bootstrap.php';

adm_require('export');

$f     = adm_filters();
$where = adm_filter_where($conn, $f);
$res   = mysqli_query($conn, "SELECT r.* FROM registration r WHERE {$where} ORDER BY r.reg_no, r.srn");

// Workshops per registration (paid)
$ws = [];
$wr = @mysqli_query($conn, "SELECT wr.srn, GROUP_CONCAT(w.workshop_name ORDER BY w.day_no SEPARATOR '; ') AS names
                            FROM workshop_registrations wr JOIN workshops w ON w.id = wr.workshop_id
                            WHERE wr.status = 'paid' GROUP BY wr.srn");
while ($wr && ($x = mysqli_fetch_assoc($wr))) {
    $ws[(int)$x['srn']] = $x['names'];
}

adm_log('export', null, 'Exported registrations (' . ($f['status']) . ')', $f);

$name = 'iria2028-registrations-' . $f['status'] . '-' . date('Ymd-His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");   // UTF-8 BOM so Excel shows ₹ and names correctly

/** Excel would run a cell that starts with = + - @ as a formula. */
$cell = function ($v) {
    $v = (string)$v;
    return ($v !== '' && strpbrk($v[0], "=+-@\t\r") !== false) ? "'" . $v : $v;
};

$cols = [
    'Reg ID' => 'rid', 'SRN' => 'srn', 'Status' => '_status', 'Mode' => 'reg_mode', 'Form' => 'regTyp', 'Category' => 'regCat', 'Slab' => '_slab',
    'Title' => 'title', 'First Name' => 'fname', 'Last Name' => 'lname', 'Badge Name' => 'badgename', 'Gender' => 'gender', 'Age' => 'age',
    'Email' => 'email', 'Mobile' => '_mobile', 'Meal' => 'meal', 'Membership No' => 'membership_no', 'Member Type' => 'member_type',
    'Medical Council No' => 'medical_council_no', 'Designation' => 'designation', 'Institute' => 'institute',
    'Address' => 'address', 'City' => 'city', 'State' => 'state', 'Country' => 'country', 'Pincode' => 'pincode',
    'Accompanying (total)' => 'total_accompany', 'Accompanying 1' => 'a1name', 'Accompanying 2' => 'a2name', 'Accompanying 3' => 'a3name',
    'Workshops' => '_workshops', 'Currency' => 'currency', 'Registration Fee (INR)' => 'reg_fee', 'Accompanying Fee (INR)' => 'acc_total',
    'Workshop Fee (INR)' => 'workshop_total', 'Subtotal (INR)' => 'total', 'GST (INR)' => 'gst', 'Total (INR)' => 'gtotal',
    'Total (USD)' => 'usd_gtotal', 'Coupon' => 'coupon_code', 'Payment Mode' => 'payment_mode', 'Payment ID' => 'razorpay_payment_id',
    'Reference / UTR' => 'utr_id', 'Paid At' => 'paid_at', 'Created At' => 'dateCreated', 'Admin Note' => 'admin_note',
];
fputcsv($out, array_keys($cols));
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $line = [];
    foreach ($cols as $col) {
        switch ($col) {
            case '_status':    $v = ADM_STATUSES[adm_status_key($r)]; break;
            case '_slab':      $s = adm_slab_of_row($r); $v = $s ? $s['name'] : ''; break;
            case '_mobile':    $v = ltrim(reg_display_mobile($r), '+'); break;
            case '_workshops': $v = $ws[(int)$r['srn']] ?? ''; break;
            case 'rid':        $v = ($r['rid'] && $r['rid'] !== '0') ? $r['rid'] : ''; break;
            default:           $v = $r[$col] ?? '';
        }
        $line[] = $cell($v);
    }
    fputcsv($out, $line);
}
fclose($out);
