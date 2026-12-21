<?php

namespace App\Services;

/**
 * API Sathi key saved from admin, with the server env as fallback.
 * The full key is never sent to the app.
 */
class ApiSathiKey
{
    public static function current(): string
    {
        $setting = site_setting();
        $saved = trim((string) ($setting->apisathi_api_key ?? ''));
        if ($saved !== '') {
            return $saved;
        }

        return trim((string) env('API_SATHI_KEY', ''));
    }

    public static function masked(): string
    {
        $key = self::current();
        if ($key === '') {
            return '';
        }

        $prefix = substr($key, 0, 12);

        return $prefix.'…';
    }

    public static function looksValid(string $key): bool
    {
        return (bool) preg_match('/^(live|test)_[A-Za-z0-9]+$/', $key);
    }
}
