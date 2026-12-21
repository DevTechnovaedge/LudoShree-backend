<?php

namespace App\Services;

use App\Models\GameChallenge\Transaction;
use App\Models\GameChallenge\Wallet;
use App\Models\GatewayPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * IMB Pay (api.imbpay.in) deposit orders.
 *
 * The webhook and the browser return are only a signal to re-check the order.
 * Wallet credit happens only after check-order-status reports success for the
 * same order id and the same amount, and only once.
 */
class ImbPayService
{
    public const CREATE_URL = 'https://api.imbpay.in/v2/create-order';

    public const STATUS_URL = 'https://api.imbpay.in/v2/check-order-status';

    public function token(): ?string
    {
        $token = site_setting()->imbpay_api_token ?? null;
        if (! is_string($token)) {
            return null;
        }

        $token = trim($token);

        return $token !== '' ? $token : null;
    }

    public static function tokenLooksValid(string $token): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]{16,128}$/', $token);
    }

    public static function maskToken(?string $token): string
    {
        $token = is_string($token) ? trim($token) : '';
        if ($token === '') {
            return '';
        }
        if (strlen($token) <= 8) {
            return str_repeat('•', strlen($token));
        }

        return substr($token, 0, 4).'…'.substr($token, -4);
    }

    /**
     * @return array{status: bool, message?: string, redirect_url?: string, order_id?: string}
     */
    public function createOrder(Transaction $transaction): array
    {
        $token = $this->token();
        if ($token === null) {
            return ['status' => false, 'message' => 'IMB Pay token is not configured'];
        }

        $user = User::withoutGlobalScopes()->find($transaction->user_id);
        if (! $user) {
            return ['status' => false, 'message' => 'User not found for deposit'];
        }

        $mobile = $this->mobile($user->mobile ?? null);
        if ($mobile === null) {
            return ['status' => false, 'message' => 'A valid mobile number is required for IMB Pay'];
        }

        $payload = [
            'customer_mobile' => $mobile,
            'user_token' => $token,
            'amount' => $this->formatAmount($transaction->amount),
            'order_id' => (string) $transaction->txn_id,
            'redirect_url' => url('imbpay/return/'.$transaction->txn_id),
            'remark1' => (string) ($user->email ?: 'noreply@merifactory.com'),
            'remark2' => 'wallet_deposit:'.$user->id,
        ];

        $body = $this->postCreate($payload);
        if ($body === null) {
            return ['status' => false, 'message' => 'IMB Pay timed out. Please try again.'];
        }

        if (! $this->createSucceeded($body)) {
            $message = trim((string) ($body['message'] ?? 'IMB Pay could not create the order'));
            Log::warning('[IMB Pay] create-order rejected', [
                'txn_id' => $transaction->txn_id,
                'message' => $message,
            ]);

            return ['status' => false, 'message' => $message !== '' ? $message : 'IMB Pay could not create the order'];
        }

        $paymentUrl = trim((string) (data_get($body, 'result.payment_url') ?? ''));
        if ($paymentUrl === '' || ! str_starts_with($paymentUrl, 'https://')) {
            Log::warning('[IMB Pay] create-order missing payment url', [
                'txn_id' => $transaction->txn_id,
            ]);

            return ['status' => false, 'message' => 'IMB Pay did not return a payment URL'];
        }

        $orderId = trim((string) (data_get($body, 'result.orderId') ?? $transaction->txn_id));
        if ($orderId !== '' && $orderId !== (string) $transaction->txn_id) {
            Log::warning('[IMB Pay] create-order returned a different order id', [
                'txn_id' => $transaction->txn_id,
                'returned_order_id' => $orderId,
            ]);

            return ['status' => false, 'message' => 'IMB Pay returned a mismatched order'];
        }

        $transaction->payment_info = 'IMB Pay Order ID : '.$transaction->txn_id;
        $transaction->save();
        $this->mirror($transaction, 'pending', 'created', null);

        return [
            'status' => true,
            'redirect_url' => $paymentUrl,
            'order_id' => (string) $transaction->txn_id,
        ];
    }

    /**
     * @return 'credited'|'failed'|'pending'|'unknown'|'missing'|'skipped'
     */
    public function syncStatus(?string $orderId): string
    {
        $orderId = $orderId !== null ? trim($orderId) : '';
        if ($orderId === '') {
            return 'missing';
        }

        $transaction = Transaction::whereTxnId($orderId)->first();
        if (! $transaction) {
            return 'missing';
        }
        if ((int) $transaction->status === 1) {
            return 'skipped';
        }
        if (! app(PaymentGatewayCatalog::class)->isImbDeposit($transaction) && strtolower((string) $transaction->payment_info) !== PaymentGatewayCatalog::IMB) {
            return 'skipped';
        }

        $checked = $this->fetchStatus($orderId);
        if ($checked === null) {
            return 'unknown';
        }

        $outcome = $this->interpret($checked, $transaction);
        if ($outcome['state'] === 'success') {
            $this->finalize($transaction, 'success', $outcome['utr']);

            return 'credited';
        }
        if ($outcome['state'] === 'failed') {
            $this->finalize($transaction, 'failed', $outcome['utr']);

            return 'failed';
        }

        return $outcome['state'] === 'pending' ? 'pending' : 'unknown';
    }

    /**
     * Decide success or failure from a provider payload. Public for tests.
     *
     * @param  array<string, mixed>  $payload
     * @return array{state: 'success'|'failed'|'pending'|'unknown', utr: string}
     */
    public function interpret(array $payload, Transaction $transaction): array
    {
        $result = is_array($payload['result'] ?? null) ? $payload['result'] : [];
        $remoteOrder = $this->firstString([
            $result['orderId'] ?? null,
            $result['order_id'] ?? null,
            $payload['order_id'] ?? null,
            $payload['orderId'] ?? null,
        ]);

        if ($remoteOrder !== '' && $remoteOrder !== (string) $transaction->txn_id) {
            Log::warning('[IMB Pay] status order id mismatch', [
                'txn_id' => $transaction->txn_id,
                'remote_order_id' => $remoteOrder,
            ]);

            return ['state' => 'unknown', 'utr' => ''];
        }

        $tokens = [
            $result['txnStatus'] ?? null,
            $result['status'] ?? null,
            $payload['status'] ?? null,
        ];

        $success = false;
        $failed = false;
        $pending = false;
        foreach ($tokens as $token) {
            $normalized = $this->normalize($token);
            if ($normalized === '') {
                continue;
            }
            if ($this->isSuccess($normalized)) {
                $success = true;
            } elseif ($this->isFailure($normalized)) {
                $failed = true;
            } elseif ($this->isPending($normalized)) {
                $pending = true;
            }
        }

        $utr = $this->firstString([$result['utr'] ?? null, $payload['utr'] ?? null]);

        if ($success && $failed) {
            Log::warning('[IMB Pay] conflicting status tokens', ['txn_id' => $transaction->txn_id]);

            return ['state' => 'unknown', 'utr' => $utr];
        }

        if ($success) {
            $remoteAmount = $result['amount'] ?? $payload['amount'] ?? null;
            if (! $this->amountsMatch($transaction->amount, $remoteAmount)) {
                Log::error('[IMB Pay] paid amount does not match the deposit', [
                    'txn_id' => $transaction->txn_id,
                    'expected' => $transaction->amount,
                    'remote' => $remoteAmount,
                ]);

                return ['state' => 'unknown', 'utr' => $utr];
            }

            return ['state' => 'success', 'utr' => $utr];
        }

        if ($failed) {
            return ['state' => 'failed', 'utr' => $utr];
        }

        if ($pending) {
            return ['state' => 'pending', 'utr' => $utr];
        }

        return ['state' => 'unknown', 'utr' => $utr];
    }

    public function amountsMatch(mixed $expected, mixed $remote): bool
    {
        if (! is_numeric($expected) || ! is_numeric($remote)) {
            return false;
        }

        return abs(round((float) $expected, 2) - round((float) $remote, 2)) < 0.001;
    }

    /**
     * @param  array<string, mixed>  $requestPayload
     */
    public function orderIdFromPayload(array $requestPayload, ?string $pathOrderId = null): string
    {
        $candidates = [
            $pathOrderId,
            $requestPayload['order_id'] ?? null,
            $requestPayload['orderId'] ?? null,
            data_get($requestPayload, 'result.orderId'),
            data_get($requestPayload, 'result.order_id'),
        ];

        foreach ($candidates as $candidate) {
            if (! is_scalar($candidate)) {
                continue;
            }
            $value = trim((string) $candidate);
            if (str_starts_with($value, 'TXN_')) {
                return $value;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function postCreate(array $payload): ?array
    {
        // create-order reads form fields only; a JSON body is answered with
        // "Please Enter Amount Data". Never retry here: a second create for the
        // same order id could open a second payment.
        return $this->post(self::CREATE_URL, $payload, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchStatus(string $orderId): ?array
    {
        $token = $this->token();
        if ($token === null) {
            Log::warning('[IMB Pay] status check skipped: token empty');

            return null;
        }

        $payload = [
            'user_token' => $token,
            'order_id' => $orderId,
        ];

        // Docs list check-order-status as form-encoded. JSON is the fallback
        // when the provider answers that the request format is invalid.
        $form = $this->post(self::STATUS_URL, $payload, true);
        if ($form !== null && ! $this->looksLikeFormatError($form)) {
            return $form;
        }

        $json = $this->post(self::STATUS_URL, $payload, false);
        if ($json !== null && ! $this->looksLikeFormatError($json)) {
            return $json;
        }

        return $form ?? $json;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function post(string $url, array $payload, bool $asForm): ?array
    {
        try {
            $request = Http::acceptJson()->timeout(20)->connectTimeout(8);
            $response = $asForm
                ? $request->asForm()->post($url, $payload)
                : $request->asJson()->post($url, $payload);
        } catch (\Throwable $e) {
            Log::error('[IMB Pay] HTTP exception', [
                'url' => $url,
                'order_id' => $payload['order_id'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $raw = $response->body();
        Log::info('[IMB Pay] HTTP response', [
            'url' => $url,
            'order_id' => $payload['order_id'] ?? null,
            'http_status' => $response->status(),
            'as_form' => $asForm,
            'body_excerpt' => substr($this->redact($raw), 0, 1500),
        ]);

        $decoded = $response->json();
        if (! is_array($decoded)) {
            $decoded = json_decode($raw, true);
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function createSucceeded(array $body): bool
    {
        $status = $body['status'] ?? null;

        return $status === true || $status === 1 || $status === '1' || $status === 'true' || $status === 'TRUE';
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function looksLikeFormatError(array $body): bool
    {
        $message = strtolower((string) ($body['message'] ?? ''));

        return str_contains($message, 'invalid request format') || str_contains($message, 'invalid format');
    }

    private function finalize(Transaction $transaction, string $state, string $utr): void
    {
        DB::transaction(function () use ($transaction, $state, $utr): void {
            $locked = Transaction::whereKey($transaction->id)->lockForUpdate()->first();
            if (! $locked || (int) $locked->status === 1) {
                return;
            }

            if ($utr !== '') {
                $info = trim((string) $locked->payment_info);
                if ($info === '' || stripos($info, $utr) === false) {
                    $locked->payment_info = ($info !== '' ? $info.' | ' : '').'UTR '.$utr;
                }
            }

            if ($state === 'success') {
                $user = User::withoutGlobalScopes()->whereKey($locked->user_id)->lockForUpdate()->first();
                if (! $user) {
                    throw new \RuntimeException('User not found for IMB Pay credit');
                }

                $bumped = app(WalletService::class)->incrementColumn((int) $user->id, 'game_wallet_amount', (float) $locked->amount);
                if (! $bumped) {
                    throw new \RuntimeException('IMB Pay wallet credit did not update the user');
                }

                $locked->status = 1;
                $locked->save();

                $fresh = User::withoutGlobalScopes()->find($locked->user_id);
                Wallet::whereTransactionId($locked->id)->update([
                    'win_and_game_total_amount' => $fresh ? $fresh->total_wallet_amount : null,
                    'status' => 1,
                    'remark' => 'Deposit Fund Via IMB Pay (Order id : '.$locked->txn_id.')',
                ]);

                safe_notify(
                    $user->fcm_device_token,
                    'Amount deposited successfully',
                    'Amount deposited ( ₹'.$locked->amount.' ) successfully to game wallet.',
                    'credit',
                    $user->id,
                    ['user_id' => $user->id, 'context' => 'imbpay_deposit']
                );

                $this->mirror($locked, 'success', 'SUCCESS', $utr !== '' ? $utr : null);

                return;
            }

            $locked->status = 2;
            $locked->save();
            Wallet::whereTransactionId($locked->id)->update([
                'status' => 2,
                'remark' => 'IMB Pay payment failed (Order id : '.$locked->txn_id.')',
            ]);
            $this->mirror($locked, 'failed', 'FAILED', $utr !== '' ? $utr : null);
        });
    }

    private function mirror(Transaction $transaction, string $status, string $raw, ?string $utr): void
    {
        try {
            if (! Schema::hasTable('gateway_payments')) {
                return;
            }

            $patch = [
                'transaction_id' => $transaction->id,
                'provider' => PaymentGatewayCatalog::IMB,
                'gateway_order_id' => $transaction->txn_id,
                'amount' => $transaction->amount,
                'currency' => 'INR',
                'status' => $status,
                'gateway_raw_status' => $raw,
            ];
            if ($utr) {
                $patch['utr'] = $utr;
            }

            GatewayPayment::updateOrCreate(
                ['client_txn_id' => $transaction->txn_id],
                $patch
            );
        } catch (\Throwable $e) {
            Log::error('[IMB Pay] gateway mirror failed', [
                'txn_id' => $transaction->txn_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function mobile(mixed $mobile): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $mobile) ?? '';
        if (strlen($digits) > 10) {
            $digits = substr($digits, -10);
        }

        return strlen($digits) === 10 ? $digits : null;
    }

    private function formatAmount(mixed $amount): string
    {
        $n = round((float) $amount, 2);
        if (abs($n - (int) $n) < 0.001) {
            return (string) (int) $n;
        }

        return number_format($n, 2, '.', '');
    }

    private function normalize(mixed $value): string
    {
        if (! is_scalar($value) || is_bool($value)) {
            return '';
        }

        return strtoupper(trim((string) $value));
    }

    private function isSuccess(string $status): bool
    {
        return in_array($status, ['SUCCESS', 'COMPLETED', 'COMPLETE', 'PAID'], true);
    }

    private function isFailure(string $status): bool
    {
        return in_array($status, ['FAILD', 'FAILED', 'FAILURE', 'FAIL', 'CANCELLED', 'CANCELED'], true);
    }

    private function isPending(string $status): bool
    {
        return in_array($status, ['PENDING', 'CREATED', 'INITIATED', 'PROCESSING'], true);
    }

    /**
     * @param  list<mixed>  $values
     */
    private function firstString(array $values): string
    {
        foreach ($values as $value) {
            if (is_scalar($value) && trim((string) $value) !== '') {
                return trim((string) $value);
            }
        }

        return '';
    }

    private function redact(string $raw): string
    {
        return preg_replace('/("user_token"\s*:\s*")[^"]+/i', '$1***', $raw) ?? $raw;
    }
}
