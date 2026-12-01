<?php
/**
 * includes/mailer.php
 *
 *   reg_send_confirmation($conn, $row)  — send the confirmation email for a paid
 *                                        registration row and update `sendmail`.
 *                                        Use this for the admin "Resend" button too.
 *
 * PHPMailer is NOT part of this project — it is loaded from PHPMAILER_PATH (config.php).
 */
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../registration_confirmation_email_template.php';

if (!function_exists('reg_send_mail')) {

    /**
     * Loads PHPMailer from PHPMAILER_PATH and returns the class name to use,
     * or null if it cannot be found. Supports PHPMailer 6 and 5.
     */
    function reg_load_phpmailer(): ?string
    {
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            return 'PHPMailer\\PHPMailer\\PHPMailer';
        }
        if (class_exists('PHPMailer')) {
            return 'PHPMailer';
        }

        $base = rtrim(PHPMAILER_PATH, '/\\');
        // PHPMailer 6 (composer layout or copied src/)
        foreach ([$base . '/src', $base] as $dir) {
            if (is_file($dir . '/PHPMailer.php') && is_file($dir . '/SMTP.php')) {
                if (is_file($dir . '/Exception.php')) {
                    require_once $dir . '/Exception.php';
                }
                require_once $dir . '/PHPMailer.php';
                require_once $dir . '/SMTP.php';
                if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
                    return 'PHPMailer\\PHPMailer\\PHPMailer';
                }
            }
        }
        // PHPMailer 5
        foreach ([$base . '/PHPMailerAutoload.php', $base . '/class.phpmailer.php'] as $file) {
            if (is_file($file)) {
                require_once $file;
                if (class_exists('PHPMailer')) {
                    return 'PHPMailer';
                }
            }
        }
        error_log('PHPMailer not found in PHPMAILER_PATH: ' . PHPMAILER_PATH);
        return null;
    }

    function reg_send_mail(string $to, string $subject, string $html): bool
    {
        $class = reg_load_phpmailer();
        if ($class === null) {
            return false;
        }

        try {
            $mail = new $class(true);
            $mail->isSMTP();
            $mail->SMTPAuth   = true;
            $mail->SMTPSecure = REG_SMTP_SECURE;
            $mail->Host       = REG_SMTP_HOST;
            $mail->Port       = REG_SMTP_PORT;
            $mail->Username   = REG_SMTP_USER;
            $mail->Password   = REG_SMTP_PASS;
            $mail->CharSet    = 'UTF-8';
            $mail->isHTML(true);

            $mail->setFrom(REG_MAIL_FROM, REG_MAIL_FROM_NAME);
            $mail->addReplyTo(REG_MAIL_REPLY_TO);
            $mail->addAddress($to);
            if (REG_MAIL_CC !== '') {
                $mail->addCC(REG_MAIL_CC, REG_MAIL_CC_NAME);
            }

            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = trim(html_entity_decode(strip_tags(str_replace(['<br>', '</tr>'], "\n", $html)), ENT_QUOTES, 'UTF-8'));

            $mail->SMTPOptions = ['ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ]];

            $mail->send();
            return true;
        } catch (Throwable $e) {
            error_log('Registration mail to ' . $to . ' failed: ' . $e->getMessage()
                . (isset($mail) && property_exists($mail, 'ErrorInfo') ? ' / ' . $mail->ErrorInfo : ''));
            return false;
        }
    }

    function reg_send_confirmation(mysqli $conn, array $row): bool
    {
        $to = trim((string)($row['email'] ?? ''));
        if ($to === '' || strtolower((string)($row['p_status'] ?? '')) !== 'success') {
            return false;
        }

        $html = reg_confirmation_email_html(
            $row,
            (string)($GLOBALS['sitepath'] ?? ''),
            (string)($GLOBALS['regPath'] ?? '')
        );
        $sent = reg_send_mail($to, reg_confirmation_email_subject($row), $html);

        $srn = (int)($row['srn'] ?? 0);
        if ($srn > 0) {
            mysqli_query($conn, "UPDATE registration SET sendmail = '" . ($sent ? '1' : '0') . "' WHERE srn = {$srn}");
        }
        return $sent;
    }
}
