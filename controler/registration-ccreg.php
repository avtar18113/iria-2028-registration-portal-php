<?php
/**
 * controler/registration-ccreg.php
 *
 * Saves Indian + International registrations (form_type = india | international).
 * Category, membership, coupon and every fee are decided HERE from slab.php.
 * Nothing the browser sends about prices or verification is trusted.
 */
ob_start();

require_once __DIR__ . '/../db.php';   // config + helpers + session

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit;
}

// -----------------------------------------------------------------------------
// Form type
// -----------------------------------------------------------------------------
$formType = (string)($_POST['form_type'] ?? '');
if (!in_array($formType, reg_form_types(), true)) {
    $_SESSION['error'] = 'Invalid request. Please fill the form again.';
    header('Location: ../index.php');
    exit;
}
$meta = reg_form_meta($formType);

$fail = function (string $message) use ($formType): void {
    reg_controller_fail($formType, $message);
};

$in = function (string $key, int $max = 255): string {
    $v = trim(preg_replace('/\s+/u', ' ', (string)($_POST[$key] ?? '')));
    return reg_cut($v, $max);
};

$slab = reg_active_slab();
if (!$slab) {
    $fail('Registration is closed.');
}

// -----------------------------------------------------------------------------
// Email + existing record
// -----------------------------------------------------------------------------
$email = strtolower($in('email', 100));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $fail('Please enter a valid email address.');
}
$emailEsc = reg_esc($conn, $email);

$res = mysqli_query($conn, "SELECT srn, p_status FROM registration WHERE del = 0 AND email = '{$emailEsc}' ORDER BY srn DESC LIMIT 1");
if (!$res) {
    error_log('Registration lookup failed: ' . mysqli_error($conn));
    $fail('We could not check your registration right now. Please try again.');
}
$existing = mysqli_fetch_assoc($res) ?: null;
if ($existing && strtolower((string)$existing['p_status']) === 'success') {
    $fail('This email is already registered and paid. Please use "Check Registration Status" to view your registration.');
}

// -----------------------------------------------------------------------------
// Personal details
// -----------------------------------------------------------------------------
$title = $in('title', 10);
if (!in_array($title, ['Prof', 'Dr', 'Mr', 'Ms', 'Mrs'], true)) {
    $fail('Please select a title.');
}

$fname = $in('fname', 100);
if ($fname === '') {
    $fail('Please enter your first name.');
}
$lname     = $in('lname', 100);
$badgename = $in('badgename', 250);
if ($badgename === '') {
    $badgename = trim($fname . ' ' . $lname);
}

$gender = $in('gender', 10);
if (!in_array($gender, ['Male', 'Female', 'Other'], true)) {
    $fail('Please select gender.');
}

$age = filter_var($_POST['age'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 18, 'max_range' => 99]]);
if ($age === false) {
    $fail('Age must be between 18 and 99.');
}

$meal = $in('meal', 100);
if (!in_array($meal, ['', 'Veg.', 'Jain Food', 'Non Veg.'], true)) {
    $meal = '';
}

$medicalCouncilNo = $in('medical_council_no', 100);
$designation      = $in('designation', 100);
$institute        = $in('institute', 500);
$address          = reg_cut(trim((string)($_POST['address'] ?? '')), 1000);

$country = $in('country', 100);
if ($country === '') {
    $fail('Please select your country.');
}
if (!in_array($country, reg_countries(), true)) {
    $fail('Please select your country from the list.');
}
$countryIsIndia = $country === 'India';
if ($formType === 'international' && $countryIsIndia) {
    $fail('Delegates from India should use the Indian registration form.');
}

$state = $in('state', 100);
$city  = $in('city', 100);
if ($state === '' || $city === '') {
    $fail('Please enter your state and city.');
}

// Mobile = country dial code + national number, stored as digits (e.g. 919811111111) — ready for WhatsApp
$mobileCode = preg_replace('/\D+/', '', (string)($_POST['mobile_code'] ?? ''));
if (!in_array($mobileCode, reg_dial_codes(), true)) {
    $fail('Please select the country code of your mobile number.');
}
$mobileNo = ltrim(preg_replace('/\D+/', '', (string)($_POST['mobile'] ?? '')), '0');
if (strlen($mobileNo) > 10 && strpos($mobileNo, $mobileCode) === 0 && strlen($mobileNo) - strlen($mobileCode) >= 6) {
    $mobileNo = substr($mobileNo, strlen($mobileCode));   // number typed with the country code
}
$mobileOk = $mobileCode === '91'
    ? (bool)preg_match('/^[6-9]\d{9}$/', $mobileNo)
    : (strlen($mobileNo) >= 6 && strlen($mobileNo) <= 14 && strlen($mobileCode . $mobileNo) <= 15);
