<?php

namespace App\Services;

/**
 * Reads QuickeKYC Aadhaar OTP responses.
 *
 * crul() marks the wrapper status true whenever the HTTP call itself succeeds.
 * The provider result lives in wrapper->data, and KYC must be decided from that
 * body only. A dummy OTP must never approve the user.
 */
class QuickEkycAadhaarService
{
    public function generateOtp(string $aadhaarNumber): object
    {
        return crul((object) [
            'method' => 'POST',
            'url' => 'https://api.quickekyc.com/api/v1/aadhaar-v2/generate-otp',
            'post_data' => json_encode([
                'key' => QuickEkycKey::current(),
                'id_number' => $aadhaarNumber,
            ]),
        ]);
    }

    public function submitOtp(string $requestId, string $otp): object
    {
        return crul((object) [
            'method' => 'POST',
            'url' => 'https://api.quickekyc.com/api/v1/aadhaar-v2/submit-otp',
            'post_data' => json_encode([
                'key' => QuickEkycKey::current(),
                'request_id' => $requestId,
                'otp' => $otp,
            ]),
        ]);
    }

    public function otpRequestId(object $wrapped): ?string
    {
        $body = $this->providerBody($wrapped);
        if ($body === null || ! $this->providerSucceeded($body)) {
            return null;
        }

        $requestId = $body->request_id ?? null;
        if (($requestId === null || $requestId === '') && isset($body->data) && is_object($body->data)) {
            $requestId = $body->data->request_id ?? $body->data->client_id ?? null;
        }

        if ($requestId === null || $requestId === '') {
            return null;
        }

        return (string) $requestId;
    }

    public function otpVerified(object $wrapped): bool
    {
        $body = $this->providerBody($wrapped);
        if ($body === null || ! $this->providerSucceeded($body)) {
            return false;
        }

        $identity = $this->identity($body);
        if ($identity === null) {
            return false;
        }

        $aadhaar = trim((string) ($identity->aadhaar_number ?? ''));
        $name = trim((string) ($identity->full_name ?? ''));

        return $aadhaar !== '' && $name !== '';
    }

    public function identityMatchesAadhaar(object $wrapped, string $documentId): bool
    {
        if (! preg_match('/^\d{12}$/', $documentId) || ! $this->otpVerified($wrapped)) {
            return false;
        }

        $body = $this->providerBody($wrapped);
        $identity = $body ? $this->identity($body) : null;
        $returned = strtoupper(preg_replace('/\s+/', '', (string) ($identity->aadhaar_number ?? '')) ?? '');

        if (preg_match('/^\d{12}$/', $returned)) {
            return $returned === $documentId;
        }

        if (preg_match('/(\d{4})$/', $returned, $match) && str_contains($returned, 'X')) {
            return str_ends_with($documentId, $match[1]);
        }

        return false;
    }

    public function failureMessage(object $wrapped, string $fallback): string
    {
        if (empty($wrapped->status)) {
            $message = $wrapped->message ?? null;

            return is_string($message) && $message !== '' ? $message : $fallback;
        }

        $body = $this->providerBody($wrapped);
        if ($body === null) {
            return $fallback;
        }

        foreach ([$body->message ?? null, is_object($body->data ?? null) ? ($body->data->message ?? null) : null] as $message) {
            if (is_string($message) && trim($message) !== '') {
                return $message;
            }
        }

        return $fallback;
    }

    public function providerBody(object $wrapped): ?object
    {
        if (empty($wrapped->status)) {
            return null;
        }

        $body = $wrapped->data ?? null;

        return is_object($body) ? $body : null;
    }

    private function providerSucceeded(object $body): bool
    {
        $status = $body->status ?? null;

        if ($status === true || $status === 1 || $status === '1') {
            return true;
        }

        if (! is_string($status)) {
            return false;
        }

        return in_array(strtolower(trim($status)), ['success', 'successful', 'verified'], true);
    }

    private function identity(object $body): ?object
    {
        $data = $body->data ?? null;
        if (is_object($data)) {
            return $data;
        }

        return $body;
    }
}
