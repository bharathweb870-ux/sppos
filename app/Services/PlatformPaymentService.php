<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class PlatformPaymentService
{
    public function provider(): string
    {
        return (string) \App\Models\PlatformSetting::get('payment_provider', 'none');
    }

    public function environment(): string
    {
        $value = (string) \App\Models\PlatformSetting::get('payment_environment', 'sandbox');
        return in_array($value, ['sandbox', 'live'], true) ? $value : 'sandbox';
    }

    public function appId(): ?string
    {
        $value = \App\Models\PlatformSetting::get('payment_app_id');
        if ($value === null) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function appSecret(): ?string
    {
        $value = \App\Models\PlatformSetting::get('payment_app_secret');
        if ($value === null) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function baseUrl(string $provider): string
    {
        if ($provider === 'payhere') {
            return $this->environment() === 'live' ? 'https://www.payhere.lk' : 'https://sandbox.payhere.lk';
        }
        return '';
    }

    public function checkoutUrl(): string
    {
        return $this->environment() === 'live'
            ? 'https://www.payhere.lk/pay/checkout'
            : 'https://sandbox.payhere.lk/pay/checkout';
    }

    public function checkoutHash(string $orderId, string $amount, string $currency): ?string
    {
        $merchantId = $this->apiKey();
        $merchantSecret = $this->secret();
        if ($merchantId === null || $merchantSecret === null) {
            return null;
        }

        $secretHash = strtoupper(md5($merchantSecret));

        return strtoupper(md5($merchantId . $orderId . $amount . $currency . $secretHash));
    }


    public function apiKey(): ?string
    {
        $value = \App\Models\PlatformSetting::get('payment_api_key');
        if ($value === null) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function secret(): ?string
    {
        $value = \App\Models\PlatformSetting::get('payment_secret');
        if ($value === null) {
            return null;
        }
        try {
            return decrypt($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function isConfigured(): bool
    {
        $provider = $this->provider();
        if ($provider === 'none' || $this->apiKey() === null) {
            return false;
        }
        if ($provider === 'payhere' && $this->secret() === null) {
            return false;
        }
        return true;
    }

    /**
     * @return array{ok: bool, message: string}
     */
    /**
     * @return array{ok: bool, message: string}
     */
    public function testConnection(): array
    {
        $provider = $this->provider();
        $key = $this->apiKey();
        if ($provider === 'none') {
            return ['ok' => false, 'message' => 'Payment provider is not selected.'];
        }
        if ($key === null) {
            if ($provider === 'payhere') {
                return ['ok' => false, 'message' => 'Merchant ID is missing.'];
            }
            return ['ok' => false, 'message' => 'Payment API key is missing.'];
        }

        if ($provider === 'payhere' && $this->secret() === null) {
            return ['ok' => false, 'message' => 'Merchant Secret is missing.'];
        }

        try {
            if ($provider === 'stripe') {
                $response = Http::withToken($key)->get('https://api.stripe.com/v1/account');
                if ($response->successful()) {
                    return ['ok' => true, 'message' => 'Stripe connection OK.'];
                }
                return ['ok' => false, 'message' => 'Stripe returned ' . $response->status() . ': ' . $response->body()];
            }
            if ($provider === 'paypal') {
                $response = Http::asForm()->withBasicAuth($key, $this->secret() ?? '')->post('https://api-m.sandbox.paypal.com/v1/oauth2/token', [
                    'grant_type' => 'client_credentials',
                ]);
                if ($response->successful()) {
                    return ['ok' => true, 'message' => 'PayPal connection OK.'];
                }
                return ['ok' => false, 'message' => 'PayPal returned ' . $response->status() . ': ' . $response->body()];
            }
            if ($provider === 'payhere') {
                $appId = $this->appId();
                $appSecret = $this->appSecret();
                if ($appId !== null && $appSecret !== null) {
                    $base = $this->baseUrl('payhere');
                    $response = Http::asForm()->withBasicAuth($appId, $appSecret)->post($base . '/merchant/v1/oauth/token', [
                        'grant_type' => 'client_credentials',
                    ]);
                    if ($response->successful()) {
                        return ['ok' => true, 'message' => 'PayHere connection OK.'];
                    }
                    return ['ok' => false, 'message' => 'PayHere returned ' . $response->status() . ': ' . $response->body()];
                }
                return ['ok' => true, 'message' => 'PayHere merchant credentials are saved. App ID and App Secret are optional for standard checkout.'];
            }
            return ['ok' => false, 'message' => 'Connection test not implemented for this provider.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
    public function chargeCard(string $amount, string $currency, string $paymentMethod): array
    {
        $provider = $this->provider();
        $key = $this->apiKey();
        $secret = $this->secret();

        if ($provider === 'stripe') {
            if ($key === null) {
                return ['ok' => false, 'message' => 'Stripe is not configured.', 'id' => null];
            }
            $amountMinor = (int) bcmul($amount, '100', 0);
            try {
                $response = \Illuminate\Support\Facades\Http::asForm()->withToken($key)->post('https://api.stripe.com/v1/payment_intents', [
                    'amount' => $amountMinor,
                    'currency' => strtolower($currency ?: 'usd'),
                    'payment_method' => $paymentMethod,
                    'confirm' => 'true',
                ]);
                if ($response->successful()) {
                    $data = $response->json();
                    return ['ok' => true, 'message' => 'Charged.', 'id' => $data['id'] ?? null];
                }
                return ['ok' => false, 'message' => 'Stripe returned ' . $response->status() . ': ' . $response->body(), 'id' => null];
            } catch (\Throwable $e) {
                return ['ok' => false, 'message' => $e->getMessage(), 'id' => null];
            }
        }

        if ($provider === 'payhere') {
            $appId = $this->appId();
            $appSecret = $this->appSecret();
            if ($appId === null || $appSecret === null) {
                return ['ok' => false, 'message' => 'PayHere App ID and App Secret are required for charging.', 'id' => null];
            }
            $customerToken = $paymentMethod;
            if ($customerToken === '') {
                return ['ok' => false, 'message' => 'PayHere customer token is required.', 'id' => null];
            }
            $base = $this->baseUrl('payhere');
            try {
                $tokenResponse = \Illuminate\Support\Facades\Http::asForm()->withBasicAuth($appId, $appSecret)->post($base . '/merchant/v1/oauth/token', [
                    'grant_type' => 'client_credentials',
                ]);
                if (! $tokenResponse->successful()) {
                    return ['ok' => false, 'message' => 'PayHere returned ' . $tokenResponse->status() . ': ' . $tokenResponse->body(), 'id' => null];
                }
                $accessToken = $tokenResponse->json('access_token');
                if ($accessToken === null) {
                    return ['ok' => false, 'message' => 'PayHere access token missing.', 'id' => null];
                }
                $chargeResponse = \Illuminate\Support\Facades\Http::withToken($accessToken)->post($base . '/merchant/v1/payment/charge', [
                    'type' => 'PAYMENT',
                    'order_id' => 'ORDER-' . uniqid(),
                    'items' => 'Sale payment',
                    'currency' => strtoupper($currency ?: 'LKR'),
                    'amount' => $amount,
                    'customer_token' => $customerToken,
                ]);
                if ($chargeResponse->successful()) {
                    $data = $chargeResponse->json();
                    return ['ok' => true, 'message' => 'Charged.', 'id' => $data['payment_id'] ?? $data['id'] ?? null];
                }
                return ['ok' => false, 'message' => 'PayHere returned ' . $chargeResponse->status() . ': ' . $chargeResponse->body(), 'id' => null];
            } catch (\Throwable $e) {
                return ['ok' => false, 'message' => $e->getMessage(), 'id' => null];
            }
        }

        return ['ok' => false, 'message' => 'Charging is not implemented for this provider.', 'id' => null];
    }
    public function verifyPayHereSignature(array $payload): bool
    {
        $merchantId = $this->apiKey();
        $merchantSecret = $this->secret();
        if ($merchantId === null || $merchantSecret === null) {
            return false;
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $amount = (string) ($payload['payhere_amount'] ?? '');
        $currency = (string) ($payload['payhere_currency'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $received = (string) ($payload['md5sig'] ?? '');

        if ($orderId === '' || $amount === '' || $currency === '' || $statusCode === '' || $received === '') {
            return false;
        }

        $local = strtoupper(md5(
            $merchantId . $orderId . $amount . $currency . $statusCode . strtoupper(md5($merchantSecret))
        ));

        return hash_equals($local, strtoupper($received));
    }

    public function createPaymentIntent(int $amountMinor, string $currency): array
    {
        $provider = $this->provider();
        $key = $this->apiKey();
        if ($provider !== 'stripe' || $key === null) {
            return ['ok' => false, 'message' => 'Stripe is not configured.', 'id' => null, 'client_secret' => null];
        }

        try {
            $response = Http::asForm()->withToken($key)->post('https://api.stripe.com/v1/payment_intents', [
                'amount' => $amountMinor,
                'currency' => strtolower($currency),
                'automatic_payment_methods[enabled]' => 'true',
            ]);
            if ($response->successful()) {
                $data = $response->json();
                return [
                    'ok' => true,
                    'message' => 'PaymentIntent created.',
                    'id' => $data['id'] ?? null,
                    'client_secret' => $data['client_secret'] ?? null,
                ];
            }
            return ['ok' => false, 'message' => 'Stripe returned ' . $response->status() . ': ' . $response->body(), 'id' => null, 'client_secret' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'id' => null, 'client_secret' => null];
        }
    }
}
