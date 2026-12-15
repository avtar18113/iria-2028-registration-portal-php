<?php
/**
 * api/verify-complimentary.php
 * POST JSON: { email: "..." }
 *
 * Checks the email against `complementary_person_allow` (active rows of the
 * current conference year, e.g. Past Presidents) and stores the match in the
 * session — the registration controller trusts ONLY that session value.
 *
 * Privacy: returns name, title, folio no, city/state and the category. The
 * mobile number is never returned (only the email was typed).
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../db.php';

function comp_reply(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    comp_reply(405, ['success' => false, 'message' => 'Invalid request.']);
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$email = strtolower(trim((string)($input['email'] ?? '')));

reg_forget_verified_comp();

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    comp_reply(400, ['success' => false, 'message' => 'Please enter a valid email address.']);
}
if (!reg_rate_limit('comp_verify', 10, 600)) {
    comp_reply(429, ['success' => false, 'message' => 'Too many attempts. Please wait a few minutes and try again.']);
}

$comp = reg_comp_lookup($conn, $email);
if (!$comp) {
    comp_reply(200, [
        'success' => false,
        'message' => 'This email is not on the ' . CONF_NAME . ' Past President list. Please use the email registered with IRIA, or contact the registration desk at ' . HELPDESK_EMAIL . '.',
    ]);
}

$catKey = reg_comp_category_key($comp);
if ($catKey === null) {
    error_log('complementary_person_allow id ' . $comp['id'] . ' has unknown category: ' . $comp['category']);
    comp_reply(200, ['success' => false, 'message' => 'Your complimentary category is not set up yet. Please contact the registration desk.']);
}

$used = reg_comp_used_registration($conn, $comp);
if ($used) {
    comp_reply(200, [
        'success' => false,
        'message' => 'A complimentary registration is already confirmed for this email (' . $used['rid'] . '). Use "Check Registration Status" to view it.',
    ]);
}

reg_remember_verified_comp($comp);
[$first, $last] = reg_comp_split_name((string)$comp['name']);

comp_reply(200, [
    'success' => true,
    'message' => 'Verified.',
    'data'    => [
        'verified' => true,
        'person'   => [
            'title'          => (string)($comp['title'] ?? ''),
            'name'           => (string)$comp['name'],
            'first_name'     => $first,
            'last_name'      => $last,
            'email'          => strtolower(trim((string)$comp['email'])),
            'folio_no'       => (string)($comp['folio_no'] ?? ''),
            'designation'    => (string)($comp['designation'] ?? ''),
            'city'           => (string)($comp['city'] ?? ''),
            'state'          => (string)($comp['state'] ?? ''),
            'category'       => $catKey,
            'category_label' => $REG_CATEGORIES['india'][$catKey]['label'],
        ],
    ],
]);
