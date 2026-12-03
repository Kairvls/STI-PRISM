@extends($layout)

@section('title', 'Officer-in-Charge Delegation')
@section('page-title', 'Officer-in-Charge Delegation')

@section('content')
@php
    $remainingText = $activePass ? \App\Support\OicSession::remainingLabel($activePass) : '';
    $justCreated = (bool) session('oic_just_created', false);
    $activeShareInstructions = ($activePass && ! empty($activePassPlain))
        ? ("PaAyo Officer-in-Charge (OIC) Access\n"
            ."Role: Acting {$scopeLabel}\n"
            ."Assigned to: {$activePass->oic_full_name}\n"
            ."Key Pass: {$activePassPlain}\n"
            ."Valid until: ".\Carbon\Carbon::parse($activePass->oic_expires_at)->format('M d, Y h:i A')."\n"
            ."Sign in here (no MFA needed): {$oicLoginUrl}")
        : '';
    $todayIso = now()->toDateString();
    $defaultExpiryIso = now()->addDays(3)->toDateString();
    $maxExpiryIso = now()->addDays(60)->toDateString();
    $extendMinIso = ($activePass && $activePass->oic_expires_at && \Carbon\Carbon::parse($activePass->oic_expires_at)->isFuture())
        ? \Carbon\Carbon::parse($activePass->oic_expires_at)->addDay()->toDateString()
        : $todayIso;
    $extendDefaultIso = ($activePass && $activePass->oic_expires_at && \Carbon\Carbon::parse($activePass->oic_expires_at)->isFuture())
        ? \Carbon\Carbon::parse($activePass->oic_expires_at)->addDays(3)->toDateString()
        : now()->addDays(3)->toDateString();
    $extendMaxIso = now()->addDays(90)->toDateString();
@endphp

<div
    class="space-y-6"
    x-data="{
        assignOpen: false,
        extendOpen: false,
        revokeOpen: false,
        showActivePass: {{ $justCreated ? 'true' : 'false' }},
        todayIso: '{{ $todayIso }}',
        expiresDate: '{{ $defaultExpiryIso }}',
        extendDate: '{{ $extendDefaultIso }}',
        extendBaseIso: '{{ ($activePass && $activePass->oic_expires_at) ? \Carbon\Carbon::parse($activePass->oic_expires_at)->toDateString() : $todayIso }}',
        copiedPass: false,
        copiedNote: false,
        addDaysIso(baseIso, days) {
            const parts = String(baseIso).split('-').map(Number);
            const d = new Date(parts[0], (parts[1] || 1) - 1, parts[2] || 1);
            d.setDate(d.getDate() + Number(days || 0));
            const y = d.getFullYear();
            const m = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            return y + '-' + m + '-' + day;
        },
        validitySummary(targetIso) {
            if (!targetIso) return '';
            const tParts = String(this.todayIso).split('-').map(Number);
            const eParts = String(targetIso).split('-').map(Number);
            const t = new Date(tParts[0], tParts[1] - 1, tParts[2]);
            const e = new Date(eParts[0], eParts[1] - 1, eParts[2]);
            const diffDays = Math.round((e - t) / 86400000) + 1;
            const nice = e.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            if (diffDays <= 1) return 'Valid today only — expires ' + nice + ' at 11:59 PM';
            return 'Valid for ' + diffDays + ' days — expires ' + nice + ' at 11:59 PM';
        },
        copyText(text, flag) {
            navigator.clipboard?.writeText(text).then(() => {
                this[flag] = true;
                setTimeout(() => { this[flag] = false; }, 2200);
            });
        }
    }"
