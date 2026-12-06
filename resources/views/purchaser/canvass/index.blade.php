@extends($procurementLayout ?? 'layouts.purchaser-layout')

@section('page-title', 'Purchase Canvass')
@section('page-subtitle', 'Submit one request with multiple items. Each item has its own supplier and brand quotations, and School Admin approves each item independently.')

@section('content')
@php
    $routePrefix = $pp ?? 'purchaser';
    $statuses = \App\Support\CanvassWorkflow::statuses();
@endphp

<div
    class="space-y-5"
    x-data="{
        risModal: { open: false, title: '', printUrl: '', inlineHtml: '' },
        openRisModal(risId, title, printUrl) {
            const tpl = document.getElementById('canvass-ris-sheet-' + risId);
            this.risModal = {
                open: true,
                title,
                printUrl,
                inlineHtml: tpl ? tpl.innerHTML : '',
            };
        },
        closeRisModal() {
            this.risModal.open = false;
            this.risModal.inlineHtml = '';
            this.risModal.printUrl = '';
        },
        printRisSheet() {
            const body = document.getElementById('canvassRisModalBody');
            if (!body) {
                window.print();
                return;
            }
            const canvassPane = body.querySelector('[data-canvass-doc-pane=\'canvass\']');
            const atpPane = body.querySelector('[data-canvass-doc-pane=\'atp\']');
            const rfcPane = body.querySelector('[data-canvass-doc-pane=\'rfc\']');
            const isCanvass = Boolean(canvassPane && !canvassPane.classList.contains('hidden'));
            const isAtp = Boolean(atpPane && !atpPane.classList.contains('hidden'));
            const isRfc = Boolean(rfcPane && !rfcPane.classList.contains('hidden'));
            let targetEl = null;
            if (isCanvass) {
                targetEl = canvassPane.firstElementChild || canvassPane;
            } else if (isRfc) {
                const activeRfcWrap = rfcPane.querySelector('[data-canvass-rfc-sheet]:not(.hidden)')
                    || rfcPane.querySelector('[data-canvass-rfc-sheet]');
                targetEl = activeRfcWrap
                    ? (activeRfcWrap.querySelector('.rfc-print-sheet') || activeRfcWrap.firstElementChild || activeRfcWrap)
                    : null;
            } else if (isAtp) {
                const activeAtpWrap = atpPane.querySelector('[data-canvass-atp-sheet]:not(.hidden)')
                    || atpPane.querySelector('[data-canvass-atp-sheet]');
                targetEl = activeAtpWrap
                    ? (activeAtpWrap.querySelector('.atp-print-sheet') || activeAtpWrap.firstElementChild || activeAtpWrap)
                    : null;
            } else {
                const risPane = body.querySelector('[data-canvass-doc-pane=\'ris\']') || body;
                targetEl = risPane.querySelector('.ris-original-form, .ris-document') || risPane.firstElementChild || risPane;
            }
            if (!targetEl) {
                window.print();
                return;
            }

            const existing = document.getElementById('purchaser-print-mount');
            if (existing) existing.remove();
            const oldPageStyle = document.getElementById('canvass-dynamic-print-page');
            if (oldPageStyle) oldPageStyle.remove();

            const usePortrait = isAtp || isRfc || isCanvass;
            const pageStyle = document.createElement('style');
            pageStyle.id = 'canvass-dynamic-print-page';
            pageStyle.textContent = usePortrait
                ? '@media print { @page { size: A4 portrait; margin: 8mm; } #purchaser-print-mount { width: 100% !important; max-width: none !important; } #purchaser-print-mount .canvass-dyn-print, #purchaser-print-mount .canvass-dyn-print .rfc-print-sheet, #purchaser-print-mount .canvass-dyn-print .atp-print-sheet { width: 100% !important; max-width: 100% !important; margin: 0 !important; box-shadow: none !important; } }'
                : '@media print { @page { size: A4 landscape; margin: 8mm; } #purchaser-print-mount { width: 100% !important; max-width: none !important; } #purchaser-print-mount .canvass-dyn-print, #purchaser-print-mount .canvass-dyn-print .ris-original-form, #purchaser-print-mount .canvass-dyn-print .ris-document { width: 100% !important; max-width: 100% !important; min-height: 0 !important; height: auto !important; zoom: 1 !important; transform: none !important; margin: 0 !important; box-shadow: none !important; } #purchaser-print-mount .ris-items-table tfoot { display: table-row-group !important; } }';
            document.head.appendChild(pageStyle);

            const mount = document.createElement('div');
            mount.id = 'purchaser-print-mount';
            mount.setAttribute('aria-hidden', 'true');
            mount.className = 'purchaser-print-mount';

            const holder = document.createElement('div');
            holder.className = 'purchaser-print-sheet canvass-dyn-print';
            const clone = targetEl.cloneNode(true);
            clone.removeAttribute('id');
            if (isCanvass) {
                clone.querySelectorAll('[data-canvass-item-sheet]').forEach(el => el.classList.remove('hidden'));
                clone.querySelectorAll('[data-canvass-item-prev], [data-canvass-item-next]').forEach(el => {
                    const bar = el.parentElement;
                    if (bar) bar.remove();
                });
            }
            holder.appendChild(clone);
            mount.appendChild(holder);
            document.body.appendChild(mount);

            let cleaned = false;
            const cleanup = () => {
                if (cleaned) return;
                cleaned = true;
                if (mount.parentNode) mount.parentNode.removeChild(mount);
                if (pageStyle.parentNode) pageStyle.parentNode.removeChild(pageStyle);
                window.removeEventListener('afterprint', cleanup);
            };
            window.addEventListener('afterprint', cleanup);
            window.print();
            window.setTimeout(cleanup, 1500);
        }
    }"
