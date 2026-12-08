@extends('layouts.petty-cash-layout')

@section('title', 'Petty Cash Overview')

@section('content')
@php
    $totalTypes = max(1, (int) ($stats['advance_count'] + $stats['reimbursement_count']));
    $advancePct = round(($stats['advance_count'] / $totalTypes) * 100);
    $reimbPct = round(($stats['reimbursement_count'] / $totalTypes) * 100);
@endphp

<div class="space-y-6">
    {{-- Header Strip --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-slate-500">
            Fund: <span class="font-medium text-slate-700">{{ $fundName }}</span>
            @if($custodianName)
                · Custodian: <span class="font-medium text-slate-700">{{ $custodianName }}</span>
            @endif
            · Limit: <span class="font-medium text-slate-700">≤ ₱{{ number_format((float) $limit, 2) }}</span>
        </p>
        <div class="flex flex-wrap items-center gap-2">
            <a
                href="{{ route('petty-cash.index', ['tab' => 'release']) }}"
                class="inline-flex items-center gap-2 rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-[#001da8]"
            >
                <i data-lucide="banknote" class="h-3.5 w-3.5"></i>
                <span>Fund Release Queue</span>
                @if($stats['awaiting_release_count'] > 0)
                    <span class="rounded-full bg-white/20 px-1.5 py-0.5 text-[10px]">{{ $stats['awaiting_release_count'] }}</span>
                @endif
            </a>
            <a
                href="{{ route('petty-cash.index', ['tab' => 'all']) }}"
                class="inline-flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                <i data-lucide="list" class="h-3.5 w-3.5 text-slate-500"></i>
                <span>All Requests</span>
            </a>
        </div>
    </div>

    {{-- Main 2-Column Section --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Left: Ready for Fund Release Queue --}}
        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm lg:col-span-2">
            <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Pending &amp; Ready for Fund Release</h2>
                    <p class="mt-0.5 text-[11px] text-slate-500">Submitted by Purchaser and awaiting review or cash release.</p>
                </div>
                <a href="{{ route('petty-cash.index', ['tab' => 'release']) }}" class="text-xs font-semibold text-[#0025cc] hover:underline">
                    View Queue →
                </a>
            </div>

            @if($releaseQueue->isEmpty())
                <div class="flex flex-col items-center justify-center px-6 py-12 text-center">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                        <i data-lucide="check-circle-2" class="h-5 w-5"></i>
                    </span>
                    <p class="mt-3 text-xs font-semibold text-slate-800">All caught up</p>
                    <p class="mt-1 text-[11px] text-slate-500">There are no pending Petty Cash or Reimbursement requests waiting for release right now.</p>
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach($releaseQueue as $r)
                        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 transition hover:bg-slate-50/70">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-semibold text-slate-900">{{ $r->pc_form_number }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $r->request_type === 'reimbursement' ? 'bg-purple-50 text-purple-700' : 'bg-blue-50 text-blue-700' }}">
                                        {{ $r->request_type === 'reimbursement' ? 'Reimbursement' : 'Advance' }}
                                    </span>
                                    <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $r->status === 'Ready for Release' ? 'bg-violet-50 text-violet-700' : ($r->status === 'Submitted' ? 'bg-amber-50 text-amber-700' : 'bg-indigo-50 text-indigo-700') }}">
                                        {{ $r->status === 'Submitted' ? 'Pending' : $r->status }}
                                    </span>
                                </div>
                                <p class="mt-1 truncate text-xs text-slate-600">
                                    <span class="font-medium text-slate-800">{{ $r->payee_name }}</span> — {{ $r->purpose }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-xs font-bold tabular-nums text-slate-900">₱{{ number_format((float) $r->total_amount, 2) }}</span>
                                <a
                                    href="{{ route('petty-cash.index', ['tab' => 'release', 'view_pc' => $r->pc_id]) }}"
                                    class="inline-flex items-center gap-1 rounded-lg bg-[#0025cc] px-3 py-1.5 text-[11px] font-semibold text-white transition hover:bg-[#001da8]"
                                >
                                    <span>Release</span>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Right: Pipeline & Breakdown --}}
        <div class="space-y-5">
            {{-- Post-Release Tracking --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Post-Release Pipeline</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Tracking released funds through Receiving &amp; Accounting.</p>

                <div class="mt-4 space-y-2.5 text-xs">
                    <div class="flex items-center justify-between rounded-xl bg-slate-50 px-3.5 py-2.5">
                        <span class="text-slate-600">Awaiting Receiving Report</span>
                        <span class="font-bold text-slate-900">{{ $stats['awaiting_rr_count'] }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-xl bg-amber-50/70 px-3.5 py-2.5">
                        <span class="text-amber-900">RR Verified · Needs Liquidation</span>
                        <span class="font-bold text-amber-900">{{ $stats['awaiting_liq_count'] }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-xl bg-sky-50/70 px-3.5 py-2.5">
                        <span class="text-sky-900">Under Accounting Review</span>
                        <span class="font-bold text-sky-900">{{ $stats['accounting_review_count'] }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-xl bg-emerald-50/70 px-3.5 py-2.5">
                        <span class="text-emerald-900">Completed &amp; Closed</span>
                        <span class="font-bold text-emerald-900">{{ $stats['completed_total_count'] }}</span>
                    </div>
                </div>
            </div>

            {{-- Request Type Split --}}
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold text-slate-900">Request Type Split</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">{{ $stats['total_count'] }} post-approval record(s) total.</p>

                <div class="mt-4 space-y-3 text-xs">
                    <div>
                        <div class="mb-1 flex items-center justify-between">
                            <span class="font-medium text-slate-700">Petty Cash Advance</span>
                            <span class="text-slate-600">{{ $stats['advance_count'] }} · ₱{{ number_format((float) $stats['advance_amount'], 2) }}</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-[#0025cc]" style="width: {{ $stats['total_count'] > 0 ? $advancePct : 0 }}%"></div>
                        </div>
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between">
                            <span class="font-medium text-slate-700">Reimbursement</span>
                            <span class="text-slate-600">{{ $stats['reimbursement_count'] }} · ₱{{ number_format((float) $stats['reimbursement_amount'], 2) }}</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-purple-600" style="width: {{ $stats['total_count'] > 0 ? $reimbPct : 0 }}%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Recent Activity --}}
    <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="flex items-center justify-between border-b border-slate-100 px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Recent Petty Cash Activity</h2>
                <p class="mt-0.5 text-[11px] text-slate-500">Latest pending, released, and completed vouchers.</p>
            </div>
            <a href="{{ route('petty-cash.index', ['tab' => 'all']) }}" class="text-xs font-semibold text-[#0025cc] hover:underline">
                View All →
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                        <th class="px-5 py-3">PCV No.</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Payee &amp; Purpose</th>
                        <th class="px-4 py-3">Amount</th>
                        <th class="px-4 py-3">Post-Release</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($recentRecords as $r)
                        @php
                            $stCls = match ($r->status) {
                                'Submitted' => 'bg-amber-50 text-amber-700',
                                'Approved' => 'bg-indigo-50 text-indigo-700',
                                'Ready for Release' => 'bg-violet-50 text-violet-700',
                                'Released' => 'bg-amber-50 text-amber-800',
                                'Liquidation Submitted' => 'bg-sky-50 text-sky-700',
                                'Liquidation Revision' => 'bg-rose-50 text-rose-700',
                                'Completed' => 'bg-emerald-50 text-emerald-700',
                                default => 'bg-slate-100 text-slate-700',
                            };
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="whitespace-nowrap px-5 py-3 font-semibold text-slate-900">{{ $r->pc_form_number }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $r->request_type === 'reimbursement' ? 'bg-purple-50 text-purple-700' : 'bg-blue-50 text-blue-700' }}">
                                    {{ $r->request_type === 'reimbursement' ? 'Reimbursement' : 'Advance' }}
                                </span>
                            </td>
                            <td class="max-w-xs px-4 py-3">
                                <div class="font-medium text-slate-800">{{ $r->payee_name }}</div>
                                <div class="truncate text-[11px] text-slate-500">{{ $r->purpose }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-semibold tabular-nums text-slate-900">
                                ₱{{ number_format((float) ($r->released_amount ?? $r->total_amount), 2) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if(!empty($r->rr_id))
                                    <span class="inline-flex items-center rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700">{{ $r->rr_form_number }} · {{ $r->rr_status }}</span>
                                @elseif($r->status === 'Released')
                                    <span class="text-[11px] text-slate-400">Awaiting RR</span>
                                @else
                                    <span class="text-[11px] text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $stCls }}">{{ $r->status === 'Submitted' ? 'Pending' : ($r->status === 'Completed' ? 'Liquidated' : $r->status) }}</span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3 text-right">
                                <a href="{{ route('petty-cash.index', ['tab' => 'all', 'view_pc' => $r->pc_id]) }}" class="text-xs font-semibold text-[#0025cc] hover:underline">
                                    Open
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-10 text-center text-xs text-slate-400">No petty cash activity recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
