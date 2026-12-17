<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminLoginGate;
use App\Support\RoleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class MicrosoftController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | REDIRECT TO MICROSOFT
    |--------------------------------------------------------------------------
    */

    public function redirectToMicrosoft()
    {
        // Only ?admin=1 starts an admin OAuth attempt. Do not reuse a sticky
        // session intent — visiting /admin/login earlier would otherwise force
        // staff "Log in with Office 365" back onto the admin path.
        if (request()->boolean('admin')) {
            AdminLoginGate::markAdminIntent();

            $key = $this->adminRateKey();
            if (RateLimiter::tooManyAttempts($key, 8)) {
                $seconds = RateLimiter::availableIn($key);

                return redirect()
                    ->route('admin.login')
                    ->with('error', "Too many admin sign-in attempts. Try again in {$seconds} seconds.");
            }

            RateLimiter::hit($key, 60);
        } else {
            AdminLoginGate::clearIntent();
        }

        // Pick an account, then force fresh auth (password + MFA).
        // max_age=0 = must re-authenticate; avoids silent SSO when status is "Signed in".
        // Do not combine prompt values (Azure AADSTS90023).
        return Socialite::driver('microsoft')
            ->with([
                'prompt' => 'select_account',
                'max_age' => '0',
            ])
            ->redirect();
    }

    /*
    |--------------------------------------------------------------------------
    | MICROSOFT CALLBACK
    | Person login by Office 365 email (password + MFA on Microsoft).
    | Roles are not credentials — primary role chooses the home dashboard;
    | additional roles are available via the portal switcher.
    | Admin intent (/admin/login) requires Administrator role (+ optional email allowlist).
    |--------------------------------------------------------------------------
    */

    public function handleMicrosoftCallback(): RedirectResponse
    {
        $adminIntent = AdminLoginGate::isAdminIntent();
        $failRedirect = $adminIntent ? route('admin.login') : '/';

        try {
            // Token exchange and Graph /me are two outbound calls. On a slow link each can
            // take ~15s, which exceeds PHP's 30s limit and dies as an uncaught fatal.
            if (function_exists('set_time_limit')) {
                set_time_limit(90);
            }

            $code = (string) request('code', '');

            if ($code === '') {
                $error = (string) request('error_description', request('error', 'Login was cancelled.'));
                if ($adminIntent) {
                    AdminLoginGate::recordLogin(null, 'Failed', 'Admin O365 login cancelled or denied: '.$error);
                }

                return redirect($failRedirect)
                    ->with('error', 'Microsoft login failed: '.$error);
            }

            $tenant = config('services.microsoft.tenant', 'common');
            $tokenResponse = Http::asForm()
                ->connectTimeout(10)
                ->timeout(25)
                ->post(
                "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token",
                [
                    'client_id' => config('services.microsoft.client_id'),
                    'client_secret' => config('services.microsoft.client_secret'),
                    'code' => $code,
                    'redirect_uri' => config('services.microsoft.redirect'),
                    'grant_type' => 'authorization_code',
                    'scope' => 'openid profile email User.Read offline_access',
                ]
            );

            if (! $tokenResponse->successful()) {
                Log::warning('Microsoft token exchange failed', [
                    'status' => $tokenResponse->status(),
                    'body' => $tokenResponse->json() ?? $tokenResponse->body(),
                ]);

                return redirect($failRedirect)
                    ->with('error', 'Microsoft login failed. Check Azure app credentials and redirect URI, then try again.');
            }

            $accessToken = (string) $tokenResponse->json('access_token', '');

            if ($accessToken === '') {
                return redirect($failRedirect)
                    ->with('error', 'Microsoft login failed. No access token returned.');
            }

            $graphResponse = Http::withToken($accessToken)
                ->connectTimeout(10)
                ->timeout(25)
                ->acceptJson()
                ->get('https://graph.microsoft.com/v1.0/me');

            if (! $graphResponse->successful()) {
                Log::warning('Microsoft Graph /me failed', [
                    'status' => $graphResponse->status(),
                    'body' => $graphResponse->json() ?? $graphResponse->body(),
                ]);

                return redirect($failRedirect)
                    ->with('error', 'Microsoft login failed. Could not read your Microsoft profile.');
            }

            $graphUser = $graphResponse->json();

            $email = strtolower(trim((string) (
                $graphUser['mail']
                ?? $graphUser['userPrincipalName']
                ?? ''
            )));

            if ($email === '') {
                return redirect($failRedirect)
                    ->with('error', 'Microsoft account did not return an email address.');
            }

            $user = User::whereRaw('LOWER(user_email_address) = ?', [$email])->first();

            if (! $user) {
                AdminLoginGate::recordLogin(
                    null,
                    'Failed',
                    ($adminIntent ? 'Admin' : 'Staff').' O365 login: email not registered ('.$email.').',
                    $adminIntent ? 'Admin' : 'Auth'
                );

                return redirect($failRedirect)
                    ->with(
                        'error',
                        'Your Microsoft account is not registered in PaAyo. Ask an admin to add your Office 365 email first.'
                    );
            }

            if (! $user->isAccountActive()) {
                AdminLoginGate::recordLogin(
                    (int) $user->user_id,
                    'Failed',
                    ($adminIntent ? 'Admin' : 'Staff').' O365 login denied: account deactivated ('.$email.').',
                    $adminIntent ? 'Admin' : 'Auth'
                );
                if ($adminIntent) {
                    AdminLoginGate::clearIntent();
                }

                return redirect($failRedirect)
                    ->with(
                        'error',
                        'This account has been deactivated. Contact an administrator if you need access restored.'
                    );
            }

            if ($adminIntent) {
                if (! RoleAccess::isAdmin($user)) {
                    AdminLoginGate::recordLogin(
                        (int) $user->user_id,
                        'Failed',
                        'Admin O365 login denied: account is not an Administrator ('.$email.').'
                    );
                    AdminLoginGate::clearIntent();

                    return redirect()
                        ->route('admin.login')
                        ->with('error', 'Unable to sign in with this account.');
                }

                if (! AdminLoginGate::emailIsAllowed($email)) {
                    AdminLoginGate::recordLogin(
                        (int) $user->user_id,
                        'Failed',
                        'Admin O365 login denied: email not on ADMIN_ALLOWED_EMAILS ('.$email.').'
                    );
                    AdminLoginGate::clearIntent();

                    return redirect()
                        ->route('admin.login')
                        ->with('error', 'Unable to sign in with this account.');
                }
            } elseif (RoleAccess::isAdmin($user)) {
                // Staff login must not admit administrators (and must not reveal /admin/login).
                AdminLoginGate::recordLogin(
                    (int) $user->user_id,
                    'Failed',
                    'Administrator blocked from staff O365 login ('.$email.').'
                );
                AdminLoginGate::clearIntent();

                return redirect('/')
                    ->with('error', 'We couldn\'t sign you in. Try again.');
            }

            Auth::login($user);
            request()->session()->regenerate();
            request()->session()->put('attention_popup_token', (string) Str::uuid());

            if ($adminIntent) {
                RateLimiter::clear($this->adminRateKey());
                AdminLoginGate::recordLogin(
                    (int) $user->user_id,
                    'Success',
                    'Administrator signed in via Office 365 (/admin/login).'
                );
                AdminLoginGate::clearIntent();

                return redirect('/admin/dashboard');
            }

            AdminLoginGate::clearIntent();

            $destination = RoleAccess::loginDestination($user);
            if ($destination === null) {
                AdminLoginGate::recordLogin(
                    (int) $user->user_id,
                    'Failed',
                    'Staff O365 login blocked: dormant/unassigned portal ('.$email.').',
                    'Auth'
                );
                Auth::logout();
                request()->session()->invalidate();
                request()->session()->regenerateToken();

                return redirect('/')
                    ->with('error', RoleAccess::dormantPortalMessage());
            }

            AdminLoginGate::recordLogin(
                (int) $user->user_id,
                'Success',
                'Staff user signed in via Office 365 ('.$email.').',
                'Auth'
            );

            return redirect($destination);
        } catch (\Throwable $e) {
            Log::warning('Microsoft login failed', [
                'type' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile().':'.$e->getLine(),
            ]);

            AdminLoginGate::recordLogin(
                null,
                'Failed',
                ($adminIntent ? 'Admin' : 'Staff').' O365 login exception: '.$e->getMessage(),
                $adminIntent ? 'Admin' : 'Auth'
            );

            return redirect($failRedirect)
                ->with(
                    'error',
                    'Microsoft login failed. Check Azure app credentials and redirect URI, then try again.'
                );
        }
    }

    private function adminRateKey(): string
    {
        return 'admin-o365-login:'.request()->ip();
    }
}
