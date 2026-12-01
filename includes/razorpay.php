<?php
/**
 * includes/razorpay.php — minimal Razorpay REST client (no SDK needed, uses cURL).
 */
require_once __DIR__ . '/../config.php';

if (!function_exists('rzp_request')) {

    /** @return array{ok:bool, status:int, data:array, error:string} */
    function rzp_request(string $method, string $path, ?array $body = null): array
    {
        $ch = curl_init('https://api.razorpay.com/v1/' . ltrim($path, '/'));
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD        => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ];
        if ($body !== null) {
            $opts[CURLOPT_POSTFIELDS] = json_encode($body);
        }
        curl_setopt_array($ch, $opts);

        $raw    = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr   = curl_error($ch);
        curl_close($ch);

        if ($raw === false) {
            return ['ok' => false, 'status' => 0, 'data' => [], 'error' => 'Connection error: ' . $cerr];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $data = [];
        }
        $ok = $status >= 200 && $status < 300;
        return [
            'ok'     => $ok,
            'status' => $status,
            'data'   => $data,
            'error'  => $ok ? '' : (string)($data['error']['description'] ?? ('HTTP ' . $status)),
        ];
    }

    function rzp_create_order(int $amountPaise, string $receipt, array $notes = []): array
    {
        return rzp_request('POST', 'orders', [
            'amount'          => $amountPaise,
            'currency'        => 'INR',
            'receipt'         => substr($receipt, 0, 40),
            'payment_capture' => 1,
            'notes'           => $notes,
        ]);
    }

    function rzp_fetch_payment(string $paymentId): array
    {
        return rzp_request('GET', 'payments/' . rawurlencode($paymentId));
    }

    /** Signature returned to the browser after a successful Checkout payment. */
    function rzp_verify_signature(string $orderId, string $paymentId, string $signature): bool
    {
        if ($orderId === '' || $paymentId === '' || $signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, RAZORPAY_KEY_SECRET);
        return hash_equals($expected, $signature);
    }

    /** X-Razorpay-Signature header of a webhook call. */
    function rzp_verify_webhook(string $rawBody, string $signature): bool
    {
        if ($signature === '') {
            return false;
        }
        $expected = hash_hmac('sha256', $rawBody, RAZORPAY_WEBHOOK_SECRET);
        return hash_equals($expected, $signature);
    }
}
