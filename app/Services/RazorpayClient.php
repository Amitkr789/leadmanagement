<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/** Thin Razorpay REST client. No card data ever reaches this server: Razorpay Checkout handles it. */
class RazorpayClient
{
    public function configured(): bool
    {
        return filled(config('razorpay.key_id')) && filled(config('razorpay.key_secret'));
    }

    public function keyId(): string
    {
        return (string) config('razorpay.key_id');
    }

    public function isTest(): bool
    {
        return str_starts_with($this->keyId(), 'rzp_test_');
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('razorpay.base_url'))
            ->withBasicAuth($this->keyId(), (string) config('razorpay.key_secret'))
            ->acceptJson()
            ->timeout(15);
    }

    /** @param int $amountPaise */
    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        return $this->http()->post('/orders', [
            'amount' => $amountPaise,
            'currency' => config('razorpay.currency'),
            'receipt' => substr($receipt, 0, 40),
            'notes' => $notes,
        ])->throw()->json();
    }

    public function fetchPayment(string $paymentId): array
    {
        return $this->http()->get('/payments/' . rawurlencode($paymentId))->throw()->json();
    }

    public function capture(string $paymentId, int $amountPaise): array
    {
        return $this->http()->post('/payments/' . rawurlencode($paymentId) . '/capture', [
            'amount' => $amountPaise,
            'currency' => config('razorpay.currency'),
        ])->throw()->json();
    }

    /** Signature Checkout returns to the browser: HMAC-SHA256 of "order_id|payment_id" with the key secret. */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = (string) config('razorpay.key_secret');
        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $secret), $signature);
    }

    /** Webhook signature: HMAC-SHA256 of the raw request body with the webhook secret. */
    public function verifyWebhookSignature(string $rawBody, string $signature): bool
    {
        $secret = (string) config('razorpay.webhook_secret');
        if ($secret === '' || $signature === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }
}