if (!$mobileOk) {
    $fail($mobileCode === '91'
        ? 'Please enter a valid 10-digit Indian mobile number.'
        : 'Please enter a valid mobile number (without the country code).');
}
$mobile = $mobileCode . $mobileNo;

$pincode = strtoupper($in('pincode', 20));
if ($countryIsIndia ? !preg_match('/^\d{6}$/', $pincode) : !preg_match('/^[A-Z0-9][A-Z0-9 \-]{1,9}$/', $pincode)) {
    $fail($countryIsIndia ? 'Please enter a 6 digit PIN code.' : 'Please enter a valid ZIP / postal code.');
}

// -----------------------------------------------------------------------------
// Membership — only a verification stored in the session by
// api/verify-membership.php counts. The browser's hidden fields are ignored.
// -----------------------------------------------------------------------------
$apiMember = $in('api_member', 10);
$memberChoices = $formType === 'india' ? ['Yes', 'No', 'PP'] : ['Yes', 'No'];
if (!in_array($apiMember, $memberChoices, true)) {
    $fail('Please tell us whether you are an IRIA member.');
}

$isMember     = false;
$membershipNo = '';
$memberType   = null;
$compCatKey   = null;   // Past President category key, from complementary_person_allow

if ($apiMember === 'PP') {
    // Past President — only an email match stored by api/verify-complimentary.php counts
    $vc   = reg_get_verified_comp();
    $comp = $vc ? reg_comp_lookup($conn, $vc['email']) : null;   // re-check: still active?
    if (!$vc || !$comp || (int)$comp['id'] !== (int)$vc['id']) {
        $fail('Your Past President verification has expired. Please verify your email again.');
    }
    if (strtolower($email) !== strtolower(trim((string)$comp['email']))) {
        $fail('Please use the verified email (' . $comp['email'] . ') for your Past President registration.');
    }
    $usedReg = reg_comp_used_registration($conn, $comp);
    if ($usedReg) {
        $fail('A complimentary registration is already confirmed for this email (' . $usedReg['rid'] . ').');
    }
    $compCatKey = reg_comp_category_key($comp);
    if ($compCatKey === null) {
        $fail('Your complimentary category is not set up yet. Please contact the registration desk.');
    }
    $isMember     = true;
    $memberType   = 'PP';
    $membershipNo = reg_cut((string)($comp['folio_no'] ?? ''), 50);
}

if ($apiMember === 'Yes') {
    $vm = reg_get_verified_member();
    if (!$vm) {
        $fail('Your membership verification has expired. Please verify your membership again.');
    }
    $isMember     = true;
    $membershipNo = reg_cut($vm['membership_no'], 50);
    $memberType   = reg_member_type($membershipNo);

    // One membership number = one paid registration
    $noEsc = reg_esc($conn, $membershipNo);
    $dup = mysqli_query($conn, "SELECT srn FROM registration WHERE del = 0 AND p_status = 'success' AND membership_no = '{$noEsc}' AND email <> '{$emailEsc}' LIMIT 1");
    if ($dup && mysqli_num_rows($dup) > 0) {
        $fail('This membership number is already used for another paid registration. Please contact the registration desk.');
    }
}

// -----------------------------------------------------------------------------
// Category
// -----------------------------------------------------------------------------
$categories = reg_categories_for($formType, $slab);
$catKey     = $in('reg_cat', 30);
$allowed    = $compCatKey !== null
    ? [$compCatKey]                                                   // Past President: only that category
    : reg_allowed_category_keys($formType, $categories, $isMember, $memberType);
if (!in_array($catKey, $allowed, true)) {
    $fail('Please select a valid registration category.');
}
$category = $categories[$catKey];

// -----------------------------------------------------------------------------
// Accompanying persons (max $REG_MAX_ACCOMPANY)
// -----------------------------------------------------------------------------
$accCount = filter_var($_POST['total_accompany'] ?? '', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 0, 'max_range' => (int)$REG_MAX_ACCOMPANY],
]);
if ($accCount === false) {
    $fail('Please select the number of accompanying persons (0 to ' . (int)$REG_MAX_ACCOMPANY . ').');
}

