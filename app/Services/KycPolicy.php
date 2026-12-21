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
    public function enabled(): bool
    {
        return $this->flag('kyc_enabled', true);
    }

    public function showInProfile(): bool
    {
        return $this->enabled() && $this->flag('kyc_show_in_profile', true);
    }

    public function manualEnabled(): bool
    {
        return $this->enabled() && $this->flag('kyc_manual_enabled', false);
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
