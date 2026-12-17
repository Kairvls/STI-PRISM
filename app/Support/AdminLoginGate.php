<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AdminLoginGate
{
    public static function isAdminIntent(): bool
    {
        return session('login_intent') === 'admin';
    }

    public static function markAdminIntent(): void
    {
        session(['login_intent' => 'admin']);
    }

    public static function clearIntent(): void
    {
        session()->forget('login_intent');
    }

    /**
     * @return list<string>
     */
    public static function allowedEmails(): array
    {
        return config('services.admin.allowed_emails', []);
    }

    public static function emailIsAllowed(string $email): bool
    {
        $allowed = self::allowedEmails();
        if ($allowed === []) {
            return true;
        }

        return in_array(strtolower(trim($email)), $allowed, true);
    }

    public static function recordLogin(
        ?int $userId,
        string $status,
        ?string $description = null,
        string $module = 'Admin',
        ?string $action = null
    ): void {
        $ip = request()->ip();
        $agent = substr((string) request()->userAgent(), 0, 2000);

        if (Schema::hasTable('user_login_logs_table')) {
            try {
                DB::table('user_login_logs_table')->insert([
                    'user_login_user_id' => $userId,
                    'user_login_ip_address' => $ip,
                    'user_login_device_information' => $agent,
                    'user_login_status' => $status === 'Success' ? 'Success' : 'Failed',
                    'user_login_created_at' => now(),
                ]);
            } catch (\Throwable $e) {
                // ignore logging failures
            }
        }

        if (Schema::hasTable('audit_logs_table') && $userId) {
            try {
                $defaultAction = $module === 'Admin'
                    ? ($status === 'Success' ? 'Admin login success' : 'Admin login failed')
                    : ($status === 'Success' ? 'User login success' : 'User login failed');
                $row = [
                    'audit_log_user_id' => $userId,
                    'audit_log_action' => $action ?: $defaultAction,
                    'audit_log_table_name' => 'users_table',
                    'audit_log_reference_id' => $userId,
                    'audit_log_description' => $description
                        ?? ($status === 'Success'
                            ? 'User signed in via Office 365.'
                            : 'User sign-in attempt failed.'),
                    'audit_log_ip_address' => $ip,
                    'audit_log_created_at' => now(),
                ];

                if (Schema::hasColumn('audit_logs_table', 'audit_log_module')) {
                    $row['audit_log_module'] = $module;
                }

                DB::table('audit_logs_table')->insert($row);
            } catch (\Throwable $e) {
                // ignore logging failures
            }
        }
    }

    public static function recordLogout(?int $userId, ?string $description = null): void
    {
        if (! $userId || ! Schema::hasTable('audit_logs_table')) {
            return;
        }
        try {
            $row = [
                'audit_log_user_id' => $userId,
                'audit_log_action' => 'User logout',
                'audit_log_table_name' => 'users_table',
                'audit_log_reference_id' => $userId,
                'audit_log_description' => $description ?? 'User signed out.',
                'audit_log_ip_address' => request()->ip(),
                'audit_log_created_at' => now(),
            ];
            if (Schema::hasColumn('audit_logs_table', 'audit_log_module')) {
                $row['audit_log_module'] = 'Auth';
            }
            DB::table('audit_logs_table')->insert($row);
        } catch (\Throwable $e) {
            // ignore logging failures
        }
    }
}