$acc = [];
for ($i = 1; $i <= 3; $i++) {
    $active = $i <= $accCount;
    $name   = $active ? $in("a{$i}name", 60) : '';
    $ageA   = $active ? substr(preg_replace('/\D+/', '', (string)($_POST["a{$i}age"] ?? '')), 0, 3) : '';
    if ($active && $name === '') {
        $fail("Please enter the name of accompanying person {$i}.");
    }
    $acc[$i] = ['name' => $name, 'age' => $ageA];
}

if (empty($_POST['termsCheck'])) {
    $fail('Please accept the Terms and Conditions.');
}

// -----------------------------------------------------------------------------
// Coupon (optional) — re-checked here, never taken from the browser
// -----------------------------------------------------------------------------
$regFee      = (float)$category['price'];
$couponCode  = null;
$couponPrice = null;

$rawCoupon = trim((string)($_POST['coupon_code'] ?? ''));
if ($rawCoupon !== '') {
    $cc = reg_check_coupon($conn, $rawCoupon, $formType, $catKey, (float)$category['price']);
    if (!$cc['ok']) {
        $fail($cc['message']);
    }
    $couponCode  = $cc['code'];
    $couponPrice = $cc['price'];
    $regFee      = $cc['price'];
}

// -----------------------------------------------------------------------------
// Workshops chosen on the form (only when workshop registration is open)
// -----------------------------------------------------------------------------
$wsItems = [];
$wsIds   = (isset($_POST['workshops']) && is_array($_POST['workshops'])) ? $_POST['workshops'] : [];
if ($wsIds && reg_workshops_during_registration()) {
    $wsCheck = reg_validate_workshops($conn, $wsIds, [], $existing ? (int)$existing['srn'] : 0);
    if (!$wsCheck['ok']) {
        $fail($wsCheck['message']);
    }
    $wsItems = $wsCheck['items'];
}
$wsFees = array_map(function ($w) use ($formType) { return reg_workshop_fee($w, $formType); }, $wsItems);

// -----------------------------------------------------------------------------
// Fees
// -----------------------------------------------------------------------------
$calc = reg_calculate($formType, $regFee, reg_accompany_fee($formType, $slab), (int)$accCount, $wsFees);
$inr  = $calc['inr'];
$usd  = $calc['usd'];

if ($inr['gtotal'] <= 0 && !in_array($category['member_type'] ?? null, ['EM', 'PP'], true)) {
    $fail('The fee could not be calculated. Please contact the registration desk.');
}

// -----------------------------------------------------------------------------
// Save
// -----------------------------------------------------------------------------
$refid = strtoupper(bin2hex(random_bytes(4)));

