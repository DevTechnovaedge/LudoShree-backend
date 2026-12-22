<?php

namespace App\Services;

use App\Models\GameChallenge\Transaction;
use Illuminate\Support\Facades\Schema;

/**
 * Flat fee kept from each withdrawal. The user's win wallet is debited the
 * full requested amount; the admin or cashier sends amount minus fee. The fee
 * is stored on the transaction when the request is made, so changing the
 * setting later never changes what an older request pays out. A rejected
 * request refunds the full amount.
 */
class WithdrawalFee
{
    public function current(): float
    {
        if (! Schema::hasColumn('site_settings', 'withdrawal_fee')) {
            return 0.0;
        }

        $fee = site_setting()->withdrawal_fee ?? 0;

        return is_numeric($fee) && (float) $fee > 0 ? round((float) $fee, 2) : 0.0;
    }

    /**
     * @return array{amount: float, fee: float, final: float}
     */
    public function breakdown(float $amount, ?float $fee = null): array
    {
        $amount = round($amount, 2);
        $fee = $fee ?? $this->current();

        return [
            'amount' => $amount,
            'fee' => $fee,
            'final' => round($amount - $fee, 2),
        ];
    }

    /**
     * Requests made before the fee existed have no stored fee and pay out in
     * full. A stored final of 0 means the column default, not a real payout.
     *
     * @return array{amount: float, fee: float, final: float}
     */
    public function forTransaction(Transaction $transaction): array
    {
        $amount = round((float) $transaction->amount, 2);
        $fee = is_numeric($transaction->txn_fee ?? null) ? round((float) $transaction->txn_fee, 2) : 0.0;
        $stored = $transaction->final_amount ?? null;
        $final = is_numeric($stored) && (float) $stored > 0
            ? round((float) $stored, 2)
            : round($amount - $fee, 2);

        return ['amount' => $amount, 'fee' => $fee, 'final' => $final];
    }

    public function transactionsStoreFee(): bool
    {
        return Schema::hasColumn('transactions', 'txn_fee') && Schema::hasColumn('transactions', 'final_amount');
    }

    public static function money(float $value): string
    {
        return floor($value) == $value ? number_format($value, 0, '.', '') : number_format($value, 2, '.', '');
    }
}
