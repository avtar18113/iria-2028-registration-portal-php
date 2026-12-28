<?php
/**
 * admin/_actions.php — status changes, contact validation and resend, shared by
 * registration.php and offline.php.
 */

const ADM_TITLES  = ['Dr' => 'Dr.', 'Prof' => 'Prof.', 'Mr' => 'Mr.', 'Ms' => 'Ms.', 'Mrs' => 'Mrs.'];
const ADM_GENDERS = ['Male', 'Female', 'Other'];
const ADM_MEALS   = ['' => '—', 'Veg.' => 'Veg.', 'Jain Food' => 'Jain Food', 'Non Veg.' => 'Non Veg.'];

/**
 * Read and validate contact fields from POST.
 * Returns [data(array of registration columns), errors(array)].
 */
function adm_read_contact(array $p, string $formType, int $accSlots): array
{
    $e   = [];
    $get = function (string $k, int $max = 250) use ($p) { return trim(mb_substr((string)($p[$k] ?? ''), 0, $max)); };

    $d = [
        'title'              => $get('title', 10),
        'fname'              => $get('fname', 100),
        'lname'              => $get('lname', 100),
        'badgename'          => $get('badgename', 250),
        'gender'             => $get('gender', 20),
        'age'                => (int)$get('age', 3),
        'meal'               => $get('meal', 30),
        'email'              => strtolower($get('email', 100)),
        'medical_council_no' => $get('medical_council_no', 100),
        'designation'        => $get('designation', 100),
        'institute'          => $get('institute', 500),
        'address'            => $get('address', 1000),
        'city'               => $get('city', 100),
        'state'              => $get('state', 100),
        'country'            => $get('country', 100),
        'pincode'            => $get('pincode', 20),
    ];
    if (!isset(ADM_TITLES[$d['title']])) { $e[] = 'Choose a title.'; }
    if ($d['fname'] === '' || !preg_match("/^[\\p{L} .'-]+$/u", $d['fname'])) { $e[] = 'Enter a valid first name.'; }
    if ($d['lname'] !== '' && !preg_match("/^[\\p{L} .'-]+$/u", $d['lname'])) { $e[] = 'Enter a valid last name.'; }
    if ($d['badgename'] === '') { $d['badgename'] = trim(ADM_TITLES[$d['title']] . ' ' . $d['fname'] . ' ' . $d['lname']); }
    if (!in_array($d['gender'], ADM_GENDERS, true)) { $e[] = 'Choose a gender.'; }
    if ($d['age'] < 18 || $d['age'] > 100) { $e[] = 'Age must be between 18 and 100.'; }
    if (!array_key_exists($d['meal'], ADM_MEALS)) { $d['meal'] = ''; }
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) { $e[] = 'Enter a valid email.'; }

    $countries = array_column(reg_country_list(), 'name');
    if (!in_array($d['country'], $countries, true)) { $e[] = 'Choose a country from the list.'; }
    if ($formType === 'international' && $d['country'] === 'India') { $e[] = 'The International form is not for India.'; }

    // Mobile: dial code + number, stored as digits "919811111111"
    $code = preg_replace('/\D/', '', $get('mobile_code', 6));
    $num  = preg_replace('/\D/', '', $get('mobile_number', 20));
    if ($code === '' || !in_array($code, array_map('strval', reg_dial_codes()), true)) {
        $e[] = 'Choose the mobile country code.';
    } elseif ($code === '91' && !preg_match('/^[6-9]\d{9}$/', $num)) {
        $e[] = 'Enter a valid 10-digit Indian mobile number.';
    } elseif ($code !== '91' && (strlen($num) < 6 || strlen($num) > 14)) {
        $e[] = 'Enter a valid mobile number (6–14 digits).';
    }
    $d['mobile_code'] = $code;
    $d['mobile']      = $code . $num;

    if ($d['country'] === 'India' && $d['pincode'] !== '' && !preg_match('/^\d{6}$/', $d['pincode'])) {
        $e[] = 'Enter a 6-digit pincode.';
    }

    for ($i = 1; $i <= 3; $i++) {
        if ($i <= $accSlots) {
            $d["a{$i}name"] = $get("a{$i}name", 60);
            $age = $get("a{$i}age", 3);
            $d["a{$i}age"] = $age === '' ? '' : (string)max(0, min(110, (int)$age));
            if ($d["a{$i}name"] === '') { $e[] = "Enter the name of accompanying person #{$i}."; }
        }
    }
    return [$d, $e];
}

/** Split stored "919811111111" into [code, number]. */
function adm_split_mobile(array $row): array
{
    $m    = preg_replace('/\D/', '', (string)($row['mobile'] ?? ''));
    $code = preg_replace('/\D/', '', (string)($row['mobile_code'] ?? ''));
    if ($code !== '' && strpos($m, $code) === 0) {
        return [$code, substr($m, strlen($code))];
    }
    return [$code, $m];
}

