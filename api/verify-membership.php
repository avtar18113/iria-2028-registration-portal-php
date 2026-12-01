<?php
/**
 * api/verify-membership.php
 * POST JSON: { verify_by: "membership_no" | "email" | "mobile", keyword: "..." }
 *
 * Looks the member up in `member_details` and stores the verified membership in
 * the session — the registration controller trusts ONLY that session value.
 *
 * Privacy: name, membership no and city/state/country are always returned.
 * Email is returned only when the lookup was by email, mobile only when it was
 * by mobile (the person already typed it). Address and PIN are never returned.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../db.php';

function member_reply(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    member_reply(405, ['success' => false, 'message' => 'Invalid request.']);
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$by      = (string)($input['verify_by'] ?? 'membership_no');
$keyword = trim((string)($input['keyword'] ?? ''));

if (!in_array($by, ['membership_no', 'email', 'mobile'], true) || $keyword === '') {
    reg_forget_verified_member();
    member_reply(400, ['success' => false, 'message' => 'Please enter a value to verify.']);
}

if (!reg_rate_limit('member_verify', 15, 600)) {
    member_reply(429, ['success' => false, 'message' => 'Too many attempts. Please wait a few minutes and try again.']);
}

if ($by === 'email') {
    if (!filter_var($keyword, FILTER_VALIDATE_EMAIL)) {
        reg_forget_verified_member();
        member_reply(200, ['success' => false, 'message' => 'Please enter a valid email address.']);
    }
    $where = "LOWER(email) = '" . reg_esc($conn, strtolower($keyword)) . "'";
} elseif ($by === 'mobile') {
    $digits = preg_replace('/\D+/', '', $keyword);
    if (strlen($digits) < 10) {
        reg_forget_verified_member();
        member_reply(200, ['success' => false, 'message' => 'Please enter a valid mobile number.']);
    }
    $last10 = reg_esc($conn, substr($digits, -10));
    $where  = "RIGHT(mobile, 10) = '{$last10}'";
} else {
    $where = "UPPER(membership_no) = '" . reg_esc($conn, strtoupper($keyword)) . "'";
}

$res = mysqli_query($conn, "SELECT * FROM member_details WHERE status = 1 AND {$where} ORDER BY id LIMIT 1");
if (!$res) {
    error_log('Member lookup failed: ' . mysqli_error($conn));
    reg_forget_verified_member();
    member_reply(500, ['success' => false, 'message' => 'Server error. Please try again.']);
}

$m = mysqli_fetch_assoc($res);
if (!$m) {
    reg_forget_verified_member();
    member_reply(200, [
        'success' => false,
        'message' => 'Membership not found. Please check and try again, or select "No" to register as a non-member.',
    ]);
}

reg_remember_verified_member([
    'membership_no' => $m['membership_no'],
    'first_name'    => $m['first_name'],
    'last_name'     => $m['last_name'],
    'email'         => $m['email'],
]);

$member = [
    'membership_no' => $m['membership_no'],
    'first_name'    => (string)$m['first_name'],
    'last_name'     => (string)$m['last_name'],
    'country'       => (string)$m['country'],
    'state'         => (string)$m['state'],
    'city'          => (string)$m['city'],
];
if ($by === 'email') {
    $member['email'] = (string)$m['email'];
}
if ($by === 'mobile') {
    $member['mobile'] = (string)$m['mobile'];
}

member_reply(200, [
    'success' => true,
    'message' => 'Membership verified.',
    'data'    => ['verified' => true, 'member' => $member],
]);
