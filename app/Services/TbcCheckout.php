<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * TBC Checkout (tpay) API: https://developers.tbcbank.ge/docs/checkout-overview
 * Amounts are decimal GEL. Callbacks carry no signature, so a payment's status
 * is only ever trusted from payment() — never from the callback body.
 */
class TbcCheckout
{
    private function http(): PendingRequest
    {
        return Http::baseUrl(config('services.tbc.base_url'))
            ->withHeaders(['apikey' => config('services.tbc.api_key')])
            ->withToken($this->token())
            ->acceptJson()
            ->throw();
    }

    private function token(): string
    {
        // Tokens live a day; refresh an hour early.
        return Cache::remember('tbc.access_token', now()->addHours(23), fn () => Http::baseUrl(config('services.tbc.base_url'))
            ->withHeaders(['apikey' => config('services.tbc.api_key')])
            ->asForm()
            ->throw()
            ->post('/v1/tpay/access-token', [
                'client_id' => config('services.tbc.client_id'),
                'client_secret' => config('services.tbc.client_secret'),
            ])->json('access_token'));
    }

    /** Starts a payment that also saves the card for monthly charges. Returns [payId, approvalUrl]. */
    public function createPayment(string $amount, string $returnUrl, string $callbackUrl, string $merchantPaymentId): array
    {
        $body = $this->http()->post('/v1/tpay/payments', [
            'amount' => ['currency' => 'GEL', 'total' => $amount],
            'returnurl' => $returnUrl,
            'callbackUrl' => $callbackUrl,
            'saveCard' => true,
            'merchantPaymentId' => $merchantPaymentId,
            'language' => 'KA',
            'description' => 'Practice plan, 1 month',
        ])->json();

        $approval = collect($body['links'] ?? [])->firstWhere('rel', 'approval_url');

        return [$body['payId'], $approval['uri'] ?? null];
    }

    /** ['status' => ..., 'recId' => ?string] as TBC reports it. */
    public function payment(string $payId): array
    {
        $body = $this->http()->get("/v1/tpay/payments/{$payId}")->json();

        return ['status' => $body['status'] ?? null, 'recId' => $body['recurringCard']['recId'] ?? null];
    }

    /** Charges a saved card without the learner present. Returns [payId, status]. */
    public function chargeSavedCard(string $recId, string $amount, string $merchantPaymentId): array
    {
        $body = $this->http()->post('/v1/tpay/payments/execution', [
            'recId' => $recId,
            'money' => ['currency' => 'GEL', 'amount' => (float) $amount],
            'initiator' => 'merchant',
            'merchantPaymentId' => $merchantPaymentId,
        ])->json();

        return [$body['payId'], $body['status'] ?? null];
    }
}
