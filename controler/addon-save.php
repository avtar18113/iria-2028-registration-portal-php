<?php
/**
 * controler/addon-save.php — creates an add-on order (extra accompanying persons and/or
 * workshops) for a confirmed registration and opens Razorpay Checkout.
 */
ob_start();
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/addons.php';
require_once __DIR__ . '/../includes/razorpay.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reg_redirect('../add-ons.php');
}

$srn = (int)($_SESSION['status_srn'] ?? 0);
$row = reg_fetch_row($conn, $srn);
if (!$row || !reg_is_paid($row)) {
    reg_redirect('../view-registration-status.php');
}
$back = function (string $msg): void {
    reg_flash('danger', $msg);
    reg_redirect('../add-ons.php');
};

$slab = reg_active_slab();

// ---- accompanying persons
$persons = [];
$want = (int)($_POST['acc_count'] ?? 0);
if ($want > 0) {
    if (!reg_accompany_addon_enabled() || !$slab) {
        $back('Adding accompanying persons is not open right now.');
    }
    if ($want > reg_accompany_slots_left($row)) {
        $back('You can add at most ' . reg_accompany_slots_left($row) . ' more accompanying person(s).');
    }
    for ($i = 1; $i <= $want; $i++) {
        $name = reg_cut(trim(preg_replace('/\s+/u', ' ', (string)($_POST["p{$i}name"] ?? ''))), 60);
        if ($name === '') {
            $back("Please enter the name of person #{$i}.");
        }
        $persons[] = ['name' => $name, 'age' => (string)($_POST["p{$i}age"] ?? '')];
    }
}

// ---- workshops
$wsItems = [];
$wsIds = (isset($_POST['workshops']) && is_array($_POST['workshops'])) ? $_POST['workshops'] : [];
if ($wsIds) {
    if (!reg_workshops_after_registration()) {
        $back('Workshop booking is not open right now.');
    }
    $check = reg_validate_workshops($conn, $wsIds, reg_workshops_booked_ids($conn, $srn), 0);
    if (!$check['ok']) {
        $back($check['message']);
    }
    $wsItems = $check['items'];
}

if (!$persons && !$wsItems) {
    $back('Please add a person or choose a workshop.');
}
if (!$slab) {
    // workshop-only orders still need the GST/USD settings, which live in slab.php — fine without a slab
    $slab = ['india' => ['accompany' => 0], 'international' => ['accompany' => 0]];
}

$created = reg_addon_create($conn, $row, $persons, $wsItems, $slab);
if (!$created['ok']) {
    $back($created['message']);
}
$order = reg_addon_fetch($conn, $created['order_id']);

$rzp = rzp_create_order((int)$order['total_inr'] * 100, $order['order_no'], [
    'srn'      => (string)$srn,
    'addon_id' => (string)$order['id'],
    'type'     => 'addon',
]);
if (!$rzp['ok'] || empty($rzp['data']['id'])) {
    error_log('Razorpay add-on order failed for ' . $order['order_no'] . ': ' . $rzp['error']);
    reg_log_payment($conn, $srn, 'addon_order_failed', null, null, $rzp['data'] ?: $rzp['error']);
    mysqli_query($conn, "UPDATE addon_orders SET payment_status = 'failed' WHERE id = " . (int)$order['id']);
    mysqli_query($conn, "UPDATE workshop_registrations SET status = 'cancelled' WHERE addon_order_id = " . (int)$order['id']);
    $back('Could not start the payment. Please try again in a moment.');
}

$rzpOrderId = (string)$rzp['data']['id'];
mysqli_query($conn, "UPDATE addon_orders SET razorpay_order_id = '" . reg_esc($conn, $rzpOrderId) . "' WHERE id = " . (int)$order['id']);
reg_log_payment($conn, $srn, 'addon_order_created', $rzpOrderId, null, ['addon_id' => (int)$order['id'], 'amount' => (int)$order['total_inr']]);

$what = array_filter([
    $persons ? count($persons) . ' accompanying person' . (count($persons) > 1 ? 's' : '') : '',
    $wsItems ? count($wsItems) . ' workshop' . (count($wsItems) > 1 ? 's' : '') : '',
]);

$amountInr   = (int)$order['total_inr'];
$verifyUrl   = './addon_verify_payment.php';
$backUrl     = '../add-ons.php';
$payTitle    = 'Pay for your add-ons';
$paySubtitle = $row['rid'] . ' • ' . implode(' + ', $what);
$checkout = [
    'key'         => RAZORPAY_KEY_ID,
    'amount'      => $amountInr * 100,
    'currency'    => 'INR',
    'name'        => CONF_NAME,
    'description' => 'Add-ons for ' . $row['rid'] . ': ' . implode(' + ', $what),
    'order_id'    => $rzpOrderId,
    'prefill'     => ['name' => trim($row['fname'] . ' ' . $row['lname']), 'email' => (string)$row['email'], 'contact' => (string)$row['mobile']],
    'notes'       => ['srn' => (string)$srn, 'addon_id' => (string)$order['id']],
    'theme'       => ['color' => '#065F46'],
];
include __DIR__ . '/../partials/razorpay_checkout.php';
