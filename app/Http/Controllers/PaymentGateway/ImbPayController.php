<?php

namespace App\Http\Controllers\PaymentGateway;

use App\Http\Controllers\Controller;
use App\Models\GameChallenge\Transaction;
use App\Services\ImbPayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ImbPayController extends Controller
{
    public function webhook(Request $request, ImbPayService $imb)
    {
        $payload = $this->payload($request);
        $orderId = $imb->orderIdFromPayload($payload);

        Log::info('[IMB Pay] webhook received', [
            'order_id' => $orderId !== '' ? $orderId : '(missing)',
            'payload_keys' => array_keys($payload),
        ]);

        // Never credit from the webhook body. IMB does not document a signature,
        // so the order is confirmed with check-order-status before any wallet change.
        if ($orderId !== '') {
            try {
                $imb->syncStatus($orderId);
            } catch (\Throwable $e) {
                Log::error('[IMB Pay] webhook sync failed', [
                    'order_id' => $orderId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return response()->json(['status' => true]);
    }

    public function returned(Request $request, ImbPayService $imb, ?string $orderId = null)
    {
        $payload = $this->payload($request);
        $resolved = $imb->orderIdFromPayload($payload, $orderId);

        if ($resolved !== '') {
            try {
                $imb->syncStatus($resolved);
            } catch (\Throwable $e) {
                Log::error('[IMB Pay] return sync failed', [
                    'order_id' => $resolved,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $record = $resolved !== '' ? Transaction::whereTxnId($resolved)->first() : null;

        return view('payment-gateway.rozarpay.callback', compact('record'));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $payload = $request->all();
        $raw = trim((string) $request->getContent());
        if ($raw !== '' && ($raw[0] === '{' || $raw[0] === '[')) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $payload = array_replace($payload, $decoded);
            }
        }

        return $payload;
    }
}
