<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Thin wrapper around the two Midtrans endpoints we need: Snap (create a
 * hosted payment page) and the Core API status check. Plain HTTP via
 * Laravel's client — no vendor SDK needed for this little surface.
 */
class MidtransClient
{
    public function __construct(
        private readonly ?string $serverKey,
        private readonly bool $isProduction,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.midtrans.server_key'),
            (bool) config('services.midtrans.is_production'),
        );
    }

    private function snapBaseUrl(): string
    {
        return $this->isProduction ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
    }

    private function apiBaseUrl(): string
    {
        return $this->isProduction ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
    }

    private function request()
    {
        if (! $this->serverKey) {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum diatur di .env.');
        }

        return Http::withBasicAuth($this->serverKey, '')
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    /**
     * @return array{token: string, redirect_url: string}
     */
    public function createSnapTransaction(array $payload): array
    {
        $response = $this->request()->post($this->snapBaseUrl().'/snap/v1/transactions', $payload);

        if (! $response->successful() || ! $response->json('token')) {
            $messages = $response->json('error_messages');
            $detail = is_array($messages) ? implode(' ', $messages) : $response->body();

            throw new RuntimeException('Gagal membuat transaksi Midtrans: '.$detail);
        }

        return [
            'token' => $response->json('token'),
            'redirect_url' => $response->json('redirect_url'),
        ];
    }

    /**
     * Returns the transaction status payload, or null when Midtrans doesn't
     * know the order yet (the buyer hasn't picked a payment method on the
     * Snap page — Midtrans answers 404 until then).
     */
    public function getStatus(string $orderId): ?array
    {
        $response = $this->request()->get($this->apiBaseUrl().'/v2/'.rawurlencode($orderId).'/status');
        $data = $response->json() ?? [];

        if (($data['status_code'] ?? null) === '404' || $response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Gagal mengecek status Midtrans: '.($data['status_message'] ?? $response->body()));
        }

        return $data;
    }

    /**
     * Verifies the signature_key Midtrans sends with every HTTP notification:
     * sha512(order_id + status_code + gross_amount + server_key).
     */
    public function isValidSignature(array $notification): bool
    {
        if (! $this->serverKey || empty($notification['signature_key'])) {
            return false;
        }

        $expected = hash('sha512',
            ($notification['order_id'] ?? '')
            .($notification['status_code'] ?? '')
            .($notification['gross_amount'] ?? '')
            .$this->serverKey
        );

        return hash_equals($expected, (string) $notification['signature_key']);
    }
}
