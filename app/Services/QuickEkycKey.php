<?php

namespace App\Services;

/**
 * QuickeKYC key saved from admin, with the server env as fallback.
 * The full key is never sent to the app.
 */
class QuickEkycKey
{
    public static function current(): string
    {
        $setting = site_setting();
        $saved = trim((string) ($setting->quickekyc_api_key ?? ''));
        if ($saved !== '') {
            return $saved;
        }

        return trim((string) env('QUICKY_EKYC_API', ''));
    }

    public static function masked(): string
    {
        $key = self::current();
        if ($key === '') {
            return '';
        }

        return substr($key, 0, 6).'…';
    }

    public static function looksValid(string $key): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]{8,200}$/', $key);
    }
}
