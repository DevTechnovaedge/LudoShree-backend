<?php

namespace App\Services;

use App\Models\Financial\Financial;
use App\Models\GameChallenge\Transaction;

/**
 * Where a withdrawal is paid: the user's saved bank account or UPI ID.
 *
 * The app sends the saved payout record as JSON. Details are read back from
 * the database for that user, so a request cannot pay out to details the user
 * never saved. The chosen details are copied onto the transaction, so editing
 * the saved record later does not change a pending request.
 */
class WithdrawalDestination
{
    /**
     * @return array{ok: bool, message?: string, payment_info?: string}
     */
    public function resolve(int $userId, mixed $rawPaymentInfo): array
    {
        $payload = is_string($rawPaymentInfo) ? json_decode($rawPaymentInfo) : null;
        if (! is_object($payload)) {
            return $this->fail('Choose a saved bank account or UPI ID for this withdrawal.');
        }

        $type = (string) ($payload->type ?? '');
        if (! in_array($type, ['bank_account', 'upi'], true)) {
            return $this->fail('Choose a saved bank account or UPI ID for this withdrawal.');
        }

        $record = $this->savedRecord($userId, $type, $payload);
        if (! $record) {
            return $this->fail($type === 'upi'
                ? 'Save your UPI ID before withdrawing to UPI.'
                : 'Save your bank account before withdrawing to bank.');
        }

        if ($type === 'upi') {
            $upiId = $this->clean($record->upi_id);
            if (! self::upiLooksValid($upiId)) {
                return $this->fail('Save a valid UPI ID before withdrawing to UPI.');
            }
            if ($record && $this->clean($payload->upi_id ?? $upiId) !== $upiId) {
                return $this->fail('Your saved UPI ID has changed. Please reopen the withdrawal page.');
            }

            return ['ok' => true, 'payment_info' => 'UPI ID : '.e($upiId)];
        }

        $name = $this->clean($record->account_name);
        $number = $this->clean($record->account_number);
        $ifsc = strtoupper($this->clean($record->ifsc_code));

        if ($name === '' || $number === '' || $ifsc === '') {
            return $this->fail('Please provide account name, account number and IFSC code.');
        }
        if ($record && (
            $this->clean($payload->account_number ?? $number) !== $number
            || strtoupper($this->clean($payload->ifsc_code ?? $ifsc)) !== $ifsc
        )) {
            return $this->fail('Your saved bank details have changed. Please reopen the withdrawal page.');
        }

        return [
            'ok' => true,
            'payment_info' => 'Account Name : '.e($name).' <br> Account Number : '.e($number).' <br> IFSC Code : '.e($ifsc),
        ];
    }

    public static function upiLooksValid(string $upiId): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9.\-_]{1,255}@[A-Za-z][A-Za-z0-9.\-]{1,63}$/', $upiId);
    }

    /**
     * Payout details for admin and cashier screens, read from the stored
     * payment_info. A UPI request never falls back to the bank account.
     *
     * @return array{payout_method: ?string, upi_id: ?string, account_name: ?string, account_number: ?string, ifsc_code: ?string, payment_info_raw: ?string}
     */
    public function describe(Transaction $transaction): array
    {
        $raw = $transaction->payment_info;
        $text = is_string($raw) ? $raw : '';

        $upiId = null;
        if (preg_match('/UPI ID\s*:\s*([^<\n\r]+)/iu', $text, $m)) {
            $upiId = $this->plain($m[1]);
        } elseif (preg_match('/^\s*([^\s<]+@[^\s<]+)\s*$/u', strip_tags($text), $m)) {
            // Older requests stored the UPI ID on its own.
            $upiId = $this->plain($m[1]);
        }

        $name = $this->match($text, '/Account Name\s*:\s*([^<\n\r]+)/iu');
        $number = $this->match($text, '/Account Number\s*:\s*([^<\n\r]+)/iu');
        $ifsc = $this->match($text, '/IFSC\s*Code\s*:\s*([^<\n\r]+)/iu');

        $method = null;
        if ($upiId !== null && $upiId !== '') {
            $method = 'upi';
        } elseif (($number ?? '') !== '' || ($ifsc ?? '') !== '') {
            $method = 'bank_account';
        } elseif ($transaction->user_id) {
            $bank = Financial::query()
                ->where('user_id', $transaction->user_id)
                ->where('type', 'bank_account')
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->first();
            if ($bank) {
                $method = 'bank_account';
                $name = $name ?: $bank->account_name;
                $number = $bank->account_number;
                $ifsc = $bank->ifsc_code;
            }
        }

        return [
            'payout_method' => $method,
            'upi_id' => $method === 'upi' ? $upiId : null,
            'account_name' => $method === 'upi' ? null : $name,
            'account_number' => $method === 'upi' ? null : $number,
            'ifsc_code' => $method === 'upi' ? null : $ifsc,
            'payment_info_raw' => is_string($raw) ? $raw : null,
        ];
    }

    private function savedRecord(int $userId, string $type, object $payload): ?Financial
    {
        $query = Financial::query()->where('user_id', $userId)->where('type', $type);

        // Older app builds do not send the record id, so fall back to the
        // user's saved record of the same type. Details from the request body
        // are never used for the payout.
        return $query->orderByDesc('is_default')->orderByDesc('id')->first();
    }

    /**
     * @return array{ok: false, message: string}
     */
    private function fail(string $message): array
    {
        return ['ok' => false, 'message' => $message];
    }

    private function clean(mixed $value): string
    {
        return is_scalar($value) ? trim(strip_tags((string) $value)) : '';
    }

    private function plain(string $value): string
    {
        return trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function match(string $text, string $pattern): ?string
    {
        return preg_match($pattern, $text, $m) ? $this->plain($m[1]) : null;
    }
}
