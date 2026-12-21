<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class KycDecisionNotifier
{
    public function approved(User $user): void
    {
        $this->send(
            $user,
            'KYC approved',
            'Your KYC has been approved by admin. You will not be asked to do KYC again.',
            'kyc_approved'
        );
    }

    public function rejected(User $user): void
    {
        $remark = trim((string) ($user->kyc_review_remark ?? ''));
        $body = 'Your KYC was rejected by admin. You can submit Aadhaar photos again.';
        if ($remark !== '') {
            $body .= ' Reason: '.$remark;
        }

        $this->send($user, 'KYC rejected', $body, 'kyc_rejected');
    }

    private function send(User $user, string $title, string $body, string $type): void
    {
        try {
            safe_notify(
                $user->fcm_device_token ?: null,
                $title,
                $body,
                $type,
                $user->id,
                [],
                null,
                false
            );

            if (! Schema::hasTable('notifications') || ! Schema::hasColumn('notifications', 'is_sent')) {
                return;
            }

            $notificationId = DB::table('notifications')
                ->where('user_ids', (string) $user->id)
                ->where('notification_type', $type)
                ->where('title', $title)
                ->orderByDesc('id')
                ->value('id');

            if ($notificationId) {
                DB::table('notifications')->where('id', $notificationId)->update(['is_sent' => 1]);
            }
        } catch (\Throwable $e) {
            Log::warning('[kyc] decision notification failed', [
                'user_id' => $user->id,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
