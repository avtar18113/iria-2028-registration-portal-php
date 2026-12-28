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
define('CONF_EDITION', '80th Annual Conference');
define('CONF_ORG', 'Indian Radiological and Imaging Association');
define('CONF_DATES', '3rd – 6th February 2028');
define('CONF_DATES_SHORT', '3–6 Feb 2028');
define('CONF_VENUE', 'Ravindra Bhawan, Bhopal');
define('CONF_CITY_TAG', 'Madhya Pradesh, India');
define('CONF_LOGO_URL', 'https://iria2028.com/assets/logo.png');
define('CONF_JURISDICTION', 'Bhopal, Madhya Pradesh');      // courts named in the Dispute Resolution policy
define('REG_ID_PREFIX', 'IRIA');                        // Registration ID = IRIA0001, IRIA0002 ...

define('HELPDESK_EMAIL', 'registration@concepttc.com');
define('HELPDESK_PHONE', '+91 98212 79003');
define('WHATSAPP_GROUP_URL', '');                        // IRIA 2028 delegate WhatsApp group link ('' = hidden)
define('SECRETARIAT_ADDRESS', "Organising Secretariat, IRIA 2028\nRavindra Bhawan, Bhopal, Madhya Pradesh\nEmail: contact@iria2028bhopal.com");

$sitepath    = 'https://iria2028.com';                  // main conference website
$regPath     = 'http://localhost/2028/app.iria2028.com'; // this app, NO trailing slash
                                                         // live: 'https://app.iria2028.com'
$headerImage = $regPath . '/assets/img/iria_header.jpg';

define('TAILWIND_CDN', false);                         // true = design mode (edit classes freely, no CSS build)
define('SHOW_ERRORS', false);                           // true only while developing

// Admin-only: resend confirmation email  controler/email_script.php?srn=<srn>&key=<ADMIN_KEY>
define('ADMIN_KEY', 'change-this-admin-key');
ini_set('display_errors', SHOW_ERRORS ? '1' : '0');
error_reporting(E_ALL);

// ---------------------------------------------------------------------------
// Workshops & add-ons
//   WORKSHOP_MODE  'off'  = workshops hidden everywhere
//                  'test' = hidden for delegates; visible only to testers who open
//                           any page once with  ?wstest=<WORKSHOP_TEST_KEY>
//                           (?wstest=off ends the test session)
//                  'on'   = open to everyone (after committee approval)
// ---------------------------------------------------------------------------
define('WORKSHOP_MODE', 'test');
define('WORKSHOP_TEST_KEY', 'iria-ws-test-2028');        // change this, share only with testers
define('WORKSHOP_DURING_REGISTRATION', true);           // show workshops on the registration form
define('WORKSHOP_AFTER_REGISTRATION', true);            // allow booking from the status page later
define('WORKSHOP_HOLD_MINUTES', 30);                    // seats held this long while paying
define('ACCOMPANY_ADDON_ENABLED', true);                // allow adding accompanying persons after registration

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

define('REG_MAIL_FROM', 'registration@iria2027.com');
define('REG_MAIL_FROM_NAME', 'IRIA 2028 Conference');
define('REG_MAIL_REPLY_TO', 'registration@concepttc.com');
define('REG_MAIL_CC', 'iriadelhi2027@gmail.com');       // '' = no CC
define('REG_MAIL_CC_NAME', 'IRIA 2028');

// PHPMailer is already installed on the server (not part of this project).
// Point this to the PHPMailer folder. Works with PHPMailer 6 (src/PHPMailer.php)
// and PHPMailer 5 (PHPMailerAutoload.php).
define('PHPMAILER_PATH', '/home/username/php/PHPMailer');

// ---------------------------------------------------------------------------
// WhatsApp (Meta API via Webglow Solution)
// Templates: table whatsapp_templates · groups: whatsapp_groups · log: whatsapp_logs
// ---------------------------------------------------------------------------
define('WA_ENABLED', false);                                   // true to send messages
define('WA_API_URL', 'https://crm.webglowsolution.com/api/v2/whatsapp-business/messages'); // send-template endpoint (confirm path with Webglow)
define('WA_API_KEY', '');                                      // API key from Webglow
define('WA_PHONE_NO_ID', '');                                  // sent as "phoneNoId"
define('WA_AUTH_HEADER', 'Authorization');                     // header that carries the key
define('WA_AUTH_PREFIX', 'Bearer ');                           // text before the key ('' if none)
define('WA_HEADER_MEDIA_KEY', 'mediaUrl');                     // payload field for a header image (confirm with Webglow)
define('WA_TEST_NUMBERS', '');                                 // e.g. '919811111111,919822222222' = send ONLY to these while testing
define('WA_CRON_KEY', 'change-this-cron-key');                 // for cron/whatsapp_reminders.php?key=... (browser run)
define('WA_PENDING_FIRST_AFTER_HOURS', 24);                    // first "complete your registration" reminder
define('WA_PENDING_EVERY_DAYS', 5);                            // then every 5 days
define('WA_PENDING_MAX', 4);                                   // at most 4 reminders per mobile
define('WA_SLAB_REMIND_DAYS', '2,1');                          // days before the current slab ends
