@extends('layouts.admin-layout')

@section('title', 'Borrowing Fines')

@section('content')
@php
    $isSchoolAdminPortal = \App\Support\AdminPortal::isSchoolAdmin();
    $formAction = $postRoute ?? ($isSchoolAdminPortal
        ? route('school-admin.borrowing-fees.update')
        : route('admin.settings.borrow-fees.update'));
    $lateRate = (float) ($rates['late_fee_per_day'] ?? 0);
    $damageRate = (float) ($rates['damage_fee'] ?? 0);
    $missingRate = (float) ($rates['missing_fee'] ?? 0);
    $historyList = $history ?? collect();
    $historyCount = method_exists($historyList, 'total') ? $historyList->total() : $historyList->count();
    $formatMoney = fn ($v) => '₱' . number_format((float) $v, 2);
@endphp

<div class="admin-page mx-auto max-w-5xl space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="admin-page-title">Borrowing Fines &amp; Penalties</h1>
            <p class="admin-page-subtitle">
                Configure overdue, damage, and missing-item penalty rates for equipment borrowing. Every update is logged in the change history below.
            </p>
        </div>
        @if($isSchoolAdminPortal)
            <a
                href="{{ route('school-admin.operations.borrowing') }}"
                class="inline-flex h-9 items-center gap-1.5 self-start rounded-xl border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 shadow-xs transition hover:bg-slate-50 sm:self-auto"
            >
                <i data-lucide="arrow-left" class="h-3.5 w-3.5"></i>
                <span>Back to Borrowed Equipment</span>
            </a>
        @endif
    </div>

    @if (session('success'))
        <div class="flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            <i data-lucide="check-circle-2" class="h-4 w-4 shrink-0 text-emerald-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if (session('info'))
        <div class="flex items-center gap-2.5 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-medium text-blue-800">
            <i data-lucide="info" class="h-4 w-4 shrink-0 text-blue-600"></i>
            <span>{{ session('info') }}</span>
        </div>
    @endif

    {{-- Active Rates Overview --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Late Fee / Day</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-amber-700">
                    <i data-lucide="clock" class="h-4 w-4"></i>
                </span>
            </div>
            <p class="mt-2.5 text-2xl font-bold tabular-nums text-slate-900">{{ $formatMoney($lateRate) }}</p>
            <p class="mt-1 text-xs text-slate-500">Per day past expected return date</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Damage Fee</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                    <i data-lucide="wrench" class="h-4 w-4"></i>
                </span>
            </div>
            <p class="mt-2.5 text-2xl font-bold tabular-nums text-slate-900">{{ $formatMoney($damageRate) }}</p>
            <p class="mt-1 text-xs text-slate-500">Default fine when returned damaged</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
            <div class="flex items-center justify-between">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-500">Missing Item Fee</span>
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-50 text-indigo-700">
                    <i data-lucide="package-x" class="h-4 w-4"></i>
                </span>
            </div>
            <p class="mt-2.5 text-2xl font-bold tabular-nums text-slate-900">{{ $formatMoney($missingRate) }}</p>
            <p class="mt-1 text-xs text-slate-500">Fallback fine for non-procurement items</p>
        </div>
    </div>

    {{-- Edit Borrowing Fines Form --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-4">
            <div>
                <h2 class="text-base font-semibold text-slate-900">Edit Penalty Rates</h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Changes take effect immediately for open overdue accruals and upcoming equipment returns. Already-settled records keep their recorded fees.
                </p>
            </div>
            @if(!empty($lastUpdatedAt))
                <span class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-medium text-slate-600">
                    Last updated {{ \Carbon\Carbon::parse($lastUpdatedAt)->format('M j, Y · g:i A') }}
                </span>
            @endif
        </div>

        <form method="POST" action="{{ $formAction }}" class="space-y-5 p-6" data-borrow-fees-form>
            @csrf

            @php
                $oldLateRaw = str_replace([',', '₱', ' '], '', (string) old('late_fee_per_day', number_format($lateRate, 2, '.', '')));
                $oldDamageRaw = str_replace([',', '₱', ' '], '', (string) old('damage_fee', number_format($damageRate, 2, '.', '')));
                $oldMissingRaw = str_replace([',', '₱', ' '], '', (string) old('missing_fee', number_format($missingRate, 2, '.', '')));
                $oldLateFmt = is_numeric($oldLateRaw) ? number_format((float) $oldLateRaw, 2, '.', ',') : '0.00';
                $oldDamageFmt = is_numeric($oldDamageRaw) ? number_format((float) $oldDamageRaw, 2, '.', ',') : '0.00';
                $oldMissingFmt = is_numeric($oldMissingRaw) ? number_format((float) $oldMissingRaw, 2, '.', ',') : '0.00';
            @endphp

            <div class="grid grid-cols-1 gap-5 md:grid-cols-3">
                <label class="block text-sm font-semibold text-slate-700">
                    Late fee per day
                    <div class="relative mt-2">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-semibold text-slate-500">₱</span>
                        <input
                            type="text"
                            inputmode="decimal"
                            autocomplete="off"
                            required
                            value="{{ $oldLateFmt }}"
                            data-currency-input
                            data-currency-target="late_fee_per_day"
                            placeholder="0.00"
                            class="w-full rounded-xl border border-slate-200 py-2.5 pl-8 pr-3.5 text-sm font-semibold tabular-nums text-slate-900 outline-none transition focus:border-[#0025cc] focus:ring-2 focus:ring-blue-100"
                        >
                        <input type="hidden" name="late_fee_per_day" value="{{ is_numeric($oldLateRaw) ? number_format((float) $oldLateRaw, 2, '.', '') : '0.00' }}" data-currency-hidden="late_fee_per_day">
                    </div>
                    <span class="mt-1.5 block text-xs font-normal text-slate-500">Charged for each day past the expected return date.</span>
                    @error('late_fee_per_day')
                        <span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block text-sm font-semibold text-slate-700">
                    Damage fee
                    <div class="relative mt-2">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-semibold text-slate-500">₱</span>
                        <input
                            type="text"
                            inputmode="decimal"
                            autocomplete="off"
                            required
                            value="{{ $oldDamageFmt }}"
                            data-currency-input
                            data-currency-target="damage_fee"
                            placeholder="0.00"
                            class="w-full rounded-xl border border-slate-200 py-2.5 pl-8 pr-3.5 text-sm font-semibold tabular-nums text-slate-900 outline-none transition focus:border-[#0025cc] focus:ring-2 focus:ring-blue-100"
                        >
                        <input type="hidden" name="damage_fee" value="{{ is_numeric($oldDamageRaw) ? number_format((float) $oldDamageRaw, 2, '.', '') : '0.00' }}" data-currency-hidden="damage_fee">
                    </div>
                    <span class="mt-1.5 block text-xs font-normal text-slate-500">Default fine when an item is returned damaged.</span>
                    @error('damage_fee')
                        <span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>
                    @enderror
                </label>

                <label class="block text-sm font-semibold text-slate-700">
                    Missing item fee
                    <div class="relative mt-2">
                        <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-semibold text-slate-500">₱</span>
                        <input
                            type="text"
                            inputmode="decimal"
                            autocomplete="off"
                            required
                            value="{{ $oldMissingFmt }}"
                            data-currency-input
                            data-currency-target="missing_fee"
                            placeholder="0.00"
                            class="w-full rounded-xl border border-slate-200 py-2.5 pl-8 pr-3.5 text-sm font-semibold tabular-nums text-slate-900 outline-none transition focus:border-[#0025cc] focus:ring-2 focus:ring-blue-100"
                        >
                        <input type="hidden" name="missing_fee" value="{{ is_numeric($oldMissingRaw) ? number_format((float) $oldMissingRaw, 2, '.', '') : '0.00' }}" data-currency-hidden="missing_fee">
                    </div>
                    <span class="mt-1.5 block text-xs font-normal text-slate-500">Default fine for missing non-procurement items (procurement items default to their unit price).</span>
                    @error('missing_fee')
                        <span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>
                    @enderror
                </label>
            </div>

            <div>
                <label class="block text-sm font-semibold text-slate-700">
                    Reason for change <span class="text-xs font-normal text-slate-400">(optional, recorded in history)</span>
                    <textarea
                        name="change_reason"
                        rows="2"
                        maxlength="500"
                        placeholder="e.g. Updated overdue penalty per AY 2026–2027 campus borrowing policy"
                        class="mt-2 w-full rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm font-normal text-slate-800 outline-none transition placeholder:text-slate-400 focus:border-[#0025cc] focus:ring-2 focus:ring-blue-100"
                    >{{ old('change_reason') }}</textarea>
                </label>
                @error('change_reason')
                    <span class="mt-1 block text-xs font-normal text-red-600">{{ $message }}</span>
                @enderror
            </div>

            <div class="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
                <button
                    type="submit"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#0025cc] px-5 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-[#001fad]"
                >
                    <i data-lucide="save" class="h-4 w-4"></i>
                    <span>Save Fines</span>
                </button>
            </div>
        </form>
    </div>

    {{-- Fine Change History --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-6 py-4">
            <div class="flex items-center gap-2.5">
                <h2 class="text-base font-semibold text-slate-900">Fine Change History</h2>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">{{ $historyCount }}</span>
            </div>
            <p class="text-xs text-slate-500">Complete audit log of every borrowing fine adjustment (newest first).</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                        <th class="px-6 py-3">Date &amp; Time</th>
                        <th class="px-4 py-3">Updated By</th>
                        <th class="px-4 py-3">Changes Made</th>
                        <th class="px-6 py-3">Reason / Notes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($historyList as $entry)
                        @php
                            $diffs = [];
                            if ((float) $entry->previous_late_fee_per_day !== (float) $entry->new_late_fee_per_day) {
                                $diffs[] = [
                                    'label' => 'Late Fee/Day',
                                    'from' => $formatMoney($entry->previous_late_fee_per_day),
                                    'to' => $formatMoney($entry->new_late_fee_per_day),
                                    'tone' => 'bg-amber-50 text-amber-800 border-amber-200',
                                ];
                            }
                            if ((float) $entry->previous_damage_fee !== (float) $entry->new_damage_fee) {
                                $diffs[] = [
                                    'label' => 'Damage Fee',
                                    'from' => $formatMoney($entry->previous_damage_fee),
                                    'to' => $formatMoney($entry->new_damage_fee),
                                    'tone' => 'bg-rose-50 text-rose-800 border-rose-200',
                                ];
                            }
                            if ((float) $entry->previous_missing_fee !== (float) $entry->new_missing_fee) {
                                $diffs[] = [
                                    'label' => 'Missing Fee',
                                    'from' => $formatMoney($entry->previous_missing_fee),
                                    'to' => $formatMoney($entry->new_missing_fee),
                                    'tone' => 'bg-indigo-50 text-indigo-800 border-indigo-200',
                                ];
                            }
                        @endphp
                        <tr class="hover:bg-slate-50/60">
                            <td class="whitespace-nowrap px-6 py-3.5 align-top text-xs text-slate-700">
                                <div class="font-semibold text-slate-900">
                                    {{ $entry->created_at ? \Carbon\Carbon::parse($entry->created_at)->format('M j, Y') : '—' }}
                                </div>
                                <div class="mt-0.5 text-[11px] text-slate-500">
                                    {{ $entry->created_at ? \Carbon\Carbon::parse($entry->created_at)->format('g:i A') : '' }}
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3.5 align-top text-xs">
                                <div class="font-semibold text-slate-900">{{ $entry->changed_by_name ?: 'System' }}</div>
                                @if(!empty($entry->changed_by_role))
                                    <span class="mt-1 inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-medium text-slate-600">
                                        {{ $entry->changed_by_role }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 align-top">
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach($diffs as $diff)
                                        <span class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-medium tabular-nums {{ $diff['tone'] }}">
                                            <span class="font-semibold">{{ $diff['label'] }}:</span>
                                            <span class="opacity-75">{{ $diff['from'] }}</span>
                                            <span>→</span>
                                            <span class="font-bold">{{ $diff['to'] }}</span>
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="px-6 py-3.5 align-top text-xs text-slate-600">
                                @if(filled($entry->change_reason))
                                    <p class="max-w-xs whitespace-pre-wrap break-words leading-relaxed text-slate-700">{{ $entry->change_reason }}</p>
                                @else
                                    <span class="italic text-slate-400">No reason provided</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-10 text-center text-sm text-slate-400">
                                No fine changes have been recorded yet. Updates made above will appear here automatically.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if(method_exists($historyList, 'hasPages') && $historyList->hasPages())
            <div class="border-t border-slate-100 px-6 py-3.5">
                {{ $historyList->links() }}
            </div>
        @endif
    </div>
</div>

<script>
(function () {
    const MAX_VAL = 999999.99;

    function sanitizeRaw(str) {
        let cleaned = String(str || '').replace(/[^0-9.]/g, '');
        const firstDot = cleaned.indexOf('.');
        if (firstDot !== -1) {
            const intPart = cleaned.slice(0, firstDot);
            const decPart = cleaned.slice(firstDot + 1).replace(/\./g, '').slice(0, 2);
            cleaned = intPart + '.' + decPart;
        }
        return cleaned;
    }

    function addCommas(intPart) {
        const stripped = intPart.replace(/^0+(?=\d)/, '');
        return stripped.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    }

    function formatLive(raw) {
        if (!raw) return '';
        const hasDot = raw.includes('.');
        const [intPart, decPart = ''] = raw.split('.');
        const numCheck = parseFloat((intPart || '0') + (hasDot ? '.' + decPart : ''));
        if (!isNaN(numCheck) && numCheck > MAX_VAL) {
            return '999,999.99';
        }
        const formattedInt = intPart === '' ? (hasDot ? '0' : '') : addCommas(intPart);
        return hasDot ? formattedInt + '.' + decPart : formattedInt;
    }

    function formatBlur(raw) {
        const num = parseFloat(raw);
        if (isNaN(num) || num < 0) return { display: '0.00', raw: '0.00' };
        const clamped = Math.min(num, MAX_VAL);
        const fixed = clamped.toFixed(2);
        const [intPart, decPart] = fixed.split('.');
        return { display: addCommas(intPart) + '.' + decPart, raw: fixed };
    }

    function syncHidden(input, rawVal) {
        const form = input.closest('form');
        const key = input.getAttribute('data-currency-target');
        if (!form || !key) return;
        const hidden = form.querySelector('[data-currency-hidden="' + key + '"]');
        if (!hidden) return;
        const num = parseFloat(rawVal);
        hidden.value = isNaN(num) || num < 0 ? '0.00' : Math.min(num, MAX_VAL).toFixed(2);
    }

    function initBorrowFeeInputs() {
        document.querySelectorAll('[data-borrow-fees-form]').forEach(function (form) {
            if (form.dataset.currencyBound === '1') return;
            form.dataset.currencyBound = '1';

            form.querySelectorAll('[data-currency-input]').forEach(function (input) {
                input.addEventListener('input', function () {
                    const selStart = input.selectionStart || 0;
                    const beforeCursor = input.value.slice(0, selStart);
                    const digitsBefore = beforeCursor.replace(/[^0-9.]/g, '').length;

                    const raw = sanitizeRaw(input.value);
                    const formatted = formatLive(raw);
                    input.value = formatted;
                    syncHidden(input, sanitizeRaw(formatted));

                    let newPos = 0;
                    let seen = 0;
                    for (let i = 0; i < formatted.length; i++) {
                        if (seen >= digitsBefore) break;
                        newPos = i + 1;
                        if (/[0-9.]/.test(formatted[i])) seen++;
                    }
                    try { input.setSelectionRange(newPos, newPos); } catch (e) {}
                });

                input.addEventListener('blur', function () {
                    const res = formatBlur(sanitizeRaw(input.value));
                    input.value = res.display;
                    syncHidden(input, res.raw);
                });
            });

            form.addEventListener('submit', function () {
                form.querySelectorAll('[data-currency-input]').forEach(function (input) {
                    const res = formatBlur(sanitizeRaw(input.value));
                    input.value = res.display;
                    syncHidden(input, res.raw);
                });
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initBorrowFeeInputs);
    } else {
        initBorrowFeeInputs();
    }
    document.addEventListener('turbo:load', initBorrowFeeInputs);
})();
</script>
@endsection