/** UPDATE registration SET ... from an array. */
function adm_update_registration(mysqli $conn, int $srn, array $data): bool
{
    $set = [];
    foreach ($data as $col => $val) {
        $col = preg_replace('/[^a-zA-Z0-9_]/', '', $col);
        $set[] = $val === null ? "`{$col}` = NULL" : (is_int($val) ? "`{$col}` = {$val}" : "`{$col}` = '" . reg_esc($conn, (string)$val) . "'");
    }
    $set[] = 'dateUpdated = NOW()';
    return (bool)mysqli_query($conn, 'UPDATE registration SET ' . implode(', ', $set) . " WHERE srn = {$srn} AND del = 0");
}

/** Allowed next statuses for the current one. Success can only be cancelled. */
function adm_next_statuses(string $current): array
{
    switch ($current) {
        case 'success':   return ['cancelled'];
        case 'cancelled': return ['success', 'pending'];
        default:          return array_values(array_diff(array_keys(ADM_STATUSES), [$current]));
    }
}

/**
 * Change a registration's status.
 * $o: mode, reference, paid_at, note, send_email (bool), send_wa (bool)
 * Returns [ok(bool), message(string)].
 */
function adm_change_status(mysqli $conn, array $row, string $new, array $o): array
{
    $srn = (int)$row['srn'];
    $old = adm_status_key($row);
    $note = trim(mb_substr((string)($o['note'] ?? ''), 0, 250));

    if (!isset(ADM_STATUSES[$new]) || $new === $old) {
        return [false, 'Choose a new status.'];
    }
    if (!in_array($new, adm_next_statuses($old), true)) {
        return [false, 'A ' . ADM_STATUSES[$old] . ' registration cannot be set to ' . ADM_STATUSES[$new] . ($old === 'success' ? '. Cancel it instead.' : '.')];
    }
    if ($note === '') {
        return [false, 'Please write a reason / remark for the status change.'];
    }

    if ($new === 'success') {
        $mode = (string)($o['mode'] ?? '');
        $ref  = trim(mb_substr((string)($o['reference'] ?? ''), 0, 100));
        if (!in_array($mode, ADM_PAYMENT_MODES, true)) {
            return [false, 'Choose the payment mode.'];
        }
        if ($ref === '' && $mode !== 'Complimentary') {
            return [false, 'Enter the payment reference (UTR / cheque no. / receipt no.).'];
        }
        $paidAt = (string)($o['paid_at'] ?? '');
        if ($paidAt === '' || !strtotime($paidAt) || strtotime($paidAt) > time() + 86400) {
            return [false, 'Enter a valid payment date.'];
        }
        $result = reg_mark_paid($conn, $srn, [
            'method' => 'Manual', 'mode' => $mode, 'reference' => $ref !== '' ? $ref : 'Complimentary',
            'paid_at' => date('Y-m-d H:i:s', strtotime($paidAt)),
        ]);
        if (!$result['row'] || !reg_is_paid($result['row'])) {
            return [false, 'The registration could not be confirmed. Please try again.'];
        }
        adm_update_registration($conn, $srn, ['admin_note' => $note]);
        reg_log_payment($conn, $srn, 'admin_marked_paid', null, null, ['mode' => $mode, 'reference' => $ref, 'by' => adm_user()['name'] ?? '']);
        $paid = reg_fetch_row($conn, $srn);
        $sent = [];
        if (!empty($o['send_email']) && reg_send_confirmation($conn, $paid)) { $sent[] = 'email'; }
        if (!empty($o['send_wa']) && reg_wa_send_confirmation($conn, $paid, true)) { $sent[] = 'WhatsApp'; }
        adm_log('status_change', $srn, ADM_STATUSES[$old] . ' → Success (' . $mode . ')', [
            'from' => $old, 'to' => 'success', 'mode' => $mode, 'reference' => $ref, 'paid_at' => $paidAt, 'note' => $note, 'sent' => $sent,
        ]);
        return [true, 'Registration confirmed as ' . $paid['rid'] . '.' . ($sent ? ' Confirmation sent by ' . implode(' and ', $sent) . '.' : '')];
    }

    mysqli_begin_transaction($conn);
    $ok = adm_update_registration($conn, $srn, ['p_status' => ADM_STATUSES[$new] === 'Pending' ? 'Pending' : $new, 'admin_note' => $note]);
    $freed = [];
    if ($ok && $new === 'cancelled') {
        // Release workshop seats and a Past President's free entry
        mysqli_query($conn, "UPDATE workshop_registrations SET status = 'cancelled', hold_expires_at = NULL WHERE srn = {$srn} AND status IN ('paid', 'pending')");
        $n = mysqli_affected_rows($conn);
        if ($n > 0) { $freed[] = $n . ' workshop seat(s)'; }
        @mysqli_query($conn, "UPDATE complementary_person_allow SET registered_srn = NULL, registered_at = NULL WHERE registered_srn = {$srn}");
        if (mysqli_affected_rows($conn) > 0) { $freed[] = 'Past President entry'; }
    }
    if (!$ok) {
        mysqli_rollback($conn);
        return [false, 'The status could not be saved.'];
    }
    mysqli_commit($conn);
    adm_log('status_change', $srn, ADM_STATUSES[$old] . ' → ' . ADM_STATUSES[$new], ['from' => $old, 'to' => $new, 'note' => $note, 'released' => $freed]);
    return [true, 'Status changed to ' . ADM_STATUSES[$new] . '.' . ($freed ? ' Released: ' . implode(', ', $freed) . '.' : '')];
}
