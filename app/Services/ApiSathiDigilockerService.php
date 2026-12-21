<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ApiSathiDigilockerService
{
    public function start(string $uid, string $mobile, string $redirectUrl): array
    {
        return $this->post('aadhaar-digilocker-init-v1', [
            'uid' => $uid,
            'mobile' => $mobile,
            'redirectionUrl' => $redirectUrl,
        ]);
    }

    public function fetch(string $transactionId): array
    {
        return $this->post('aadhaar-digilocker-fetch-v1', [
            'transaction_id' => $transactionId,
        ]);
    }

    public function keyReady(): ?string
    {
        $key = ApiSathiKey::current();
        if ($key === '' || ! ApiSathiKey::looksValid($key)) {
            return 'Save a live API Sathi key in Site Settings before DigiLocker KYC.';
        }

        if (app()->environment('production') && str_starts_with($key, 'test_')) {
            return 'A test API Sathi key cannot approve live KYC. Save a live key.';
        }

        return null;
    }

    private function post(string $product, array $body): array
    {
        $key = ApiSathiKey::current();

        try {
            $response = Http::timeout(30)
                ->acceptJson()
                ->withHeaders([
                    'X-API-Key' => $key,
                    'Idempotency-Key' => (string) Str::uuid(),
                ])
                ->post('https://apisathi.in/gw/v1/'.$product.'/', $body);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'pending' => false,
                'message' => 'API Sathi did not respond. Please try again.',
                'data' => [],
            ];
        }

        $data = $response->json();
        if (! is_array($data)) {
            $data = [];
        }

        if ($response->successful()) {
            return [
                'ok' => true,
                'pending' => false,
                'message' => '',
                'data' => $data,
            ];
        }

        $message = $this->errorMessage($data, 'API Sathi rejected the KYC request.');
        $pending = $response->status() === 422 && str_contains(strtolower($message), 'not success');

        return [
            'ok' => false,
            'pending' => $pending,
            'message' => $pending ? 'DigiLocker KYC is not finished yet. Complete the Aadhaar steps, then check again.' : $message,
            'data' => $data,
        ];
    }

    private function errorMessage(array $data, string $fallback): string
    {
        $message = $data['error']['message'] ?? $data['message'] ?? null;

        return is_string($message) && trim($message) !== '' ? $message : $fallback;
    }
}
