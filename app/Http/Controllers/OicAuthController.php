<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\OicSession;
use App\Support\RoleAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class OicAuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check() && OicSession::isActive()) {
            $oic = OicSession::active();

            return redirect(OicSession::scopeHomeUrl((string) $oic->oic_scope));
        }

        return view('auth.oic-login');
    }

    public function login(Request $request): RedirectResponse
    {
        if (! OicSession::tableExists()) {
            return back()->with('error', 'Officer-in-Charge delegation is not configured yet.');
        }

        $validated = $request->validate([
            'voucher' => ['required', 'string', 'min:6', 'max:64'],
        ]);

        $normalized = OicSession::normalizeVoucher((string) $validated['voucher']);
        if (strlen($normalized) < 8) {
            return back()
                ->withInput($request->only('voucher'))
                ->with('error', 'Invalid Key Pass format. Check the voucher code provided by the School Administrator or President.');
        }

        $candidates = DB::table('oic_delegations_table')
            ->whereNull('oic_revoked_at')
            ->where('oic_expires_at', '>', now())
            ->orderByDesc('oic_id')
            ->get();

        $matched = null;
        foreach ($candidates as $row) {
            if (Hash::check($normalized, (string) $row->oic_voucher_hash)) {
                $matched = $row;
                break;
            }
        }

        if (! $matched) {
            \App\Support\AdminLoginGate::recordLogin(null, 'Failed', 'OIC Key Pass login failed: invalid, expired, or revoked voucher.', 'Auth', 'OIC login failed');

            return back()
                ->withInput($request->only('voucher'))
                ->with('error', 'This Key Pass is invalid, expired, or has been revoked.');
        }

        $delegator = User::find((int) $matched->oic_delegator_user_id);
        if (! $delegator) {
            return back()->with('error', 'The issuing executive account is no longer available.');
        }

        // Start a clean, sandboxed OIC session bound to this delegation pass
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Auth::guard('web')->login($delegator, false);
        $request->session()->regenerate();
        $request->session()->put(OicSession::SESSION_ID_KEY, (int) $matched->oic_id);
        $request->session()->put(OicSession::SESSION_SCOPE_KEY, (string) $matched->oic_scope);
        OicSession::flushCache();

        $portalSlug = OicSession::scopePrefix((string) $matched->oic_scope);
        RoleAccess::enterPortal($portalSlug);

        DB::table('oic_delegations_table')
            ->where('oic_id', (int) $matched->oic_id)
            ->update([
                'oic_last_login_at' => now(),
                'oic_last_login_ip' => $request->ip(),
                'oic_login_count' => (int) ($matched->oic_login_count ?? 0) + 1,
                'oic_updated_at' => now(),
            ]);

        \App\Support\AdminLoginGate::recordLogin(
            (int) $delegator->user_id,
            'Success',
            'OIC Key Pass login as '.OicSession::signerDisplayName($matched).' (delegation #'.((int) $matched->oic_id).').',
            'Auth',
            'OIC login success'
        );

        return redirect(OicSession::scopeHomeUrl((string) $matched->oic_scope))
            ->with('success', 'Signed in as '.OicSession::signerDisplayName($matched).'. Only procurement approval actions are enabled.');
    }

    public function saveSignature(Request $request): JsonResponse
    {
        $oic = OicSession::active();
        if (! $oic) {
            return response()->json(['ok' => false, 'message' => 'No active OIC session.'], 403);
        }

        $sig = trim((string) $request->input('signature', ''));
        if ($sig === '' || ! str_starts_with($sig, 'data:image/')) {
            return response()->json(['ok' => false, 'message' => 'Please draw a valid signature first.'], 422);
        }

        OicSession::saveSignature($sig);

        return response()->json(['ok' => true]);
    }
}
