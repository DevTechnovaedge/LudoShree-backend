<?php

namespace App\Services;

use App\Models\User;

/**
 * Admin-controlled KYC rules.
 *
 * Missing columns keep today's production behaviour:
 * KYC stays available, profile can offer it, deposit is not blocked,
 * and withdrawal still uses without_kyc_withdrawal_limit.
 */
class KycPolicy
{
    public const METHOD_QUICKEKYC = 'quickekyc';

    public const METHOD_APISATHI = 'apisathi';

    public const METHOD_MANUAL = 'manual';

    public function enabled(): bool
    {
        return $this->flag('kyc_enabled', true);
    }

    /**
     * One KYC method at a time. Older rows without kyc_method keep the
     * previous choice: manual when that switch is on, otherwise QuickeKYC OTP.
     */
    public function method(): string
    {
        $setting = site_setting();

        return self::normalizeMethod(
            $setting?->kyc_method,
            $this->flag('kyc_manual_enabled', false)
        );
    }

    public static function normalizeMethod(mixed $stored, bool $manualFlag): string
    {
        $method = strtolower(trim((string) $stored));
        if (in_array($method, [self::METHOD_QUICKEKYC, self::METHOD_APISATHI, self::METHOD_MANUAL], true)) {
            return $method;
        }

        return $manualFlag ? self::METHOD_MANUAL : self::METHOD_QUICKEKYC;
    }

    public function usesQuickEkyc(): bool
    {
        return $this->enabled() && $this->method() === self::METHOD_QUICKEKYC;
    }

    public function usesApiSathi(): bool
    {
        return $this->enabled() && $this->method() === self::METHOD_APISATHI;
    }

    public function methodBlockedMessage(): string
    {
        $current = $this->method();
        if ($current === self::METHOD_MANUAL) {
            return 'Manual KYC is on. Upload Aadhaar photos instead.';
        }
        if ($current === self::METHOD_APISATHI) {
            return 'API Sathi DigiLocker KYC is on. Start DigiLocker instead.';
        }
        if ($current === self::METHOD_QUICKEKYC) {
            return 'QuickeKYC is on. Verify Aadhaar with OTP instead.';
        }

        return 'This KYC method is not selected in admin.';
    }

    public function showInProfile(): bool
    {
        return $this->enabled() && $this->flag('kyc_show_in_profile', true);
    }

    public function manualEnabled(): bool
    {
        return $this->enabled() && $this->method() === self::METHOD_MANUAL;
    }

    public function requiredForDeposit(): bool
    {
        return $this->enabled() && $this->flag('kyc_required_for_deposit', false);
    }

    public function requiredForWithdrawal(): bool
    {
        return $this->enabled() && $this->flag('kyc_required_for_withdrawal', false);
    }

    public function verified(?User $user): bool
    {
        return $user !== null && (int) $user->kyc_status === 1;
    }

    /**
     * Another account already holds this Aadhaar as approved or waiting for review.
     * DigiLocker only returns a masked number, so a full number also matches
     * a saved mask with the same last 4 digits, and the reverse.
     */
    public function documentClaimedByAnother(int $userId, string $documentId): bool
    {
        $documentId = strtoupper(preg_replace('/\s+/', '', $documentId) ?? '');
        if ($documentId === '') {
            return false;
        }

        $query = User::query()
            ->where('id', '!=', $userId)
            ->whereIn('kyc_status', [1, 3])
            ->whereNotNull('document_id')
            ->where('document_id', '!=', '');

        if (preg_match('/^\d{12}$/', $documentId)) {
            $lastFour = substr($documentId, -4);

            return $query->where(function ($inner) use ($documentId, $lastFour) {
                $inner->where('document_id', $documentId)
                    ->orWhere('document_id', 'XXXXXXXX'.$lastFour)
                    ->orWhere('document_id', 'xxxx xxxx '.$lastFour);
            })->exists();
        }

        if (preg_match('/(\d{4})$/', $documentId, $match) && str_contains($documentId, 'X')) {
            $lastFour = $match[1];

            return $query->where(function ($inner) use ($documentId, $lastFour) {
                $inner->where('document_id', $documentId)
                    ->orWhere(function ($full) use ($lastFour) {
                        $full->where('document_id', 'like', '%'.$lastFour)
                            ->whereRaw('document_id REGEXP ?', ['^[0-9]{12}$']);
                    });
            })->exists();
        }

        return $query->where('document_id', $documentId)->exists();
    }

    public function depositBlockMessage(?User $user): ?string
    {
        if (! $this->requiredForDeposit() || $this->verified($user)) {
            return null;
        }

        if ($user && (int) $user->kyc_status === 3) {
            return 'KYC is under review. Please wait for admin approval before deposit.';
        }

        return 'KYC is required before deposit. Please verify your Aadhaar from Profile.';
    }

    public function withdrawalBlockMessage(?User $user, float $amount): ?string
    {
        if (! $this->enabled() || $this->verified($user)) {
            return null;
        }

        if ($this->requiredForWithdrawal()) {
            if ($user && (int) $user->kyc_status === 3) {
                return 'KYC is under review. Please wait for admin approval before withdrawal.';
            }

            return 'KYC is required before withdrawal. Please verify your Aadhaar from Profile.';
        }

        $limit = site_setting()->without_kyc_withdrawal_limit ?? 0;
        if ($amount > (float) $limit) {
            return "Without kyc withdrawal limit amount is $limit";
        }

        return null;
    }

    /**
     * Extra payload for the app. Older builds ignore unknown keys.
     */
    public function appPayload(?User $user): array
    {
        return [
            'enabled' => $this->enabled(),
            'show_in_profile' => $this->showInProfile(),
            'required_for_deposit' => $this->requiredForDeposit(),
            'required_for_withdrawal' => $this->requiredForWithdrawal(),
            'verified' => $this->verified($user),
            'status' => (int) ($user->kyc_status ?? 0),
            'under_review' => (int) ($user->kyc_status ?? 0) === 3,
            'method' => $this->method(),
            'manual_allowed' => $this->manualEnabled(),
            'without_kyc_withdrawal_limit' => site_setting()->without_kyc_withdrawal_limit ?? null,
        ];
    }

    private function flag(string $column, bool $default): bool
    {
        $setting = site_setting();
        if (! $setting || ! isset($setting->{$column}) || $setting->{$column} === null) {
            return $default;
        }

        return (int) $setting->{$column} === 1;
    }
}
