@php
    use Carbon\Carbon;

    $pendingList = $pendingOverrides ?? collect();
    $activePassList = $activePasses ?? collect();
    $watchedList = $watchedBorrows ?? collect();
    $allEmpty = $pendingList->isEmpty() && $activePassList->isEmpty() && $watchedList->isEmpty();

    $borrowStatusClass = static function (?string $status, bool $isLate = false): string {
        if ($isLate || $status === 'Overdue') {
            return 'bg-rose-50 text-rose-700';
        }

        return match ((string) $status) {
            'Pending' => 'bg-amber-50 text-amber-800',
            'Ready for Pickup' => 'bg-indigo-50 text-indigo-700',
            'Borrowed' => 'bg-sky-50 text-sky-700',
            'Returned' => 'bg-emerald-50 text-emerald-700',
            'Denied' => 'bg-slate-100 text-slate-600',
            default => 'bg-slate-100 text-slate-700',
        };
    };
@endphp

@if ($allEmpty)
    <div class="rounded-2xl border border-slate-200 bg-white px-6 py-14 text-center">
        <p class="text-sm font-semibold text-slate-700">No urgent requests, active passes, or watched borrows</p>
    </div>
@else
    <div class="space-y-4">
        {{-- PENDING URGENT REQUESTS --}}
        @if ($pendingList->isNotEmpty())
            <section class="overflow-hidden rounded-2xl border border-amber-200 bg-white">
                <div class="flex items-center justify-between border-b border-amber-200/70 bg-amber-50/70 px-5 py-2.5">
                    <div class="flex items-center gap-2">
                        <i data-lucide="shield-alert" class="h-4 w-4 text-amber-700"></i>
                        <h2 class="text-xs font-bold uppercase tracking-[0.06em] text-amber-950">Pending urgent requests</h2>
                        <span class="rounded-full bg-amber-200/80 px-2 py-0.5 text-[11px] font-bold text-amber-900">{{ $pendingList->count() }}</span>
                    </div>
                </div>

                <div class="divide-y divide-slate-100">
                    @foreach ($pendingList as $ov)
                        <div class="flex flex-col gap-3 px-5 py-3.5 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-semibold text-slate-900">{{ $ov->borrower_name }}</span>
                                    @if (!empty($ov->borrower_employee_id))
                                        <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-600">{{ $ov->borrower_employee_id }}</span>
                                    @endif
                                    <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[11px] font-semibold text-rose-700">Restricted</span>
                                    <span class="text-[11px] text-slate-400">{{ $ov->created_at ? Carbon::parse($ov->created_at)->format('M j, g:i A') : '' }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-700">{{ $ov->urgent_purpose }}</p>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('admin.borrowing.overrides.approve', $ov->override_id) }}" class="inline-flex items-center gap-1.5">
                                    @csrf
                                    <select
                                        name="duration_minutes"
                                        aria-label="Temporary pass duration"
                                        class="h-8 rounded-lg border border-slate-200 bg-white px-2 text-xs font-medium text-slate-700 outline-none focus:border-blue-500"
                                    >
                                        <option value="60" selected>1 hr pass</option>
                                        <option value="30">30 min</option>
                                        <option value="120">2 hrs</option>
                                        <option value="240">4 hrs</option>
                                    </select>
                                    <button
                                        type="submit"
                                        class="inline-flex h-8 items-center gap-1 rounded-lg bg-emerald-600 px-3 text-xs font-semibold text-white transition hover:bg-emerald-700"
                                    >
                                        <i data-lucide="check" class="h-3.5 w-3.5"></i>
                                        <span>Approve</span>
                                    </button>
                                </form>
                                <button
                                    type="button"
                                    onclick="openRejectOverrideModal({{ (int) $ov->override_id }}, @js($ov->borrower_name))"
                                    class="inline-flex h-8 items-center gap-1 rounded-lg border border-rose-200 bg-white px-3 text-xs font-semibold text-rose-700 transition hover:bg-rose-50"
                                >
                                    <i data-lucide="x" class="h-3.5 w-3.5"></i>
                                    <span>Reject</span>
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- ACTIVE TEMPORARY PASSES (LIVE COUNTDOWN) --}}
        @if ($activePassList->isNotEmpty())
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50/70 px-5 py-2.5">
                    <div class="flex items-center gap-2">
                        <i data-lucide="timer" class="h-4 w-4 text-[#0025cc]"></i>
                        <h2 class="text-xs font-bold uppercase tracking-[0.06em] text-slate-700">Active passes</h2>
                        <span class="rounded-full bg-blue-100 px-2 py-0.5 text-[11px] font-bold text-[#0025cc]">{{ $activePassList->count() }}</span>
                    </div>
                </div>

                <div class="divide-y divide-slate-100">
                    @foreach ($activePassList as $pass)
                        @php
                            $expiresAt = $pass->pass_expires_at ? Carbon::parse($pass->pass_expires_at) : null;
                            $borrowedItems = collect($pass->borrowed_items ?? []);
                        @endphp
                        <div class="px-5 py-3.5">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-sm font-semibold text-slate-900">{{ $pass->borrower_name }}</span>
                                        @if (!empty($pass->borrower_employee_id))
                                            <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] font-semibold text-slate-600">{{ $pass->borrower_employee_id }}</span>
                                        @endif
                                        @if ($expiresAt)
                                            <span class="text-xs text-slate-400">Until {{ $expiresAt->format('g:i A') }}</span>
                                        @endif
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-600">{{ $pass->urgent_purpose }}</p>
                                </div>

                                @if ($expiresAt)
                                    <div
                                        data-pass-countdown="{{ $expiresAt->toIso8601String() }}"
                                        data-pass-remaining-seconds="{{ max(0, (int) now()->diffInSeconds($expiresAt, false)) }}"
                                        class="inline-flex shrink-0 items-center gap-2 rounded-xl border border-blue-200 bg-blue-50/80 px-3 py-1.5"
                                    >
                                        <i data-lucide="clock" class="h-3.5 w-3.5 text-[#0025cc]" data-countdown-icon></i>
                                        <span class="font-mono text-sm font-bold tabular-nums text-[#0025cc]" data-countdown-text>--:--</span>
                                    </div>
                                @endif
                            </div>

                            @if ($borrowedItems->isNotEmpty())
                                <div class="mt-2.5 flex flex-wrap items-center gap-2">
                                    @foreach ($borrowedItems as $bi)
                                        <a
                                            href="{{ route('admin.borrowing.index', ['record' => (int) $bi->borrowing_record_id]) }}"
                                            class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs transition hover:border-blue-200 hover:bg-blue-50/50"
                                        >
                                            <span class="font-semibold text-slate-800">{{ $bi->equipment_name ?? 'Equipment' }}</span>
                                            @if (!empty($bi->equipment_asset_tag))
                                                <span class="font-mono text-[11px] text-slate-500">{{ $bi->equipment_asset_tag }}</span>
                                            @endif
                                            <span class="rounded-md px-1.5 py-0.5 text-[10px] font-semibold {{ $borrowStatusClass($bi->borrowing_status) }}">{{ $bi->borrowing_status }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- WATCHED BORROWS --}}
        @if ($watchedList->isNotEmpty())
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-200 bg-slate-50/70 px-5 py-2.5">
                    <div class="flex items-center gap-2">
                        <i data-lucide="eye" class="h-4 w-4 text-rose-600"></i>
                        <h2 class="text-xs font-bold uppercase tracking-[0.06em] text-slate-700">Watched borrows</h2>
                        <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-700">{{ $watchedList->count() }}</span>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="border-b border-slate-200 bg-slate-50/40">
                            <tr class="text-[11px] font-semibold uppercase tracking-[0.06em] text-slate-500">
                                <th class="px-5 py-2">Equipment</th>
                                <th class="px-4 py-2">Borrower</th>
                                <th class="px-4 py-2">Due back</th>
                                <th class="px-4 py-2">Status</th>
                                <th class="w-[140px] px-4 py-2 text-left">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($watchedList as $wb)
                                @php
                                    $dueAt = $wb->borrowing_expected_return_date ? Carbon::parse($wb->borrowing_expected_return_date) : null;
                                    $isLate = $wb->borrowing_status === 'Overdue' || ($dueAt && $dueAt->isPast() && $wb->borrowing_status === 'Borrowed');
                                    $passExpiresAt = !empty($wb->pass_expires_at) ? Carbon::parse($wb->pass_expires_at) : null;
                                    $passExpired = $wb->borrowing_status === 'Pending' && $passExpiresAt && $passExpiresAt->isPast();
                                    $wbSlipNo = trim((string) ($wb->borrowing_transaction_no ?? ''));
                                @endphp
                                <tr class="transition-colors hover:bg-slate-50/70 {{ $isLate ? 'bg-rose-50/30' : '' }}">
                                    <td class="px-5 py-2.5">
                                        <p class="text-sm font-semibold text-slate-900">{{ $wb->equipment_name ?? 'Equipment' }}</p>
                                        <p class="text-xs text-slate-500">
                                            @if ($wbSlipNo !== '')
                                                <span class="font-mono">{{ $wbSlipNo }}</span>
                                            @endif
                                            @if (!empty($wb->equipment_asset_tag))
                                                &middot; <span class="font-mono">{{ $wb->equipment_asset_tag }}</span>
                                            @endif
                                        </p>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <span class="text-sm font-semibold text-slate-900">{{ $wb->borrowing_borrower_name }}</span>
                                        @if (!empty($wb->borrowing_borrower_department))
                                            <p class="text-xs text-slate-500">{{ $wb->borrowing_borrower_department }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-xs font-medium {{ $isLate ? 'text-rose-700' : 'text-slate-700' }}">
                                        {{ $dueAt ? $dueAt->format('M j, Y g:i A') : '—' }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="inline-flex items-center rounded-md px-2.5 py-0.5 text-xs font-semibold {{ $borrowStatusClass($wb->borrowing_status, $isLate) }}">
                                                {{ $wb->borrowing_status }}
                                            </span>
                                            @if ($passExpired)
                                                <span
                                                    class="inline-flex items-center gap-1 rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600 ring-1 ring-slate-200/80"
                                                    title="Urgent pass expired at {{ $passExpiresAt->format('M j, g:i A') }} — submitted before expiry"
                                                >
                                                    <i data-lucide="clock-alert" class="h-3 w-3 text-slate-500"></i>
                                                    Pass expired
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5">
                                        <div class="inline-flex items-center gap-1.5">
                                            <a
                                                href="{{ route('admin.borrowing.index', ['record' => (int) $wb->borrowing_record_id]) }}"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                                title="View record"
                                            >
                                                <i data-lucide="eye" class="h-4 w-4"></i>
                                            </a>
                                            @if ($wb->borrowing_status === 'Pending' && $wbSlipNo !== '')
                                                <form
                                                    method="POST"
                                                    action="{{ route('admin.borrowing.accept') }}"
                                                    class="inline"
                                                    data-pur-confirm="Approve this watched borrow request? Equipment will be reserved as Ready for Pickup until handed over."
                                                    data-pur-confirm-title="Approve watched borrow?"
                                                    data-pur-confirm-ok="Approve"
                                                >
                                                    @csrf
                                                    <input type="hidden" name="slip" value="{{ $wbSlipNo }}">
                                                    <button
                                                        type="submit"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700 transition hover:bg-emerald-100"
                                                        title="Approve (Ready for Pickup)"
                                                        aria-label="Approve request"
                                                    >
                                                        <i data-lucide="check" class="h-4 w-4"></i>
                                                    </button>
                                                </form>
                                                <form
                                                    method="POST"
                                                    action="{{ route('admin.borrowing.deny') }}"
                                                    class="inline"
                                                    onsubmit="return submitDenyOnlineBorrow(event, @js($wbSlipNo));"
                                                >
                                                    @csrf
                                                    <input type="hidden" name="slip" value="{{ $wbSlipNo }}">
                                                    <input type="hidden" name="reason" value="">
                                                    <button
                                                        type="submit"
                                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-rose-700 transition hover:bg-rose-100"
                                                        title="Reject request"
                                                        aria-label="Reject request"
                                                    >
                                                        <i data-lucide="x" class="h-4 w-4"></i>
                                                    </button>
                                                </form>
                                            @elseif ($wb->borrowing_status === 'Ready for Pickup' && $wbSlipNo !== '')
                                                <form
                                                    method="POST"
                                                    action="{{ route('admin.borrowing.release') }}"
                                                    class="inline"
                                                    data-pur-confirm="Confirm the borrower has picked up the equipment? Status will change from Ready for Pickup to Borrowed."
                                                    data-pur-confirm-title="Release equipment?"
                                                    data-pur-confirm-ok="Release"
                                                >
                                                    @csrf
                                                    <input type="hidden" name="slip" value="{{ $wbSlipNo }}">
                                                    <button
                                                        type="submit"
                                                        class="inline-flex h-8 items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-100"
                                                        title="Release equipment (mark as Borrowed)"
                                                    >
                                                        <i data-lucide="package-check" class="h-3.5 w-3.5"></i>
                                                        <span>Release</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endif

<script>
(function () {
    const loadedAtMs = Date.now();
    function tickPassCountdowns() {
        const nodes = document.querySelectorAll('[data-pass-countdown]');
        if (!nodes.length) return;
        const elapsedSec = Math.floor((Date.now() - loadedAtMs) / 1000);
        nodes.forEach((box) => {
            const initialSecAttr = box.getAttribute('data-pass-remaining-seconds');
            const textEl = box.querySelector('[data-countdown-text]');
            const iconEl = box.querySelector('[data-countdown-icon]');
            if (!textEl) return;
            const diffSec = initialSecAttr !== null
                ? (parseInt(initialSecAttr, 10) - elapsedSec)
                : Math.floor((new Date(box.getAttribute('data-pass-countdown')).getTime() - Date.now()) / 1000);
            if (!Number.isFinite(diffSec) || diffSec <= 0) {
                textEl.textContent = 'Expired';
                textEl.className = 'font-mono text-sm font-bold tabular-nums text-rose-600';
                box.className = 'inline-flex shrink-0 items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-3 py-1.5';
                if (iconEl) iconEl.className = 'h-3.5 w-3.5 text-rose-600';
                return;
            }
            const hrs = Math.floor(diffSec / 3600);
            const mins = Math.floor((diffSec % 3600) / 60);
            const secs = diffSec % 60;
            const pad = (n) => String(n).padStart(2, '0');
            textEl.textContent = hrs > 0
                ? `${hrs}h ${pad(mins)}m ${pad(secs)}s`
                : `${pad(mins)}:${pad(secs)}`;

            if (diffSec <= 600) {
                textEl.className = 'font-mono text-sm font-bold tabular-nums text-amber-800';
                box.className = 'inline-flex shrink-0 items-center gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-1.5';
                if (iconEl) iconEl.className = 'h-3.5 w-3.5 text-amber-700';
            }
        });
    }
    tickPassCountdowns();
    setInterval(tickPassCountdowns, 1000);
})();
</script>
