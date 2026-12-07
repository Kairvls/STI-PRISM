<?php

namespace App\Http\Middleware;

use App\Support\RoleAccess;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PettyCashOfficerMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if (! Auth::check()) {
            return redirect('/login');
        }

        if (! RoleAccess::hasRole(RoleAccess::PETTY_CASH_OFFICER)) {
            abort(403, 'Unauthorized. Petty Cash Officer access required.');
        }

        RoleAccess::enterPortal('petty-cash');

        return $next($request);
    }
}
