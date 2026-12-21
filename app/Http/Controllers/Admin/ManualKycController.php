<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ManualKycController extends Controller
{
    public function index()
    {
        $admin = auth('admin')->user();
        abort_unless(
            $admin && (
                $this->adminCan($admin, 'kyc_pending_users', 'view')
                || $this->adminCan($admin, 'all_users', 'view')
            ),
            403
        );

        $query = User::query()->where('kyc_status', 3);
        if (Schema::hasColumn('users', 'kyc_submitted_at')) {
            $query->orderByDesc('kyc_submitted_at');
        }

        $records = $query->orderByDesc('id')->paginate(20);
        $manualEnabled = app(\App\Services\KycPolicy::class)->manualEnabled();

        return view('admin.kyc.manual', compact('records', 'manualEnabled'));
    }

    public function approve(Request $request, int $id)
    {
        $this->authorizeManualDecision();

        $user = User::query()->where('kyc_status', 3)->findOrFail($id);

        $duplicate = User::query()
            ->where('kyc_status', 1)
            ->where('document_id', $user->document_id)
            ->where('id', '!=', $user->id)
            ->exists();

        if (! $user->document_id) {
            return back()->with('back_msg', 'Aadhaar number is missing.');
        }

        if ($duplicate) {
            return back()->with('back_msg', 'This Aadhaar number is already approved for another user.');
        }

        if (! $user->kyc_document_front || ! $user->kyc_document_back) {
            return back()->with('back_msg', 'Front and back Aadhaar images are required before approval.');
        }

        $user->kyc_status = 1;
        $user->kyc_review_remark = $request->input('remark');
        $user->save();

        app(\App\Services\KycDecisionNotifier::class)->approved($user->fresh() ?? $user);

        return back()->with('back_msg', 'Manual KYC approved. The user has been notified.');
    }

    public function reject(Request $request, int $id)
    {
        $this->authorizeManualDecision();

        $user = User::query()->where('kyc_status', 3)->findOrFail($id);
        $user->kyc_status = 2;
        $user->kyc_review_remark = $request->input('remark') ?: 'Rejected by admin';
        $user->save();

        app(\App\Services\KycDecisionNotifier::class)->rejected($user->fresh() ?? $user);

        return back()->with('back_msg', 'Manual KYC rejected. The user has been notified and can submit again.');
    }

    private function authorizeManualDecision(): void
    {
        $admin = auth('admin')->user();
        $canEditUsers = $admin && (
            $this->adminCan($admin, 'all_users', 'edit')
            || $this->adminCan($admin, 'kyc_pending_users', 'edit')
        );

        abort_unless($canEditUsers, 403);
    }

    private function adminCan($admin, string $module, string $access): bool
    {
        foreach ($admin->permissions as $permission) {
            if ($permission->module_code === $module) {
                return (int) ($access === 'edit' ? $permission->rr_edit : $permission->rr_view) === 1;
            }
        }

        return false;
    }
}
