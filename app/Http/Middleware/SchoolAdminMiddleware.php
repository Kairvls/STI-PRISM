<?php

namespace App\Http\Middleware;

use App\Support\OicSession;
use App\Support\RoleAccess;
use App\Support\SchoolAdminMenuSeen;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SchoolAdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        if (OicSession::hasSession()) {
            $oic = OicSession::active(OicSession::SCOPE_SCHOOL_ADMIN);
            if (! $oic) {
                $otherOic = OicSession::active();
                if ($otherOic) {
                    if ($request->expectsJson() || ! $request->isMethod('GET')) {
                        abort(403, 'Your OIC pass is not authorized for this portal.');
                    }

                    return redirect(OicSession::scopeHomeUrl((string) $otherOic->oic_scope));
                }

                Auth::guard('web')->logout();
                OicSession::clear();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['ok' => false, 'message' => 'Your OIC pass has expired or been revoked.'], 401);
                }

                return redirect()->route('oic.login')
                    ->with('error', 'Your Officer-in-Charge pass has expired or been revoked.');
            }

            if (! OicSession::isRouteAllowed($request, OicSession::SCOPE_SCHOOL_ADMIN)) {
                if ($request->expectsJson() || ! $request->isMethod('GET')) {
                    abort(403, 'Only procurement approval actions are permitted in Officer-in-Charge mode.');
                }

                return redirect(OicSession::scopeHomeUrl(OicSession::SCOPE_SCHOOL_ADMIN));
            }
        }

        if (! RoleAccess::hasRole(RoleAccess::SCHOOL_ADMIN, Auth::user())) {
            abort(403);
        }

        RoleAccess::enterPortal('school-admin');

        SchoolAdminMenuSeen::capture($request);

        return $next($request);
    }
}