>
    {{-- Top Action Bar --}}
    <div class="flex items-center justify-end">
        <button
            type="button"
            @click="assignOpen = true"
            class="inline-flex items-center gap-2 rounded-xl bg-[#0025cc] px-4 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-blue-800"
        >
            <i data-lucide="key-round" class="h-4 w-4"></i>
            <span>{{ $activePass ? 'Replace OIC Pass' : 'Assign Officer-in-Charge' }}</span>
        </button>
    </div>

    {{-- Flash Messages --}}
    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
            {{ session('success') }}
        </div>
    @endif
    @if (session('error'))
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700">
            {{ session('error') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-700">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- Current Delegation + Security Rules --}}
    <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Current Delegation Status</p>
                    @if ($activePass)
                        <div class="mt-1.5 flex flex-wrap items-center gap-2.5">
                            <h3 class="text-lg font-bold text-slate-900">{{ $activePass->oic_full_name }}</h3>
                            @if (! empty($activePass->oic_position_title))
                                <span class="text-xs text-slate-500">· {{ $activePass->oic_position_title }}</span>
                            @endif
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                Active · {{ $remainingText }}
                            </span>
                        </div>
                    @else
                        <h3 class="mt-1.5 text-base font-bold text-slate-800">No Active Officer-in-Charge</h3>
                    @endif
                </div>

                @if ($activePass)
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="extendOpen = true"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        >
                            <i data-lucide="calendar-plus" class="h-3.5 w-3.5"></i>
                            <span>Extend</span>
                        </button>
                        <button
                            type="button"
                            @click="revokeOpen = true"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-100"
                        >
                            <i data-lucide="shield-off" class="h-3.5 w-3.5"></i>
                            <span>Revoke pass</span>
                        </button>
                    </div>
                @endif
            </div>

            @if ($activePass)
                <div class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 sm:grid-cols-4">
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Pass ID</div>
                        <div class="mt-1 flex items-center gap-1.5">
                            @if (! empty($activePassPlain))
                                <span
                                    class="font-mono text-xs font-bold text-slate-800 select-all"
                                    x-text="showActivePass ? @js($activePassPlain) : @js($activePass->oic_voucher_prefix.'-••••')"
                                ></span>
                                <button
                                    type="button"
                                    @click="showActivePass = !showActivePass"
                                    :title="showActivePass ? 'Hide Key Pass' : 'Show Key Pass'"
                                    class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                >
                                    <svg x-show="!showActivePass" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z"/>
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <svg x-show="showActivePass" x-cloak class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 001.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.45 10.45 0 0112 4.5c4.756 0 8.773 3.162 10.065 7.498a10.523 10.523 0 01-4.293 5.774M6.228 6.228L3 3m3.228 3.228l3.65 3.65m7.894 7.894L21 21m-3.228-3.228l-3.65-3.65m0 0a3 3 0 10-4.243-4.243m4.242 4.242L9.88 9.88"/>
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    @click="copyText(@js($activePassPlain), 'copiedPass')"
                                    :title="copiedPass ? 'Copied!' : 'Copy Key Pass'"
                                    class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-md text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                                >
                                    <svg x-show="!copiedPass" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.666 3.888A2.25 2.25 0 0013.5 2.25h-3c-1.03 0-1.9.693-2.166 1.638m7.332 0c.055.194.084.4.084.612v0a.75.75 0 01-.75.75H9a.75.75 0 01-.75-.75v0c0-.212.03-.418.084-.612m7.332 0c.646.049 1.288.11 1.927.184 1.1.128 1.907 1.077 1.907 2.185V19.5a2.25 2.25 0 01-2.25 2.25H6.75A2.25 2.25 0 014.5 19.5V6.257c0-1.108.806-2.057 1.907-2.185a48.208 48.208 0 011.927-.184"/>
                                    </svg>
                                    <svg x-show="copiedPass" x-cloak class="h-3.5 w-3.5 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5"/>
                                    </svg>
                                </button>
                            @else
                                <span class="font-mono text-xs font-bold text-slate-800">{{ $activePass->oic_voucher_prefix }}-••••</span>
                            @endif
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Valid Until</div>
                        <div class="mt-1 text-xs font-semibold text-slate-800">
                            {{ \Carbon\Carbon::parse($activePass->oic_expires_at)->format('M d, Y h:i A') }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Last Sign-In</div>
                        <div class="mt-1 text-xs font-semibold text-slate-800">
                            {{ $activePass->oic_last_login_at ? \Carbon\Carbon::parse($activePass->oic_last_login_at)->diffForHumans() : 'Not yet' }}
                        </div>
                    </div>
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">OIC Login</div>
                        <div class="mt-1 truncate font-mono text-xs font-semibold text-[#0025cc]">{{ $oicLoginUrl }}</div>
                    </div>
                </div>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Security &amp; Transparency Rules</p>
            <ul class="mt-3 space-y-2.5 text-xs text-slate-600">
                <li class="flex items-start gap-2">
                    <span class="mt-0.5 font-bold text-emerald-600">✓</span>
                    <span><strong>Procurement approvals only:</strong> Only {{ $isPresident ? 'Canvass Approvals' : 'Purchase Approvals' }} is accessible. All other modules are hidden and blocked.</span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="mt-0.5 font-bold text-emerald-600">✓</span>
                    <span><strong>Own signature &amp; name:</strong> OIC draws their own signature; RIS, ATP, and RFC stamp <em>&lt;Name&gt; (Acting {{ $scopeLabel }})</em>.</span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="mt-0.5 font-bold text-emerald-600">✓</span>
                    <span><strong>No MFA required:</strong> Signs in via temporary Key Pass at <code class="font-mono text-[11px]">/oic/login</code>.</span>
                </li>
                <li class="flex items-start gap-2">
                    <span class="mt-0.5 font-bold text-rose-600">✕</span>
                    <span><strong>Locked out of settings:</strong> Cannot edit Budget Limit, issue/revoke OIC passes, view your saved signatures, or switch portals.</span>
                </li>
            </ul>
        </div>
    </div>

    {{-- OIC Activity Log --}}
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
            <h3 class="text-sm font-bold text-slate-900">OIC Procurement Activity Log</h3>
            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600">{{ $activityRows->count() }} record(s)</span>
        </div>

        @if ($activityRows->isEmpty())
            <div class="px-6 py-8 text-center text-xs text-slate-400">
                No OIC procurement activity yet.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3">Canvass / RIS</th>
                            <th class="px-4 py-3">Purpose</th>
                            <th class="px-4 py-3">Acted By (OIC)</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-6 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($activityRows as $act)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-6 py-3.5">
                                    <div class="font-bold text-slate-900">{{ $act->canvass_number ?: ('CVS-'.$act->canvass_id) }}</div>
                                    @if (! empty($act->ris_form_number))
                                        <div class="mt-0.5 text-[11px] font-medium text-blue-700">{{ $act->ris_form_number }}</div>
                                    @endif
                                </td>
                                <td class="max-w-xs truncate px-4 py-3.5 text-slate-600">{{ $act->canvass_purpose ?: '—' }}</td>
                                <td class="px-4 py-3.5">
                                    <div class="font-semibold text-slate-900">{{ $act->canvass_reviewed_by_name ?: $act->oic_full_name }}</div>
                                    <div class="font-mono text-[10px] text-slate-400">{{ $act->oic_voucher_prefix }}-••••</div>
                                </td>
                                <td class="px-4 py-3.5">
                                    @php $actBadge = \App\Support\CanvassWorkflow::statusBadge((string) $act->canvass_status); @endphp
                                    <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold" style="{{ $actBadge['style'] }}">
                                        <span class="h-1.5 w-1.5 rounded-full" style="background:{{ $actBadge['dot'] }};"></span>
                                        {{ $actBadge['primary'] }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-3.5 text-slate-500">
                                    {{ $act->canvass_reviewed_at ? \Carbon\Carbon::parse($act->canvass_reviewed_at)->format('M d, Y h:i A') : '—' }}
                                </td>
                                <td class="px-6 py-3.5 text-right">
                                    <a
                                        href="{{ route($portalPrefix.'.canvass-review.index', ['filter' => 'all', 'open' => $act->canvass_id]) }}"
                                        class="inline-flex items-center rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50"
                                    >
                                        Inspect
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Past Passes History --}}
    @if ($pastPasses->isNotEmpty())
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-6 py-4">
                <h3 class="text-sm font-bold text-slate-900">Past OIC Passes</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="border-b border-slate-100 bg-slate-50/70 text-[10px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-6 py-3">OIC Name</th>
                            <th class="px-4 py-3">Pass ID</th>
                            <th class="px-4 py-3">Validity</th>
                            <th class="px-4 py-3">Sign-Ins</th>
                            <th class="px-6 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($pastPasses as $p)
                            @php $isRevoked = $p->oic_revoked_at !== null; @endphp
                            <tr>
                                <td class="px-6 py-3">
                                    <div class="font-semibold text-slate-900">{{ $p->oic_full_name }}</div>
                                    @if (! empty($p->oic_position_title))
                                        <div class="text-[11px] text-slate-400">{{ $p->oic_position_title }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 font-mono text-slate-600">{{ $p->oic_voucher_prefix }}-••••</td>
                                <td class="px-4 py-3 text-slate-600">
                                    {{ $p->oic_duration_days }}d · {{ $p->oic_starts_at ? \Carbon\Carbon::parse($p->oic_starts_at)->format('M d, Y') : '—' }}
                                    → {{ $p->oic_expires_at ? \Carbon\Carbon::parse($p->oic_expires_at)->format('M d, Y') : '—' }}
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ (int) ($p->oic_login_count ?? 0) }}</td>
                                <td class="px-6 py-3">
                                    @if ($isRevoked)
                                        <span class="inline-flex rounded-full bg-rose-50 px-2.5 py-0.5 text-[11px] font-semibold text-rose-700">Revoked</span>
                                        @if (! empty($p->oic_revoke_reason))
                                            <div class="mt-0.5 text-[10px] text-slate-400">{{ $p->oic_revoke_reason }}</div>
                                        @endif
                                    @else
                                        <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">Expired</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- ASSIGN OIC MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="assignOpen"
            @keydown.escape.window="if (assignOpen) assignOpen = false"
            @click.self="assignOpen = false"
            class="fixed inset-0 z-[260] flex items-center justify-center bg-black/50 p-4"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-base font-bold text-slate-900">Assign Officer-in-Charge</h3>
                    <button type="button" @click="assignOpen = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">✕</button>
                </div>
                <form method="POST" action="{{ route($portalPrefix.'.oic.store') }}">
                    @csrf
                    <div class="space-y-4 px-6 py-4">
                        @if ($activePass)
                            <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-800">
                                Creating a new pass will automatically revoke <strong>{{ $activePass->oic_full_name }}</strong>'s current active pass.
                            </div>
                        @endif

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">
                                Officer-in-Charge Full Name <span class="text-rose-600">*</span>
                            </label>
                            <input
                                type="text"
                                name="oic_full_name"
                                required
                                maxlength="150"
                                placeholder="Full name"
                                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 outline-none focus:border-blue-600"
                            >
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">
                                Position / Title <span class="font-normal text-slate-400">(optional)</span>
                            </label>
                            <input
                                type="text"
                                name="oic_position_title"
                                maxlength="120"
                                placeholder="Position or title"
                                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 outline-none focus:border-blue-600"
                            >
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">
                                Valid Until (Return Date) <span class="text-rose-600">*</span>
                            </label>
                            <input
                                type="date"
                                name="oic_expires_date"
                                x-model="expiresDate"
                                min="{{ $todayIso }}"
                                max="{{ $maxExpiryIso }}"
                                required
                                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-900 outline-none focus:border-blue-600"
                            >
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ([0 => 'Today', 1 => '+1d', 3 => '+3d', 5 => '+5d', 7 => '+7d', 14 => '+14d', 30 => '+30d'] as $d => $lbl)
                                    <button
                                        type="button"
                                        @click="expiresDate = addDaysIso(todayIso, {{ $d }})"
                                        class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition"
                                        :class="expiresDate === addDaysIso(todayIso, {{ $d }}) ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                    >
                                        {{ $lbl }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="mt-1.5 text-[11px] font-medium text-slate-500" x-text="validitySummary(expiresDate)"></p>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">
                                Reason / Note <span class="font-normal text-slate-400">(optional)</span>
                            </label>
                            <input
                                type="text"
                                name="oic_reason"
                                maxlength="255"
                                placeholder="Reason or note"
                                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 outline-none focus:border-blue-600"
                            >
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                        <button type="button" @click="assignOpen = false" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-lg bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800">Generate Key Pass</button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    @if ($activePass)
        {{-- EXTEND MODAL --}}
        <template x-teleport="body">
            <div
                x-cloak
                x-show="extendOpen"
                @keydown.escape.window="if (extendOpen) extendOpen = false"
                @click.self="extendOpen = false"
                class="fixed inset-0 z-[260] flex items-center justify-center bg-black/50 p-4"
            >
                <div class="w-full max-w-sm overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                    <div class="border-b border-slate-100 px-6 py-4">
                        <h3 class="text-base font-bold text-slate-900">Extend OIC Pass</h3>
                    </div>
                    <form method="POST" action="{{ route($portalPrefix.'.oic.extend', $activePass->oic_id) }}">
                        @csrf
                        <div class="px-6 py-4">
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700">New Valid Until Date</label>
                            <input
                                type="date"
                                name="new_expires_date"
                                x-model="extendDate"
                                min="{{ $extendMinIso }}"
                                max="{{ $extendMaxIso }}"
                                required
                                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm font-semibold text-slate-900 outline-none focus:border-blue-600"
                            >
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @foreach ([1 => '+1d', 3 => '+3d', 5 => '+5d', 7 => '+7d', 14 => '+14d', 30 => '+30d'] as $d => $lbl)
                                    <button
                                        type="button"
                                        @click="extendDate = addDaysIso(extendBaseIso, {{ $d }})"
                                        class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition"
                                        :class="extendDate === addDaysIso(extendBaseIso, {{ $d }}) ? 'border-blue-600 bg-blue-50 text-blue-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                    >
                                        {{ $lbl }}
                                    </button>
                                @endforeach
                            </div>
                            <p class="mt-1.5 text-[11px] font-medium text-slate-500" x-text="validitySummary(extendDate)"></p>
                        </div>
                        <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                            <button type="button" @click="extendOpen = false" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="rounded-lg bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-blue-800">Extend Pass</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>

        {{-- REVOKE MODAL --}}
        <template x-teleport="body">
            <div
                x-cloak
                x-show="revokeOpen"
                @keydown.escape.window="if (revokeOpen) revokeOpen = false"
                @click.self="revokeOpen = false"
                class="fixed inset-0 z-[260] flex items-center justify-center bg-black/50 p-4"
            >
                <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                    <div class="border-b border-slate-100 px-6 py-4">
                        <h3 class="text-base font-bold text-rose-700">Revoke OIC Pass Immediately?</h3>
                        <p class="mt-1 text-xs text-slate-600">
                            <strong>{{ $activePass->oic_full_name }}</strong> will be signed out immediately on their next action and this Key Pass can no longer be used.
                        </p>
                    </div>
                    <form method="POST" action="{{ route($portalPrefix.'.oic.revoke', $activePass->oic_id) }}">
                        @csrf
                        <div class="px-6 py-4">
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700">Reason <span class="font-normal text-slate-400">(optional)</span></label>
                            <input
                                type="text"
                                name="revoke_reason"
                                maxlength="255"
                                placeholder="Reason for revoking"
                                class="h-10 w-full rounded-xl border border-slate-300 bg-white px-3.5 text-sm text-slate-900 outline-none focus:border-rose-500"
                            >
                        </div>
                        <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                            <button type="button" @click="revokeOpen = false" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700">Revoke pass</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    @endif
</div>
@endsection
