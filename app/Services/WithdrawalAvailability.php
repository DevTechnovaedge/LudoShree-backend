<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Admin switch for accepting new withdrawal requests, with the reason users see
 * while requests are paused. Requests already submitted stay pending.
 */
class WithdrawalAvailability
{
    public const DEFAULT_CLOSED_MESSAGE = 'Withdrawals are temporarily closed. Please try again later.';

    public function isOpen(): bool
    {
        return (bool) (site_setting()->all_withdrawal_status ?? false);
    }

    /**
     * Missing columns keep both methods on, which is how withdrawals worked
     * before this setting existed.
     */
    public function upiEnabled(): bool
    {
        return $this->methodFlag('withdrawal_upi_enabled');
    }

    public function bankEnabled(): bool
    {
        return $this->methodFlag('withdrawal_bank_enabled');
    }

    public function methodEnabled(string $type): bool
    {
        if ($type === 'upi') {
            return $this->upiEnabled();
        }
        if ($type === 'bank_account') {
            return $this->bankEnabled();
        }

        return false;
    }

    public function methodClosedMessage(string $type): string
    {
        if ($type === 'upi') {
            return $this->bankEnabled()
                ? 'UPI withdrawals are turned off. Withdraw to your bank account instead.'
                : 'UPI withdrawals are turned off.';
        }

        return $this->upiEnabled()
            ? 'Bank withdrawals are turned off. Withdraw to your UPI ID instead.'
            : 'Bank withdrawals are turned off.';
    }

    /**
     * @return array{ok: bool, message?: string}
     */
    public function saveMethods(bool $upi, bool $bank): array
    {
        if (! $upi && ! $bank) {
            return ['ok' => false, 'message' => 'Turn on UPI, bank, or both. At least one withdrawal method must stay on.'];
        }

        if (! Schema::hasColumn('site_settings', 'withdrawal_upi_enabled')
            || ! Schema::hasColumn('site_settings', 'withdrawal_bank_enabled')) {
            return ['ok' => false, 'message' => 'Withdrawal method settings are not ready yet. Try again after the next update.'];
        }

        $this->write([
            'withdrawal_upi_enabled' => $upi ? 1 : 0,
            'withdrawal_bank_enabled' => $bank ? 1 : 0,
        ]);

        return ['ok' => true];
    }

    public function methodsChoice(): string
    {
        if ($this->upiEnabled() && ! $this->bankEnabled()) {
            return 'upi';
        }
        if ($this->bankEnabled() && ! $this->upiEnabled()) {
            return 'bank';
        }

        return 'both';
    }

    /**
     * @return array{ok: bool, message?: string}
     */
    public function saveChoice(string $choice): array
    {
        return match ($choice) {
            'upi' => $this->saveMethods(true, false),
            'bank' => $this->saveMethods(false, true),
            'both' => $this->saveMethods(true, true),
            default => ['ok' => false, 'message' => 'Choose UPI, bank, or both.'],
        };
    }

    public function methodsLabel(): string
    {
        if ($this->upiEnabled() && $this->bankEnabled()) {
            return 'UPI and bank';
        }
        if ($this->upiEnabled()) {
            return 'UPI only';
        }
        if ($this->bankEnabled()) {
            return 'Bank only';
        }

        return 'No method';
    }

    public function remark(): ?string
    {
        $setting = site_setting();
        if (! $setting || ! Schema::hasColumn('site_settings', 'withdrawal_closed_remark')) {
            return null;
        }

        $remark = trim((string) ($setting->withdrawal_closed_remark ?? ''));

        return $remark !== '' ? $remark : null;
    }

    /**
     * Message returned when a user tries to withdraw while requests are paused.
     */
    public function closedMessage(): string
    {
        $remark = $this->remark();

        return $remark !== null
            ? 'Withdrawals are temporarily closed: '.$remark
            : self::DEFAULT_CLOSED_MESSAGE;
    }

    /**
     * Extra keys for the app. Older builds ignore them.
     *
     * @return array{withdrawals_open: bool, withdrawal_closed_message: ?string}
     */
    public function appPayload(): array
    {
        $open = $this->isOpen();

        return [
            'withdrawals_open' => $open,
            'withdrawal_closed_message' => $open ? null : $this->closedMessage(),
            'withdrawal_upi_enabled' => $this->upiEnabled(),
            'withdrawal_bank_enabled' => $this->bankEnabled(),
        ];
    }

    private function methodFlag(string $column): bool
    {
        $setting = site_setting();
        if (! $setting || ! Schema::hasColumn('site_settings', $column)) {
            return true;
        }

        $value = $setting->{$column} ?? null;
        if ($value === null) {
            return true;
        }

        return (int) $value === 1;
    }

    /**
     * Trim and collapse a message admin typed for users. Empty string if unusable.
     */
    public function cleanRemark(string $remark): string
    {
        $remark = trim(preg_replace('/\s+/u', ' ', strip_tags($remark)) ?? '');

        return mb_substr($remark, 0, 300);
    }

    public function remarkIsUsable(string $remark): bool
    {
        $length = mb_strlen($this->cleanRemark($remark));

        return $length >= 3 && $length <= 300;
    }

    public function pause(string $remark): void
    {
        $this->write([
            'all_withdrawal_status' => 0,
            'withdrawal_closed_remark' => $this->cleanRemark($remark),
        ]);
    }

    public function resume(): void
    {
        $this->write([
            'all_withdrawal_status' => 1,
            'withdrawal_closed_remark' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function write(array $values): void
    {
        if (! Schema::hasColumn('site_settings', 'withdrawal_closed_remark')) {
            unset($values['withdrawal_closed_remark']);
        }

        $setting = SiteSetting::firstOrFail();
        $setting->forceFill($values)->save();
        Cache::forget('site_setting');
    }
}
