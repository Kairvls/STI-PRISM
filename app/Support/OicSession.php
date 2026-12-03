<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class OicSession
{
    public const SCOPE_SCHOOL_ADMIN = 'school_admin';

    public const SCOPE_PRESIDENT = 'president';

    public const SESSION_ID_KEY = 'oic_delegation_id';

    public const SESSION_SCOPE_KEY = 'oic_scope';

    /** @var array<int, object|false> */
    private static array $requestCache = [];

    public static function tableExists(): bool
    {
        return Schema::hasTable('oic_delegations_table');
    }

    public static function flushCache(): void
    {
        self::$requestCache = [];
    }

    public static function scopeLabel(string $scope): string
    {
        return $scope === self::SCOPE_PRESIDENT ? 'President' : 'School Administrator';
    }

    public static function scopePrefix(string $scope): string
    {
        return $scope === self::SCOPE_PRESIDENT ? 'president' : 'school-admin';
    }

    public static function scopeHomeUrl(string $scope): string
    {
        return $scope === self::SCOPE_PRESIDENT
            ? route('president.canvass-review.index', ['filter' => 'pending'])
            : route('school-admin.canvass-review.index', ['filter' => 'pending']);
    }

    public static function normalizeVoucher(string $raw): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($raw)) ?? '');
    }

    /**
     * Generate a human-readable, unambiguous Key Pass Voucher (e.g. OIC-SA-7K9M-4P2Q).
     *
     * @return array{plain: string, prefix: string, hash: string}
     */
    public static function generateVoucher(string $scope): array
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $max = strlen($alphabet) - 1;
        $randChunk = static function (int $len) use ($alphabet, $max): string {
            $out = '';
            for ($i = 0; $i < $len; $i++) {
                $out .= $alphabet[random_int(0, $max)];
            }

            return $out;
        };

        $tag = $scope === self::SCOPE_PRESIDENT ? 'PR' : 'SA';
        $part1 = $randChunk(4);
        $part2 = $randChunk(4);
        $plain = "OIC-{$tag}-{$part1}-{$part2}";

        return [
            'plain' => $plain,
            'prefix' => "OIC-{$tag}-{$part1}",
            'hash' => Hash::make(self::normalizeVoucher($plain)),
        ];
    }

    public static function hasSession(): bool
    {
        return session()->has(self::SESSION_ID_KEY);
    }

    /**
     * Resolve and live-validate the active OIC delegation for the current HTTP session.
     * Returns null if not in OIC mode, expired, revoked, or scope does not match.
     */
    public static function active(?string $expectedScope = null): ?object
    {
        $id = (int) session(self::SESSION_ID_KEY, 0);
        if ($id <= 0 || ! self::tableExists()) {
            return null;
        }

        if (! array_key_exists($id, self::$requestCache)) {
            $row = DB::table('oic_delegations_table')
                ->where('oic_id', $id)
                ->first();
            self::$requestCache[$id] = $row ?: false;
        }

        $row = self::$requestCache[$id];
        if (! is_object($row)) {
            return null;
        }

        if ($row->oic_revoked_at !== null) {
            return null;
        }

        if ($row->oic_expires_at !== null && Carbon::parse($row->oic_expires_at)->isPast()) {
            return null;
        }

        if ($expectedScope !== null && (string) $row->oic_scope !== $expectedScope) {
            return null;
        }

        return $row;
    }

    public static function isActive(?string $expectedScope = null): bool
    {
        return self::active($expectedScope) !== null;
    }

    public static function activeId(?string $expectedScope = null): ?int
    {
        $oic = self::active($expectedScope);

        return $oic ? (int) $oic->oic_id : null;
    }

    /**
     * Return the currently active (non-revoked, non-expired) OIC pass for a given scope, if any.
     */
    public static function activePassForScope(string $scope): ?object
    {
        if (! self::tableExists()) {
            return null;
        }

        return DB::table('oic_delegations_table')
            ->where('oic_scope', $scope)
            ->whereNull('oic_revoked_at')
            ->where('oic_expires_at', '>', now())
            ->orderByDesc('oic_id')
            ->first();
    }

    public static function signerDisplayName(?object $oic = null): string
    {
        $row = $oic ?? self::active();
        if (! $row) {
            return '';
        }

        $name = trim((string) ($row->oic_full_name ?? ''));
        $role = self::shortRoleLabel($row);

        return $name !== '' ? "{$name} ({$role})" : $role;
    }

    public static function shortRoleLabel(?object $oic = null): string
    {
        $row = $oic ?? self::active();
        if (! $row) {
            return '';
        }

        return 'Acting '.self::scopeLabel((string) ($row->oic_scope ?? self::SCOPE_SCHOOL_ADMIN));
    }

    public static function actorNameOrAuth(?string $fallback = null): string
    {
        $oic = self::active();
        if ($oic) {
            return self::signerDisplayName($oic);
        }

        $authName = trim((string) (Auth::user()?->user_full_name ?? ''));

        return $authName !== '' ? $authName : ($fallback ?: 'Administrator');
    }

    public static function remainingLabel(?object $oic = null): string
    {
        $row = $oic ?? self::active();
        if (! $row || empty($row->oic_expires_at)) {
            return '';
        }

        $expires = Carbon::parse($row->oic_expires_at);
        if ($expires->isPast()) {
            return 'Expired';
        }

        $hours = (int) now()->diffInHours($expires);
        if ($hours >= 24) {
            $days = (int) ceil($hours / 24);

            return $days.'d left';
        }

        return $hours >= 1 ? ($hours.'h left') : '< 1h left';
    }

    /**
     * Strict route allowlist for sandboxed OIC sessions.
     * OIC can ONLY access procurement canvass approvals for their delegated scope,
     * save their own OIC signature, or log out.
     */
    public static function isRouteAllowed(Request $request, string $scope): bool
    {
        if ($request->is('logout') || $request->is('oic/signature')) {
            return true;
        }

        if ($scope === self::SCOPE_SCHOOL_ADMIN) {
            return $request->is('school-admin/canvass-review')
                || $request->is('school-admin/canvass-review/*');
        }

        if ($scope === self::SCOPE_PRESIDENT) {
            return $request->is('president/canvass-review')
                || $request->is('president/canvass-review/*');
        }

        return false;
    }

    public static function saveSignature(string $dataUri): void
    {
        $oic = self::active();
        if (! $oic || ! self::tableExists()) {
            return;
        }

        $clean = trim($dataUri);
        if ($clean === '' || ! str_starts_with($clean, 'data:image/')) {
            return;
        }

        DB::table('oic_delegations_table')
            ->where('oic_id', (int) $oic->oic_id)
            ->update([
                'oic_saved_signature' => $clean,
                'oic_updated_at' => now(),
            ]);

        self::$requestCache[(int) $oic->oic_id] = DB::table('oic_delegations_table')
            ->where('oic_id', (int) $oic->oic_id)
            ->first() ?: false;
    }

    public static function clear(): void
    {
        session()->forget([self::SESSION_ID_KEY, self::SESSION_SCOPE_KEY]);
        self::flushCache();
    }
}
