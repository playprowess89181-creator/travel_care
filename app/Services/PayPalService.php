<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayPalService
{
    private string $clientId;

    private string $secret;

    private string $mode;

    private string $baseUrl;

    public function __construct()
    {
        $this->clientId = (string) env('PAYPAL_CLIENT_ID');
        $this->secret = (string) env('PAYPAL_SECRET');
        $this->mode = (string) env('PAYPAL_MODE', 'sandbox');
        $this->baseUrl = $this->mode === 'live' ? 'https://api-m.paypal.com' : 'https://api-m.sandbox.paypal.com';
    }

    public function getAccessToken(): string
    {
        if (empty($this->clientId) || empty($this->secret)) {
            throw new \RuntimeException('PayPal credentials missing (PAYPAL_CLIENT_ID/PAYPAL_SECRET)');
        }
        $res = Http::withBasicAuth($this->clientId, $this->secret)
            ->asForm()
            ->post($this->baseUrl.'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        if (! $res->ok()) {
            Log::error('PayPal token error', ['status' => $res->status(), 'body' => $res->body()]);
            throw new \RuntimeException('Failed to obtain PayPal access token');
        }

        return (string) $res->json('access_token');
    }

    public function createOrder(float $amount, string $currency, string $returnUrl, string $cancelUrl, array $metadata = []): array
    {
        $token = $this->getAccessToken();
        $body = [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'amount' => [
                    'currency_code' => $currency,
                    'value' => number_format($amount, 2, '.', ''),
                ],
                'custom_id' => $metadata['transaction_id'] ?? null,
                'description' => $metadata['description'] ?? 'Appointment payment',
            ]],
            'application_context' => [
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
                'user_action' => 'PAY_NOW',
            ],
        ];
        $res = Http::withToken($token)
            ->acceptJson()
            ->withHeaders(['Prefer' => 'return=representation'])
            ->post($this->baseUrl.'/v2/checkout/orders', $body);
        if (! $res->successful()) {
            Log::error('PayPal create order error', ['status' => $res->status(), 'body' => $res->body()]);
            throw new \RuntimeException('Failed to create PayPal order');
        }
        $data = $res->json();
        $approve = collect($data['links'] ?? [])->first(function ($l) {
            return ($l['rel'] ?? '') === 'approve';
        });

        return [
            'id' => $data['id'] ?? '',
            'status' => $data['status'] ?? '',
            'approve_url' => $approve['href'] ?? '',
        ];
    }

    public function captureOrder(string $orderId): array
    {
        $token = $this->getAccessToken();
        $res = Http::withToken($token)
            ->acceptJson()
            ->post($this->baseUrl.'/v2/checkout/orders/'.$orderId.'/capture');
        if (! $res->successful()) {
            Log::error('PayPal capture error', ['status' => $res->status(), 'body' => $res->body()]);
            throw new \RuntimeException('Failed to capture PayPal order');
        }

        return $res->json();
    }
}
