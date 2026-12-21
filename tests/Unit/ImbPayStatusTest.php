<?php

namespace Tests\Unit;

use App\Models\GameChallenge\Transaction;
use App\Services\ImbPayService;
use Tests\TestCase;

class ImbPayStatusTest extends TestCase
{
    public function test_completed_status_with_matching_amount_is_success(): void
    {
        $outcome = app(ImbPayService::class)->interpret([
            'status' => 'COMPLETED',
            'result' => [
                'txnStatus' => 'COMPLETED',
                'status' => 'SUCCESS',
                'orderId' => 'TXN_ABC123',
                'amount' => 100,
                'utr' => '423776207603',
            ],
        ], $this->deposit('TXN_ABC123', 100));

        $this->assertSame('success', $outcome['state']);
        $this->assertSame('423776207603', $outcome['utr']);
    }

    public function test_success_with_a_different_amount_is_not_credited(): void
    {
        $outcome = app(ImbPayService::class)->interpret([
            'status' => 'SUCCESS',
            'result' => [
                'txnStatus' => 'COMPLETED',
                'status' => 'SUCCESS',
                'orderId' => 'TXN_ABC123',
                'amount' => 90,
            ],
        ], $this->deposit('TXN_ABC123', 100));

        $this->assertSame('unknown', $outcome['state']);
    }

    public function test_imb_failed_spelling_is_a_failure(): void
    {
        $outcome = app(ImbPayService::class)->interpret([
            'status' => 'FAILD',
            'result' => [
                'txnStatus' => 'FAILED',
                'orderId' => 'TXN_ABC123',
                'amount' => 100,
            ],
        ], $this->deposit('TXN_ABC123', 100));

        $this->assertSame('failed', $outcome['state']);
    }

    public function test_created_order_stays_pending(): void
    {
        $outcome = app(ImbPayService::class)->interpret([
            'status' => 'PENDING',
            'result' => [
                'txnStatus' => 'CREATED',
                'orderId' => 'TXN_ABC123',
                'amount' => 100,
            ],
        ], $this->deposit('TXN_ABC123', 100));

        $this->assertSame('pending', $outcome['state']);
    }

    public function test_mismatched_order_id_is_ignored(): void
    {
        $outcome = app(ImbPayService::class)->interpret([
            'result' => [
                'txnStatus' => 'COMPLETED',
                'status' => 'SUCCESS',
                'orderId' => 'TXN_OTHER',
                'amount' => 100,
            ],
        ], $this->deposit('TXN_ABC123', 100));

        $this->assertSame('unknown', $outcome['state']);
    }

    public function test_provider_error_is_not_treated_as_paid(): void
    {
        $outcome = app(ImbPayService::class)->interpret([
            'status' => 'ERROR',
            'message' => 'Invalid request format',
        ], $this->deposit('TXN_ABC123', 100));

        $this->assertSame('unknown', $outcome['state']);
    }

    private function deposit(string $txnId, float $amount): Transaction
    {
        $transaction = new Transaction();
        $transaction->txn_id = $txnId;
        $transaction->amount = $amount;

        return $transaction;
    }
}