>
    {{-- Top bar: Active / Archive tabs + New Canvass CTA --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white p-1 shadow-sm">
            <a
                href="{{ route($routePrefix.'.canvass.index') }}"
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition {{ ! $archiveView ? 'bg-[#0025cc] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
            >
                <i data-lucide="scale" class="h-4 w-4"></i>
                <span>Active</span>
                <span class="rounded-full px-1.5 py-0.5 text-[11px] font-bold {{ ! $archiveView ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $activeCount }}</span>
            </a>
            <a
                href="{{ route($routePrefix.'.canvass.index', ['view' => 'archive']) }}"
                class="inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-semibold transition {{ $archiveView ? 'bg-[#0025cc] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-50 hover:text-slate-900' }}"
            >
                <i data-lucide="archive" class="h-4 w-4"></i>
                <span>Archive</span>
                <span class="rounded-full px-1.5 py-0.5 text-[11px] font-bold {{ $archiveView ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">{{ $archiveCount }}</span>
            </a>
        </div>

        <a
            href="{{ route($routePrefix.'.canvass.create') }}"
            class="inline-flex items-center gap-2 rounded-xl bg-[#0025cc] px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-[#001db3]"
        >
            <i data-lucide="plus" class="h-4 w-4"></i>
            <span>New canvass</span>
        </a>
    </div>

    {{-- Filters + Table Card --}}
    <div class="pur-card overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <form
            method="GET"
            action="{{ route($routePrefix.'.canvass.index') }}"
            class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4"
        >
            @if ($archiveView)
                <input type="hidden" name="view" value="archive">
            @endif
            <div class="flex items-center gap-2">
                <h2 class="text-base font-semibold text-slate-900">
                    {{ $archiveView ? 'Archived Canvasses' : 'Submitted & Draft Canvass Requests' }}
                </h2>
                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-600">
                    {{ $canvasses->total() }}
                </span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <i data-lucide="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"></i>
                    <input
                        type="search"
                        name="search"
                        value="{{ $search }}"
                        placeholder="Search CVS no., item, PR..."
                        class="w-56 rounded-xl border border-slate-200 bg-slate-50 py-2 pl-9 pr-3 text-sm text-slate-900 outline-none focus:border-blue-500 focus:bg-white"
                    >
                </div>

                @unless ($archiveView)
                    <select
                        name="status"
                        class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700 outline-none focus:border-blue-500 focus:bg-white"
                    >
                        <option value="">All statuses</option>
                        @foreach ($statuses as $st)
                            <option value="{{ $st }}" @selected($statusFilter === $st)>{{ $st }}</option>
                        @endforeach
                    </select>
                @endunless

                <button
                    type="submit"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-[#0025cc] px-4 py-2 text-sm font-semibold text-white transition hover:bg-[#001db3]"
                >
                    <i data-lucide="filter" class="h-3.5 w-3.5"></i>
                    <span>Apply</span>
                </button>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50/80 text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="py-3.5 pl-4 pr-2.5">Request No.</th>
                        <th class="px-2.5 py-3.5">Submitted</th>
                        <th class="px-2.5 py-3.5">Items</th>
                        <th class="px-2.5 py-3.5">Suppliers</th>
                        <th class="px-2.5 py-3.5">Status</th>
                        <th class="px-2.5 py-3.5">Details</th>
                        <th class="py-3.5 pl-2.5 pr-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse ($canvasses as $row)
                        @php
                            $badge = \App\Support\CanvassWorkflow::statusBadge((string) $row->canvass_status, $row->linked_ris_status ?? null);
                            $editable = \App\Support\CanvassWorkflow::canEdit($row);
                            $canCreateRis = \App\Support\CanvassWorkflow::canConvertToRis($row);
                            $displayNo = \App\Support\CanvassWorkflow::displayNumber($row);
                        @endphp
                        <tr class="transition hover:bg-slate-50/70">
                            <td class="py-3 pl-4 pr-2.5 align-middle">
                                <div class="whitespace-nowrap text-[13px] font-semibold text-slate-900">{{ $displayNo }}</div>
                                @if (! empty($row->canvass_request_no))
                                    <div class="mt-0.5 whitespace-nowrap text-[11px] font-medium text-blue-700">{{ $row->canvass_request_no }}</div>
                                @endif
                                @if (! empty($row->linked_ris_number))
                                    <div class="mt-0.5 whitespace-nowrap text-[10px] text-teal-700">{{ $row->linked_ris_number }}</div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3 align-middle text-xs text-slate-600">
                                @if ($row->canvass_submitted_at)
                                    @php $submittedCarbon = \Carbon\Carbon::parse($row->canvass_submitted_at); @endphp
                                    <div class="font-medium text-slate-700">{{ $submittedCarbon->format('M d, Y') }}</div>
                                    <div class="text-[11px] text-slate-400">{{ $submittedCarbon->format('h:i A') }}</div>
                                @else
                                    <span class="text-slate-400">Not submitted</span>
                                @endif
                            </td>
                            <td class="px-2.5 py-3 align-middle">
                                <span class="text-[13px] font-semibold text-slate-900">{{ $row->item_count }}</span>
                                @if (! empty($row->first_item_name))
                                    <div class="mt-0.5 flex max-w-[190px] items-center gap-1.5 text-xs text-slate-500">
                                        <span class="min-w-0 truncate">{{ $row->first_item_name }}</span>
                                        @if ($row->item_count > 1)
                                            @include('partials.closable-more-popover', [
                                                'moreCount' => $row->item_count - 1,
                                                'heading' => 'Canvass items',
                                                'popoverKey' => 'pur-canvass-'.$row->canvass_id,
                                                'rows' => collect($row->canvass_items_preview ?? [])->map(fn ($ci) => [
                                                    'title' => (string) ($ci->canvass_item_name ?: ($ci->catalog_item_name ?: 'Item')),
                                                    'meta' => 'Qty '.max(1, (int) ($ci->canvass_item_quantity ?? 1)).' '.($ci->uom_name ?: 'pcs'),
                                                ])->values()->all(),
                                            ])
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-2.5 py-3 align-middle">
                                <span class="text-[13px] font-semibold text-slate-900">{{ $row->supplier_count }}</span>
                                @if (! empty($row->first_supplier_name))
                                    <div class="mt-0.5 flex max-w-[200px] items-center gap-1.5 text-xs text-slate-500">
                                        <span class="min-w-0 truncate">{{ $row->first_supplier_name }}</span>
                                        @if ($row->supplier_count > 1)
                                            @include('partials.closable-more-popover', [
                                                'moreCount' => $row->supplier_count - 1,
                                                'heading' => 'Canvass suppliers',
                                                'popoverKey' => 'pur-canvass-sup-'.$row->canvass_id,
                                                'rows' => collect($row->canvass_suppliers_preview ?? [])->map(fn ($sp) => [
                                                    'title' => (string) ($sp->supplier_name ?: 'Supplier'),
                                                    'meta' => ((int) ($sp->item_count ?? 1)).' '.(((int) ($sp->item_count ?? 1)) === 1 ? 'item' : 'items'),
                                                ])->values()->all(),
                                            ])
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-2.5 py-3 align-middle">
                                <span
                                    class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                                    style="{{ $badge['style'] }}"
                                >
                                    <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:{{ $badge['dot'] }};"></span>
                                    <span>{{ $badge['primary'] }}</span>
                                </span>
                                @if ($badge['secondary'] !== '')
                                    <div class="mt-1 text-[11px] font-medium leading-tight text-slate-500">
                                        {{ $badge['secondary'] }}
                                    </div>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3 align-middle">
                                <a
                                    href="{{ route($routePrefix.'.canvass.show', $row->canvass_id) }}"
                                    class="text-xs font-semibold text-blue-600 underline-offset-2 hover:underline"
                                >
                                    View items
                                </a>
                            </td>
                            <td class="whitespace-nowrap py-3 pl-2.5 pr-4 text-right align-middle">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if (! empty($row->canvass_ris_id))
                                        <button
                                            type="button"
                                            @click="openRisModal({{ (int) $row->canvass_ris_id }}, @js($row->linked_ris_number ?: 'RIS #'.$row->canvass_ris_id), @js(route($routePrefix.'.ris.print', $row->canvass_ris_id)))"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-xl transition hover:opacity-85"
                                            style="background:#eff6ff;color:#0025cc;"
                                            data-tip="View Canvass, RIS, ATP &amp; RFC"
                                            data-tip-place="above"
                                            aria-label="View Canvass, RIS, ATP &amp; RFC"
                                        >
                                            <i data-lucide="file-text" class="h-4 w-4"></i>
                                        </button>
                                    @endif

                                    @if (! $archiveView)
                                        @if ($editable)
                                            @php $isReturnedRow = (string) ($row->canvass_status ?? '') === \App\Support\CanvassWorkflow::STATUS_RETURNED; @endphp
                                            <a
                                                href="{{ route($routePrefix.'.canvass.edit', $row->canvass_id) }}"
                                                class="inline-flex items-center rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition hover:opacity-90"
                                                style="{{ $isReturnedRow ? 'background:#fff7ed;border-color:#fdba74;color:#c2410c;' : 'background:#ffffff;border-color:#93c5fd;color:#1d4ed8;' }}"
                                            >
                                                {{ $isReturnedRow ? 'Edit & Resubmit' : 'Edit' }}
                                            </a>
                                        @else
                                            <span
                                                class="inline-flex h-8 w-8 cursor-not-allowed items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-400"
                                                data-tip="Locked — review has started or is already approved"
                                                data-tip-place="above"
                                                aria-label="Locked"
                                            >
                                                <i data-lucide="lock" class="h-3.5 w-3.5"></i>
                                            </span>
                                        @endif

                                        @php
                                            $canArchiveCanvass = in_array(
                                                (string) ($row->canvass_status ?? ''),
                                                [
                                                    \App\Support\CanvassWorkflow::STATUS_APPROVED,
                                                    \App\Support\CanvassWorkflow::STATUS_APPROVED_SCHOOL_ADMIN,
                                                    \App\Support\CanvassWorkflow::STATUS_APPROVED_PRESIDENT,
                                                    \App\Support\CanvassWorkflow::STATUS_CONVERTED,
                                                ],
                                                true
                                            );
                                        @endphp
                                        @if ($canArchiveCanvass)
                                            <form
                                                method="POST"
                                                action="{{ route($routePrefix.'.canvass.archive', $row->canvass_id) }}"
                                                class="inline"
                                                data-pur-confirm="Archive {{ $displayNo }}? You can restore it anytime from the Archive tab."
                                                data-pur-confirm-title="Archive Canvass"
                                                data-pur-confirm-ok="Archive"
                                                data-pur-confirm-kind="archive"
                                            >
                                                @csrf
                                                <button
                                                    type="submit"
                                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border transition hover:opacity-90"
                                                    style="background:#ecfdf5;border-color:#a7f3d0;color:#059669;"
                                                    title="Archive canvass"
                                                >
                                                    <i data-lucide="archive" class="h-3.5 w-3.5"></i>
                                                </button>
                                            </form>
                                        @endif
                                    @else
                                        <form
                                            method="POST"
                                            action="{{ route($routePrefix.'.canvass.restore', $row->canvass_id) }}"
                                            class="inline"
                                            data-pur-confirm="Restore {{ $displayNo }} back to Active?"
                                            data-pur-confirm-title="Restore Canvass"
                                            data-pur-confirm-ok="Restore"
                                        >
                                            @csrf
                                            <button
                                                type="submit"
                                                class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                                            >
                                                Restore
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-blue-50 text-blue-600">
                                    <i data-lucide="scale" class="h-6 w-6"></i>
                                </div>
                                <p class="mt-3 text-sm font-semibold text-slate-900">
                                    {{ $archiveView ? 'No archived canvasses' : 'No purchase canvasses yet' }}
                                </p>
                                <p class="mt-1 text-xs text-slate-500">
                                    Create a canvass to compare 2–3 suppliers and up to 5 brand offers per supplier before generating an RIS.
                                </p>
                                @unless ($archiveView)
                                    <a
                                        href="{{ route($routePrefix.'.canvass.create') }}"
                                        class="mt-4 inline-flex items-center gap-1.5 rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white hover:bg-[#001db3]"
                                    >
                                        <i data-lucide="plus" class="h-3.5 w-3.5"></i>
                                        <span>Create first canvass</span>
                                    </a>
                                @endunless
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($canvasses->hasPages())
            <div class="border-t border-slate-100 px-5 py-3">
                {{ $canvasses->links() }}
            </div>
        @endif
    </div>

    {{-- Pre-rendered Canvass + RIS + linked ATP + linked RFC sheets for 0ms instant modal display --}}
    @foreach (($linkedRisSheets ?? []) as $rid => $sheet)
        @php
            $sheetCanvass = $sheet['canvassFull'] ?? null;
            $sheetAtps = collect($sheet['atps'] ?? [])->values();
            $sheetRfcs = collect($sheet['rfcs'] ?? [])->values();
        @endphp
        <template id="canvass-ris-sheet-{{ $rid }}">
            @if ($sheetCanvass || $sheetAtps->isNotEmpty() || $sheetRfcs->isNotEmpty())
                <div data-canvass-doc-root>
                    <div class="mb-4 flex flex-wrap items-center gap-5 rounded-xl border border-slate-200 bg-white px-4 pt-2">
                        @if ($sheetCanvass)
                            <button
                                type="button"
                                data-canvass-doc-tab="canvass"
                                class="inline-flex items-center gap-1.5 border-b-2 pb-2.5 text-xs font-semibold transition"
                                style="border-color:#2563eb;color:#1d4ed8;"
                            >
                                <span>Canvass</span>
                                <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold" style="background:#eff6ff;color:#1d4ed8;">{{ $sheetCanvass['items']->count() }}</span>
                            </button>
                        @endif
                        <button
                            type="button"
                            data-canvass-doc-tab="ris"
                            class="border-b-2 pb-2.5 text-xs font-semibold transition"
                            style="{{ $sheetCanvass ? 'border-color:transparent;color:#64748b;' : 'border-color:#2563eb;color:#1d4ed8;' }}"
                        >
                            Requisition Slip
                        </button>
                        @if ($sheetAtps->isNotEmpty())
                            <button
                                type="button"
                                data-canvass-doc-tab="atp"
                                class="inline-flex items-center gap-1.5 border-b-2 pb-2.5 text-xs font-semibold transition"
                                style="border-color:transparent;color:#64748b;"
                            >
                                <span>Authority to Purchase</span>
                                <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold" style="background:#eff6ff;color:#1d4ed8;">{{ $sheetAtps->count() }}</span>
                            </button>
                        @endif
                        @if ($sheetRfcs->isNotEmpty())
                            <button
                                type="button"
                                data-canvass-doc-tab="rfc"
                                class="inline-flex items-center gap-1.5 border-b-2 pb-2.5 text-xs font-semibold transition"
                                style="border-color:transparent;color:#64748b;"
                            >
                                <span>Request for Check</span>
                                <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold" style="background:#eff6ff;color:#1d4ed8;">{{ $sheetRfcs->count() }}</span>
                            </button>
                        @endif
                    </div>

                    @if ($sheetCanvass)
                        @php
                            $cObj = $sheetCanvass['canvass'];
                            $cItems = $sheetCanvass['items'];
                            $cAtts = $sheetCanvass['attachments'];
                        @endphp
                        <div data-canvass-doc-pane="canvass" class="space-y-4">
                            <div class="rounded-xl border border-slate-200 bg-white p-5">
                                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-3.5">
                                    <div>
                                        @php $cBadge = \App\Support\CanvassWorkflow::statusBadge((string) ($cObj->canvass_status ?? '')); @endphp
                                        <div class="flex flex-wrap items-center gap-2">
                                            <h4 class="text-sm font-bold text-slate-900">{{ \App\Support\CanvassWorkflow::displayNumber($cObj) }}</h4>
                                            <span class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold" style="{{ $cBadge['style'] }}">
                                                <span class="h-1.5 w-1.5 rounded-full" style="background:{{ $cBadge['dot'] }};"></span>
                                                {{ $cBadge['primary'] ?? $cBadge['label'] }}
                                            </span>
                                        </div>
                                        @if (! empty($cObj->canvass_purpose))
                                            <p class="mt-1 text-xs text-slate-600"><span class="font-semibold text-slate-700">Purpose:</span> {{ $cObj->canvass_purpose }}</p>
                                        @endif
                                    </div>
                                    <div class="text-right text-[11px] text-slate-500">
                                        Submitted {{ $cObj->canvass_submitted_at ? \Carbon\Carbon::parse($cObj->canvass_submitted_at)->format('M d, Y h:i A') : '—' }}
                                    </div>
                                </div>

                                <div class="mt-4 space-y-3">
                                    @if ($cItems->count() > 1)
                                        @php $firstCi = $cItems->first(); @endphp
                                        <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-2">
                                            <button
                                                type="button"
                                                data-canvass-item-prev
                                                disabled
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                                                title="Previous item"
                                            >
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                                            </button>
                                            <span class="text-xs font-semibold text-slate-700" data-canvass-item-label>
                                                Item 1 of {{ $cItems->count() }} · {{ $firstCi->canvass_item_name ?: $firstCi->catalog_item_name }} ({{ max(1, (int) $firstCi->canvass_item_quantity) }} {{ $firstCi->uom_name ?: 'pcs' }})
                                            </span>
                                            <button
                                                type="button"
                                                data-canvass-item-next
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-white transition hover:opacity-90 disabled:opacity-40"
                                                style="background:#2563eb;color:#ffffff;"
                                                title="Next item"
                                            >
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                                            </button>
                                        </div>
                                    @endif

                                    @foreach ($cItems as $ciIdx => $ci)
                                        <div
                                            class="{{ $ciIdx === 0 ? '' : 'hidden' }} overflow-hidden rounded-xl border border-slate-200"
                                            data-canvass-item-sheet="{{ $ciIdx }}"
                                            data-canvass-item-title="{{ ($ci->canvass_item_name ?: $ci->catalog_item_name).' ('.max(1, (int) $ci->canvass_item_quantity).' '.($ci->uom_name ?: 'pcs').')' }}"
                                        >
                                            <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 px-4 py-2.5 text-xs">
                                                <div class="font-bold text-slate-900">
                                                    Item {{ $ciIdx + 1 }}: {{ $ci->canvass_item_name ?: $ci->catalog_item_name }}
                                                    <span class="ml-1.5 font-medium text-slate-500">({{ max(1, (int) $ci->canvass_item_quantity) }} {{ $ci->uom_name ?: 'pcs' }})</span>
                                                </div>
                                                <span
                                                    class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold"
                                                    style="{{ $ci->canvass_item_status === 'Approved' ? 'background:#ecfdf5;color:#047857;' : ($ci->canvass_item_status === 'Rejected' ? 'background:#fef2f2;color:#dc2626;' : 'background:#f1f5f9;color:#475569;') }}"
                                                >
                                                    {{ $ci->canvass_item_status }}
                                                </span>
                                            </div>
                                            <div class="overflow-x-auto">
                                                <table class="min-w-full divide-y divide-slate-100 text-xs">
                                                    <thead class="bg-white text-left text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                                        <tr>
                                                            <th class="px-4 py-2">Supplier</th>
                                                            <th class="px-3 py-2">Payment</th>
                                                            <th class="px-3 py-2">Brand</th>
                                                            <th class="px-3 py-2 text-right">Unit Cost</th>
                                                            <th class="px-3 py-2 text-center">Approved Qty</th>
                                                            <th class="px-4 py-2 text-right">Amount</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-100 bg-white">
                                                        @php
                                                            $offersBySup = [];
                                                            $itemApprovedTotal = 0.0;
                                                            foreach ($ci->comparison_offers as $co) {
                                                                $sKey = (int) ($co->supplier_id ?? 0) > 0
                                                                    ? ('id:'.(int) $co->supplier_id)
                                                                    : mb_strtolower(trim((string) ($co->supplier_display_name ?? '')));
                                                                $offersBySup[$sKey][] = $co;
                                                            }
                                                        @endphp
                                                        @foreach ($offersBySup as $supOffers)
                                                            @php $supSpan = count($supOffers); @endphp
                                                            @foreach ($supOffers as $coIdx => $co)
                                                                @php
                                                                    $coSelected = ! empty($co->is_selected);
                                                                    $coQty = $coSelected ? max(1, (int) ($co->approved_offer_units ?? $co->computed_offer_units)) : 0;
                                                                    $coAmt = $coSelected ? (float) ($co->approved_amount ?? ($coQty * (float) $co->offer_unit_price)) : 0.0;
                                                                    if ($coSelected) {
                                                                        $itemApprovedTotal += $coAmt;
                                                                    }
                                                                @endphp
                                                                <tr class="{{ $coSelected ? 'bg-emerald-50/40' : '' }}">
                                                                    @if ($coIdx === 0)
                                                                        <td
                                                                            @if ($supSpan > 1) rowspan="{{ $supSpan }}" @endif
                                                                            class="border-r border-slate-100 bg-white px-4 py-2 align-middle font-semibold text-slate-900"
                                                                        >
                                                                            {{ $co->supplier_display_name }}
                                                                        </td>
                                                                        <td
                                                                            @if ($supSpan > 1) rowspan="{{ $supSpan }}" @endif
                                                                            class="border-r border-slate-100 bg-white px-3 py-2 align-middle text-[11px] text-slate-600"
                                                                        >
                                                                            {{ \App\Support\ProcurementPaymentPath::label($co->supplier_payment_method ?? null) }}
                                                                        </td>
                                                                    @endif
                                                                    <td class="px-3 py-2 text-slate-700">
                                                                        <span>{{ $co->brand_name ?: '—' }}</span>
                                                                        @if ($coSelected)
                                                                            <span class="ml-1.5 inline-flex rounded px-1.5 py-0.5 text-[9px] font-bold uppercase" style="background:#dcfce7;color:#15803d;">Approved</span>
                                                                        @endif
                                                                    </td>
                                                                    <td class="px-3 py-2 text-right tabular-nums text-slate-800">₱{{ number_format((float) $co->offer_unit_price, 2) }}</td>
                                                                    <td class="px-3 py-2 text-center tabular-nums font-semibold text-slate-900">{{ $coSelected ? ($coQty.' '.($co->offer_uom_name ?: ($ci->uom_name ?: 'pcs'))) : '—' }}</td>
                                                                    <td class="px-4 py-2 text-right tabular-nums font-semibold text-slate-900">{{ $coSelected ? ('₱'.number_format($coAmt, 2)) : '—' }}</td>
                                                                </tr>
                                                            @endforeach
                                                        @endforeach
                                                    </tbody>
                                                    <tfoot class="border-t border-slate-200 bg-slate-50/90">
                                                        <tr>
                                                            <td colspan="5" class="px-4 py-2.5 text-right text-[11px] font-bold uppercase tracking-wider text-slate-600">
                                                                Total Amount
                                                            </td>
                                                            <td class="px-4 py-2.5 text-right text-xs font-extrabold tabular-nums text-slate-900">
                                                                ₱{{ number_format($itemApprovedTotal, 2) }}
                                                            </td>
                                                        </tr>
                                                    </tfoot>
                                                </table>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                @if ($cAtts->isNotEmpty())
                                    <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3 text-xs">
                                        <span class="font-semibold text-slate-600">Attachments:</span>
                                        @foreach ($cAtts as $att)
                                            <a
                                                href="{{ route(($pp ?? 'purchaser').'.canvass.attachments.download', $att->canvass_attachment_id) }}"
                                                class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700 hover:bg-blue-100"
                                            >
                                                {{ $att->canvass_attachment_original_name }}
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div data-canvass-doc-pane="ris" class="{{ $sheetCanvass ? 'hidden' : '' }}">
                        @include('partials.ris-purchaser-sheet', [
                            'ris' => $sheet['ris'],
                            'risItems' => $sheet['items'],
                        ])
                    </div>

                    <div data-canvass-doc-pane="atp" class="hidden space-y-3">
                        @if ($sheetAtps->count() > 1)
                            <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-2.5">
                                <button
                                    type="button"
                                    data-canvass-atp-prev
                                    disabled
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                                    title="Previous ATP"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                                </button>
                                <span class="text-xs font-semibold text-slate-700" data-canvass-atp-label>
                                    ATP 1 of {{ $sheetAtps->count() }} · {{ $sheetAtps->first()->authority_purchase_form_number ?: ('ATP #'.$sheetAtps->first()->authority_purchase_id) }} · {{ $sheetAtps->first()->company_name ?: ($sheetAtps->first()->shop_name ?: 'Supplier') }}
                                </span>
                                <button
                                    type="button"
                                    data-canvass-atp-next
                                    class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-white transition hover:opacity-90 disabled:opacity-40"
                                    style="background:#2563eb;color:#ffffff;"
                                    title="Next ATP"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                                </button>
                            </div>
                        @endif

                        @foreach ($sheetAtps as $atpIdx => $linkedAtp)
                            <div
                                class="{{ $atpIdx === 0 ? '' : 'hidden' }}"
                                data-canvass-atp-sheet="{{ $atpIdx }}"
                                data-canvass-atp-title="{{ $linkedAtp->authority_purchase_form_number ?: ('ATP #'.$linkedAtp->authority_purchase_id) }} · {{ $linkedAtp->company_name ?: ($linkedAtp->shop_name ?: 'Supplier') }}"
                            >
                                @include('partials.authority-to-purchase-paper', [
                                    'editable' => false,
                                    'atp' => $linkedAtp,
                                    'items' => $linkedAtp->atpItems ?? collect(),
                                ])
                            </div>
                        @endforeach
                    </div>

                    @if ($sheetRfcs->isNotEmpty())
                        <div data-canvass-doc-pane="rfc" class="hidden space-y-3">
                            @if ($sheetRfcs->count() > 1)
                                <div class="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-2.5">
                                    <button
                                        type="button"
                                        data-canvass-rfc-prev
                                        disabled
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 disabled:opacity-40"
                                        title="Previous RFC"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                                    </button>
                                    <span class="text-xs font-semibold text-slate-700" data-canvass-rfc-label>
                                        RFC 1 of {{ $sheetRfcs->count() }} · {{ $sheetRfcs->first()->request_check_form_number ?: ('RFC #'.$sheetRfcs->first()->request_check_id) }} · {{ $sheetRfcs->first()->request_check_payee ?: 'Payee' }}
                                    </span>
                                    <button
                                        type="button"
                                        data-canvass-rfc-next
                                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-white transition hover:opacity-90 disabled:opacity-40"
                                        style="background:#2563eb;color:#ffffff;"
                                        title="Next RFC"
                                    >
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                                    </button>
                                </div>
                            @endif

                            @foreach ($sheetRfcs as $rfcIdx => $linkedRfc)
                                <div
                                    class="{{ $rfcIdx === 0 ? '' : 'hidden' }}"
                                    data-canvass-rfc-sheet="{{ $rfcIdx }}"
                                    data-canvass-rfc-title="{{ $linkedRfc->request_check_form_number ?: ('RFC #'.$linkedRfc->request_check_id) }} · {{ $linkedRfc->request_check_payee ?: 'Payee' }}"
                                >
                                    @include('partials.request-check-paper', [
                                        'editable' => false,
                                        'rfc' => $linkedRfc,
                                    ])
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @else
                @include('partials.ris-purchaser-sheet', [
                    'ris' => $sheet['ris'],
                    'risItems' => $sheet['items'],
                ])
            @endif
        </template>
    @endforeach

    <script>
        (function () {
            if (window.__canvassDocModalTabsInit) return;
            window.__canvassDocModalTabsInit = true;
            document.addEventListener('click', function (event) {
                var tabBtn = event.target.closest('[data-canvass-doc-tab]');
                if (tabBtn) {
                    var root = tabBtn.closest('[data-canvass-doc-root]');
                    if (!root) return;
                    var target = tabBtn.getAttribute('data-canvass-doc-tab');
                    root.querySelectorAll('[data-canvass-doc-pane]').forEach(function (pane) {
                        pane.classList.toggle('hidden', pane.getAttribute('data-canvass-doc-pane') !== target);
                    });
                    root.querySelectorAll('[data-canvass-doc-tab]').forEach(function (btn) {
                        var active = btn.getAttribute('data-canvass-doc-tab') === target;
                        btn.style.borderColor = active ? '#2563eb' : 'transparent';
                        btn.style.color = active ? '#1d4ed8' : '#64748b';
                    });
                    return;
                }

                var stepBtn = event.target.closest('[data-canvass-atp-prev], [data-canvass-atp-next]');
                if (stepBtn) {
                    var root = stepBtn.closest('[data-canvass-doc-root]');
                    if (!root) return;
                    var sheets = Array.from(root.querySelectorAll('[data-canvass-atp-sheet]'));
                    if (!sheets.length) return;
                    var cur = sheets.findIndex(function (el) { return !el.classList.contains('hidden'); });
                    if (cur < 0) cur = 0;
                    var next = stepBtn.hasAttribute('data-canvass-atp-next') ? cur + 1 : cur - 1;
                    next = Math.max(0, Math.min(sheets.length - 1, next));
                    sheets.forEach(function (el, idx) { el.classList.toggle('hidden', idx !== next); });
                    var labelEl = root.querySelector('[data-canvass-atp-label]');
                    if (labelEl && sheets[next]) {
                        labelEl.textContent = 'ATP ' + (next + 1) + ' of ' + sheets.length + ' · ' + (sheets[next].getAttribute('data-canvass-atp-title') || '');
                    }
                    var prevBtn = root.querySelector('[data-canvass-atp-prev]');
                    var nextBtn = root.querySelector('[data-canvass-atp-next]');
                    if (prevBtn) prevBtn.disabled = next === 0;
                    if (nextBtn) nextBtn.disabled = next >= sheets.length - 1;
                    return;
                }

                var rfcStepBtn = event.target.closest('[data-canvass-rfc-prev], [data-canvass-rfc-next]');
                if (rfcStepBtn) {
                    var rfcRoot = rfcStepBtn.closest('[data-canvass-doc-root]');
                    if (!rfcRoot) return;
                    var rfcSheets = Array.from(rfcRoot.querySelectorAll('[data-canvass-rfc-sheet]'));
                    if (!rfcSheets.length) return;
                    var rfcCur = rfcSheets.findIndex(function (el) { return !el.classList.contains('hidden'); });
                    if (rfcCur < 0) rfcCur = 0;
                    var rfcNext = rfcStepBtn.hasAttribute('data-canvass-rfc-next') ? rfcCur + 1 : rfcCur - 1;
                    rfcNext = Math.max(0, Math.min(rfcSheets.length - 1, rfcNext));
                    rfcSheets.forEach(function (el, idx) { el.classList.toggle('hidden', idx !== rfcNext); });
                    var rfcLabelEl = rfcRoot.querySelector('[data-canvass-rfc-label]');
                    if (rfcLabelEl && rfcSheets[rfcNext]) {
                        rfcLabelEl.textContent = 'RFC ' + (rfcNext + 1) + ' of ' + rfcSheets.length + ' · ' + (rfcSheets[rfcNext].getAttribute('data-canvass-rfc-title') || '');
                    }
                    var rfcPrevBtn = rfcRoot.querySelector('[data-canvass-rfc-prev]');
                    var rfcNextBtn = rfcRoot.querySelector('[data-canvass-rfc-next]');
                    if (rfcPrevBtn) rfcPrevBtn.disabled = rfcNext === 0;
                    if (rfcNextBtn) rfcNextBtn.disabled = rfcNext >= rfcSheets.length - 1;
                    return;
                }

                var itemStepBtn = event.target.closest('[data-canvass-item-prev], [data-canvass-item-next]');
                if (itemStepBtn) {
                    var itemRoot = itemStepBtn.closest('[data-canvass-doc-root]');
                    if (!itemRoot) return;
                    var itemSheets = Array.from(itemRoot.querySelectorAll('[data-canvass-item-sheet]'));
                    if (!itemSheets.length) return;
                    var itemCur = itemSheets.findIndex(function (el) { return !el.classList.contains('hidden'); });
                    if (itemCur < 0) itemCur = 0;
                    var itemNext = itemStepBtn.hasAttribute('data-canvass-item-next') ? itemCur + 1 : itemCur - 1;
                    itemNext = Math.max(0, Math.min(itemSheets.length - 1, itemNext));
                    itemSheets.forEach(function (el, idx) { el.classList.toggle('hidden', idx !== itemNext); });
                    var itemLabelEl = itemRoot.querySelector('[data-canvass-item-label]');
                    if (itemLabelEl && itemSheets[itemNext]) {
                        itemLabelEl.textContent = 'Item ' + (itemNext + 1) + ' of ' + itemSheets.length + ' · ' + (itemSheets[itemNext].getAttribute('data-canvass-item-title') || '');
                    }
                    var itemPrevBtn = itemRoot.querySelector('[data-canvass-item-prev]');
                    var itemNextBtn = itemRoot.querySelector('[data-canvass-item-next]');
                    if (itemPrevBtn) itemPrevBtn.disabled = itemNext === 0;
                    if (itemNextBtn) itemNextBtn.disabled = itemNext >= itemSheets.length - 1;
                }
            });
        })();
    </script>

    {{-- Teleported Instant RIS & ATP Preview Modal --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="risModal.open"
            @keydown.escape.window="if (risModal.open) closeRisModal()"
            @click.self="closeRisModal()"
            class="fixed inset-0 z-[260] flex items-center justify-center bg-slate-900/50 p-4"
        >
            <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-white px-5 py-3.5">
                    <div class="flex items-center gap-2.5">
                        <h3 class="text-sm font-bold text-slate-900">Canvass, RIS, ATP &amp; RFC</h3>
                        <span
                            class="rounded-md px-2 py-0.5 text-xs font-semibold"
                            style="background:#eff6ff;color:#1d4ed8;"
                            x-text="risModal.title"
                        ></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="printRisSheet()"
                            title="Print current document"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg px-3 text-xs font-semibold text-white transition hover:opacity-90"
                            style="background:#0025cc;color:#ffffff;"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0110.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0l.229 2.523a1.125 1.125 0 01-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0021 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 00-1.913-.247M6.34 18H5.25A2.25 2.25 0 013 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 011.913-.247m10.5 0a48.536 48.536 0 00-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5zm-3 0h.008v.008H15V10.5z"/>
                            </svg>
                            <span>Print</span>
                        </button>
                        <button
                            type="button"
                            @click="closeRisModal()"
                            title="Close"
                            aria-label="Close"
                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-500 transition hover:bg-slate-50 hover:text-slate-900"
                        >
                            ✕
                        </button>
                    </div>
                </div>
                <div class="flex-1 overflow-y-auto bg-gray-100 p-4 md:p-6">
                    <div id="canvassRisModalBody" x-html="risModal.inlineHtml"></div>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection
