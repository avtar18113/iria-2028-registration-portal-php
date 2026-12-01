<?php
/**
 * api/verify-coupon.php
 * POST JSON: { form_type: "india"|"international", reg_cat: "<category key>", coupon_code: "..." }
 *
 * Only a preview for the form — controler/registration-ccreg.php checks the coupon again.
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../db.php';

function coupon_reply(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    coupon_reply(405, ['success' => false, 'message' => 'Invalid request.']);
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}

$formType = (string)($input['form_type'] ?? '');
$catKey   = (string)($input['reg_cat'] ?? '');
$code     = (string)($input['coupon_code'] ?? '');

if (!in_array($formType, reg_form_types(), true)) {
    coupon_reply(400, ['success' => false, 'message' => 'Invalid request.']);
}
if (!reg_coupon_attempt_allowed()) {
    coupon_reply(429, ['success' => false, 'message' => 'Too many attempts. Please wait a few minutes and try again.']);
}

$slab = reg_active_slab();
if (!$slab) {
    coupon_reply(200, ['success' => false, 'message' => 'Registration is closed.']);
}

$categories = reg_categories_for($formType, $slab);
if (!isset($categories[$catKey])) {
    coupon_reply(200, ['success' => false, 'message' => 'Please select a registration category first.']);
}

$result = reg_check_coupon($conn, $code, $formType, $catKey, (float)$categories[$catKey]['price']);
if (!$result['ok']) {
    coupon_reply(200, ['success' => false, 'message' => $result['message']]);
}

$meta = reg_form_meta($formType);
coupon_reply(200, [
    'success'     => true,
    'message'     => 'Coupon applied.',
    'code'        => $result['code'],
    'fixed_price' => $result['price'],
    'currency'    => $meta['currency'],
]);
