<?php

namespace App\Services;

use App\Models\GameChallenge\Transaction;
use Illuminate\Support\Facades\Schema;

/**
 * Which deposit gateways are on, and which one older apps keep using.
 *
 * payment_gateway stays the default so a production app that never sends a
 * gateway choice keeps the same deposit path. enabled_payment_gateways is the
 * extra list the new app reads. A missing list means only the current default.
 */
class PaymentGatewayCatalog
{
    public const MANUAL = 'manually';

    public const CASHFREE = 'cashfree';

    public const RAZORPAY = 'rozarpay';

    public const UPI = 'upigateway';

    public const IMB = 'imbpay';

    /** @return list<string> */
    public static function ids(): array
    {
        return [self::MANUAL, self::CASHFREE, self::RAZORPAY, self::UPI, self::IMB];
    }

    public static function label(string $id): string
    {
        return match ($id) {
            self::MANUAL => 'Manual UPI',
            self::CASHFREE => 'Cashfree',
            self::RAZORPAY => 'Razorpay',
            self::UPI => 'UPI Gateway',
            self::IMB => 'IMB Pay',
            default => $id,
        };
    }

    public function defaultId(): string
    {
        $id = strtolower(trim((string) (site_setting()->payment_gateway ?? '')));

        return in_array($id, self::ids(), true) ? $id : self::MANUAL;
    }

    /** @return list<string> */
    public function enabledIds(): array
    {
        $setting = site_setting();
        $raw = $setting?->enabled_payment_gateways ?? null;
        $decoded = $this->decodeList($raw);

        if ($decoded === []) {
            return [$this->defaultId()];
        }

        $enabled = [];
        foreach ($decoded as $id) {
            if (in_array($id, self::ids(), true) && ! in_array($id, $enabled, true)) {
                $enabled[] = $id;
            }
        }

        $default = $this->defaultId();
        if (! in_array($default, $enabled, true)) {
            array_unshift($enabled, $default);
        }

        return $enabled === [] ? [$default] : $enabled;
    }

    public function isEnabled(string $id): bool
    {
        return in_array($id, $this->enabledIds(), true);
    }

    public function isReady(string $id): bool
    {
        $setting = site_setting();
        if (! $setting) {
            return $id === self::MANUAL;
        }

        return match ($id) {
            self::MANUAL => true,
            self::CASHFREE => $this->filled($setting->cashfree_api_key ?? null) && $this->filled($setting->cashfree_api_secret ?? null),
            self::RAZORPAY => $this->filled($setting->rozarpay_api_key ?? null) && $this->filled($setting->rozarpay_api_secret ?? null),
            self::UPI => $this->filled($setting->upigateway_api_key ?? null),
            self::IMB => $this->filled($setting->imbpay_api_token ?? null),
            default => false,
        };
    }

    /**
     * Gateways the new app may offer. Credentials must be saved.
     *
     * @return list<array{id: string, label: string}>
     */
    public function appChoices(): array
    {
        $choices = [];
        foreach ($this->enabledIds() as $id) {
            if (! $this->isReady($id)) {
                continue;
            }
            $choices[] = ['id' => $id, 'label' => self::label($id)];
        }

        return $choices;
    }

    /**
     * @return array{ok: bool, gateway?: string, message?: string}
     */
    public function resolveDepositGateway(mixed $requested): array
    {
        $requested = is_string($requested) ? strtolower(trim($requested)) : '';

        if ($requested === '') {
            return ['ok' => true, 'gateway' => $this->defaultId()];
        }

        if (! in_array($requested, self::ids(), true)) {
            return ['ok' => false, 'message' => 'Choose a valid payment method.'];
        }

        if (! $this->isEnabled($requested)) {
            return ['ok' => false, 'message' => 'That payment method is not enabled.'];
        }

        if (! $this->isReady($requested)) {
            return ['ok' => false, 'message' => self::label($requested).' is not configured yet.'];
        }

        return ['ok' => true, 'gateway' => $requested];
    }

    public function isImbDeposit(Transaction $transaction): bool
    {
        $info = strtolower(trim((string) $transaction->payment_info));
        if ($info === self::IMB || str_starts_with($info, 'imb pay') || str_contains($info, 'imb pay order')) {
            return true;
        }

        try {
            if (! Schema::hasTable('gateway_payments')) {
                return false;
            }

            return $transaction->gatewayPayment()->where('provider', self::IMB)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Keep the enabled list when the older site-settings form changes only the default.
     */
    public function rememberDefault(string $gateway): void
    {
        $gateway = strtolower(trim($gateway));
        if (! in_array($gateway, self::ids(), true)) {
            return;
        }
        if (! Schema::hasColumn('site_settings', 'enabled_payment_gateways')) {
            return;
        }

        $setting = site_setting();
        if (! $setting) {
            return;
        }

        $enabled = $this->enabledIds();
        if (! in_array($gateway, $enabled, true)) {
            $enabled[] = $gateway;
        }

        $setting->enabled_payment_gateways = array_values($enabled);
        $setting->save();
    }

    /**
     * @return list<string>
     */
    private function decodeList(mixed $raw): array
    {
        if (is_array($raw)) {
            $items = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            $items = is_array($decoded) ? $decoded : [];
        } else {
            return [];
        }

        $out = [];
        foreach ($items as $item) {
            if (is_string($item) && trim($item) !== '') {
                $out[] = strtolower(trim($item));
            }
        }

        return $out;
    }

    private function filled(mixed $value): bool
    {
        return is_string($value) ? trim($value) !== '' : false;
    }
}
