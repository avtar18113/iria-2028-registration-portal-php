<?php
/**
 * db.php — database connection + session. Include this first on every page.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/registration_helpers.php';

mysqli_report(MYSQLI_REPORT_OFF);
$conn = @mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if (!$conn) {
    error_log('DB connection failed: ' . mysqli_connect_error());
    http_response_code(500);
    exit('Database connection failed. Please try again later.');
}
mysqli_set_charset($conn, 'utf8mb4');
mysqli_query($conn, "SET time_zone = '+05:30'");

reg_session_start();
reg_workshop_handle_test_switch();   // ?wstest=<key> for workshop testers
