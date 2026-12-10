@extends('layouts.receiving-layout')

@section('content')

<div class="admin-page space-y-6">
    <div>
        <h1 class="admin-page-title">Official Receipts</h1>
        <p class="admin-page-subtitle">OR numbers from accepted deliveries.</p>
    </div>

    @include('layouts.partials.receiving-query-error')

    <div data-ro-table data-ro-default-filter="all" class="overflow-hidden rounded-[18px] border border-gray-200 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.03)]">
        <div class="border-b border-gray-100 px-5 py-4">
            <div class="flex flex-col gap-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Official receipts</h2>
                    </div>
                    <div class="flex flex-wrap items-center justify-end gap-2 shrink-0">
                        @include('admin.partials.view-mode-switcher', [
                            'switcherId' => 'roOrViewSwitcher',
                            'btnClass' => 'ro-or-view-btn',
                        ])
                        @include('layouts.partials.receiving-export-pdf', ['exportSection' => 'receipts'])
                        <div class="receiving-total-count rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-semibold text-amber-700">
                            {{ $rows->count() }} total
                        </div>
                    </div>
                </div>
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-end">
                    @include('layouts.partials.receiving-filters', ['searchId' => 'receivingOrSearch', 'placeholder' => 'Search OR, RIS, ATP, supplier...'])
                </div>
            </div>
        </div>

        <div id="roOrTable" class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="border-b border-gray-200 bg-gray-50">
                    <tr>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">OR / Ref</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">RR / RIS</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Supplier</th>
                        <th class="px-5 py-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Verified</th>
                        <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500">Official Receipt</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($rows as $row)
                        @php
                            $orDisplay = trim((string) ($row->receiving_report_or_number ?: ($row->official_receipt ?: '—')));
                            $orPath = $row->receiving_report_or_attachment_path ?? null;
                            $orName = $row->receiving_report_or_attachment_name ?? 'Official Receipt';
                            $rowSearch = trim(implode(' ', [
                                $orDisplay,
                                $row->official_receipt ?? '',
                                $row->ris_form_number ?? '',
                                $row->authority_purchase_form_number ?? '',
                                $row->supplier_name ?? '',
                            ]));
                            $ref = $row->receiving_report_form_number ?: ($row->ris_form_number ?: $row->authority_purchase_form_number);
                        @endphp
                        <tr data-ro-status="all" data-ro-search="{{ $rowSearch }}">
                            <td class="px-5 py-4 text-sm font-semibold text-gray-900">{{ $orDisplay }}</td>
                            <td class="px-5 py-4 text-sm text-gray-700">{{ $ref }}</td>
                            <td class="px-5 py-4 text-sm text-gray-700">{{ $row->supplier_name }}</td>
                            <td class="px-5 py-4 text-sm text-gray-500">{{ $row->received_at ? \Carbon\Carbon::parse($row->received_at)->format('M d, Y') : '—' }}</td>
                            <td class="px-5 py-4 text-right text-sm">
                                @if($orPath)
                                    <a
                                        href="{{ asset('storage/'.$orPath) }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-[#0025cc] transition hover:bg-slate-50"
                                        title="{{ $orName }}"
                                    >
                                        <i data-lucide="file-image" class="h-3.5 w-3.5"></i>
                                        <span>View OR</span>
                                    </a>
                                @else
                                    <span class="text-xs text-gray-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                    @endforelse
                    <tr class="receiving-empty-row" @if($rows->count()) style="display:none" @endif>
                        <td colspan="5" class="px-5 py-16 text-center text-sm text-gray-400">Waiting for an accepted delivery with an official receipt.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div id="roOrCards" class="hidden space-y-3 px-5 py-4">
            @forelse($rows as $row)
                @php
                    $rowSearch = trim(implode(' ', [
                        $row->official_receipt ?? '',
                        $row->ris_form_number ?? '',
                        $row->authority_purchase_form_number ?? '',
                        $row->supplier_name ?? '',
                    ]));
                    $ref = $row->receiving_report_form_number ?: ($row->ris_form_number ?: $row->authority_purchase_form_number);
                @endphp
                @include('receiving-officer.partials.list-info-card', [
                    'title' => $row->official_receipt,
                    'subtitle' => $ref,
                    'roStatus' => 'all',
                    'roSearch' => $rowSearch,
                    'fields' => [
                        ['label' => 'Supplier', 'value' => $row->supplier_name ?: '—'],
                        ['label' => 'Verified', 'value' => $row->received_at ? \Carbon\Carbon::parse($row->received_at)->format('M d, Y') : '—'],
                    ],
                ])
            @empty
            @endforelse
            <div class="receiving-empty-cards px-2 py-10 text-center text-sm text-gray-400" @if($rows->count()) style="display:none" @endif>
                Waiting for an accepted delivery with an official receipt number.
            </div>
        </div>

        @include('layouts.partials.receiving-table-pager')
    </div>
</div>

@include('admin.partials.view-mode-script')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.bindAdminViewMode === 'function') {
        window.bindAdminViewMode({
            tableId: 'roOrTable',
            cardsId: 'roOrCards',
            buttonSelector: '.ro-or-view-btn',
            storageKey: 'ro_or_view',
        });
    }
});
</script>

@endsection