$data = [
    'title'               => $title,
    'fname'               => $fname,
    'lname'               => $lname,
    'gender'              => $gender,
    'age'                 => (int)$age,
    'meal'                => $meal,
    'mobile'              => $mobile,
    'mobile_code'         => $mobileCode,
    'email'               => $email,
    'api_member'          => $apiMember,
    'membership_no'       => $membershipNo,
    'verified_member_id'  => $isMember ? 1 : 0,
    'member_type'         => $memberType,
    'medical_council_no'  => $medicalCouncilNo,
    'designation'         => $designation,
    'institute'           => $institute,
    'badgename'           => $badgename,
    'address'             => $address,
    'country'             => $country,
    'state'               => $state,
    'city'                => $city,
    'pincode'             => $pincode,
    'regTyp'              => $meta['label'],          // Indian / International
    'regCat'              => $category['label'],
    'reg_fee'             => $inr['reg_fee'],         // INR (amount charged)
    'total_accompany'     => (int)$accCount,
    'accPerson'           => (int)$accCount,
    'a1name'              => $acc[1]['name'],
    'a1age'               => $acc[1]['age'],
    'accFee1'             => $acc[1]['name'] !== '' ? $inr['acc_fee_each'] : 0,
    'a2name'              => $acc[2]['name'],
    'a2age'               => $acc[2]['age'],
    'accFee2'             => $acc[2]['name'] !== '' ? $inr['acc_fee_each'] : 0,
    'a3name'              => $acc[3]['name'],
    'a3age'               => $acc[3]['age'],
    'accFee3'             => $acc[3]['name'] !== '' ? $inr['acc_fee_each'] : 0,
    'accompany_fee'       => (string)$inr['acc_fee_each'],
    'accompany_total_fee' => (string)$inr['acc_total'],
    'acc_total'           => $inr['acc_total'],
    'workshop_total'      => $inr['workshop_total'],
    'usd_workshop_total'  => $usd['workshop_total'] ?? null,
    'total'               => $inr['subtotal'],
    'gst'                 => $inr['gst'],
    'gtotal'              => $inr['gtotal'],
    'currency'            => $calc['currency'],
    'exchange_rate'       => $calc['exchange_rate'],
    'usd_reg_fee'         => $usd['reg_fee'] ?? null,
    'usd_acc_fee'         => $usd['acc_fee_each'] ?? null,
    'usd_total'           => $usd['subtotal'] ?? null,
    'usd_gst'             => $usd['gst'] ?? null,
    'usd_gtotal'          => $usd['gtotal'] ?? null,
    'coupon_code'         => $couponCode,
    'coupon_price'        => $couponPrice,
    'refid'               => $refid,
    'p_status'            => 'Pending',
    'ref'                 => CONF_NAME,
    'reg_mode'            => 'Online',
    'payment_mode'        => 'Payment Gateway',
    'sendmail'            => '0',
    'dateUpdated'         => date('Y-m-d H:i:s'),
];
if (!$existing) {
    $data['dateCreated'] = date('Y-m-d H:i:s');
}
if (reg_has_column($conn, 'registration', 'reg_slab')) {   // added by sql/admin.sql
    $data['reg_slab'] = (string)$slab['key'];           // slab the fee was charged at
}

$parts = [];
foreach ($data as $col => $val) {
    if ($val === null) {
        $parts[] = "`{$col}` = NULL";
    } elseif (is_int($val)) {
        $parts[] = "`{$col}` = {$val}";
    } elseif (is_float($val)) {
        $parts[] = "`{$col}` = " . sprintf('%.4F', $val);
    } else {
        $parts[] = "`{$col}` = '" . reg_esc($conn, $val) . "'";
    }
}
$set = implode(', ', $parts);

if ($existing) {
    $srn = (int)$existing['srn'];
    $sql = "UPDATE registration SET {$set} WHERE srn = {$srn} AND del = 0";
} else {
    $sql = "INSERT INTO registration SET {$set}";
}

if (!mysqli_query($conn, $sql)) {
    $dbError = mysqli_error($conn);
    error_log('Registration save failed: ' . $dbError);
    $msg = 'We could not save your registration. Please try again or contact the registration desk.';
    if (reg_debug_mode()) {   // localhost only: show the real reason
        $missing = reg_missing_columns($conn, 'registration', array_keys($data));
        $msg .= $missing
            ? ' [Developer] Missing column(s) in `registration`: ' . implode(', ', $missing) . ' — run sql/upgrade_add_missing_columns.sql'
            : ' [Developer] ' . $dbError;
    }
    $fail($msg);
}
if (!$existing) {
    $srn = (int)mysqli_insert_id($conn);
}

// Replace this delegate's unpaid workshop choices and hold the seats while they pay
mysqli_query($conn, "DELETE FROM workshop_registrations WHERE srn = {$srn} AND source = 'registration' AND status = 'pending'");
foreach ($wsItems as $i => $w) {
    $wid    = (int)$w['id'];
    $feeInr = (int)$inr['workshop_fees'][$i];
    $feeUsd = $usd ? sprintf('%.2F', $usd['workshop_fees'][$i]) : 'NULL';
    $hold   = reg_hold_minutes();
    mysqli_query($conn, "INSERT INTO workshop_registrations (srn, workshop_id, source, status, fee_inr, fee_usd, hold_expires_at)
        VALUES ({$srn}, {$wid}, 'registration', 'pending', {$feeInr}, {$feeUsd}, NOW() + INTERVAL {$hold} MINUTE)");
}

unset($_SESSION['reg_old']);
$_SESSION['email']  = $email;
$_SESSION['srn']    = $srn;
$_SESSION['refid']  = $refid;
$_SESSION['gtotal'] = $inr['gtotal'];

session_write_close();
header('Location: ../check-out.php');
exit;
