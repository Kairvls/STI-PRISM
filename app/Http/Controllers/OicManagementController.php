<?php

namespace App\Http\Controllers;

use App\Support\OicSession;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class OicManagementController extends Controller
{
    private function resolveScope(Request $request): string
    {
        return $request->is('president/*')
            ? OicSession::SCOPE_PRESIDENT
            : OicSession::SCOPE_SCHOOL_ADMIN;
    }

    public function index(Request $request): View
    {
        abort_if(OicSession::isActive(), 403, 'Officers-in-Charge cannot manage OIC delegations.');
        abort_unless(OicSession::tableExists(), 503, 'OIC delegation table is not migrated yet.');

        $scope = $this->resolveScope($request);
        $isPresident = $scope === OicSession::SCOPE_PRESIDENT;
        $portalPrefix = $isPresident ? 'president' : 'school-admin';
        $scopeLabel = OicSession::scopeLabel($scope);
        $layout = $isPresident ? 'layouts.president-layout' : 'layouts.admin-layout';

        $activePass = OicSession::activePassForScope($scope);
        $activePassPlain = null;
        if ($activePass && ! empty($activePass->oic_voucher_encrypted)) {
            try {
                $activePassPlain = Crypt::decryptString((string) $activePass->oic_voucher_encrypted);
            } catch (\Throwable $e) {
                $activePassPlain = null;
            }
        }

        $pastPasses = DB::table('oic_delegations_table')
            ->where('oic_scope', $scope)
            ->when($activePass, fn ($q) => $q->where('oic_id', '!=', (int) $activePass->oic_id))
            ->orderByDesc('oic_id')
            ->limit(20)
            ->get();

        $activityRows = collect();
        if (Schema::hasTable('canvass_table') && Schema::hasColumn('canvass_table', 'canvass_reviewed_by_oic_id')) {
            $activityRows = DB::table('canvass_table as c')
                ->join('oic_delegations_table as o', 'o.oic_id', '=', 'c.canvass_reviewed_by_oic_id')
                ->leftJoin('requisition_issue_slip_table as r', 'r.ris_id', '=', 'c.canvass_ris_id')
                ->where('o.oic_scope', $scope)
                ->select([
                    'c.canvass_id',
                    'c.canvass_number',
                    'c.canvass_request_no',
                    'c.canvass_purpose',
                    'c.canvass_status',
                    'c.canvass_reviewed_at',
                    'c.canvass_reviewed_by_name',
                    'r.ris_form_number',
                    'o.oic_full_name',
                    'o.oic_voucher_prefix',
                ])
                ->orderByDesc('c.canvass_reviewed_at')
                ->limit(30)
                ->get();
        }

        return view('admin.oic.index', [
            'layout' => $layout,
            'scope' => $scope,
            'isPresident' => $isPresident,
            'portalPrefix' => $portalPrefix,
            'scopeLabel' => $scopeLabel,
            'activePass' => $activePass,
            'activePassPlain' => $activePassPlain,
            'pastPasses' => $pastPasses,
            'activityRows' => $activityRows,
            'oicLoginUrl' => route('oic.login'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if(OicSession::isActive(), 403, 'Officers-in-Charge cannot issue OIC passes.');
        abort_unless(OicSession::tableExists(), 503);

        $scope = $this->resolveScope($request);

        $validated = $request->validate([
            'oic_full_name' => ['required', 'string', 'min:2', 'max:150'],
            'oic_position_title' => ['nullable', 'string', 'max:120'],
            'oic_reason' => ['nullable', 'string', 'max:255'],
            'oic_expires_date' => ['required', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->addDays(60)->toDateString()],
        ]);

        $now = now();
        $expiresAt = Carbon::parse((string) $validated['oic_expires_date'])->endOfDay();
        $days = max(1, (int) $now->copy()->startOfDay()->diffInDays($expiresAt->copy()->startOfDay()) + 1);
        $voucher = OicSession::generateVoucher($scope);
        $userId = (int) Auth::id();

        DB::transaction(function () use ($scope, $validated, $now, $days, $expiresAt, $voucher, $userId): void {
            $revokeOld = [
                'oic_revoked_at' => $now,
                'oic_revoked_by' => $userId,
                'oic_revoke_reason' => 'Replaced by newly generated OIC pass.',
                'oic_updated_at' => $now,
            ];
            if (Schema::hasColumn('oic_delegations_table', 'oic_voucher_encrypted')) {
                $revokeOld['oic_voucher_encrypted'] = null;
            }
            DB::table('oic_delegations_table')
                ->where('oic_scope', $scope)
                ->whereNull('oic_revoked_at')
                ->where('oic_expires_at', '>', $now)
                ->update($revokeOld);

            $insertRow = [
                'oic_scope' => $scope,
                'oic_delegator_user_id' => $userId,
                'oic_full_name' => trim((string) $validated['oic_full_name']),
                'oic_position_title' => trim((string) ($validated['oic_position_title'] ?? '')) ?: null,
                'oic_reason' => trim((string) ($validated['oic_reason'] ?? '')) ?: null,
                'oic_voucher_prefix' => $voucher['prefix'],
                'oic_voucher_hash' => $voucher['hash'],
                'oic_duration_days' => $days,
                'oic_starts_at' => $now,
                'oic_expires_at' => $expiresAt,
                'oic_created_at' => $now,
                'oic_updated_at' => $now,
            ];
            if (Schema::hasColumn('oic_delegations_table', 'oic_voucher_encrypted')) {
                $insertRow['oic_voucher_encrypted'] = Crypt::encryptString($voucher['plain']);
            }
            DB::table('oic_delegations_table')->insert($insertRow);
        });

        return back()
            ->with('oic_just_created', true)
            ->with('success', 'OIC Key Pass generated for '.trim((string) $validated['oic_full_name']).'.');
    }

    public function extend(Request $request, int $oicId): RedirectResponse
    {
        abort_if(OicSession::isActive(), 403);
        $scope = $this->resolveScope($request);

        $row = DB::table('oic_delegations_table')
            ->where('oic_id', $oicId)
            ->where('oic_scope', $scope)
            ->whereNull('oic_revoked_at')
            ->first();

        abort_if(! $row, 404);

        $minDate = $row->oic_expires_at && Carbon::parse($row->oic_expires_at)->isFuture()
            ? Carbon::parse($row->oic_expires_at)->addDay()->toDateString()
            : now()->toDateString();

        $validated = $request->validate([
            'new_expires_date' => ['required', 'date', 'after_or_equal:'.$minDate, 'before_or_equal:'.now()->addDays(90)->toDateString()],
        ]);

        $newExpiry = Carbon::parse((string) $validated['new_expires_date'])->endOfDay();
        $startsAt = $row->oic_starts_at ? Carbon::parse($row->oic_starts_at) : now();
        $totalDays = max(1, (int) $startsAt->copy()->startOfDay()->diffInDays($newExpiry->copy()->startOfDay()) + 1);

        DB::table('oic_delegations_table')
            ->where('oic_id', $oicId)
            ->update([
                'oic_duration_days' => min(90, $totalDays),
                'oic_expires_at' => $newExpiry,
                'oic_updated_at' => now(),
            ]);

        return back()->with('success', 'OIC pass extended — now valid until '.$newExpiry->format('M d, Y h:i A').'.');
    }

    public function revoke(Request $request, int $oicId): RedirectResponse
    {
        abort_if(OicSession::isActive(), 403);
        $scope = $this->resolveScope($request);

        $row = DB::table('oic_delegations_table')
            ->where('oic_id', $oicId)
            ->where('oic_scope', $scope)
            ->first();

        abort_if(! $row, 404);

        $reason = trim((string) $request->input('revoke_reason', '')) ?: 'Revoked by '.OicSession::scopeLabel($scope);

        $revokeUpdate = [
            'oic_revoked_at' => now(),
            'oic_revoked_by' => (int) Auth::id(),
            'oic_revoke_reason' => $reason,
            'oic_updated_at' => now(),
        ];
        if (Schema::hasColumn('oic_delegations_table', 'oic_voucher_encrypted')) {
            $revokeUpdate['oic_voucher_encrypted'] = null;
        }
        DB::table('oic_delegations_table')
            ->where('oic_id', $oicId)
            ->update($revokeUpdate);

        return back()->with('success', 'OIC pass for '.$row->oic_full_name.' has been revoked immediately.');
    }
}
