<?php declare(strict_types=1);

namespace App\Console\Commands;

use App\Http\Controllers\PaymentGateway\UpiGatewayController;
use App\Models\GameChallenge\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class SyncPendingUpiDeposits extends Command
{
    protected $signature = 'upi:sync-pending-deposits';

    protected $description = 'Re-check pending UPI Gateway QR deposits and credit wallets when the provider reports success';

    /**
     * Runs every minute from the scheduler and from GET /cron. A run must end
     * well inside a minute and never overlap another, or runs pile up and
     * fight over the same wallet rows.
     */
    private const TIME_BUDGET_SECONDS = 45;

    private const LOCK_SECONDS = 120;

    public function handle(): int
    {
        $lock = Cache::lock('upi:sync-pending-deposits', self::LOCK_SECONDS);
        if (! $lock->get()) {
            return self::SUCCESS;
        }

        try {
            return $this->sync();
        } finally {
            $lock->release();
        }
    }

    private function sync(): int
    {
        $startedAt = microtime(true);

        // Newest first: a user who just paid is waiting on the screen. Older
        // abandoned QR orders are re-checked less often (see recheckDelay).
        $pending = Transaction::query()
            ->where('transfer_type', 'deposit')
            ->where('status', 0)
            ->where('created_at', '>=', now()->subHours(36))
            ->where(function ($q): void {
                $q->where('payment_info', 'like', 'UPI Gateway%')
                    ->orWhere('payment_info', 'like', '%UPI Gateway%')
                    ->orWhere('payment_info', 'upigateway')
                    ->orWhere('payment_info', 'like', 'upigateway%')
                    ->orWhereHas('gatewayPayment', function ($g): void {
                        $g->where('provider', 'ekqr');
                    });
            })
            ->orderByDesc('id')
            ->limit(80)
            ->get(['id', 'txn_id', 'created_at']);

        if ($pending->isEmpty()) {
            return self::SUCCESS;
        }

        $gateway = app(UpiGatewayController::class);
        $synced = 0;
        $skipped = 0;
        $outOfTime = false;

        foreach ($pending as $txn) {
            if (microtime(true) - $startedAt >= self::TIME_BUDGET_SECONDS) {
                $outOfTime = true;
                break;
            }

            $recheckKey = 'upi-sync-checked:'.$txn->id;
            if (Cache::has($recheckKey)) {
                $skipped++;
                continue;
            }

            try {
                $gateway->syncStatus((string) $txn->txn_id);
                $synced++;
            } catch (\Throwable $e) {
                Log::error('[UPI Gateway] scheduled pending sync failed', [
                    'client_txn_id' => $txn->txn_id,
                    'error'         => $e->getMessage(),
                    'exception'     => $e::class,
                ]);
            }

            $delay = $this->recheckDelay($txn->getRawOriginal('created_at'));
            if ($delay > 0) {
                Cache::put($recheckKey, true, $delay);
            }
        }

        Log::info('[UPI Gateway] scheduled pending sync', [
            'attempted'   => $synced,
            'skipped'     => $skipped,
            'queued'      => $pending->count(),
            'out_of_time' => $outOfTime,
        ]);

        return self::SUCCESS;
    }

    /**
     * Seconds before an order is checked again: every run while fresh, then
     * backing off as it gets older and is likely abandoned.
     */
    private function recheckDelay($createdAt): int
    {
        $ageMinutes = $createdAt ? now()->diffInMinutes(\Illuminate\Support\Carbon::parse($createdAt)) : 0;

        if ($ageMinutes < 15) {
            return 0;
        }
        if ($ageMinutes < 120) {
            return 3 * 60;
        }

        return 15 * 60;
    }
}
