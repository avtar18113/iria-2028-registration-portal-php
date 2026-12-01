<?php
/**
 * config.sample.php — copy this file to config.php and fill in your values.
 * config.php is git-ignored so passwords and keys never reach GitHub.
 */
if (defined('APP_CONFIG_LOADED')) {
    return;
}
define('APP_CONFIG_LOADED', true);

date_default_timezone_set('Asia/Calcutta');

// ---------------------------------------------------------------------------
// Site
// ---------------------------------------------------------------------------
define('CONF_NAME', 'IRIA 2028');                       // shown on pages, emails, Razorpay
define('CONF_EDITION', '79th Annual Conference');
define('CONF_ORG', 'Indian Radiological and Imaging Association');
define('CONF_DATES', '07th – 10th January 2028');
define('CONF_DATES_SHORT', '07–10 Jan 2028');
define('CONF_VENUE', 'Bharat Mandapam, New Delhi');
define('CONF_CITY_TAG', 'Delhi • India');
define('REG_ID_PREFIX', 'IRIA');                        // Registration ID = IRIA0001, IRIA0002 ...

define('HELPDESK_EMAIL', 'registration@concepttc.com');
define('HELPDESK_PHONE', '+91 98212 79003');
define('WHATSAPP_GROUP_URL', 'https://chat.whatsapp.com/KoliYhkt0gjLcMoTR17Zzc');

$sitepath    = 'https://iria2028.com';                  // main conference website
$regPath     = 'http://localhost/2028/app.iria2028.com'; // this app, NO trailing slash
                                                         // live: 'https://app.iria2028.com'
$headerImage = $regPath . '/assets/img/iria_header.jpg';

define('TAILWIND_CDN', false);                         // true = design mode (edit classes freely, no CSS build)
define('SHOW_ERRORS', false);                           // true only while developing
ini_set('display_errors', SHOW_ERRORS ? '1' : '0');
error_reporting(E_ALL);

// ---------------------------------------------------------------------------
// Database
// ---------------------------------------------------------------------------
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'iria2028');

// ---------------------------------------------------------------------------
// Razorpay  (Dashboard > Account & Settings > API Keys / Webhooks)
// Use rzp_test_ keys on localhost, rzp_live_ keys on the live server.
// ---------------------------------------------------------------------------
define('RAZORPAY_KEY_ID', 'rzp_test_XXXXXXXXXXXXXX');
define('RAZORPAY_KEY_SECRET', 'XXXXXXXXXXXXXXXXXXXXXXXX');
define('RAZORPAY_WEBHOOK_SECRET', 'change-this-webhook-secret');

// ---------------------------------------------------------------------------
// Email (SMTP)
// ---------------------------------------------------------------------------
define('REG_SMTP_HOST', 'mail.example.com');
define('REG_SMTP_PORT', 465);
define('REG_SMTP_SECURE', 'ssl');                       // 'ssl' for 465, 'tls' for 587
define('REG_SMTP_USER', 'registration@example.com');
define('REG_SMTP_PASS', 'change-me');

define('REG_MAIL_FROM', 'registration@iria2028.com');
define('REG_MAIL_FROM_NAME', 'IRIA 2028 Conference');
define('REG_MAIL_REPLY_TO', 'registration@concepttc.com');
define('REG_MAIL_CC', 'iriadelhi2028@gmail.com');       // '' = no CC
define('REG_MAIL_CC_NAME', 'IRIA 2028');

// PHPMailer is already installed on the server (not part of this project).
// Point this to the PHPMailer folder. Works with PHPMailer 6 (src/PHPMailer.php)
// and PHPMailer 5 (PHPMailerAutoload.php).
define('PHPMAILER_PATH', '/home/username/php/PHPMailer');
