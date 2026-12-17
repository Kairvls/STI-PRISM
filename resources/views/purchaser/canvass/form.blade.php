@extends($procurementLayout ?? 'layouts.purchaser-layout')

@section('page-title', $mode === 'edit' ? 'Edit Purchase Canvass' : 'Purchase Canvass')
@section('page-subtitle', 'Submit one request with multiple items. Each item has its own supplier and brand quotations, and School Admin approves each item independently.')

@section('content')
@php
    $routePrefix = $pp ?? 'purchaser';
    $formAction = $mode === 'edit' && $canvass
        ? route($routePrefix.'.canvass.update', $canvass->canvass_id)
        : route($routePrefix.'.canvass.store');

    $bootData = [
        'itemsCatalog' => $items->map(fn ($i) => ['id' => (string) $i->item_id, 'name' => (string) $i->item_name])->values()->all(),
        'uoms' => $uoms->map(fn ($u) => ['id' => (string) $u->uom_id, 'name' => (string) $u->uom_name])->values()->all(),
        'brands' => $brands->map(fn ($b) => ['id' => (string) $b->brand_id, 'name' => (string) $b->brand_name])->values()->all(),
        'suppliers' => $suppliers->map(fn ($s) => [
            'id' => (string) $s->supplier_id,
            'name' => (string) ($s->option_label ?? $s->display_name),
            'baseName' => (string) $s->display_name,
            'type' => (string) ($s->supplier_store_type ?? ''),
            'blacklisted' => (bool) ($s->supplier_is_blacklisted ?? false),
        ])->values()->all(),
        'paymentMethods' => $paymentMethods ?? [],
        'defaultPaymentMethod' => \App\Support\ProcurementPaymentPath::DIRECT_PAYMENT,
        'paymentMethodStoreUrl' => route($routePrefix.'.payment-methods.store'),
        'supplierWarnings' => $supplierWarnings,
        'initial' => $initialState,
        'existingAttachmentCount' => $attachments->count(),
        'existingAttachmentBytes' => (int) $attachments->sum('canvass_attachment_size'),
        'isReturnedRevision' => ($mode === 'edit' && $canvass && (string) ($canvass->canvass_status ?? '') === \App\Support\CanvassWorkflow::STATUS_RETURNED),
        'isPurchaseRequestLocked' => ! empty($linkedPurchaseRequestId),
        'linkedPurchaseRequestId' => ! empty($linkedPurchaseRequestId) ? (int) $linkedPurchaseRequestId : null,
        'linkedPurchaseRequestNumber' => ! empty($linkedPurchaseRequestNumber) ? (string) $linkedPurchaseRequestNumber : '',
        'purchaserName' => (string) (Auth::user()->user_full_name ?? 'Purchaser'),
        'todayDisplay' => now()->format('m/d/Y'),
        'quickStoreUrls' => [
            'item' => route($routePrefix.'.items.quick-store'),
            'uom' => route($routePrefix.'.uom.quick-store'),
            'brand' => route($routePrefix.'.brands.quick-store'),
        ],
    ];
@endphp

<div
    x-data="canvassBuilder(@js($bootData))"
    x-init="init()"
    @canvass-attachment-removed.window="existingAttachmentsModified = true; existingAttachmentCount = Math.max(0, existingAttachmentCount - 1)"
    class="mx-auto max-w-5xl space-y-5 pb-10"
>
    {{-- Top back + mode pill --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <a
                href="{{ route($routePrefix.'.canvass.index') }}"
                @click="handleBackClick($event, '{{ route($routePrefix.'.canvass.index') }}')"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
            >
                <i data-lucide="arrow-left" class="h-3.5 w-3.5"></i>
                <span>Back to Canvasses</span>
            </a>
            @if ($mode === 'edit' && $canvass)
                <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700">
                    Editing {{ \App\Support\CanvassWorkflow::displayNumber($canvass) }}
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                @click="openPreviewModal()"
                class="inline-flex items-center gap-1.5 rounded-xl border border-blue-500 bg-white px-3.5 py-2 text-xs font-semibold text-blue-600 transition hover:bg-blue-50"
            >
                <i data-lucide="file-text" class="h-3.5 w-3.5"></i>
                <span>Preview requisition slip</span>
            </button>
        </div>
    </div>

    @if ($errors->any())
        <div class="rounded-2xl border px-5 py-4 text-sm" style="background: #fef2f2; border-color: #fecaca; color: #991b1b;">
            <p class="font-semibold" style="color: #991b1b;">Please fix the following before submitting:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs font-medium" style="color: #dc2626;">
                @foreach ($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Client-side validation error banner (keeps all fields and files intact without reloading) --}}
    <div
        x-cloak
        x-show="clientErrors.length > 0"
        x-ref="clientErrorBanner"
        class="rounded-2xl border px-5 py-4 text-sm"
        style="background: #fef2f2; border-color: #fecaca; color: #991b1b;"
    >
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="font-semibold" style="color: #991b1b;">Please fix the following before submitting:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-xs font-medium" style="color: #dc2626;">
                    <template x-for="(err, eIdx) in clientErrors" :key="eIdx">
                        <li x-text="err"></li>
                    </template>
                </ul>
            </div>
            <button
                type="button"
                @click="clientErrors = []"
                class="shrink-0 rounded-lg px-2 py-1 text-xs font-semibold hover:opacity-80"
                style="color: #991b1b;"
                title="Dismiss"
            >
                ×
            </button>
        </div>
    </div>

    @if ($mode === 'edit' && $canvass && $canvass->canvass_status === \App\Support\CanvassWorkflow::STATUS_RETURNED)
        @php $returnedReviewImages = \App\Support\CanvassWorkflow::decodeReviewImages($canvass->canvass_review_images ?? null); @endphp
        <div class="rounded-2xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
            <p class="font-semibold">Returned for revision</p>
            @if (! empty($canvass->canvass_review_note))
                <p class="mt-1 text-xs">{{ $canvass->canvass_review_note }}</p>
            @endif
            @if ($returnedReviewImages !== [])
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    @foreach ($returnedReviewImages as $rImg)
                        <a href="{{ $rImg['url'] }}" target="_blank" rel="noopener" class="group inline-flex flex-col overflow-hidden rounded-lg border border-amber-200 bg-white shadow-xs transition hover:border-amber-400">
                            <img src="{{ $rImg['url'] }}" alt="{{ $rImg['name'] }}" class="h-16 w-24 object-cover">
                            <span class="max-w-[96px] truncate px-1.5 py-0.5 text-[10px] font-medium text-slate-600">{{ $rImg['name'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    @endif

    <form
        method="POST"
        action="{{ $formAction }}"
        enctype="multipart/form-data"
        x-ref="canvassForm"
        @submit="onFormSubmit($event)"
        class="space-y-5"
    >
        @csrf
        @if ($mode === 'edit')
            @method('PUT')
        @endif
        <input type="hidden" name="save_action" x-model="saveAction">
        <input type="hidden" name="canvass_purchaser_signature" x-model="signatureData">
        <input type="hidden" name="canvass_procurement_request_id" x-model="procurementRequestId">
        @if(!empty($linkedPurchaseRequestId))
            <input type="hidden" name="canvass_purchase_request_id" value="{{ (int) $linkedPurchaseRequestId }}">
        @endif

        {{-- Procurement Urgency: inherited & locked when linked to an approved Purchase Request; editable otherwise --}}
        @if(!empty($linkedPurchaseRequestId))
            <input type="hidden" name="canvass_urgency" :value="urgency">
            <div class="space-y-3 rounded-2xl border border-slate-200 bg-white px-5 py-3.5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
                            :style="urgency === 'Urgent'
                                ? 'background-color: #ffe4e6; color: #e11d48;'
                                : 'background-color: #ecfdf5; color: #059669;'"
                        >
                            <i x-show="urgency === 'Urgent'" data-lucide="triangle-alert" class="h-4 w-4"></i>
                            <i x-show="urgency !== 'Urgent'" data-lucide="clock" class="h-4 w-4"></i>
                        </span>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-semibold text-slate-800">
                                    Linked to {{ $linkedPurchaseRequestNumber ?: ('PR #' . $linkedPurchaseRequestId) }}
                                </span>
                                <span
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                    :class="urgency === 'Urgent' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700'"
                                    x-text="urgency"
                                ></span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-slate-500">Items, units, quantities, and urgency are locked to the approved Purchase Request. Add supplier quotations and attachments below.</p>
                        </div>
                    </div>
                </div>
                @if(!empty($linkedPurchaseRequestNotes))
                    <div class="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900">
                        <div class="text-[10px] font-semibold uppercase tracking-wider text-amber-800">School Administrator Notes</div>
                        <p class="mt-1 whitespace-pre-wrap leading-relaxed">{{ $linkedPurchaseRequestNotes }}</p>
                    </div>
                @endif
            </div>
        @else
        {{-- Procurement Urgency Radio Cards --}}
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <label class="mb-2.5 block text-xs font-semibold text-slate-800">
                Procurement urgency <span style="color: #dc2626;">*</span>
            </label>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label
                    class="flex cursor-pointer items-center gap-3.5 rounded-xl border px-4 py-3 transition"
                    :style="urgency === 'Non-Urgent'
                        ? 'border-color: #34d399; background-color: #ecfdf5;'
                        : 'border-color: #e2e8f0; background-color: #f8fafc;'"
                >
                    <input
                        type="radio"
                        name="canvass_urgency"
                        value="Non-Urgent"
                        x-model="urgency"
                        class="sr-only"
                    >
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
                        style="background-color: #f1f5f9; color: #475569;"
                    >
                        <i data-lucide="clock" class="h-4 w-4"></i>
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-bold text-slate-900">Non-Urgent</span>
                        <span class="block text-xs text-slate-500">Standard procurement timeline</span>
                    </span>
                </label>

                <label
                    class="flex cursor-pointer items-center gap-3.5 rounded-xl border px-4 py-3 transition"
                    :style="urgency === 'Urgent'
                        ? 'border-color: #f87171; background-color: #fef2f2;'
                        : 'border-color: #e2e8f0; background-color: #f8fafc;'"
                >
                    <input
                        type="radio"
                        name="canvass_urgency"
                        value="Urgent"
                        x-model="urgency"
                        class="sr-only"
                    >
                    <span
                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg"
                        style="background-color: #ffe4e6; color: #e11d48;"
                    >
                        <i data-lucide="triangle-alert" class="h-4 w-4"></i>
                    </span>
                    <span class="min-w-0">
                        <span class="block text-sm font-bold text-slate-900">Urgent</span>
                        <span class="block text-xs text-slate-500">Needs priority purchasing attention</span>
                    </span>
                </label>
            </div>
        </div>
        @endif

        {{-- ITEM SWITCHER (auto-switches to compact dropdown before wrapping onto a 2nd line) + ADD ITEM --}}
        <div
            x-ref="itemNavBar"
            x-init="
                $nextTick(() => updateItemNavCompact());
                if (typeof ResizeObserver !== 'undefined') {
                    new ResizeObserver(() => updateItemNavCompact()).observe($refs.itemNavBar);
                }
            "
            x-effect="items.map(it => (it.item_id || '') + ':' + (it.item_name || '') + ':' + (it.is_sole_source ? 1 : 0)).join('|'); $nextTick(() => updateItemNavCompact())"
            class="flex items-center justify-between gap-2.5"
        >
            {{-- Pills mode (shown only when all pills fit on 1 line with action buttons) --}}
            <div x-show="!itemNavCompact" x-ref="itemPillsRow" class="flex min-w-0 flex-nowrap items-center gap-2 overflow-hidden">
                <template x-for="(itTab, tIdx) in items" :key="'item-tab-' + itTab._uid">
                    <button
                        type="button"
                        @click="activeItemIdx = tIdx"
                        class="inline-flex shrink-0 items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-semibold shadow-xs transition"
                        :style="itemHasError(tIdx)
                            ? (activeItemIdx === tIdx
                                ? 'border-color:#dc2626;background:#fef2f2;color:#b91c1c;'
                                : 'border-color:#fca5a5;background:#fef2f2;color:#b91c1c;')
                            : (activeItemIdx === tIdx
                                ? 'border-color:#0025cc;background:#eff6ff;color:#0025cc;'
                                : 'border-color:#e2e8f0;background:#ffffff;color:#475569;')"
                    >
                        <span
                            class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold"
                            :style="itemHasError(tIdx)
                                ? 'background:#dc2626;color:#ffffff;'
                                : (isItemReady(itTab)
                                    ? 'background:#16a34a;color:#ffffff;'
                                    : (activeItemIdx === tIdx
                                        ? 'background:#dbeafe;color:#0025cc;'
                                        : 'background:#f1f5f9;color:#64748b;'))"
                            x-text="itemHasError(tIdx) ? '!' : (isItemReady(itTab) ? '✓' : (tIdx + 1))"
                        ></span>
                        <span
                            class="max-w-[160px] truncate"
                            x-text="itemDisplayName(itTab) ? ('Item ' + (tIdx + 1) + ' · ' + itemDisplayName(itTab)) : ('Item ' + (tIdx + 1))"
                        ></span>
                        <span
                            x-show="itTab.is_sole_source"
                            class="rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                            style="background:#fef3c7;color:#92400e;"
                        >Sole</span>
                        <span
                            x-show="isItemLocked(itTab)"
                            class="inline-flex items-center gap-0.5 rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                            style="background:#f1f5f9;color:#475569;"
                        >
                            <svg class="h-2.5 w-2.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                            <span>Locked</span>
                        </span>
                        <span
                            x-show="hasRevisionLocks() && !isItemLocked(itTab) && itTab.item_status === 'Returned'"
                            class="rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                            style="background:#fef3c7;color:#b45309;"
                        >Revise</span>
                    </button>
                </template>
            </div>

            {{-- Compact Dropdown Navigator mode (when pills would overflow or 5+ items) --}}
            <div
                x-show="itemNavCompact"
                x-cloak
                class="flex min-w-0 items-center gap-2"
                x-data="{ navOpen: false }"
                @click.outside="navOpen = false"
                @keydown.escape.window="navOpen = false"
            >
                <button
                    type="button"
                    @click="if (activeItemIdx > 0) activeItemIdx--"
                    :disabled="activeItemIdx === 0"
                    title="Previous item"
                    aria-label="Previous item"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-xs transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/></svg>
                </button>

                <div class="relative">
                    <button
                        type="button"
                        @click="navOpen = !navOpen"
                        class="inline-flex h-9 min-w-[220px] max-w-[320px] items-center justify-between gap-2.5 rounded-xl border bg-white px-3.5 text-xs font-semibold shadow-xs transition"
                        style="border-color:#0025cc;color:#0f172a;"
                    >
                        <span class="flex min-w-0 items-center gap-2">
                            <span
                                class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold"
                                :style="items[activeItemIdx] && isItemReady(items[activeItemIdx])
                                    ? 'background:#16a34a;color:#ffffff;'
                                    : 'background:#dbeafe;color:#0025cc;'"
                                x-text="items[activeItemIdx] && isItemReady(items[activeItemIdx]) ? '✓' : (activeItemIdx + 1)"
                            ></span>
                            <span
                                class="truncate"
                                x-text="(items[activeItemIdx] && itemDisplayName(items[activeItemIdx]))
                                    ? ('Item ' + (activeItemIdx + 1) + ' · ' + itemDisplayName(items[activeItemIdx]))
                                    : ('Item ' + (activeItemIdx + 1))"
                            ></span>
                        </span>
                        <span class="flex shrink-0 items-center gap-1.5 text-[11px] font-semibold text-slate-500">
                            <span x-text="(activeItemIdx + 1) + ' / ' + items.length"></span>
                            <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                        </span>
                    </button>

                    <template x-if="navOpen">
                    <div
                        class="absolute left-0 z-40 mt-1.5 w-72 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                    >
                        <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-3.5 py-2 text-[11px] font-bold text-slate-600">
                            <span>Jump to item</span>
                            <span x-text="items.filter(it => isItemReady(it)).length + ' / ' + items.length + ' ready'"></span>
                        </div>
                        <div class="max-h-64 overflow-y-auto py-1">
                            <template x-for="(itOpt, oIdx) in items" :key="'item-opt-' + itOpt._uid">
                                <button
                                    type="button"
                                    @click="activeItemIdx = oIdx; navOpen = false"
                                    class="flex w-full items-center justify-between gap-2 px-3.5 py-2 text-left text-xs transition hover:bg-blue-50"
                                    :style="activeItemIdx === oIdx ? 'background:#eff6ff;color:#0025cc;font-weight:700;' : 'color:#334155;'"
                                >
                                    <span class="flex min-w-0 items-center gap-2">
                                        <span
                                            class="inline-flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-bold"
                                            :style="isItemReady(itOpt)
                                                ? 'background:#16a34a;color:#ffffff;'
                                                : (activeItemIdx === oIdx ? 'background:#dbeafe;color:#0025cc;' : 'background:#f1f5f9;color:#64748b;')"
                                            x-text="isItemReady(itOpt) ? '✓' : (oIdx + 1)"
                                        ></span>
                                        <span
                                            class="truncate"
                                            x-text="itemDisplayName(itOpt) ? ('Item ' + (oIdx + 1) + ' · ' + itemDisplayName(itOpt)) : ('Item ' + (oIdx + 1))"
                                        ></span>
                                    </span>
                                    <span class="flex shrink-0 items-center gap-1">
                                        <span
                                            x-show="itOpt.is_sole_source"
                                            class="rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                            style="background:#fef3c7;color:#92400e;"
                                        >Sole</span>
                                        <span
                                            x-show="isItemLocked(itOpt)"
                                            class="rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                            style="background:#f1f5f9;color:#475569;"
                                        >Locked</span>
                                        <span
                                            x-show="hasRevisionLocks() && !isItemLocked(itOpt) && itOpt.item_status === 'Returned'"
                                            class="rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                            style="background:#fef3c7;color:#b45309;"
                                        >Revise</span>
                                        <span x-show="activeItemIdx === oIdx" class="text-xs text-blue-600">✓</span>
                                    </span>
                                </button>
                            </template>
                        </div>
                    </div>
                    </template>
                </div>

                <button
                    type="button"
                    @click="if (activeItemIdx < items.length - 1) activeItemIdx++"
                    :disabled="activeItemIdx >= items.length - 1"
                    title="Next item"
                    aria-label="Next item"
                    class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 shadow-xs transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-40"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/></svg>
                </button>

                <span
                    class="rounded-full border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-slate-600"
                    x-text="items.filter(it => isItemReady(it)).length + ' / ' + items.length + ' ready'"
                ></span>
            </div>

            <div x-ref="itemActionsRow" class="flex shrink-0 items-center gap-2">
                <button
                    type="button"
                    x-show="items.length > 1 && canRemoveItem(items[activeItemIdx])"
                    @click="removeItem(activeItemIdx)"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2 text-xs font-semibold shadow-xs transition hover:!border-[#dc2626] hover:!bg-[#dc2626] hover:!text-white"
                    style="background:#fef2f2;border-color:#fecaca;color:#dc2626;"
                    title="Remove the current item"
                >
                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>
                    </svg>
                    <span>Remove item</span>
                </button>
                <button
                    type="button"
                    x-show="!isPrScopeLocked()"
                    @click="addItem()"
                    :disabled="items.length >= 30"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-[#0025cc] bg-white px-4 py-2 text-xs font-semibold text-[#0025cc] shadow-sm transition hover:!bg-[#0025cc] hover:!text-white disabled:cursor-not-allowed disabled:opacity-50"
                >
                    <span>+ Add another item</span>
                </button>
            </div>
        </div>

        {{-- ITEM CARDS (one active card visible at a time; all stay in DOM for submit) --}}
        <template x-for="(item, iIdx) in items" :key="item._uid">
            <div
                x-show="activeItemIdx === iIdx"
                :id="'canvass-item-' + item._uid"
                class="rounded-2xl border border-slate-200 bg-white shadow-sm"
            >
                {{-- Clean Light Slate Item Header Bar --}}
                <div class="flex items-center justify-between rounded-t-2xl border-b border-slate-200/80 bg-slate-50/90 px-5 py-3.5 text-slate-900">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="h-4 w-1 shrink-0 rounded-full" style="background:#0025cc;"></span>
                        <span class="text-sm font-bold text-slate-900" x-text="'Item ' + (iIdx + 1)"></span>
                        <span
                            x-show="itemDisplayName(item)"
                            class="rounded-full border border-slate-200 bg-white px-2.5 py-0.5 text-xs font-semibold text-slate-700"
                            x-text="itemDisplayName(item)"
                        ></span>
                        <span
                            x-show="item.is_sole_source"
                            class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                            style="background:#fffbeb;border-color:#fde68a;color:#b45309;"
                        >Sole Source</span>
                        <span
                            x-show="isItemLocked(item)"
                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                            style="background:#f1f5f9;border-color:#cbd5e1;color:#475569;"
                        >
                            <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                            <span>Locked · View only</span>
                        </span>
                        <span
                            class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                            :style="isItemReady(item)
                                ? 'background:#ecfdf5;border-color:#a7f3d0;color:#047857;'
                                : 'background:#ffffff;border-color:#e2e8f0;color:#64748b;'"
                            x-text="isItemReady(item) ? '✓ Ready' : (validSupplierCount(item) + ' / ' + (item.is_sole_source ? 1 : item.suppliers.length) + ' supplier' + (item.is_sole_source ? '' : 's') + ' ready')"
                        ></span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="item.collapsed = !item.collapsed"
                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-slate-500 transition hover:bg-slate-200/70 hover:text-slate-800"
                            :title="item.collapsed ? 'Expand item' : 'Collapse item'"
                            :aria-label="item.collapsed ? 'Expand item' : 'Collapse item'"
                        >
                            <svg
                                class="h-4 w-4 transition-transform duration-150"
                                :class="item.collapsed ? '' : 'rotate-180'"
                                fill="none"
                                viewBox="0 0 24 24"
                                stroke="currentColor"
                                stroke-width="2.3"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div x-show="!item.collapsed" class="space-y-6 p-5">
                    {{-- Return note if item was returned --}}
                    <template x-if="item.review_note">
                        <div class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-xs text-amber-900">
                            <span class="font-semibold">School Admin note:</span>
                            <span x-text="item.review_note"></span>
                        </div>
                    </template>

                    {{-- Locked view-only banner for items not returned for revision --}}
                    <template x-if="isItemLocked(item)">
                        <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs text-slate-600">
                            <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/>
                            </svg>
                            <span><strong class="font-semibold text-slate-800">Locked (view only):</strong> This item was not flagged for revision. You can still view its quotations, but only items returned for revision can be edited.</span>
                        </div>
                    </template>

                    {{-- STEP 1: REQUESTED ITEM --}}
                    <div>
                        <div class="mb-3 flex flex-wrap items-center gap-2.5">
                            <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[#0025cc] text-xs font-bold text-white">1</span>
                            <h3 class="text-sm font-semibold text-slate-900">Requested item</h3>
                            <span
                                x-show="isPrScopeLocked()"
                                x-cloak
                                class="inline-flex items-center gap-1 rounded-full border border-slate-200 bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600"
                            >
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z"/></svg>
                                <span>Approved from PR</span>
                            </span>
                        </div>

                        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                            {{-- ITEM SEARCHABLE + QUICK-ADD DROPDOWN --}}
                            <div
                                class="relative"
                                x-data="{ open: false, q: '', newName: '', busy: false, err: '' }"
                                @click.outside="open = false"
                                @keydown.escape.window="open = false"
                            >
                                <label class="mb-1.5 block text-xs font-medium text-slate-600">Item <span style="color: #dc2626;">*</span></label>
                                <input type="hidden" :name="`items[${iIdx}][item_id]`" :value="item.item_id">
                                <input type="hidden" :name="`items[${iIdx}][item_name]`" :value="item.item_name">
                                <button
                                    type="button"
                                    :disabled="isItemLocked(item) || isPrScopeLocked()"
                                    @click="if (!isItemLocked(item) && !isPrScopeLocked()) { open = !open; if (open) $nextTick(() => $refs.itemSearch?.focus()); }"
                                    class="flex w-full items-center justify-between rounded-xl border border-slate-300 px-3 py-2 text-left text-sm outline-none transition focus:border-blue-500 disabled:cursor-not-allowed"
                                    :class="(isItemLocked(item) || isPrScopeLocked()) ? 'bg-slate-50 text-slate-600' : (item.item_id ? 'bg-white text-slate-900' : 'bg-white text-slate-400')"
                                    :style="itemFieldError(iIdx, 'item') ? 'border-color:#dc2626;' : ''"
                                >
                                    <span class="truncate" x-text="itemDisplayName(item) || 'Select an item'"></span>
                                    <svg class="ml-2 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                </button>
                                <p
                                    x-show="itemFieldError(iIdx, 'item')"
                                    x-text="itemFieldError(iIdx, 'item')"
                                    :data-canvass-error-active="itemFieldError(iIdx, 'item') ? '1' : '0'"
                                    class="mt-1 text-xs font-semibold"
                                    style="color: #dc2626;"
                                ></p>

                                <template x-if="open">
                                <div
                                    class="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                >
                                    <div class="border-b border-slate-100 p-2.5">
                                        <input
                                            type="text"
                                            x-ref="itemSearch"
                                            x-model="q"
                                            placeholder="Search items..."
                                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                        >
                                    </div>
                                    <div class="max-h-52 overflow-y-auto py-1">
                                        <template x-for="cat in filterList(itemsCatalog, q)" :key="cat.id">
                                            <button
                                                type="button"
                                                :disabled="itemTakenInIndex(iIdx, cat.id) > 0"
                                                @click="if (itemTakenInIndex(iIdx, cat.id) === 0) { item.item_id = cat.id; item.item_name = cat.name; open = false; q = ''; }"
                                                class="flex w-full items-center justify-between px-3.5 py-2 text-left text-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-45"
                                                :class="String(item.item_id) === String(cat.id) ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-800'"
                                            >
                                                <span class="truncate" x-text="cat.name"></span>
                                                <span x-show="String(item.item_id) === String(cat.id)" class="text-xs text-blue-600">✓</span>
                                                <span x-show="itemTakenInIndex(iIdx, cat.id) > 0" class="ml-2 shrink-0 text-[11px] font-medium text-slate-400" x-text="'In Item ' + itemTakenInIndex(iIdx, cat.id)"></span>
                                            </button>
                                        </template>
                                        <p x-show="filterList(itemsCatalog, q).length === 0" class="px-3.5 py-3 text-center text-xs text-slate-400">No matching items</p>
                                    </div>
                                    <div class="border-t border-slate-100 bg-slate-50/70 p-2.5">
                                        <p class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Add new item</p>
                                        <div class="flex items-center gap-2">
                                            <input
                                                type="text"
                                                x-model="newName"
                                                @keydown.enter.prevent="if (!isExistingItemTaken(iIdx, newName)) quickAdd('item', newName, (r) => { item.item_id = r.id; item.item_name = r.name; newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                placeholder="New item name"
                                                class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500"
                                            >
                                            <button
                                                type="button"
                                                :disabled="busy || !newName.trim() || isExistingItemTaken(iIdx, newName)"
                                                @click="if (!isExistingItemTaken(iIdx, newName)) quickAdd('item', newName, (r) => { item.item_id = r.id; item.item_name = r.name; newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                class="shrink-0 rounded-xl px-3.5 py-1.5 text-xs font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-50"
                                                :style="isExistingItemTaken(iIdx, newName) ? 'background:#94a3b8;' : (findExisting('item', newName) ? 'background:#d97706;' : 'background:#0025cc;')"
                                            >
                                                <span x-text="busy ? '...' : (isExistingItemTaken(iIdx, newName) ? 'Already added' : (findExisting('item', newName) ? 'Use existing' : 'Add'))"></span>
                                            </button>
                                        </div>
                                        <p x-show="isExistingItemTaken(iIdx, newName)" class="mt-1 text-[11px] font-medium" style="color:#dc2626;" x-text="'Already added in Item ' + existingItemTakenIndex(iIdx, newName) + '.'"></p>
                                        <p x-show="!isExistingItemTaken(iIdx, newName) && findExisting('item', newName)" class="mt-1 text-[11px] font-medium" style="color:#b45309;">Already exists — click “Use existing” to select it.</p>
                                        <p x-show="err" x-text="err" class="mt-1 text-[11px] font-medium text-rose-600"></p>
                                    </div>
                                </div>
                                </template>
                            </div>

                            {{-- UNIT SEARCHABLE + QUICK-ADD DROPDOWN --}}
                            <div
                                class="relative"
                                x-data="{ open: false, q: '', newName: '', busy: false, err: '' }"
                                @click.outside="open = false"
                                @keydown.escape.window="open = false"
                            >
                                <label class="mb-1.5 block text-xs font-medium text-slate-600">Unit <span style="color: #dc2626;">*</span></label>
                                <input type="hidden" :name="`items[${iIdx}][uom_id]`" :value="item.uom_id">
                                <button
                                    type="button"
                                    :disabled="isItemLocked(item) || isPrScopeLocked()"
                                    @click="if (!isItemLocked(item) && !isPrScopeLocked()) { open = !open; if (open) $nextTick(() => $refs.uomSearch?.focus()); }"
                                    class="flex w-full items-center justify-between rounded-xl border border-slate-300 px-3 py-2 text-left text-sm outline-none transition focus:border-blue-500 disabled:cursor-not-allowed"
                                    :class="(isItemLocked(item) || isPrScopeLocked()) ? 'bg-slate-50 text-slate-600' : (item.uom_id ? 'bg-white text-slate-900' : 'bg-white text-slate-400')"
                                    :style="itemFieldError(iIdx, 'uom') ? 'border-color:#dc2626;' : ''"
                                >
                                    <span class="truncate" x-text="item.uom_id ? uomName(item.uom_id) : 'Select unit'"></span>
                                    <svg class="ml-2 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                </button>
                                <p
                                    x-show="itemFieldError(iIdx, 'uom')"
                                    x-text="itemFieldError(iIdx, 'uom')"
                                    :data-canvass-error-active="itemFieldError(iIdx, 'uom') ? '1' : '0'"
                                    class="mt-1 text-xs font-semibold"
                                    style="color: #dc2626;"
                                ></p>

                                <template x-if="open">
                                <div
                                    class="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                >
                                    <div class="border-b border-slate-100 p-2.5">
                                        <input
                                            type="text"
                                            x-ref="uomSearch"
                                            x-model="q"
                                            placeholder="Search units..."
                                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                        >
                                    </div>
                                    <div class="max-h-52 overflow-y-auto py-1">
                                        <template x-for="u in filterList(uoms, q)" :key="u.id">
                                            <button
                                                type="button"
                                                @click="item.uom_id = u.id; syncDefaultOfferUoms(item); open = false; q = ''"
                                                class="flex w-full items-center justify-between px-3.5 py-2 text-left text-sm transition hover:bg-blue-50"
                                                :class="String(item.uom_id) === String(u.id) ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-800'"
                                            >
                                                <span class="truncate" x-text="u.name"></span>
                                                <span x-show="String(item.uom_id) === String(u.id)" class="text-xs text-blue-600">✓</span>
                                            </button>
                                        </template>
                                        <p x-show="filterList(uoms, q).length === 0" class="px-3.5 py-3 text-center text-xs text-slate-400">No matching units</p>
                                    </div>
                                    <div class="border-t border-slate-100 bg-slate-50/70 p-2.5">
                                        <p class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Add new unit</p>
                                        <div class="flex items-center gap-2">
                                            <input
                                                type="text"
                                                x-model="newName"
                                                @keydown.enter.prevent="quickAdd('uom', newName, (r) => { item.uom_id = r.id; syncDefaultOfferUoms(item); newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                placeholder="New unit name"
                                                class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500"
                                            >
                                            <button
                                                type="button"
                                                :disabled="busy || !newName.trim()"
                                                @click="quickAdd('uom', newName, (r) => { item.uom_id = r.id; syncDefaultOfferUoms(item); newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                class="shrink-0 rounded-xl px-3.5 py-1.5 text-xs font-semibold text-white transition disabled:opacity-50"
                                                :style="findExisting('uom', newName) ? 'background:#d97706;' : 'background:#0025cc;'"
                                            >
                                                <span x-text="busy ? '...' : (findExisting('uom', newName) ? 'Use existing' : 'Add')"></span>
                                            </button>
                                        </div>
                                        <p x-show="findExisting('uom', newName)" class="mt-1 text-[11px] font-medium" style="color:#b45309;">Already exists — click “Use existing” to select it.</p>
                                        <p x-show="err" x-text="err" class="mt-1 text-[11px] font-medium text-rose-600"></p>
                                    </div>
                                </div>
                                </template>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-slate-600">Requested quantity <span style="color: #dc2626;">*</span></label>
                                <input
                                    type="number"
                                    min="1"
                                    step="1"
                                    :name="`items[${iIdx}][quantity]`"
                                    x-model="item.quantity"
                                    :readonly="isItemLocked(item) || isPrScopeLocked()"
                                    placeholder="e.g. 5"
                                    class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"
                                    :class="(isItemLocked(item) || isPrScopeLocked()) ? 'cursor-not-allowed bg-slate-50 text-slate-600' : 'bg-white text-slate-900'"
                                    :style="itemFieldError(iIdx, 'quantity') ? 'border-color:#dc2626;' : ''"
                                >
                                <p
                                    x-show="itemFieldError(iIdx, 'quantity')"
                                    x-text="itemFieldError(iIdx, 'quantity')"
                                    :data-canvass-error-active="itemFieldError(iIdx, 'quantity') ? '1' : '0'"
                                    class="mt-1 text-xs font-semibold"
                                    style="color: #dc2626;"
                                ></p>
                            </div>
                        </div>
                    </div>

                    {{-- STEP 2: SUPPLIER QUOTATIONS --}}
                    <div class="border-t border-slate-100 pt-5">
                        <div class="mb-3.5 flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-start gap-2.5">
                                <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#0025cc] text-xs font-bold text-white">2</span>
                                <div>
                                    <h3 class="text-sm font-semibold text-slate-900">Supplier quotations</h3>
                                    <p class="text-xs text-slate-500" x-text="item.is_sole_source ? 'Sole Source enabled — 1 supplier required with justification.' : 'Add 2–3 suppliers. Each supplier can offer multiple brands.'"></p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <input type="hidden" :name="`items[${iIdx}][is_sole_source]`" :value="item.is_sole_source ? '1' : '0'">
                                <label
                                    class="inline-flex select-none items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold transition"
                                    :class="canToggleSoleSource(item) ? 'cursor-pointer' : 'cursor-not-allowed'"
                                    :style="!canToggleSoleSource(item)
                                        ? 'border-color:#e2e8f0;background:#f8fafc;color:#94a3b8;opacity:0.7;'
                                        : (item.is_sole_source
                                            ? 'border-color:#f59e0b;background:#fffbeb;color:#b45309;'
                                            : 'border-color:#cbd5e1;background:#ffffff;color:#475569;')"
                                    :title="!canToggleSoleSource(item)
                                        ? 'Item is locked'
                                        : 'Allow 1 supplier for exclusive distributor / sole-source items (requires justification)'"
                                >
                                    <input
                                        type="checkbox"
                                        x-model="item.is_sole_source"
                                        :disabled="!canToggleSoleSource(item)"
                                        @change="toggleSoleSource(item)"
                                        class="h-3.5 w-3.5 rounded border-slate-300 text-amber-600 focus:ring-amber-500 disabled:cursor-not-allowed"
                                    >
                                    <span>Sole Source (1 supplier)</span>
                                </label>

                                <button
                                    type="button"
                                    x-show="!isItemLocked(item)"
                                    @click="if (!item.is_sole_source && item.suppliers.length < 3) addSupplier(item)"
                                    :disabled="item.is_sole_source || item.suppliers.length >= 3"
                                    :aria-disabled="item.is_sole_source || item.suppliers.length >= 3"
                                    :title="item.is_sole_source ? 'Disabled while Sole Source is enabled' : (item.suppliers.length >= 3 ? 'Maximum of 3 suppliers per item reached' : 'Add another supplier (up to 3)')"
                                    class="inline-flex items-center gap-1 rounded-xl border px-3 py-1.5 text-xs font-semibold transition"
                                    :class="(item.is_sole_source || item.suppliers.length >= 3) ? 'cursor-not-allowed' : 'cursor-pointer hover:!bg-[#0025cc] hover:!text-white'"
                                    :style="(item.is_sole_source || item.suppliers.length >= 3)
                                        ? 'border-color:#e2e8f0;background:#f8fafc;color:#94a3b8;opacity:0.75;'
                                        : 'border-color:#0025cc;background:#ffffff;color:#0025cc;'"
                                >
                                    <span>+ Add supplier</span>
                                </button>
                            </div>
                        </div>

                        {{-- Sole Source Justification (required when Sole Source is enabled) --}}
                        <div
                            x-show="item.is_sole_source"
                            x-cloak
                            class="mb-3 rounded-xl border p-3.5"
                            style="border-color:#fde68a;background:#fffbeb;"
                        >
                            <label class="mb-1.5 flex items-center justify-between text-xs font-bold" style="color:#92400e;">
                                <span>Sole Source justification <span style="color:#dc2626;">*</span></span>
                                <span class="font-normal text-[11px]" style="color:#b45309;">Shown to School Admin during review</span>
                            </label>
                            <textarea
                                rows="2"
                                :name="`items[${iIdx}][sole_source_reason]`"
                                x-model="item.sole_source_reason"
                                :readonly="isItemLocked(item)"
                                maxlength="1000"
                                placeholder="Explain why only 1 supplier is available (e.g., exclusive distributor, proprietary brand/part, urgent local availability)..."
                                class="w-full rounded-lg border border-amber-300 px-3 py-2 text-xs outline-none focus:border-amber-500"
                                :class="isItemLocked(item) ? 'cursor-not-allowed bg-amber-50/70 text-slate-600' : 'bg-white text-slate-900'"
                                :style="itemFieldError(iIdx, 'sole_source_reason') ? 'border-color:#dc2626;' : ''"
                            ></textarea>
                            <p
                                x-show="itemFieldError(iIdx, 'sole_source_reason')"
                                x-text="itemFieldError(iIdx, 'sole_source_reason')"
                                :data-canvass-error-active="itemFieldError(iIdx, 'sole_source_reason') ? '1' : '0'"
                                class="mt-1 text-xs font-semibold"
                                style="color: #dc2626;"
                            ></p>
                        </div>

                        <p
                            x-show="itemFieldError(iIdx, 'suppliers_count')"
                            x-text="itemFieldError(iIdx, 'suppliers_count')"
                            :data-canvass-error-active="itemFieldError(iIdx, 'suppliers_count') ? '1' : '0'"
                            class="mb-2.5 text-xs font-semibold"
                            style="color: #dc2626;"
                        ></p>

                        {{-- Supplier Carousel Tabs with Completion Indicators --}}
                        <div class="mb-3 flex flex-wrap items-center gap-2">
                            <template x-for="(supTab, tIdx) in item.suppliers" :key="'tab-' + supTab._uid">
                                <button
                                    type="button"
                                    @click="item.activeSupplierIdx = tIdx"
                                    class="inline-flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-semibold transition"
                                    :style="supHasError(iIdx, tIdx)
                                        ? (item.activeSupplierIdx === tIdx
                                            ? 'border-color:#dc2626;background:#fef2f2;color:#b91c1c;'
                                            : 'border-color:#fca5a5;background:#fef2f2;color:#b91c1c;')
                                        : (item.activeSupplierIdx === tIdx
                                            ? 'border-color:#0025cc;background:#eff6ff;color:#0025cc;'
                                            : 'border-color:#e2e8f0;background:#ffffff;color:#475569;')"
                                >
                                    <span
                                        class="inline-flex h-4 w-4 shrink-0 items-center justify-center rounded-full text-[10px] font-bold"
                                        :style="supHasError(iIdx, tIdx) || supplierStatus(item, supTab) === 'error'
                                            ? 'background:#dc2626;color:#ffffff;'
                                            : (supplierStatus(item, supTab) === 'valid'
                                                ? 'background:#16a34a;color:#ffffff;'
                                                : 'background:#e2e8f0;color:#64748b;')"
                                        x-text="(supHasError(iIdx, tIdx) || supplierStatus(item, supTab) === 'error') ? '!' : (supplierStatus(item, supTab) === 'valid' ? '✓' : (tIdx + 1))"
                                    ></span>
                                    <span class="max-w-[160px] truncate" x-text="supTab.supplier_id ? ('Supplier ' + (tIdx + 1) + ' · ' + supplierName(supTab.supplier_id)) : ('Supplier ' + (tIdx + 1))"></span>
                                </button>
                            </template>
                        </div>

                        <div class="space-y-4">
                            <template x-for="(sup, sIdx) in item.suppliers" :key="sup._uid">
                                <div x-show="item.activeSupplierIdx === sIdx" class="rounded-xl border border-slate-200 bg-white p-4">
                                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400" x-text="'Supplier ' + (sIdx + 1)"></span>
                                        <button
                                            type="button"
                                            x-show="!isItemLocked(item) && item.suppliers.length > (item.is_sole_source ? 1 : 2)"
                                            @click="removeSupplier(item, sIdx)"
                                            class="inline-flex items-center gap-1 rounded-xl border px-2.5 py-1 text-xs font-semibold transition hover:!border-[#dc2626] hover:!bg-[#dc2626] hover:!text-white"
                                            style="background: #fef2f2; border-color: #fecaca; color: #dc2626;"
                                        >
                                            Remove supplier
                                        </button>
                                    </div>

                                    <div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                                        <div
                                            class="relative w-full"
                                            x-data="{ open: false, q: '' }"
                                            @click.outside="open = false"
                                            @keydown.escape.window="open = false"
                                        >
                                            <label class="mb-1.5 block text-xs font-medium text-slate-600">
                                                Supplier name <span style="color: #dc2626;">*</span>
                                            </label>
                                            <input type="hidden" :name="`items[${iIdx}][suppliers][${sIdx}][supplier_id]`" :value="sup.supplier_id">
                                            <button
                                                type="button"
                                                :disabled="isItemLocked(item)"
                                                @click="if (!isItemLocked(item)) { open = !open; if (open) $nextTick(() => $refs.supSearch?.focus()); }"
                                                class="flex w-full items-center justify-between rounded-xl border border-slate-300 px-3 py-2 text-left text-sm outline-none transition focus:border-blue-500 disabled:cursor-not-allowed"
                                                :class="isItemLocked(item) ? 'bg-slate-50 text-slate-600' : (sup.supplier_id ? 'bg-white text-slate-900' : 'bg-white text-slate-400')"
                                                :style="supFieldError(iIdx, sIdx, 'supplier_id') ? 'border-color:#dc2626;' : ''"
                                            >
                                                <span class="truncate" x-text="sup.supplier_id ? supplierName(sup.supplier_id) : 'Select supplier'"></span>
                                                <svg class="ml-2 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                            </button>
                                            <p
                                                x-show="supFieldError(iIdx, sIdx, 'supplier_id')"
                                                x-text="supFieldError(iIdx, sIdx, 'supplier_id')"
                                                :data-canvass-error-active="supFieldError(iIdx, sIdx, 'supplier_id') ? '1' : '0'"
                                                class="mt-1 text-xs font-semibold"
                                                style="color: #dc2626;"
                                            ></p>

                                            <template x-if="open">
                                            <div
                                                class="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                            >
                                                <div class="border-b border-slate-100 p-2.5">
                                                    <input
                                                        type="text"
                                                        x-ref="supSearch"
                                                        x-model="q"
                                                        placeholder="Search..."
                                                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                                    >
                                                </div>

                                                <div class="max-h-56 overflow-y-auto py-1">
                                                    <button
                                                        type="button"
                                                        @click="sup.supplier_id = ''; open = false; q = ''"
                                                        class="block w-full px-3.5 py-2 text-left text-sm text-slate-500 transition hover:bg-slate-50"
                                                    >
                                                        Select supplier
                                                    </button>
                                                    <template x-for="opt in filterList(suppliers, q)" :key="opt.id">
                                                        <button
                                                            type="button"
                                                            :disabled="isSupplierTaken(item, sIdx, opt.id)"
                                                            @click="sup.supplier_id = opt.id; open = false; q = ''"
                                                            class="flex w-full items-center justify-between px-3.5 py-2 text-left text-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-45"
                                                            :class="String(sup.supplier_id) === String(opt.id) ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-800'"
                                                        >
                                                            <span class="truncate" x-text="opt.name + (opt.blacklisted ? ' (Blacklisted)' : '')"></span>
                                                            <span x-show="String(sup.supplier_id) === String(opt.id)" class="ml-2 text-xs text-blue-600">✓</span>
                                                        </button>
                                                    </template>
                                                    <p x-show="filterList(suppliers, q).length === 0" class="px-3.5 py-3 text-center text-xs text-slate-400">No matching suppliers</p>
                                                </div>

                                                <div class="border-t border-slate-100 bg-white p-2.5">
                                                    <button
                                                        type="button"
                                                        @click="open = false; openAddSupplierModal(sup)"
                                                        class="flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#0025cc] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#001db3]"
                                                    >
                                                        <span>+ Add supplier</span>
                                                    </button>
                                                </div>
                                            </div>
                                            </template>

                                            <template x-if="supplierWarning(sup.supplier_id)">
                                                <p class="mt-1 text-[11px] font-medium text-amber-700" x-text="supplierWarning(sup.supplier_id)"></p>
                                            </template>
                                        </div>

                                        <div
                                            class="relative w-full"
                                            x-data="{ open: false, q: '' }"
                                            @click.outside="open = false"
                                            @keydown.escape.window="open = false"
                                        >
                                            <label class="mb-1.5 block text-xs font-medium text-slate-600">
                                                Payment method <span style="color: #dc2626;">*</span>
                                            </label>
                                            <input type="hidden" :name="`items[${iIdx}][suppliers][${sIdx}][payment_method]`" :value="sup.payment_method">
                                            <button
                                                type="button"
                                                :disabled="isItemLocked(item)"
                                                @click="if (!isItemLocked(item)) { open = !open; if (open) $nextTick(() => $refs.pmSearch?.focus()); }"
                                                class="flex w-full items-center justify-between rounded-xl border border-slate-300 px-3 py-2 text-left text-sm outline-none transition focus:border-blue-500 disabled:cursor-not-allowed"
                                                :class="isItemLocked(item) ? 'bg-slate-50 text-slate-600' : (sup.payment_method ? 'bg-white text-slate-900' : 'bg-white text-slate-400')"
                                                :style="supFieldError(iIdx, sIdx, 'payment_method') ? 'border-color:#dc2626;' : ''"
                                            >
                                                <span class="truncate" x-text="paymentMethodLabel(sup.payment_method)"></span>
                                                <svg class="ml-2 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                            </button>
                                            <p
                                                x-show="supFieldError(iIdx, sIdx, 'payment_method')"
                                                x-text="supFieldError(iIdx, sIdx, 'payment_method')"
                                                :data-canvass-error-active="supFieldError(iIdx, sIdx, 'payment_method') ? '1' : '0'"
                                                class="mt-1 text-xs font-semibold"
                                                style="color: #dc2626;"
                                            ></p>

                                            <template x-if="open">
                                            <div
                                                class="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                            >
                                                <div class="border-b border-slate-100 p-2.5">
                                                    <input
                                                        type="text"
                                                        x-ref="pmSearch"
                                                        x-model="q"
                                                        placeholder="Search payment methods..."
                                                        class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                                    >
                                                </div>

                                                <div class="max-h-52 overflow-y-auto py-1">
                                                    <button
                                                        type="button"
                                                        @click="sup.payment_method = ''; open = false; q = ''"
                                                        class="block w-full px-3.5 py-2 text-left text-sm text-slate-500 transition hover:bg-slate-50"
                                                    >
                                                        Select payment method
                                                    </button>
                                                    <template x-for="pm in filterPaymentMethods(q)" :key="pm.code">
                                                        <button
                                                            type="button"
                                                            @click="sup.payment_method = pm.code; open = false; q = ''"
                                                            class="flex w-full items-center justify-between px-3.5 py-2 text-left text-sm transition hover:bg-blue-50"
                                                            :class="String(sup.payment_method) === String(pm.code) ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-800'"
                                                        >
                                                            <span class="truncate" x-text="pm.label"></span>
                                                            <span x-show="String(sup.payment_method) === String(pm.code)" class="ml-2 text-xs text-blue-600">✓</span>
                                                        </button>
                                                    </template>
                                                    <p x-show="filterPaymentMethods(q).length === 0" class="px-3.5 py-3 text-center text-xs text-slate-400">No matching payment methods</p>
                                                </div>

                                                <div class="border-t border-slate-100 bg-white p-2.5">
                                                    <button
                                                        type="button"
                                                        @click="open = false; openAddPaymentMethodModal(sup)"
                                                        class="flex w-full items-center justify-center gap-1.5 rounded-xl bg-[#0025cc] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#001db3]"
                                                    >
                                                        <span>+ Add payment method</span>
                                                    </button>
                                                </div>
                                            </div>
                                            </template>

                                            <p x-show="sup.payment_method" class="mt-1 text-[11px] text-slate-500" x-text="paymentMethodHint(sup.payment_method)"></p>
                                        </div>
                                    </div>

                                    {{-- BRAND OFFERS --}}
                                    <div class="space-y-3">
                                        <template x-for="(offer, oIdx) in sup.offers" :key="offer._uid">
                                            <div class="rounded-xl border border-slate-200/80 bg-slate-50/60 p-4">
                                                <div class="mb-3 flex items-center justify-between">
                                                    <span class="text-xs font-bold text-slate-700" x-text="'Brand offer ' + (oIdx + 1)"></span>
                                                    <button
                                                        type="button"
                                                        x-show="!isItemLocked(item) && sup.offers.length > 1"
                                                        @click="removeOffer(item, sup, oIdx)"
                                                        class="text-xs font-semibold hover:underline"
                                                        style="color: #dc2626;"
                                                    >
                                                        Remove
                                                    </button>
                                                </div>

                                                <div class="grid grid-cols-1 items-start gap-3 sm:grid-cols-12">
                                                    {{-- BRAND SEARCHABLE + QUICK-ADD DROPDOWN --}}
                                                    <div
                                                        class="relative sm:col-span-5"
                                                        x-data="{ open: false, q: '', newName: '', busy: false, err: '' }"
                                                        @click.outside="open = false"
                                                        @keydown.escape.window="open = false"
                                                    >
                                                        <label class="mb-1.5 block text-xs font-medium text-slate-600">Brand <span style="color: #dc2626;">*</span></label>
                                                        <input type="hidden" :name="`items[${iIdx}][suppliers][${sIdx}][offers][${oIdx}][brand_id]`" :value="offer.brand_id">
                                                        <button
                                                            type="button"
                                                            :disabled="isItemLocked(item)"
                                                            @click="if (!isItemLocked(item)) { open = !open; if (open) $nextTick(() => $refs.brandSearch?.focus()); }"
                                                            class="flex w-full items-center justify-between rounded-xl border border-slate-300 px-3 py-2 text-left text-sm outline-none transition focus:border-blue-500 disabled:cursor-not-allowed"
                                                            :class="isItemLocked(item) ? 'bg-slate-50 text-slate-600' : (offer.brand_id ? 'bg-white text-slate-900' : 'bg-white text-slate-400')"
                                                            :style="offerFieldError(iIdx, sIdx, oIdx, 'brand_id') ? 'border-color:#dc2626;' : ''"
                                                        >
                                                            <span class="truncate" x-text="offer.brand_id ? brandName(offer.brand_id) : 'Select brand'"></span>
                                                            <svg class="ml-2 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                                        </button>
                                                        <p
                                                            x-show="offerFieldError(iIdx, sIdx, oIdx, 'brand_id')"
                                                            x-text="offerFieldError(iIdx, sIdx, oIdx, 'brand_id')"
                                                            :data-canvass-error-active="offerFieldError(iIdx, sIdx, oIdx, 'brand_id') ? '1' : '0'"
                                                            class="mt-1 text-xs font-semibold"
                                                            style="color: #dc2626;"
                                                        ></p>

                                                        <template x-if="open">
                                                        <div
                                                            class="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                                        >
                                                            <div class="border-b border-slate-100 p-2.5">
                                                                <input
                                                                    type="text"
                                                                    x-ref="brandSearch"
                                                                    x-model="q"
                                                                    placeholder="Search brands..."
                                                                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                                                >
                                                            </div>
                                                            <div class="max-h-52 overflow-y-auto py-1">
                                                                <template x-for="b in filterList(brands, q)" :key="b.id">
                                                                    <button
                                                                        type="button"
                                                                        :disabled="brandTakenForOfferIndex(item, sup, oIdx, b.id) > 0"
                                                                        @click="if (brandTakenForOfferIndex(item, sup, oIdx, b.id) === 0) { offer.brand_id = b.id; open = false; q = ''; }"
                                                                        class="flex w-full items-center justify-between px-3.5 py-2 text-left text-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-45"
                                                                        :class="String(offer.brand_id) === String(b.id) ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-800'"
                                                                    >
                                                                        <span class="truncate" x-text="b.name"></span>
                                                                        <span x-show="String(offer.brand_id) === String(b.id)" class="text-xs text-blue-600">✓</span>
                                                                        <span x-show="brandTakenForOfferIndex(item, sup, oIdx, b.id) > 0" class="ml-2 shrink-0 text-[11px] font-medium text-slate-400" x-text="'In Offer ' + brandTakenForOfferIndex(item, sup, oIdx, b.id)"></span>
                                                                    </button>
                                                                </template>
                                                                <p x-show="filterList(brands, q).length === 0" class="px-3.5 py-3 text-center text-xs text-slate-400">No matching brands</p>
                                                            </div>
                                                            <div class="border-t border-slate-100 bg-slate-50/70 p-2.5">
                                                                <p class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Add new brand</p>
                                                                <div class="flex items-center gap-2">
                                                                    <input
                                                                        type="text"
                                                                        x-model="newName"
                                                                        @keydown.enter.prevent="if (existingBrandTakenIndex(item, sup, oIdx, newName) === 0) quickAdd('brand', newName, (r) => { offer.brand_id = r.id; newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                                        placeholder="New brand name"
                                                                        class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500"
                                                                    >
                                                                    <button
                                                                        type="button"
                                                                        :disabled="busy || !newName.trim() || existingBrandTakenIndex(item, sup, oIdx, newName) > 0"
                                                                        @click="if (existingBrandTakenIndex(item, sup, oIdx, newName) === 0) quickAdd('brand', newName, (r) => { offer.brand_id = r.id; newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                                        class="shrink-0 rounded-xl px-3.5 py-1.5 text-xs font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-50"
                                                                        :style="existingBrandTakenIndex(item, sup, oIdx, newName) > 0 ? 'background:#94a3b8;' : (findExisting('brand', newName) ? 'background:#d97706;' : 'background:#0025cc;')"
                                                                    >
                                                                        <span x-text="busy ? '...' : (existingBrandTakenIndex(item, sup, oIdx, newName) > 0 ? 'Already added' : (findExisting('brand', newName) ? 'Use existing' : 'Add'))"></span>
                                                                    </button>
                                                                </div>
                                                                <p x-show="existingBrandTakenIndex(item, sup, oIdx, newName) > 0" class="mt-1 text-[11px] font-medium" style="color:#dc2626;" x-text="'Already added in Offer ' + existingBrandTakenIndex(item, sup, oIdx, newName) + ' with this unit.'"></p>
                                                                <p x-show="existingBrandTakenIndex(item, sup, oIdx, newName) === 0 && findExisting('brand', newName)" class="mt-1 text-[11px] font-medium" style="color:#b45309;">Already exists — click “Use existing” to select it.</p>
                                                                <p x-show="err" x-text="err" class="mt-1 text-[11px] font-medium text-rose-600"></p>
                                                            </div>
                                                        </div>
                                                        </template>
                                                    </div>

                                                    {{-- UNIT SEARCHABLE + QUICK-ADD DROPDOWN --}}
                                                    <div
                                                        class="relative sm:col-span-3"
                                                        x-data="{ open: false, q: '', newName: '', busy: false, err: '' }"
                                                        @click.outside="open = false"
                                                        @keydown.escape.window="open = false"
                                                    >
                                                        <label class="mb-1.5 block text-xs font-medium text-slate-600">Sold as <span style="color: #dc2626;">*</span></label>
                                                        <input type="hidden" :name="`items[${iIdx}][suppliers][${sIdx}][offers][${oIdx}][offer_uom_id]`" :value="offer.offer_uom_id">
                                                        <button
                                                            type="button"
                                                            :disabled="isItemLocked(item)"
                                                            @click="if (!isItemLocked(item)) { open = !open; if (open) $nextTick(() => $refs.soldAsSearch?.focus()); }"
                                                            class="flex w-full items-center justify-between rounded-xl border border-slate-300 px-3 py-2 text-left text-sm outline-none transition focus:border-blue-500 disabled:cursor-not-allowed"
                                                            :class="isItemLocked(item) ? 'bg-slate-50 text-slate-600' : (offer.offer_uom_id ? 'bg-white text-slate-900' : 'bg-white text-slate-400')"
                                                            :style="offerFieldError(iIdx, sIdx, oIdx, 'offer_uom_id') ? 'border-color:#dc2626;' : ''"
                                                        >
                                                            <span class="truncate" x-text="offer.offer_uom_id ? uomName(offer.offer_uom_id) : 'Select unit'"></span>
                                                            <svg class="ml-2 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd"/></svg>
                                                        </button>
                                                        <p
                                                            x-show="offerFieldError(iIdx, sIdx, oIdx, 'offer_uom_id')"
                                                            x-text="offerFieldError(iIdx, sIdx, oIdx, 'offer_uom_id')"
                                                            :data-canvass-error-active="offerFieldError(iIdx, sIdx, oIdx, 'offer_uom_id') ? '1' : '0'"
                                                            class="mt-1 text-xs font-semibold"
                                                            style="color: #dc2626;"
                                                        ></p>

                                                        <template x-if="open">
                                                        <div
                                                            class="absolute left-0 right-0 z-40 mt-1.5 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xl"
                                                        >
                                                            <div class="border-b border-slate-100 p-2.5">
                                                                <input
                                                                    type="text"
                                                                    x-ref="soldAsSearch"
                                                                    x-model="q"
                                                                    placeholder="Search units..."
                                                                    class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                                                >
                                                            </div>
                                                            <div class="max-h-52 overflow-y-auto py-1">
                                                                <template x-for="u in filterList(uoms, q)" :key="u.id">
                                                                    <button
                                                                        type="button"
                                                                        :disabled="uomTakenForOfferIndex(sup, oIdx, u.id) > 0"
                                                                        @click="if (uomTakenForOfferIndex(sup, oIdx, u.id) === 0) { offer.offer_uom_id = u.id; if (String(offer.offer_uom_id) === String(item.uom_id)) offer.units_per_pack = '1'; open = false; q = ''; }"
                                                                        class="flex w-full items-center justify-between px-3.5 py-2 text-left text-sm transition hover:bg-blue-50 disabled:cursor-not-allowed disabled:opacity-45"
                                                                        :class="String(offer.offer_uom_id) === String(u.id) ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-800'"
                                                                    >
                                                                        <span class="truncate" x-text="u.name"></span>
                                                                        <span x-show="String(offer.offer_uom_id) === String(u.id)" class="text-xs text-blue-600">✓</span>
                                                                        <span x-show="uomTakenForOfferIndex(sup, oIdx, u.id) > 0" class="ml-2 shrink-0 text-[11px] font-medium text-slate-400" x-text="'In Offer ' + uomTakenForOfferIndex(sup, oIdx, u.id)"></span>
                                                                    </button>
                                                                </template>
                                                                <p x-show="filterList(uoms, q).length === 0" class="px-3.5 py-3 text-center text-xs text-slate-400">No matching units</p>
                                                            </div>
                                                            <div class="border-t border-slate-100 bg-slate-50/70 p-2.5">
                                                                <p class="mb-1.5 text-[10px] font-bold uppercase tracking-wider text-slate-400">Add new unit</p>
                                                                <div class="flex items-center gap-2">
                                                                    <input
                                                                        type="text"
                                                                        x-model="newName"
                                                                        @keydown.enter.prevent="quickAdd('uom', newName, (r) => { offer.offer_uom_id = r.id; if (String(offer.offer_uom_id) === String(item.uom_id)) offer.units_per_pack = '1'; newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                                        placeholder="New unit name"
                                                                        class="min-w-0 flex-1 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500"
                                                                    >
                                                                    <button
                                                                        type="button"
                                                                        :disabled="busy || !newName.trim()"
                                                                        @click="quickAdd('uom', newName, (r) => { offer.offer_uom_id = r.id; if (String(offer.offer_uom_id) === String(item.uom_id)) offer.units_per_pack = '1'; newName = ''; q = ''; open = false; }, (e) => err = e, (b) => busy = b)"
                                                                        class="shrink-0 rounded-xl px-3.5 py-1.5 text-xs font-semibold text-white transition disabled:opacity-50"
                                                                        :style="findExisting('uom', newName) ? 'background:#d97706;' : 'background:#0025cc;'"
                                                                    >
                                                                        <span x-text="busy ? '...' : (findExisting('uom', newName) ? 'Use existing' : 'Add')"></span>
                                                                    </button>
                                                                </div>
                                                                <p x-show="findExisting('uom', newName)" class="mt-1 text-[11px] font-medium" style="color:#b45309;">Already exists — click “Use existing” to select it.</p>
                                                                <p x-show="err" x-text="err" class="mt-1 text-[11px] font-medium text-rose-600"></p>
                                                            </div>
                                                        </div>
                                                        </template>
                                                    </div>

                                                    <div class="sm:col-span-4">
                                                        <label class="mb-1.5 block text-xs font-medium text-slate-600">Unit cost <span style="color: #dc2626;">*</span></label>
                                                        <input
                                                            type="number"
                                                            min="0"
                                                            step="0.01"
                                                            :name="`items[${iIdx}][suppliers][${sIdx}][offers][${oIdx}][unit_price]`"
                                                            x-model="offer.unit_price"
                                                            :readonly="isItemLocked(item)"
                                                            placeholder="0.00"
                                                            class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm outline-none focus:border-blue-500"
                                                            :class="isItemLocked(item) ? 'cursor-not-allowed bg-slate-50 text-slate-600' : 'bg-white text-slate-900'"
                                                            :style="offerFieldError(iIdx, sIdx, oIdx, 'unit_price') ? 'border-color:#dc2626;' : ''"
                                                        >
                                                        <p
                                                            x-show="offerFieldError(iIdx, sIdx, oIdx, 'unit_price')"
                                                            x-text="offerFieldError(iIdx, sIdx, oIdx, 'unit_price')"
                                                            :data-canvass-error-active="offerFieldError(iIdx, sIdx, oIdx, 'unit_price') ? '1' : '0'"
                                                            class="mt-1 text-xs font-semibold"
                                                            style="color: #dc2626;"
                                                        ></p>
                                                    </div>
                                                </div>

                                                {{-- Pack / Box conversion input (shown for pcs->box, box->box, and box->pcs) --}}
                                                <div
                                                    x-show="offerNeedsPackInput(item, offer)"
                                                    class="mt-3 rounded-lg border border-blue-100 bg-blue-50/60 px-3 py-2.5"
                                                >
                                                    <div class="flex flex-wrap items-center gap-3">
                                                        <label class="text-xs font-medium text-blue-900">
                                                            <span x-html="offerPackPrompt(item, offer)"></span> <span style="color: #dc2626;">*</span>
                                                        </label>
                                                        <input
                                                            type="number"
                                                            min="1"
                                                            step="1"
                                                            :name="`items[${iIdx}][suppliers][${sIdx}][offers][${oIdx}][units_per_pack]`"
                                                            x-model="offer.units_per_pack"
                                                            :readonly="isItemLocked(item)"
                                                            class="w-28 rounded-lg border border-blue-200 px-2.5 py-1 text-sm outline-none focus:border-blue-500"
                                                            :class="isItemLocked(item) ? 'cursor-not-allowed bg-slate-50 text-slate-600' : 'bg-white text-slate-900'"
                                                            :style="offerFieldError(iIdx, sIdx, oIdx, 'units_per_pack') ? 'border-color:#dc2626;' : ''"
                                                        >
                                                        <span class="text-[11px] text-blue-700/80" x-show="offerPackDirection(item, offer) === 'pack_same' || offerPackDirection(item, offer) === 'req_to_pack'">
                                                            Shown on all procurement forms &amp; unpacked into individual inventory items.
                                                        </span>
                                                    </div>
                                                    <p
                                                        x-show="offerFieldError(iIdx, sIdx, oIdx, 'units_per_pack')"
                                                        x-text="offerFieldError(iIdx, sIdx, oIdx, 'units_per_pack')"
                                                        :data-canvass-error-active="offerFieldError(iIdx, sIdx, oIdx, 'units_per_pack') ? '1' : '0'"
                                                        class="mt-1 text-xs font-semibold"
                                                        style="color: #dc2626;"
                                                    ></p>
                                                </div>
                                                <template x-if="!offerNeedsPackInput(item, offer)">
                                                    <input type="hidden" :name="`items[${iIdx}][suppliers][${sIdx}][offers][${oIdx}][units_per_pack]`" value="1">
                                                </template>

                                                {{-- Duplicate Brand + Unit warning --}}
                                                <p
                                                    x-show="isDuplicateOffer(sup, oIdx)"
                                                    :data-canvass-error-active="isDuplicateOffer(sup, oIdx) ? '1' : '0'"
                                                    class="mt-2 text-xs font-semibold"
                                                    style="color: #dc2626;"
                                                >
                                                    Duplicate brand and unit combination under this supplier.
                                                </p>

                                                {{-- Live estimate bar --}}
                                                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200/70 bg-white px-3.5 py-2 text-xs">
                                                    <span class="text-slate-500">
                                                        <span>Estimated total</span>
                                                        <span x-show="offerEstimateNote(item, offer)" class="ml-1 text-[11px] text-slate-400" x-text="offerEstimateNote(item, offer)"></span>
                                                    </span>
                                                    <span class="font-bold tabular-nums text-slate-900" x-text="offerEstimateText(item, offer)"></span>
                                                </div>
                                            </div>
                                        </template>
                                    </div>

                                    <div class="mt-3.5 flex items-center justify-between">
                                        <span class="text-xs font-medium text-slate-400" x-text="sup.offers.length + ' / 5 brand offers'"></span>
                                        <button
                                            type="button"
                                            x-show="!isItemLocked(item)"
                                            @click="addOffer(item, sup)"
                                            :disabled="sup.offers.length >= 5"
                                            class="inline-flex items-center gap-1 rounded-xl border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:!border-[#0025cc] hover:!bg-[#0025cc] hover:!text-white disabled:cursor-not-allowed disabled:border-slate-200 disabled:text-slate-400 disabled:hover:!border-slate-200 disabled:hover:!bg-white disabled:hover:!text-slate-400"
                                        >
                                            <span>+ Add another brand</span>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        {{-- Live Compact Price Comparison Strip (hidden for Sole Source) --}}
                        <div
                            x-show="!item.is_sole_source && itemComparisonSummary(item).length > 0"
                            x-cloak
                            class="mt-3 rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-3"
                        >
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Live Price Comparison</span>
                                <span class="text-[11px] text-slate-500" x-text="itemComparisonSummary(item).length + ' priced supplier' + (itemComparisonSummary(item).length === 1 ? '' : 's')"></span>
                            </div>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                <template x-for="row in itemComparisonSummary(item)" :key="'cmp-' + row.supplierIdx">
                                    <button
                                        type="button"
                                        @click="item.activeSupplierIdx = row.supplierIdx"
                                        class="flex items-center justify-between gap-2 rounded-lg border px-3 py-2 text-left transition hover:border-blue-300"
                                        :style="row.isLowest
                                            ? 'border-color:#86efac;background:#f0fdf4;'
                                            : 'border-color:#e2e8f0;background:#ffffff;'"
                                    >
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <span class="truncate text-xs font-bold text-slate-900" x-text="row.supplierName"></span>
                                                <span
                                                    x-show="row.isLowest"
                                                    class="shrink-0 rounded px-1.5 py-0.5 text-[9px] font-bold uppercase"
                                                    style="background:#dcfce7;color:#15803d;"
                                                >Lowest</span>
                                            </div>
                                            <div class="truncate text-[11px] text-slate-500" x-text="row.brandName + ' · ' + row.unitLabel"></div>
                                        </div>
                                        <div class="shrink-0 text-right">
                                            <div class="text-xs font-bold tabular-nums text-slate-900" x-text="row.totalFormatted"></div>
                                            <div class="text-[10px] tabular-nums text-slate-500" x-text="row.unitPriceFormatted"></div>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Supplier Carousel Prev / Next Controls (hidden for Sole Source) --}}
                        <div x-show="!item.is_sole_source" class="mt-3 flex items-center justify-between gap-3">
                            <button
                                type="button"
                                @click="if (item.activeSupplierIdx > 0) item.activeSupplierIdx--"
                                :disabled="item.activeSupplierIdx === 0"
                                title="Previous supplier"
                                aria-label="Previous supplier"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-600 disabled:cursor-not-allowed disabled:opacity-45"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5"/>
                                </svg>
                            </button>
                            <span class="text-xs font-semibold text-slate-700" x-text="'Supplier ' + (item.activeSupplierIdx + 1) + ' of ' + item.suppliers.length"></span>
                            <button
                                type="button"
                                @click="if (item.activeSupplierIdx < item.suppliers.length - 1) item.activeSupplierIdx++"
                                :disabled="item.activeSupplierIdx >= item.suppliers.length - 1"
                                title="Next supplier"
                                aria-label="Next supplier"
                                class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-white transition hover:opacity-90 disabled:cursor-not-allowed"
                                :style="item.activeSupplierIdx >= item.suppliers.length - 1 ? 'background:#e2e8f0;color:#94a3b8;' : 'background:#0025cc;color:#ffffff;'"
                            >
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                </svg>
                            </button>
                        </div>

                        <!--<p class="mt-3 text-[11px] leading-relaxed text-slate-500">
                            Add each supplier once, then add up to 10 brand offers under that supplier. A brand and unit combination can only be listed once per supplier. If an offer uses a different unit, enter the number of requested units per offer unit. Estimates round up to whole offer units.
                        </p>-->
                    </div>
                </div>
            </div>
        </template>

        {{-- PURPOSE & CANVASS ATTACHMENTS CARD (collapsible) --}}
        <div class="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
            <div
                @click="purposeCardOpen = !purposeCardOpen"
                class="flex cursor-pointer flex-wrap items-center justify-between gap-3 select-none"
            >
                <div class="flex flex-wrap items-center gap-2.5">
                    <span class="text-sm font-bold text-slate-900">Purpose &amp; Canvass Attachments <span style="color: #dc2626;">*</span></span>
                    <span
                        x-show="String(purpose || '').trim() && totalAttachmentCount() > 0"
                        x-cloak
                        class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold"
                        style="background:#ecfdf5;color:#059669;"
                    >✓ Ready</span>
                    <span
                        x-show="purposeError || attachmentError"
                        x-cloak
                        class="inline-flex items-center rounded-md px-2 py-0.5 text-xs font-semibold"
                        style="background:#fef2f2;color:#dc2626;"
                    >Required</span>
                    <span
                        class="inline-flex items-center rounded-md border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-semibold"
                        :class="totalAttachmentCount() > 0 ? 'text-blue-700' : 'text-slate-600'"
                        x-text="totalAttachmentCount() + (totalAttachmentCount() === 1 ? ' file' : ' files')"
                    ></span>
                </div>

                <button
                    type="button"
                    @click.stop="purposeCardOpen = !purposeCardOpen"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    <span x-text="purposeCardOpen ? 'Hide' : 'Edit Purpose & Files'"></span>
                    <svg class="h-3.5 w-3.5 transition-transform" :class="purposeCardOpen ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                </button>
            </div>

            <div x-show="purposeCardOpen" x-cloak class="mt-4 border-t border-slate-100 pt-4">
                <div>
                    <label class="mb-1.5 block text-xs font-semibold text-slate-700">Purpose <span style="color: #dc2626;">*</span></label>
                    <textarea
                        name="canvass_purpose"
                        x-ref="purposeInput"
                        x-model="purpose"
                        @input="purposeError = ''"
                        rows="2"
                        maxlength="2000"
                        placeholder="e.g. Classroom equipment replacement"
                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-800 outline-none focus:border-blue-500"
                        :style="purposeError ? 'border-color:#dc2626;' : ''"
                    ></textarea>
                    <p x-show="purposeError" x-text="purposeError" :data-canvass-error-active="purposeError ? '1' : '0'" class="mt-1 text-xs font-semibold" style="color: #dc2626;"></p>
                    <label class="mb-1.5 mt-1 block text-xs font-semibold text-slate-700">Note: <span class="font-normal text-slate-500">Carries into RIS</span></label>
                </div>

                <div class="mt-4">
                    <div class="mb-1.5 flex items-center justify-between gap-2">
                        <label class="block text-xs font-semibold text-slate-700">Canvass Attachments <span class="font-normal text-slate-500">(Quotations)</span> <span style="color: #dc2626;">*</span></label>
                        <span
                            class="text-xs font-semibold"
                            :class="totalAttachmentCount() > 0 ? 'text-blue-700' : 'text-slate-500'"
                            x-text="totalAttachmentCount() + (totalAttachmentCount() === 1 ? ' file' : ' files')"
                        ></span>
                    </div>
                    {{-- Hidden submitted input (always enabled so all attached files submit) --}}
                    <input
                        type="file"
                        x-ref="attachmentsInput"
                        name="canvass_attachments[]"
                        multiple
                        class="hidden"
                    >
                    {{-- Separate multi-file picker (reset after each pick so users can add files repeatedly) --}}
                    <input
                        type="file"
                        x-ref="attachmentsPicker"
                        multiple
                        accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.gif,.webp,.bmp,.tiff,.avif,.heic"
                        @change="addAttachments($event)"
                        class="hidden"
                    >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 transition hover:border-slate-400"
                        :style="attachmentError ? 'border-color:#dc2626;' : ''"
                        @dragover.prevent
                        @drop.prevent="if ($event.dataTransfer && $event.dataTransfer.files) addAttachments({ target: { files: $event.dataTransfer.files } })"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <button
                                type="button"
                                @click="$refs.attachmentsPicker && $refs.attachmentsPicker.click()"
                                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                            >
                                <span x-text="totalAttachmentCount() > 0 ? '+ Add More Files' : 'Choose Files'"></span>
                            </button>
                            <span
                                class="truncate text-xs text-slate-500"
                                x-text="selectedAttachments.length > 0
                                    ? (selectedAttachments.length + (selectedAttachments.length === 1 ? ' new file ready' : ' new files ready') + ' · Click any file below to preview in a new tab')
                                    : 'Select multiple files at once or drag & drop'"
                            ></span>
                        </div>
                        <span
                            x-show="totalAttachmentCount() > 0"
                            x-cloak
                            class="shrink-0 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-bold text-[#0025cc]"
                            x-text="totalAttachmentCount() + (totalAttachmentCount() === 1 ? ' file' : ' files')"
                        ></span>
                    </div>
                    <p class="mt-1.5 text-[11px] text-slate-500">
                        PDF, Word, or common image files (JPG, PNG, GIF, WEBP, BMP, TIFF, AVIF, HEIC) · At least 1 file required · Max 5 MB per file (50 MB total).
                    </p>
                    <p x-show="attachmentError" x-text="attachmentError" :data-canvass-error-active="attachmentError ? '1' : '0'" class="mt-1.5 text-xs font-semibold" style="color: #dc2626;"></p>

                    <template x-if="selectedAttachments.length > 0">
                        <ul class="mt-3 space-y-1.5">
                            <template x-for="(file, fIdx) in selectedAttachments" :key="file.name + '-' + file.size + '-' + fIdx">
                                <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                                    <a
                                        :href="selectedAttachmentUrls[fIdx] || '#'"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="min-w-0 truncate font-semibold text-[#0025cc] hover:underline"
                                        title="Open in new tab"
                                        x-text="file.name"
                                    ></a>
                                    <div class="flex shrink-0 items-center gap-3">
                                        <span class="text-slate-400" x-text="formatFileSize(file.size)"></span>
                                        <a
                                            :href="selectedAttachmentUrls[fIdx] || '#'"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="font-semibold text-[#0025cc] hover:underline"
                                        >
                                            View
                                        </a>
                                        <button
                                            type="button"
                                            @click="removeSelectedAttachment(fIdx)"
                                            class="font-semibold hover:underline"
                                            style="color: #dc2626;"
                                        >
                                            Remove
                                        </button>
                                    </div>
                                </li>
                            </template>
                        </ul>
                    </template>
                </div>

                @if ($attachments->isNotEmpty())
                    <div class="mt-4 space-y-1.5 border-t border-slate-100 pt-3">
                        <p class="text-xs font-semibold text-slate-700">Existing files ({{ $attachments->count() }})</p>
                        @foreach ($attachments as $att)
                            <div class="flex items-center justify-between gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs" data-existing-att-row="{{ $att->canvass_attachment_id }}">
                                <a
                                    href="{{ route($routePrefix.'.canvass.attachments.preview', $att->canvass_attachment_id) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="min-w-0 flex-1 truncate font-semibold text-[#0025cc] hover:underline"
                                    title="Open in new tab"
                                >
                                    {{ $att->canvass_attachment_original_name }}
                                </a>
                                <span class="shrink-0 text-slate-400">{{ number_format(($att->canvass_attachment_size ?? 0) / 1024, 1) }} KB</span>
                                <a
                                    href="{{ route($routePrefix.'.canvass.attachments.preview', $att->canvass_attachment_id) }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="shrink-0 font-semibold text-[#0025cc] hover:underline"
                                >
                                    View
                                </a>
                                <button
                                    type="button"
                                    onclick="deleteExistingCanvassAttachment('{{ route($routePrefix.'.canvass.attachments.destroy', $att->canvass_attachment_id) }}', {{ (int) $att->canvass_attachment_id }}, this)"
                                    class="shrink-0 rounded-md px-2 py-0.5 text-[11px] font-semibold text-rose-600 transition hover:bg-rose-50 hover:text-rose-700"
                                >
                                    Remove
                                </button>
                            </div>
                        @endforeach
                    </div>
                    <script>
                        window.deleteExistingCanvassAttachment = async function (url, attId, btn) {
                            if (!confirm('Remove this attachment from the canvass?')) return;
                            if (btn) btn.disabled = true;
                            try {
                                const token = document.querySelector('meta[name="csrf-token"]')?.content
                                    || document.querySelector('input[name="_token"]')?.value || '';
                                const res = await fetch(url, {
                                    method: 'DELETE',
                                    headers: {
                                        'X-CSRF-TOKEN': token,
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'Accept': 'application/json',
                                    },
                                    credentials: 'same-origin',
                                });
                                if (!res.ok) throw new Error('Could not remove attachment.');
                                document.querySelector('[data-existing-att-row="' + attId + '"]')?.remove();
                                window.dispatchEvent(new CustomEvent('canvass-attachment-removed'));
                            } catch (e) {
                                alert(e.message || 'Could not remove attachment.');
                                if (btn) btn.disabled = false;
                            }
                        };
                    </script>
                @endif
            </div>
        </div>

        {{-- PURCHASER SIGNATURE CARD (collapsible bar matching Image 3) --}}
        <div class="rounded-2xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-sm font-bold text-slate-900">Purchaser signature: <span style="color: #dc2626;">*</span></span>
                    <div
                        x-show="signatureData"
                        x-cloak
                        class="inline-flex items-center gap-2.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5"
                    >
                        <img
                            :src="signatureData"
                            alt="Purchaser signature"
                            class="h-7 w-auto max-w-[96px] object-contain"
                        >
                        <span
                            class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-xs font-semibold"
                            style="background:#ecfdf5;color:#059669;"
                        >✓ Ready</span>
                    </div>
                    <template x-if="!signatureData">
                        <span
                            :data-canvass-error-active="validationAttempted ? '1' : '0'"
                            class="inline-flex items-center rounded-md px-2.5 py-1 text-xs font-semibold"
                            :style="validationAttempted ? 'background:#fef2f2;color:#dc2626;' : 'background:#fffbeb;color:#b45309;'"
                        >Required before submitting</span>
                    </template>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="toggleSigPad()"
                        class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
                        x-text="sigPadOpen ? 'Hide signature pad' : 'Change / Draw signature'"
                    ></button>
                </div>
            </div>

            <div x-show="sigPadOpen" x-cloak class="mt-4 border-t border-slate-100 pt-4">
                <p class="text-xs text-slate-500">Sign in the box or attach a signature image. A signature is required before submitting.</p>

                @if ($savedSignatures->isNotEmpty())
                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <span class="text-[11px] font-semibold text-slate-500">Saved signatures:</span>
                        @foreach ($savedSignatures as $sig)
                            <button
                                type="button"
                                @click="applySavedSignature(@js($sig->preview_url))"
                                class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-medium text-slate-700 transition hover:border-blue-400 hover:bg-blue-50"
                            >
                                <img src="{{ $sig->preview_url }}" alt="" class="h-5 w-auto max-w-[60px] object-contain">
                                <span>{{ $sig->user_signature_label ?: 'Saved' }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif

                <div class="relative mt-3 overflow-hidden rounded-xl border-2 border-dashed border-slate-300 bg-white">
                    <canvas
                        x-ref="sigCanvas"
                        width="860"
                        height="160"
                        @pointerdown="startDraw($event)"
                        @pointermove="moveDraw($event)"
                        @pointerup="endDraw()"
                        @pointerleave="endDraw()"
                        class="h-40 w-full cursor-crosshair touch-none"
                    ></canvas>
                    <div
                        x-show="!signatureData"
                        class="pointer-events-none absolute inset-0 flex items-center justify-center text-xs text-slate-400"
                    >
                        Draw your signature here
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="clearSignature()"
                        class="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50"
                    >
                        Clear signature
                    </button>
                    <label class="inline-flex cursor-pointer items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 transition hover:bg-slate-50">
                        <span>Attach signature image</span>
                        <input
                            type="file"
                            name="canvass_signature_file"
                            accept="image/png,image/jpeg,image/webp"
                            @change="loadSignatureFile($event)"
                            class="hidden"
                        >
                    </label>
                    <span x-show="signatureData" class="text-xs font-medium text-emerald-700">✓ Signature ready</span>
                </div>
            </div>
        </div>

        {{-- BOTTOM ACTION BAR --}}
        <input type="hidden" name="attachments_modified" :value="existingAttachmentsModified ? '1' : '0'">
        <div class="flex flex-wrap items-center justify-end gap-3">
            <span
                x-cloak
                x-show="isReturnedRevision && !hasRevisionChanges()"
                class="text-xs font-medium text-amber-700"
            >
                Make at least one change before resubmitting for review.
            </span>

            <div class="ml-auto flex items-center gap-2.5">
                <button
                    type="button"
                    @click="submitForm('draft')"
                    class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50"
                >
                    Save for Later
                </button>
                <button
                    type="button"
                    @click="submitForm('submit')"
                    :disabled="!hasSelectedItem() || (isReturnedRevision && !hasRevisionChanges())"
                    :title="!hasSelectedItem() ? 'Select at least one item before submitting' : (isReturnedRevision && !hasRevisionChanges() ? 'Make at least one modification before resubmitting' : 'Submit for Review & Approval')"
                    class="rounded-xl px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition disabled:cursor-not-allowed disabled:opacity-50"
                    :style="(!hasSelectedItem() || (isReturnedRevision && !hasRevisionChanges()))
                        ? 'background:#94a3b8;color:#ffffff;'
                        : 'background:#0025cc;color:#ffffff;'"
                >
                    Submit for Review &amp; Approval
                </button>
            </div>
        </div>
    </form>

    {{-- PREVIEW REQUISITION SLIP MODAL (real RIS paper form) --}}
    @include('partials.ris-purchaser-sheet-styles')
    <template x-teleport="body">
        <div
            x-cloak
            x-show="previewModalOpen"
            x-transition.opacity
            @keydown.escape.window="previewModalOpen = false"
            @click.self="previewModalOpen = false"
            class="fixed inset-0 z-[250] flex items-center justify-center bg-black/60 p-4"
        >
            <div class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-lg font-semibold text-slate-900">Requisition Slip Preview</h3>
                        <p class="mt-0.5 text-xs text-slate-500" x-text="'Live preview · ' + previewTimestamp"></p>
                    </div>
                    <button
                        type="button"
                        @click="previewModalOpen = false"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                        aria-label="Close preview"
                    >
                        ✕
                    </button>
                </div>

                <div class="overflow-y-auto bg-slate-50/70 p-4 sm:p-6">
                    <div class="ris-original-form mx-auto bg-white shadow-sm">
                        <div class="ris-document-header">
                            <div class="ris-school-name">STI COLLEGE - ORMOC, INC.</div>
                            <div class="ris-document-title">REQUISITION SLIP</div>
                            <div class="ris-number-area">
                                <span class="ris-number-label">No.</span>
                                <span class="ris-number-line ris-value-line">&nbsp;</span>
                            </div>
                        </div>

                        <template x-if="previewModalOpen">
                        <table class="ris-items-table">
                            <thead>
                                <tr>
                                    <th rowspan="2" class="ris-item-column" style="width: 20%;">ITEM</th>
                                    <th rowspan="2" class="ris-brand-column" style="width: 13%;">BRAND</th>
                                    <th rowspan="2" class="ris-unit-column" style="width: 11%;">UNIT</th>
                                    <th rowspan="2" class="ris-supplier-column" style="width: 20%;">SUPPLIER</th>
                                    <th class="ris-quantity-header" style="width: 10%;">QUANTITY</th>
                                    <th rowspan="2" class="ris-unit-cost-column" style="width: 13%;">UNIT COST</th>
                                    <th rowspan="2" class="ris-amount-column" style="width: 13%;">AMOUNT</th>
                                </tr>
                                <tr>
                                    <th class="ris-requested-column" style="width: 10%;">REQUESTED</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(row, rIdx) in previewRisRows()" :key="rIdx">
                                    <tr>
                                        <template x-if="row.showItem">
                                            <td :rowspan="row.itemSpan" x-text="row.itemName"></td>
                                        </template>
                                        <td class="text-center" x-text="row.brand"></td>
                                        <td class="text-center" x-text="row.unit"></td>
                                        <template x-if="row.showSupplier">
                                            <td :rowspan="row.supplierSpan" x-text="row.supplier"></td>
                                        </template>
                                        <template x-if="row.showItem">
                                            <td :rowspan="row.itemSpan" class="text-center" x-text="row.requested"></td>
                                        </template>
                                        <td class="text-right" x-text="row.unitCost"></td>
                                        <td class="text-right" x-text="row.amount"></td>
                                    </tr>
                                </template>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="6" class="ris-total-label">TOTAL AMOUNT</td>
                                    <td class="ris-total-value" x-text="previewRisAmountTotalText()"></td>
                                </tr>
                            </tfoot>
                        </table>
                        </template>

                        <div class="ris-purpose-area">
                            <div class="ris-purpose-lined-wrap">
                                <div class="ris-purpose-label">PURPOSE</div>
                                <div class="ris-purpose-input" x-text="String(purpose || '').trim() || '\u00A0'"></div>
                            </div>
                        </div>

                        <div class="ris-signatures">
                            <div class="ris-signature-column">
                                <div class="ris-signature-label">Requested by:</div>
                                <div class="ris-signature-line ris-value-line relative flex items-end justify-center">
                                    <img
                                        x-show="signatureData"
                                        :src="signatureData"
                                        alt="Requested by signature"
                                        class="pointer-events-none absolute -top-4 left-1/2 max-h-12 -translate-x-1/2 object-contain"
                                    >
                                    <span class="relative z-10 text-xs font-medium text-slate-900" x-text="purchaserName"></span>
                                </div>
                                <div class="ris-date-label">Date:</div>
                                <div class="ris-date-line ris-value-line" x-text="previewDateText()"></div>
                            </div>
                            <div class="ris-signature-column">
                                <div class="ris-signature-label">Approved by:</div>
                                <div class="ris-signature-line ris-value-line">&nbsp;</div>
                                <div class="ris-date-label">Date:</div>
                                <div class="ris-date-line ris-value-line">&nbsp;</div>
                            </div>
                            <div class="ris-signature-column">
                                <div class="ris-signature-label">Issued by:</div>
                                <div class="ris-signature-line ris-value-line">&nbsp;</div>
                                <div class="ris-date-label">Date:</div>
                                <div class="ris-date-line ris-value-line">&nbsp;</div>
                            </div>
                            <div class="ris-signature-column">
                                <div class="ris-signature-label">Received by:</div>
                                <div class="ris-signature-line ris-value-line">&nbsp;</div>
                                <div class="ris-date-label">Date:</div>
                                <div class="ris-date-line ris-value-line">&nbsp;</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- CONFIRM REMOVE ITEM MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="removeItemModalOpen"
            @keydown.escape.window="if (removeItemModalOpen) cancelRemoveItem()"
            class="fixed inset-0 z-[260] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            @click.self="cancelRemoveItem()"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start gap-3.5 px-6 pt-6 pb-4">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" style="background: #fef2f2; color: #dc2626;">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-base font-bold text-slate-900" x-text="'Remove ' + pendingRemoveItemLabel + '?'"></h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                            This item already has entered details or supplier quotations. Removing it will permanently discard those entries from this canvass.
                        </p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        @click="cancelRemoveItem()"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="confirmRemoveItem()"
                        class="rounded-lg px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90"
                        style="background: #dc2626;"
                    >
                        Remove item
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- CONFIRM SWITCH TO SOLE SOURCE MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="soleSourceConfirmOpen"
            x-transition.opacity
            @keydown.escape.window="soleSourceConfirmOpen = false"
            @click.self="soleSourceConfirmOpen = false"
            class="fixed inset-0 z-[265] flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" @click.stop>
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Switch to Sole Source?</h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Pick the supplier to keep. Other quotations on this item will be removed.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="soleSourceConfirmOpen = false; pendingSoleSourceItem = null"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Close"
                    >
                        ×
                    </button>
                </div>

                <div class="px-6 py-4">
                    <template x-if="pendingSoleSourceItem">
                        <div class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200">
                            <template x-for="(sOpt, sOptIdx) in (pendingSoleSourceItem.suppliers || [])" :key="'ss-keep-' + sOpt._uid">
                                <label
                                    class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3 text-xs transition"
                                    :style="soleSourceKeepIdx === sOptIdx ? 'background:#eff6ff;' : 'background:#ffffff;'"
                                >
                                    <span class="flex min-w-0 items-center gap-3">
                                        <input
                                            type="radio"
                                            name="sole_source_keep_supplier"
                                            :value="sOptIdx"
                                            :checked="soleSourceKeepIdx === sOptIdx"
                                            @change="soleSourceKeepIdx = sOptIdx"
                                            class="h-4 w-4 border-slate-300 text-[#0025cc] focus:ring-[#0025cc]"
                                        >
                                        <span class="min-w-0">
                                            <span
                                                class="block truncate font-semibold"
                                                :class="soleSourceKeepIdx === sOptIdx ? 'text-[#0025cc]' : 'text-slate-800'"
                                                x-text="sOpt.supplier_id ? supplierName(sOpt.supplier_id) : ('Supplier ' + (sOptIdx + 1))"
                                            ></span>
                                            <span class="block text-[11px] text-slate-400" x-text="'Supplier ' + (sOptIdx + 1) + ' · ' + (sOpt.offers || []).length + ((sOpt.offers || []).length === 1 ? ' offer' : ' offers')"></span>
                                        </span>
                                    </span>
                                    <span
                                        x-show="soleSourceKeepIdx === sOptIdx"
                                        class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold"
                                        style="background:#dbeafe;color:#1d4ed8;"
                                    >Keep</span>
                                    <span
                                        x-show="soleSourceKeepIdx !== sOptIdx"
                                        class="shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-semibold"
                                        style="background:#fef2f2;color:#dc2626;"
                                    >Remove</span>
                                </label>
                            </template>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/80 px-6 py-3.5">
                    <button
                        type="button"
                        @click="soleSourceConfirmOpen = false; pendingSoleSourceItem = null"
                        class="rounded-lg px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-200/60 hover:text-slate-900"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="confirmSwitchToSoleSource()"
                        class="rounded-lg bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-800"
                    >
                        Switch to Sole Source
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- CONFIRM REMOVE SUPPLIER / BRAND OFFER MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="removeConfirmModal.open"
            @keydown.escape.window="if (removeConfirmModal.open) cancelRemoveAction()"
            class="fixed inset-0 z-[262] flex items-center justify-center bg-black/50 p-4"
            @click.self="cancelRemoveAction()"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start gap-3.5 px-6 pt-6 pb-4">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" style="background: #fef2f2; color: #dc2626;">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-base font-bold text-slate-900" x-text="removeConfirmModal.title"></h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600" x-text="removeConfirmModal.body"></p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        @click="cancelRemoveAction()"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        @click="confirmRemoveAction()"
                        class="rounded-lg px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90"
                        style="background: #dc2626;"
                        x-text="removeConfirmModal.confirmLabel"
                    ></button>
                </div>
            </div>
        </div>
    </template>

    {{-- CONFIRM SUBMIT CANVASS MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="submitConfirmModalOpen"
            x-transition.opacity
            @keydown.escape.window="if (submitConfirmModalOpen && !isSubmitting) submitConfirmModalOpen = false"
            class="fixed inset-0 z-[265] flex items-center justify-center bg-black/50 p-4"
            @click.self="if (!isSubmitting) submitConfirmModalOpen = false"
            role="dialog"
            aria-modal="true"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" @click.stop>
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Submit Purchase Canvass?</h3>
                        <p class="mt-0.5 text-xs text-slate-500">This will be sent to the School Administrator for review.</p>
                    </div>
                    <button
                        type="button"
                        :disabled="isSubmitting"
                        @click="submitConfirmModalOpen = false"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-40"
                        aria-label="Close"
                    >
                        ×
                    </button>
                </div>

                <div class="space-y-3 px-6 py-4">
                    <div class="divide-y divide-slate-100 overflow-hidden rounded-xl border border-slate-200 text-xs">
                        <div class="flex items-center justify-between gap-3 bg-slate-50/60 px-4 py-2.5">
                            <span class="text-slate-500">Sending to</span>
                            <span class="font-semibold text-[#0025cc]">School Administrator</span>
                        </div>
                        <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <span class="text-slate-500">Items</span>
                            <span class="font-semibold text-slate-900" x-text="items.length + (items.length === 1 ? ' item' : ' items')"></span>
                        </div>
                        <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <span class="text-slate-500">Urgency</span>
                            <span class="font-semibold" :style="urgency === 'Urgent' ? 'color:#dc2626;' : 'color:#0f172a;'" x-text="urgency"></span>
                        </div>
                        <div class="flex items-center justify-between gap-3 px-4 py-2.5">
                            <span class="text-slate-500">Attachments</span>
                            <span class="font-semibold text-slate-900" x-text="totalAttachmentCount() + (totalAttachmentCount() === 1 ? ' file' : ' files')"></span>
                        </div>
                        <div class="px-4 py-2.5">
                            <span class="text-slate-500">Purpose</span>
                            <p class="mt-0.5 line-clamp-2 font-medium text-slate-800" x-text="purpose"></p>
                        </div>
                    </div>

                    <template x-if="(items || []).some(it => it.is_sole_source)">
                        <div class="rounded-xl border border-amber-200 bg-amber-50/70 px-3.5 py-2.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold text-amber-800">Sole Source Justification</span>
                                <span
                                    class="text-[11px] font-semibold text-amber-700"
                                    x-text="(items || []).filter(it => it.is_sole_source).length + ((items || []).filter(it => it.is_sole_source).length === 1 ? ' item' : ' items')"
                                ></span>
                            </div>
                            <ul class="mt-1.5 max-h-24 space-y-1 overflow-y-auto text-amber-950">
                                <template x-for="(ssItem, ssIdx) in (items || []).filter(it => it.is_sole_source)" :key="'ss-cfm-' + ssIdx">
                                    <li class="leading-snug">
                                        <span class="font-semibold" x-text="(itemDisplayName(ssItem) || ('Item ' + (ssIdx + 1))) + ': '"></span>
                                        <span class="whitespace-pre-wrap break-words" x-text="String(ssItem.sole_source_reason || '').trim() || '—'"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </template>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/80 px-6 py-3.5">
                    <button
                        type="button"
                        :disabled="isSubmitting"
                        @click="submitConfirmModalOpen = false"
                        class="rounded-lg px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-200/60 hover:text-slate-900 disabled:opacity-50"
                    >
                        Cancel
                    </button>
                    <button
                        type="button"
                        :disabled="isSubmitting"
                        @click="confirmFinalSubmit()"
                        class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 disabled:opacity-60"
                    >
                        <span x-text="isSubmitting ? 'Submitting...' : 'Confirm & Submit'"></span>
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- QUICK ADD PAYMENT METHOD MODAL (matches Payment Methods page) --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="addPaymentMethodModal"
            x-transition.opacity
            @keydown.escape.window="if (addPaymentMethodModal && !pmSubmitting) addPaymentMethodModal = false"
            @click.self="if (!pmSubmitting) addPaymentMethodModal = false"
            class="fixed inset-0 z-[270] flex items-center justify-center bg-black/50 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div class="w-full max-w-xl overflow-hidden rounded-2xl bg-white shadow-2xl" @click.stop>
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-bold text-slate-900">Add Payment Method</h3>
                        <p class="mt-0.5 text-xs text-slate-500">Define how this payment method behaves across procurement.</p>
                    </div>
                    <button
                        type="button"
                        @click="if (!pmSubmitting) addPaymentMethodModal = false"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Close"
                    >
                        ×
                    </button>
                </div>

                <form @submit.prevent="submitQuickPaymentMethod()">
                    <div class="max-h-[72vh] space-y-4 overflow-y-auto px-6 py-5">
                        <div x-show="pmModalError" x-text="pmModalError" class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700"></div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div class="sm:col-span-2">
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Payment Method Name <span style="color:#dc2626;">*</span></label>
                                <input
                                    type="text"
                                    x-model="pmForm.payment_method_name"
                                    maxlength="100"
                                    required
                                    placeholder="e.g., Bank Transfer, Petty Cash, GCash"
                                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500"
                                >
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-slate-700">Default RFC Payee</label>
                                <select x-model="pmForm.default_payee" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 outline-none focus:border-blue-500">
                                    <option value="supplier">Supplier</option>
                                    <option value="purchaser">Purchaser</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700">Workflow End Policy <span style="color:#dc2626;">*</span></label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <label
                                    class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition"
                                    :style="pmForm.workflow_end === 'rr' ? 'border-color:#0025cc;background:#eff6ff;color:#0025cc;' : 'border-color:#e2e8f0;background:#ffffff;color:#475569;'"
                                >
                                    <input type="radio" x-model="pmForm.workflow_end" value="rr" class="text-[#0025cc]">
                                    <span>Ends at Receiving Report (RR)</span>
                                </label>
                                <label
                                    class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition"
                                    :style="pmForm.workflow_end === 'lr' ? 'border-color:#0025cc;background:#eff6ff;color:#0025cc;' : 'border-color:#e2e8f0;background:#ffffff;color:#475569;'"
                                >
                                    <input type="radio" x-model="pmForm.workflow_end" value="lr" class="text-[#0025cc]">
                                    <span>Requires Liquidation Report (LR)</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold text-slate-700">Back Order Policy <span style="color:#dc2626;">*</span></label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <label
                                    class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition"
                                    :style="pmForm.back_order_policy === 'original_supplier' ? 'border-color:#0025cc;background:#eff6ff;color:#0025cc;' : 'border-color:#e2e8f0;background:#ffffff;color:#475569;'"
                                >
                                    <input type="radio" x-model="pmForm.back_order_policy" value="original_supplier" class="text-[#0025cc]">
                                    <span>Stick to Original Supplier</span>
                                </label>
                                <label
                                    class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition"
                                    :style="pmForm.back_order_policy === 'allow_replacement' ? 'border-color:#0025cc;background:#eff6ff;color:#0025cc;' : 'border-color:#e2e8f0;background:#ffffff;color:#475569;'"
                                >
                                    <input type="radio" x-model="pmForm.back_order_policy" value="allow_replacement" class="text-[#0025cc]">
                                    <span>Allow Refund &amp; New Supplier</span>
                                </label>
                            </div>
                        </div>

                        <details class="rounded-xl border border-slate-200 bg-slate-50/60">
                            <summary class="flex cursor-pointer list-none items-center justify-between px-4 py-2.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100/70">
                                <span>Display &amp; Badge Options <span class="font-normal text-slate-400">(optional)</span></span>
                                <span
                                    class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-[11px] font-bold"
                                    :style="pmBadgePreviewStyle()"
                                    x-text="(pmForm.payment_method_name || '').trim() || 'Preview'"
                                ></span>
                            </summary>
                            <div class="space-y-3 border-t border-slate-200 bg-white px-4 py-3.5">
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-slate-600">Short Label</label>
                                        <input
                                            type="text"
                                            x-model="pmForm.payment_method_short_label"
                                            maxlength="40"
                                            placeholder="e.g., Bank"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500"
                                        >
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-slate-600">Icon</label>
                                        <select x-model="pmForm.payment_method_icon" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500">
                                            @foreach (\App\Http\Controllers\PaymentMethodController::ICONS as $iconKey => $iconLabel)
                                                <option value="{{ $iconKey }}">{{ $iconLabel }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-xs font-medium text-slate-600">Display Order</label>
                                        <input
                                            type="number"
                                            min="0"
                                            max="9999"
                                            x-model="pmForm.payment_method_sort_order"
                                            class="w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500"
                                        >
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-medium text-slate-600">Description</label>
                                    <input
                                        type="text"
                                        x-model="pmForm.payment_method_description"
                                        maxlength="255"
                                        placeholder="Short explanation of when this payment method is used"
                                        class="w-full rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-xs text-slate-900 outline-none focus:border-blue-500"
                                    >
                                </div>

                                <div>
                                    <div class="mb-1.5 text-xs font-medium text-slate-600">Badge Color</div>
                                    <div class="flex items-center gap-2">
                                        <template x-for="clr in pmBadgeColors" :key="clr.key">
                                            <button
                                                type="button"
                                                @click="pmForm.payment_method_badge_color = clr.key"
                                                class="h-6 w-6 rounded-full transition"
                                                :style="'background:' + clr.dot + ';' + (pmForm.payment_method_badge_color === clr.key ? 'box-shadow:0 0 0 2px #ffffff, 0 0 0 4px #0f172a;' : '')"
                                                :title="clr.label"
                                            ></button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </details>
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50/80 px-6 py-3.5">
                        <button
                            type="button"
                            @click="if (!pmSubmitting) addPaymentMethodModal = false"
                            class="rounded-lg px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:bg-slate-200/60 hover:text-slate-900"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            :disabled="pmSubmitting"
                            class="rounded-lg bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white transition hover:bg-blue-800 disabled:opacity-60"
                            x-text="pmSubmitting ? 'Saving...' : 'Save Payment Method'"
                        ></button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- CONFIRM LEAVE CANVASS MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="leaveModalOpen"
            @keydown.escape.window="if (leaveModalOpen) leaveModalOpen = false"
            class="fixed inset-0 z-[265] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            @click.self="leaveModalOpen = false"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
                <div class="flex items-start gap-3.5 px-6 pt-6 pb-4">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full" style="background: #fef2f2; color: #dc2626;">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/>
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <h3 class="text-base font-bold text-slate-900">Leave Purchase Canvass?</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600">
                            You have entered item details or quotations that haven't been saved yet. Leaving now will discard your unsaved changes.
                        </p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 bg-slate-50 px-6 py-3.5">
                    <button
                        type="button"
                        @click="leaveModalOpen = false"
                        class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
                    >
                        Stay on form
                    </button>
                    <button
                        type="button"
                        @click="confirmLeave()"
                        class="rounded-lg px-4 py-2 text-xs font-semibold text-white transition hover:opacity-90"
                        style="background: #dc2626;"
                    >
                        Leave page
                    </button>
                </div>
            </div>
        </div>
    </template>

    {{-- SHARED ADD SUPPLIER MODAL (AJAX submit keeps canvass form intact) --}}
    @include('purchaser.suppliers._add-modal', [
        'formAction' => route($routePrefix.'.suppliers.quick-store'),
        'modalZ' => 'z-[280]',
        'fromRis' => true,
        'ajaxSubmit' => true,
    ])
</div>

@push('scripts')
<script>
function canvassBuilder(boot) {
    let uidCounter = 1;
    const nextUid = () => 'cv-' + (uidCounter++);

    const normalizeOffer = (o, defaultUomId) => ({
        _uid: nextUid(),
        brand_id: String(o?.brand_id || ''),
        offer_uom_id: String(o?.offer_uom_id || defaultUomId || ''),
        units_per_pack: String(o?.units_per_pack || '1'),
        unit_price: o?.unit_price !== undefined && o?.unit_price !== null ? String(o.unit_price) : '',
    });

    const normalizeSupplier = (s, defaultUomId) => ({
        _uid: nextUid(),
        supplier_id: String(s?.supplier_id || ''),
        payment_method: String(s?.payment_method || ''),
        offers: Array.isArray(s?.offers) && s.offers.length
            ? s.offers.map(o => normalizeOffer(o, defaultUomId))
            : [normalizeOffer({}, defaultUomId)],
    });

    const normalizeItem = (it) => {
        const uomId = String(it?.uom_id || '');
        const isSoleSource = Boolean(it?.is_sole_source || false);
        const sups = Array.isArray(it?.suppliers) && it.suppliers.length
            ? it.suppliers.map(s => normalizeSupplier(s, uomId))
            : (isSoleSource
                ? [normalizeSupplier({}, uomId)]
                : [normalizeSupplier({}, uomId), normalizeSupplier({}, uomId)]);
        return {
            _uid: nextUid(),
            item_id: String(it?.item_id || ''),
            item_name: String(it?.item_name || ''),
            uom_id: uomId,
            quantity: it?.quantity !== undefined && it?.quantity !== null ? String(it.quantity) : '',
            is_sole_source: isSoleSource,
            sole_source_reason: String(it?.sole_source_reason || ''),
            review_note: String(it?.review_note || ''),
            item_status: String(it?.item_status || 'Pending'),
            locked: Boolean(it?.locked || false),
            _isNew: Boolean(it?._isNew || false),
            collapsed: Boolean(it?.collapsed || false),
            activeSupplierIdx: 0,
            suppliers: sups,
        };
    };

    return {
        itemsCatalog: boot.itemsCatalog || [],
        uoms: boot.uoms || [],
        brands: boot.brands || [],
        suppliers: boot.suppliers || [],
        paymentMethods: boot.paymentMethods || [],
        paymentMethodStoreUrl: boot.paymentMethodStoreUrl || '',
        addPaymentMethodModal: false,
        pmSubmitting: false,
        pmModalError: '',
        pendingPmSlot: null,
        pmBadgeColors: [
            { key: 'blue', label: 'Blue', bg: '#eff6ff', fg: '#1d4ed8', border: '#bfdbfe', dot: '#2563eb' },
            { key: 'amber', label: 'Amber', bg: '#fffbeb', fg: '#b45309', border: '#fde68a', dot: '#d97706' },
            { key: 'purple', label: 'Purple', bg: '#f3e8ff', fg: '#7e22ce', border: '#d8b4fe', dot: '#9333ea' },
            { key: 'emerald', label: 'Emerald', bg: '#ecfdf5', fg: '#047857', border: '#a7f3d0', dot: '#059669' },
            { key: 'rose', label: 'Rose', bg: '#fff1f2', fg: '#be123c', border: '#fecdd3', dot: '#e11d48' },
            { key: 'slate', label: 'Slate', bg: '#f1f5f9', fg: '#475569', border: '#cbd5e1', dot: '#64748b' },
        ],
        pmForm: {
            payment_method_name: '',
            payment_method_short_label: '',
            payment_method_description: '',
            workflow_end: 'rr',
            back_order_policy: 'original_supplier',
            default_payee: 'supplier',
            payment_method_icon: 'landmark',
            payment_method_badge_color: 'emerald',
            payment_method_sort_order: 40,
        },
        supplierWarnings: boot.supplierWarnings || {},
        quickStoreUrls: boot.quickStoreUrls || {},

        paymentMethodLabel(code) {
            if (!code) return 'Select payment method';
            const pm = (this.paymentMethods || []).find(m => String(m.code) === String(code));
            return pm ? pm.label : 'Select payment method';
        },

        filterPaymentMethods(query) {
            const q = String(query || '').trim().toLowerCase();
            if (!q) return this.paymentMethods || [];
            return (this.paymentMethods || []).filter(pm => String(pm.label || '').toLowerCase().includes(q));
        },

        pmBadgePreviewStyle() {
            const c = this.pmBadgeColors.find(x => x.key === this.pmForm.payment_method_badge_color) || this.pmBadgeColors[0];
            return `background:${c.bg};color:${c.fg};border-color:${c.border};`;
        },

        openAddPaymentMethodModal(supSlot) {
            this.pendingPmSlot = supSlot || null;
            this.pmModalError = '';
            this.pmForm = {
                payment_method_name: '',
                payment_method_short_label: '',
                payment_method_description: '',
                workflow_end: 'rr',
                back_order_policy: 'original_supplier',
                default_payee: 'supplier',
                payment_method_icon: 'landmark',
                payment_method_badge_color: 'emerald',
                payment_method_sort_order: ((this.paymentMethods || []).length + 1) * 10,
            };
            this.addPaymentMethodModal = true;
        },

        async submitQuickPaymentMethod() {
            if (this.pmSubmitting || !this.paymentMethodStoreUrl) return;
            this.pmSubmitting = true;
            this.pmModalError = '';
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.content
                    || document.querySelector('input[name="_token"]')?.value || '';
                const res = await fetch(this.paymentMethodStoreUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(this.pmForm),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.ok || !data.method) {
                    const firstErr = data.errors ? Object.values(data.errors).flat()[0] : null;
                    this.pmModalError = firstErr || data.message || 'Could not save payment method.';
                    return;
                }
                const exists = (this.paymentMethods || []).some(m => m.code === data.method.code);
                if (!exists) {
                    this.paymentMethods.push(data.method);
                }
                if (this.pendingPmSlot) {
                    this.pendingPmSlot.payment_method = data.method.code;
                }
                this.addPaymentMethodModal = false;
            } catch (e) {
                this.pmModalError = 'Network error while saving payment method.';
            } finally {
                this.pmSubmitting = false;
            }
        },

        paymentMethodHint(code) {
            if (!code) return '';
            const pm = (this.paymentMethods || []).find(m => m.code === String(code));
            if (!pm) return '';
            const payee = pm.payeeIsPurchaser ? 'Payee: Purchaser' : 'Payee: Supplier';
            const liq = pm.requiresLiquidation ? 'Requires Liquidation' : 'Ends at Receiving Report';
            return payee + ' · ' + liq;
        },

        filterList(list, query) {
            const q = String(query || '').trim().toLowerCase();
            if (!q) return list;
            return list.filter(x => String(x.name || '').toLowerCase().includes(q));
        },

        findExisting(kind, rawName) {
            const norm = String(rawName || '').trim().replace(/\s+/g, ' ').toLowerCase();
            if (!norm) return null;
            const listMap = { item: 'itemsCatalog', uom: 'uoms', brand: 'brands' };
            const list = this[listMap[kind]] || [];
            return list.find(x => String(x.name || '').trim().replace(/\s+/g, ' ').toLowerCase() === norm) || null;
        },

        async quickAdd(kind, rawName, onSuccess, onError, setBusy) {
            const name = String(rawName || '').trim();
            if (!name) return;
            onError('');
            const existing = this.findExisting(kind, name);
            if (existing) {
                onSuccess(existing);
                return;
            }
            setBusy(true);
            const url = this.quickStoreUrls[kind];
            const fieldMap = { item: 'item_name', uom: 'uom_name', brand: 'brand_name' };
            const listMap = { item: 'itemsCatalog', uom: 'uoms', brand: 'brands' };
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ [fieldMap[kind]]: name }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.id) {
                    const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
                    onError(firstErr || data?.message || 'Could not add entry.');
                    return;
                }
                const entry = { id: String(data.id), name: String(data.label || name) };
                const targetList = this[listMap[kind]];
                if (!targetList.some(x => String(x.id) === entry.id)) {
                    targetList.push(entry);
                    targetList.sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));
                }
                onSuccess(entry);
            } catch (e) {
                onError('Network error while adding.');
            } finally {
                setBusy(false);
            }
        },
        procurementRequestId: String(boot.initial?.procurement_request_id || ''),
        purpose: String(boot.initial?.purpose || ''),
        urgency: String(boot.initial?.urgency || 'Non-Urgent'),
        signatureData: String(boot.initial?.purchaser_signature || ''),
        sigPadOpen: !String(boot.initial?.purchaser_signature || '').trim(),
        purposeCardOpen: false,
        saveAction: 'submit',
        validationAttempted: false,
        purposeError: '',
        attachmentError: '',
        clientErrors: [],
        selectedAttachments: [],
        selectedAttachmentUrls: [],
        existingAttachmentCount: Number(boot.existingAttachmentCount || 0),
        existingAttachmentBytes: Number(boot.existingAttachmentBytes || 0),
        previewModalOpen: false,
        pettyCashLimit: {{ (float) ($pettyCashLimit ?? \App\Support\PettyCashSettings::limit()) }},
        pettyCashUrl: @json(route('purchaser.pc.index', ['create' => 1])),
        previewTimestamp: '',
        removeItemModalOpen: false,
        pendingRemoveItemIdx: null,
        pendingRemoveItemLabel: '',
        soleSourceConfirmOpen: false,
        pendingSoleSourceItem: null,
        soleSourceKeepIdx: 0,
        removeConfirmModal: {
            open: false,
            title: '',
            body: '',
            confirmLabel: 'Remove',
            onConfirm: null,
        },
        submitConfirmModalOpen: false,
        isSubmitting: false,
        leaveModalOpen: false,
        pendingLeaveUrl: '',
        addSupplierModal: false,
        supplierType: 'Physical Store',
        supplierModalError: '',
        pendingSupplierSlot: null,
        purchaserName: boot.purchaserName || 'Purchaser',

        openAddSupplierModal(supSlot) {
            this.pendingSupplierSlot = supSlot || null;
            this.supplierModalError = '';
            this.supplierType = 'Physical Store';
            this.addSupplierModal = true;
        },

        async submitQuickSupplier(event) {
            const form = event.target;
            this.supplierModalError = '';
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) submitBtn.disabled = true;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || !data.id) {
                    const firstErr = data?.errors ? Object.values(data.errors).flat()[0] : null;
                    this.supplierModalError = firstErr || data?.message || 'Could not save supplier.';
                    return;
                }
                const entry = {
                    id: String(data.id),
                    name: String(data.name || ('Supplier #' + data.id)),
                    baseName: String(data.name || ''),
                    type: String(data.type || 'Physical Store'),
                    blacklisted: false,
                };
                if (!this.suppliers.some(s => String(s.id) === entry.id)) {
                    this.suppliers.push(entry);
                    this.suppliers.sort((a, b) => a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }));
                }
                if (this.pendingSupplierSlot) {
                    this.pendingSupplierSlot.supplier_id = entry.id;
                }
                form.reset();
                this.addSupplierModal = false;
            } catch (e) {
                this.supplierModalError = 'Network error while saving supplier.';
            } finally {
                if (submitBtn) submitBtn.disabled = false;
            }
        },
        todayDisplay: boot.todayDisplay || '',
        isReturnedRevision: Boolean(boot.isReturnedRevision || false),
        isPurchaseRequestLocked: Boolean(boot.isPurchaseRequestLocked || false),
        linkedPurchaseRequestId: boot.linkedPurchaseRequestId || null,
        linkedPurchaseRequestNumber: boot.linkedPurchaseRequestNumber || '',
        existingAttachmentsModified: false,
        initialSnapshot: '',
        items: (boot.initial?.items || [{}]).map(normalizeItem),
        activeItemIdx: 0,
        itemNavCompact: false,
        updateItemNavCompact() {
            const count = (this.items || []).length;
            if (count > 4) {
                this.itemNavCompact = true;
                return;
            }
            if (count <= 1) {
                this.itemNavCompact = false;
                return;
            }
            const bar = this.$refs.itemNavBar;
            const actions = this.$refs.itemActionsRow;
            if (!bar) {
                this.itemNavCompact = false;
                return;
            }
            const barWidth = bar.clientWidth || 0;
            const actionsWidth = actions ? actions.offsetWidth : 260;
            if (barWidth <= 0) return;

            let estPillsWidth = 0;
            (this.items || []).forEach((it, idx) => {
                const name = this.itemDisplayName(it);
                const label = name ? ('Item ' + (idx + 1) + ' · ' + name) : ('Item ' + (idx + 1));
                const textW = Math.min(160, Math.ceil(label.length * 7.2));
                const extraW = (it.is_sole_source ? 42 : 0) + (this.isItemLocked(it) ? 62 : 0);
                estPillsWidth += 64 + textW + extraW + (idx > 0 ? 8 : 0);
            });

            this.itemNavCompact = (estPillsWidth + actionsWidth + 24) > barWidth;
        },
        drawing: false,

        init() {
            const firstUnlockedIdx = (this.items || []).findIndex(it => !it.locked);
            if (firstUnlockedIdx > 0) {
                this.activeItemIdx = firstUnlockedIdx;
            }
            this.initialSnapshot = this.revisionSnapshot();
            this.$nextTick(() => {
                if (this.signatureData) {
                    this.drawImageOnCanvas(this.signatureData);
                }
            });
        },

        revisionSnapshot() {
            return JSON.stringify({
                procurement_request_id: String(this.procurementRequestId || ''),
                urgency: String(this.urgency || ''),
                purpose: String(this.purpose || '').trim(),
                items: (this.items || []).map(it => ({
                    item_id: String(it.item_id || ''),
                    item_name: String(it.item_name || '').trim(),
                    uom_id: String(it.uom_id || ''),
                    quantity: String(it.quantity ?? '').trim(),
                    is_sole_source: Boolean(it.is_sole_source),
                    sole_source_reason: String(it.sole_source_reason || '').trim(),
                    suppliers: (it.suppliers || []).map(s => ({
                        supplier_id: String(s.supplier_id || ''),
                        payment_method: String(s.payment_method || ''),
                        offers: (s.offers || []).map(o => ({
                            brand_id: String(o.brand_id || ''),
                            offer_uom_id: String(o.offer_uom_id || ''),
                            units_per_pack: Number(o.units_per_pack || 1),
                            unit_price: Number(o.unit_price || 0),
                        })),
                    })),
                })),
            });
        },

        hasRevisionChanges() {
            if (!this.isReturnedRevision) return true;
            if (this.existingAttachmentsModified || (this.selectedAttachments || []).length > 0) return true;
            return this.revisionSnapshot() !== this.initialSnapshot;
        },

        isPrScopeLocked() {
            return Boolean(this.isPurchaseRequestLocked);
        },

        isItemLocked(item) {
            return Boolean(item?.locked);
        },

        canRemoveItem(item) {
            if (!item) return false;
            if (this.isPrScopeLocked()) return false;
            if (this.isItemLocked(item)) return false;
            if (this.isReturnedRevision && !item._isNew) return false;
            return true;
        },

        hasRevisionLocks() {
            return (this.items || []).some(it => Boolean(it?.locked));
        },

        toggleSigPad() {
            this.sigPadOpen = !this.sigPadOpen;
            if (this.sigPadOpen && this.signatureData) {
                this.$nextTick(() => this.drawImageOnCanvas(this.signatureData));
            }
        },

        itemDisplayName(item) {
            if (item.item_id) {
                const found = this.itemsCatalog.find(c => c.id === String(item.item_id));
                if (found) return found.name;
            }
            return item.item_name || '';
        },

        syncItemName(item) {
            const found = this.itemsCatalog.find(c => c.id === String(item.item_id));
            item.item_name = found ? found.name : '';
        },

        syncDefaultOfferUoms(item) {
            item.suppliers.forEach(s => {
                s.offers.forEach(o => {
                    if (!o.offer_uom_id) o.offer_uom_id = item.uom_id;
                });
            });
        },

        uomName(id) {
            const u = this.uoms.find(x => x.id === String(id));
            return u ? u.name : 'unit';
        },

        brandName(id) {
            const b = this.brands.find(x => x.id === String(id));
            return b ? b.name : '—';
        },

        supplierName(id) {
            const s = this.suppliers.find(x => x.id === String(id));
            return s ? s.name : '—';
        },

        addItem() {
            if (this.isPrScopeLocked()) return;
            if (this.items.length >= 30) return;
            this.items.push(normalizeItem({ _isNew: true }));
            this.activeItemIdx = this.items.length - 1;
        },

        formHasData() {
            if (String(this.purpose || '').trim() !== '') return true;
            if (this.selectedAttachments.length > 0) return true;
            return (this.items || []).some(it => this.itemHasData(it));
        },

        handleBackClick(event, url) {
            if (this.formHasData()) {
                event.preventDefault();
                this.pendingLeaveUrl = url;
                this.leaveModalOpen = true;
            }
        },

        confirmLeave() {
            const target = this.pendingLeaveUrl;
            this.leaveModalOpen = false;
            if (target) {
                window.location.href = target;
            }
        },

        itemHasData(item) {
            if (!item) return false;
            if (item.item_id || String(item.item_name || '').trim() !== '') return true;
            if (item.uom_id) return true;
            if (String(item.quantity || '').trim() !== '') return true;
            return (item.suppliers || []).some(s =>
                Boolean(s.supplier_id)
                || (s.offers || []).some(o =>
                    Boolean(o.brand_id)
                    || this.parseMoney(o.unit_price) > 0
                )
            );
        },

        removeItem(idx) {
            if (this.items.length <= 1) return;
            const item = this.items[idx];
            if (!this.canRemoveItem(item)) return;
            if (this.itemHasData(item)) {
                const name = this.itemDisplayName(item);
                this.pendingRemoveItemIdx = idx;
                this.pendingRemoveItemLabel = name ? ('Item ' + (idx + 1) + ' (' + name + ')') : ('Item ' + (idx + 1));
                this.removeItemModalOpen = true;
                return;
            }
            this.items.splice(idx, 1);
            if (this.activeItemIdx >= this.items.length) {
                this.activeItemIdx = Math.max(0, this.items.length - 1);
            }
        },

        confirmRemoveItem() {
            if (this.pendingRemoveItemIdx !== null && this.items.length > 1) {
                this.items.splice(this.pendingRemoveItemIdx, 1);
                if (this.activeItemIdx >= this.items.length) {
                    this.activeItemIdx = Math.max(0, this.items.length - 1);
                }
            }
            this.cancelRemoveItem();
        },

        cancelRemoveItem() {
            this.removeItemModalOpen = false;
            this.pendingRemoveItemIdx = null;
            this.pendingRemoveItemLabel = '';
        },

        openRemoveConfirm(title, body, confirmLabel, onConfirm) {
            this.removeConfirmModal = {
                open: true,
                title,
                body,
                confirmLabel: confirmLabel || 'Remove',
                onConfirm,
            };
        },

        confirmRemoveAction() {
            const fn = this.removeConfirmModal.onConfirm;
            this.cancelRemoveAction();
            if (typeof fn === 'function') fn();
        },

        cancelRemoveAction() {
            this.removeConfirmModal = {
                open: false,
                title: '',
                body: '',
                confirmLabel: 'Remove',
                onConfirm: null,
            };
        },

        offerHasData(offer, item) {
            if (!offer) return false;
            const customUom = Boolean(offer.offer_uom_id) && Boolean(item?.uom_id) && String(offer.offer_uom_id) !== String(item.uom_id);
            const customPack = this.parseMoney(offer.units_per_pack) > 1;
            return Boolean(offer.brand_id)
                || this.parseMoney(offer.unit_price) > 0
                || customUom
                || customPack;
        },

        supplierHasData(sup, item = null) {
            if (!sup) return false;
            return Boolean(sup.supplier_id)
                || Boolean(sup.payment_method)
                || (sup.offers || []).length > 1
                || (sup.offers || []).some(o => this.offerHasData(o, item));
        },

        filledSupplierCount(item) {
            return (item?.suppliers || []).filter(s => this.supplierHasData(s)).length;
        },

        canToggleSoleSource(item) {
            return !this.isItemLocked(item);
        },

        toggleSoleSource(item) {
            if (this.isItemLocked(item)) return;
            if (item.is_sole_source) {
                if (this.filledSupplierCount(item) > 1) {
                    item.is_sole_source = false;
                    this.pendingSoleSourceItem = item;
                    const activeHasData = item.suppliers[item.activeSupplierIdx] && this.supplierHasData(item.suppliers[item.activeSupplierIdx]);
                    const firstFilledIdx = item.suppliers.findIndex(s => this.supplierHasData(s));
                    this.soleSourceKeepIdx = activeHasData
                        ? item.activeSupplierIdx
                        : (firstFilledIdx >= 0 ? firstFilledIdx : 0);
                    this.soleSourceConfirmOpen = true;
                    return;
                }
                const filled = item.suppliers.filter(s => this.supplierHasData(s));
                item.suppliers = filled.length ? [filled[0]] : [item.suppliers[0] || normalizeSupplier({}, item.uom_id)];
                item.activeSupplierIdx = 0;
            } else {
                while (item.suppliers.length < 2) {
                    item.suppliers.push(normalizeSupplier({}, item.uom_id));
                }
            }
        },

        confirmSwitchToSoleSource() {
            const item = this.pendingSoleSourceItem;
            if (!item) {
                this.soleSourceConfirmOpen = false;
                return;
            }
            const kept = item.suppliers[this.soleSourceKeepIdx] || item.suppliers[0] || normalizeSupplier({}, item.uom_id);
            item.is_sole_source = true;
            item.suppliers = [kept];
            item.activeSupplierIdx = 0;
            this.soleSourceConfirmOpen = false;
            this.pendingSoleSourceItem = null;
        },

        addSupplier(item) {
            if (this.isItemLocked(item)) return;
            if (item.is_sole_source || item.suppliers.length >= 3) return;
            item.suppliers.push(normalizeSupplier({}, item.uom_id));
            item.activeSupplierIdx = item.suppliers.length - 1;
        },

        removeSupplier(item, sIdx) {
            if (this.isItemLocked(item)) return;
            const minSups = item.is_sole_source ? 1 : 2;
            if (item.suppliers.length <= minSups) return;
            const sup = item.suppliers[sIdx];
            const doRemove = () => {
                if (item.suppliers.length <= minSups) return;
                item.suppliers.splice(sIdx, 1);
                if (item.activeSupplierIdx >= item.suppliers.length) {
                    item.activeSupplierIdx = Math.max(0, item.suppliers.length - 1);
                }
            };
            if (this.supplierHasData(sup, item)) {
                const supName = sup?.supplier_id ? this.supplierName(sup.supplier_id) : '';
                const label = supName ? ('Supplier ' + (sIdx + 1) + ' (' + supName + ')') : ('Supplier ' + (sIdx + 1));
                this.openRemoveConfirm(
                    'Remove ' + label + '?',
                    'This supplier already has entered details or brand offers. Removing it will permanently discard those entries from this item.',
                    'Remove supplier',
                    doRemove
                );
                return;
            }
            doRemove();
        },

        parseMoney(val) {
            const cleaned = String(val ?? '').replace(/[^0-9.]/g, '');
            const num = parseFloat(cleaned);
            return isNaN(num) ? 0 : num;
        },

        supplierStatus(item, sup) {
            if (!sup) return 'incomplete';
            const hasDup = sup.offers.some((o, idx) => this.isDuplicateOffer(sup, idx));
            if (hasDup) return 'error';
            if (!sup.supplier_id || !sup.payment_method) return 'incomplete';
            const hasCompleteOffer = sup.offers.some(o =>
                Boolean(o.brand_id)
                && Boolean(o.offer_uom_id || item.uom_id)
                && this.parseMoney(o.unit_price) > 0
            );
            return hasCompleteOffer ? 'valid' : 'incomplete';
        },

        validSupplierCount(item) {
            return item.suppliers.filter(s => this.supplierStatus(item, s) === 'valid').length;
        },

        isItemReady(item) {
            const minSups = item.is_sole_source ? 1 : 2;
            const soleOk = !item.is_sole_source || String(item.sole_source_reason || '').trim() !== '';
            return Boolean(item.item_id)
                && Boolean(item.uom_id)
                && (parseInt(item.quantity, 10) || 0) >= 1
                && soleOk
                && this.validSupplierCount(item) >= minSups;
        },

        itemComparisonSummary(item) {
            const rows = [];
            (item.suppliers || []).forEach((sup, sIdx) => {
                if (!sup.supplier_id) return;
                let best = null;
                (sup.offers || []).forEach((o) => {
                    const price = this.parseMoney(o.unit_price);
                    if (!o.brand_id || price <= 0) return;
                    const stats = this.computeOfferStats(item, o);
                    if (!best || stats.effectiveUnitCost < best.effectiveUnitCost) {
                        best = {
                            supplierIdx: sIdx,
                            supplierName: this.supplierName(sup.supplier_id),
                            brandName: this.brandName(o.brand_id),
                            unitLabel: this.uomName(o.offer_uom_id || item.uom_id),
                            effectiveUnitCost: stats.effectiveUnitCost,
                            total: stats.total,
                            unitPriceFormatted: '₱' + price.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' / ' + this.uomName(o.offer_uom_id || item.uom_id),
                            totalFormatted: '₱' + stats.total.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
                            isLowest: false,
                        };
                    }
                });
                if (best) rows.push(best);
            });
            if (rows.length > 0) {
                const minCost = Math.min(...rows.map(r => r.effectiveUnitCost));
                rows.forEach(r => {
                    r.isLowest = Math.abs(r.effectiveUnitCost - minCost) < 0.0001;
                });
            }
            return rows;
        },

        addOffer(item, sup) {
            if (sup.offers.length >= 5) return;
            sup.offers.push(normalizeOffer({}, item.uom_id));
        },

        removeOffer(item, sup, oIdx) {
            if (sup.offers.length <= 1) return;
            const offer = sup.offers[oIdx];
            const doRemove = () => {
                if (sup.offers.length <= 1) return;
                sup.offers.splice(oIdx, 1);
            };
            if (this.offerHasData(offer, item)) {
                const brand = offer?.brand_id ? this.brandName(offer.brand_id) : '';
                const label = brand ? ('Brand offer ' + (oIdx + 1) + ' (' + brand + ')') : ('Brand offer ' + (oIdx + 1));
                this.openRemoveConfirm(
                    'Remove ' + label + '?',
                    'This brand offer already has entered details. Removing it will permanently discard those entries.',
                    'Remove brand',
                    doRemove
                );
                return;
            }
            doRemove();
        },

        itemTakenInIndex(currentIdx, itemId) {
            if (!itemId) return 0;
            const foundIdx = (this.items || []).findIndex(
                (it, idx) => idx !== currentIdx && String(it.item_id) === String(itemId)
            );
            return foundIdx >= 0 ? (foundIdx + 1) : 0;
        },

        existingItemTakenIndex(currentIdx, rawName) {
            const existing = this.findExisting('item', rawName);
            return existing ? this.itemTakenInIndex(currentIdx, existing.id) : 0;
        },

        isExistingItemTaken(currentIdx, rawName) {
            return this.existingItemTakenIndex(currentIdx, rawName) > 0;
        },

        isSupplierTaken(item, currentIdx, supplierId) {
            if (!supplierId) return false;
            return item.suppliers.some((s, idx) => idx !== currentIdx && String(s.supplier_id) === String(supplierId));
        },

        brandTakenForOfferIndex(item, sup, currentIdx, brandId) {
            if (!brandId || !sup) return 0;
            const cur = (sup.offers || [])[currentIdx];
            const curUom = String(cur?.offer_uom_id || item?.uom_id || '');
            if (!curUom) return 0;
            const foundIdx = (sup.offers || []).findIndex((o, idx) =>
                idx !== currentIdx
                && String(o.brand_id) === String(brandId)
                && String(o.offer_uom_id || item?.uom_id || '') === curUom
            );
            return foundIdx >= 0 ? (foundIdx + 1) : 0;
        },

        existingBrandTakenIndex(item, sup, currentIdx, rawName) {
            const existing = this.findExisting('brand', rawName);
            return existing ? this.brandTakenForOfferIndex(item, sup, currentIdx, existing.id) : 0;
        },

        uomTakenForOfferIndex(sup, currentIdx, uomId) {
            if (!uomId || !sup) return 0;
            const cur = (sup.offers || [])[currentIdx];
            if (!cur || !cur.brand_id) return 0;
            const foundIdx = (sup.offers || []).findIndex((o, idx) =>
                idx !== currentIdx
                && String(o.brand_id) === String(cur.brand_id)
                && String(o.offer_uom_id) === String(uomId)
            );
            return foundIdx >= 0 ? (foundIdx + 1) : 0;
        },

        isDuplicateOffer(sup, currentIdx) {
            const cur = sup.offers[currentIdx];
            if (!cur || !cur.brand_id || !cur.offer_uom_id) return false;
            return sup.offers.some((o, idx) =>
                idx !== currentIdx
                && String(o.brand_id) === String(cur.brand_id)
                && String(o.offer_uom_id) === String(cur.offer_uom_id)
            );
        },

        supplierWarning(supplierId) {
            const w = this.supplierWarnings[String(supplierId)];
            if (!w) return '';
            if (w.blacklisted) return '⚠ Blacklisted supplier' + (w.reason ? ': ' + w.reason : '');
            if (w.risk) return '⚠ Delivery caution (' + w.issues + ' recorded issue(s))';
            return '';
        },

        isContainerUomName(name) {
            const bare = String(name || '').trim().replace(/\s*\([^)]*\)\s*$/, '').toLowerCase();
            return @js(\App\Support\UomPack::CONTAINER_UNITS).includes(bare);
        },

        offerPackDirection(item, offer) {
            const reqName = item.uom_id ? this.uomName(item.uom_id) : '';
            const offName = (offer.offer_uom_id ? this.uomName(offer.offer_uom_id) : '') || reqName;
            const r = reqName.trim().toLowerCase();
            const o = offName.trim().toLowerCase();
            if (!r && !o) return 'none';
            const rCont = this.isContainerUomName(r);
            const oCont = this.isContainerUomName(o);
            if (r === o) return oCont ? 'pack_same' : 'none';
            if (rCont && !oCont) return 'pack_to_base';
            return 'req_to_pack';
        },

        offerNeedsPackInput(item, offer) {
            return this.offerPackDirection(item, offer) !== 'none';
        },

        offerPackPrompt(item, offer) {
            const dir = this.offerPackDirection(item, offer);
            const reqUnit = item.uom_id ? this.uomName(item.uom_id) : 'pcs';
            const offUnit = offer.offer_uom_id ? this.uomName(offer.offer_uom_id) : reqUnit;
            const esc = (s) => String(s || '').replace(/[<>&"]/g, '');
            if (dir === 'pack_to_base') {
                return 'How many <span class="font-bold">' + esc(offUnit) + '</span> per 1 <span class="font-bold">' + esc(reqUnit) + '</span>?';
            }
            if (dir === 'pack_same') {
                return 'How many <span class="font-bold">pcs</span> per 1 <span class="font-bold">' + esc(offUnit) + '</span>?';
            }
            return 'How many <span class="font-bold">' + esc(reqUnit) + '</span> per 1 <span class="font-bold">' + esc(offUnit) + '</span>?';
        },

        computeOfferStats(item, offer) {
            const qty = Math.max(0, parseInt(item.quantity, 10) || 0);
            const dir = this.offerPackDirection(item, offer);
            const pack = dir === 'none' ? 1 : Math.max(0.01, this.parseMoney(offer.units_per_pack) || 1);
            const price = Math.max(0, this.parseMoney(offer.unit_price));
            let offerUnits = 0;
            if (qty > 0) {
                if (dir === 'pack_to_base') {
                    offerUnits = Math.max(1, Math.ceil(qty * pack));
                } else if (dir === 'pack_same' || dir === 'none') {
                    offerUnits = qty;
                } else {
                    offerUnits = Math.max(1, Math.ceil(qty / pack));
                }
            }
            const total = offerUnits * price;
            const effectiveUnitCost = (dir === 'pack_to_base' || dir === 'none') ? price : (price / pack);
            return { offerUnits, total, effectiveUnitCost, dir, pack };
        },

        offerEstimateNote(item, offer) {
            const { offerUnits, dir, pack } = this.computeOfferStats(item, offer);
            if (dir === 'none') return '';
            const reqQty = Math.max(0, parseInt(item.quantity, 10) || 0);
            if (reqQty <= 0 || pack <= 0) return '';
            const reqUnit = item.uom_id ? this.uomName(item.uom_id) : 'pcs';
            const offUnit = (offer.offer_uom_id ? this.uomName(offer.offer_uom_id) : '') || reqUnit;
            if (dir === 'pack_to_base') {
                return '(' + reqQty + ' ' + reqUnit + ' × ' + pack + ' ' + offUnit + '/' + reqUnit + ' → ' + offerUnits + ' ' + offUnit + ')';
            }
            if (dir === 'pack_same') {
                const totalPcs = Math.round(offerUnits * pack * 100) / 100;
                return '(' + offerUnits + ' ' + offUnit + ' × ' + pack + ' pcs/' + offUnit + ' = ' + totalPcs + ' pcs total)';
            }
            const covered = Math.round(offerUnits * pack * 100) / 100;
            const extra = Math.round((covered - reqQty) * 100) / 100;
            return extra > 0
                ? ('(' + reqQty + ' ' + reqUnit + ' ÷ ' + pack + '/' + offUnit + ' → ' + covered + ' ' + reqUnit + ', +' + extra + ' extra for stock)')
                : ('(' + reqQty + ' ' + reqUnit + ' ÷ ' + pack + '/' + offUnit + ')');
        },

        offerEstimateText(item, offer) {
            const { offerUnits, total, dir, pack } = this.computeOfferStats(item, offer);
            const uomId = offer.offer_uom_id || item.uom_id;
            const baseLabel = uomId ? this.uomName(uomId) : 'unit(s)';
            const reqUnit = item.uom_id ? this.uomName(item.uom_id) : 'pcs';
            const innerUnit = dir === 'pack_same' ? 'pcs' : reqUnit;
            const unitLabel = ((dir === 'req_to_pack' || dir === 'pack_same') && pack > 1)
                ? (baseLabel + ' (' + pack + ' ' + innerUnit + '/' + baseLabel + ')')
                : baseLabel;
            const price = this.parseMoney(offer.unit_price);
            const fmt = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (offerUnits > 0 && price > 0) {
                return offerUnits + ' ' + unitLabel + ' × ' + fmt(price) + ' = ' + fmt(total);
            }
            return offerUnits + ' ' + unitLabel + ' · ' + fmt(total);
        },

        itemFieldError(iIdx, field) {
            if (!this.validationAttempted) return '';
            const item = (this.items || [])[iIdx];
            if (!item) return '';
            if (field === 'item') {
                if (!item.item_id && !String(item.item_name || '').trim()) return 'Please select an item.';
                if (item.item_id && this.itemTakenInIndex(iIdx, item.item_id) > 0) {
                    return 'This item is already added in Item ' + this.itemTakenInIndex(iIdx, item.item_id) + '.';
                }
                return '';
            }
            if (field === 'uom') {
                return !item.uom_id ? 'Please select a unit.' : '';
            }
            if (field === 'quantity') {
                const qty = parseInt(item.quantity, 10);
                return (!qty || qty < 1) ? 'Requested quantity must be at least 1.' : '';
            }
            if (field === 'sole_source_reason') {
                return (item.is_sole_source && !String(item.sole_source_reason || '').trim())
                    ? 'Please enter a Sole Source justification.'
                    : '';
            }
            if (field === 'suppliers_count') {
                const validIds = new Set();
                (item.suppliers || []).forEach(s => { if (s.supplier_id) validIds.add(String(s.supplier_id)); });
                if (item.is_sole_source && validIds.size > 1) return 'Sole Source items can only have 1 supplier.';
                const minReq = item.is_sole_source ? 1 : 2;
                if (validIds.size < minReq) {
                    return item.is_sole_source
                        ? 'Select a supplier for this Sole Source item.'
                        : 'Select at least 2 distinct suppliers before submitting.';
                }
                return '';
            }
            return '';
        },

        supFieldError(iIdx, sIdx, field) {
            if (!this.validationAttempted) return '';
            const item = (this.items || [])[iIdx];
            const sup = item && (item.suppliers || [])[sIdx];
            if (!sup) return '';
            if (field === 'supplier_id') {
                if (!sup.supplier_id) return 'Please select a supplier.';
                const dup = (item.suppliers || []).some((other, idx) => idx < sIdx && String(other.supplier_id) === String(sup.supplier_id));
                if (dup) return 'Each supplier can only be added once per item.';
                return '';
            }
            if (field === 'payment_method') {
                if (sup.supplier_id && !sup.payment_method) return 'Please select a payment method.';
                return '';
            }
            return '';
        },

        offerFieldError(iIdx, sIdx, oIdx, field) {
            if (!this.validationAttempted) return '';
            const item = (this.items || [])[iIdx];
            const sup = item && (item.suppliers || [])[sIdx];
            const offer = sup && (sup.offers || [])[oIdx];
            if (!sup || !offer || !sup.supplier_id) return '';
            const effectiveUom = offer.offer_uom_id || item.uom_id;
            if (field === 'brand_id') {
                return !offer.brand_id ? 'Please select a brand.' : '';
            }
            if (field === 'offer_uom_id') {
                return !effectiveUom ? 'Please select a unit.' : '';
            }
            if (field === 'units_per_pack') {
                const pack = this.parseMoney(offer.units_per_pack);
                return (item.uom_id && effectiveUom && String(effectiveUom) !== String(item.uom_id) && pack <= 0)
                    ? 'Enter a value greater than 0.'
                    : '';
            }
            if (field === 'unit_price') {
                const price = this.parseMoney(offer.unit_price);
                return price <= 0 ? 'Unit cost must be greater than ₱0.00.' : '';
            }
            return '';
        },

        supHasError(iIdx, sIdx) {
            if (!this.validationAttempted) return false;
            if (this.supFieldError(iIdx, sIdx, 'supplier_id') || this.supFieldError(iIdx, sIdx, 'payment_method')) return true;
            const item = (this.items || [])[iIdx];
            const sup = item && (item.suppliers || [])[sIdx];
            if (!sup || !sup.supplier_id) return false;
            return (sup.offers || []).some((o, oIdx) =>
                this.offerFieldError(iIdx, sIdx, oIdx, 'brand_id')
                || this.offerFieldError(iIdx, sIdx, oIdx, 'offer_uom_id')
                || this.offerFieldError(iIdx, sIdx, oIdx, 'units_per_pack')
                || this.offerFieldError(iIdx, sIdx, oIdx, 'unit_price')
                || this.isDuplicateOffer(sup, oIdx)
            );
        },

        itemHasError(iIdx) {
            if (!this.validationAttempted) return false;
            if (
                this.itemFieldError(iIdx, 'item')
                || this.itemFieldError(iIdx, 'uom')
                || this.itemFieldError(iIdx, 'quantity')
                || this.itemFieldError(iIdx, 'sole_source_reason')
                || this.itemFieldError(iIdx, 'suppliers_count')
            ) return true;
            const item = (this.items || [])[iIdx];
            return (item?.suppliers || []).some((_, sIdx) => this.supHasError(iIdx, sIdx));
        },

        totalAttachmentCount() {
            return this.existingAttachmentCount + this.selectedAttachments.length;
        },

        formatFileSize(bytes) {
            const kb = Number(bytes || 0) / 1024;
            if (kb >= 1024) return (kb / 1024).toFixed(2) + ' MB';
            return kb.toFixed(1) + ' KB';
        },

        syncAttachmentsInput() {
            const input = this.$refs.attachmentsInput;
            if (!input || typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            this.selectedAttachments.forEach(f => dt.items.add(f));
            input.files = dt.files;
        },

        addAttachments(event) {
            this.attachmentError = '';
            const incoming = Array.from(event.target.files || []);
            const maxFiles = 50;
            const maxPerFile = 5 * 1024 * 1024;
            const maxTotal = 50 * 1024 * 1024;

            let currentBytes = this.existingAttachmentBytes + this.selectedAttachments.reduce((sum, f) => sum + f.size, 0);

            for (const f of incoming) {
                const duplicate = this.selectedAttachments.some(
                    existing => existing.name === f.name && existing.size === f.size && existing.lastModified === f.lastModified
                );
                if (duplicate) continue;

                if (this.totalAttachmentCount() >= maxFiles) {
                    this.attachmentError = 'Maximum of ' + maxFiles + ' supporting files allowed.';
                    break;
                }
                if (f.size > maxPerFile) {
                    this.attachmentError = `"${f.name}" exceeds the 5 MB per-file limit.`;
                    continue;
                }
                if ((currentBytes + f.size) > maxTotal) {
                    this.attachmentError = 'Combined supporting files exceed the 50 MB total limit.';
                    break;
                }

                this.selectedAttachments.push(f);
                this.selectedAttachmentUrls.push(URL.createObjectURL(f));
                currentBytes += f.size;
            }

            this.syncAttachmentsInput();
            if (this.$refs.attachmentsPicker) {
                this.$refs.attachmentsPicker.value = '';
            }
        },

        removeSelectedAttachment(idx) {
            const url = this.selectedAttachmentUrls[idx];
            if (url) {
                try { URL.revokeObjectURL(url); } catch (e) {}
            }
            this.selectedAttachments.splice(idx, 1);
            this.selectedAttachmentUrls.splice(idx, 1);
            this.attachmentError = '';
            this.syncAttachmentsInput();
        },

        // Signature canvas drawing
        canvasPos(e) {
            const canvas = this.$refs.sigCanvas;
            const rect = canvas.getBoundingClientRect();
            const scaleX = canvas.width / rect.width;
            const scaleY = canvas.height / rect.height;
            return { x: (e.clientX - rect.left) * scaleX, y: (e.clientY - rect.top) * scaleY };
        },

        startDraw(e) {
            const canvas = this.$refs.sigCanvas;
            if (!canvas) return;
            canvas.setPointerCapture(e.pointerId);
            const ctx = canvas.getContext('2d');
            const pos = this.canvasPos(e);
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            ctx.lineJoin = 'round';
            ctx.strokeStyle = '#0f172a';
            ctx.beginPath();
            ctx.moveTo(pos.x, pos.y);
            this.drawing = true;
        },

        moveDraw(e) {
            if (!this.drawing) return;
            const canvas = this.$refs.sigCanvas;
            const ctx = canvas.getContext('2d');
            const pos = this.canvasPos(e);
            ctx.lineTo(pos.x, pos.y);
            ctx.stroke();
        },

        trimCanvasDataUrl(canvas, pad = 10) {
            if (!canvas || !canvas.width || !canvas.height) return '';
            try {
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                const { data } = ctx.getImageData(0, 0, canvas.width, canvas.height);
                let minX = canvas.width, minY = canvas.height, maxX = -1, maxY = -1;
                for (let y = 0; y < canvas.height; y++) {
                    for (let x = 0; x < canvas.width; x++) {
                        if (data[(y * canvas.width + x) * 4 + 3] > 8) {
                            if (x < minX) minX = x;
                            if (y < minY) minY = y;
                            if (x > maxX) maxX = x;
                            if (y > maxY) maxY = y;
                        }
                    }
                }
                if (maxX < 0) return '';
                minX = Math.max(0, minX - pad);
                minY = Math.max(0, minY - pad);
                maxX = Math.min(canvas.width - 1, maxX + pad);
                maxY = Math.min(canvas.height - 1, maxY + pad);
                const out = document.createElement('canvas');
                out.width = maxX - minX + 1;
                out.height = maxY - minY + 1;
                out.getContext('2d').drawImage(canvas, minX, minY, out.width, out.height, 0, 0, out.width, out.height);
                return out.toDataURL('image/png');
            } catch (e) {
                return canvas.toDataURL('image/png');
            }
        },

        endDraw() {
            if (!this.drawing) return;
            this.drawing = false;
            this.signatureData = this.trimCanvasDataUrl(this.$refs.sigCanvas) || this.$refs.sigCanvas.toDataURL('image/png');
        },

        clearSignature() {
            const canvas = this.$refs.sigCanvas;
            if (canvas) {
                canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
            }
            this.signatureData = '';
        },

        drawImageOnCanvas(dataUrl) {
            const canvas = this.$refs.sigCanvas;
            if (!canvas || !dataUrl) return;
            const ctx = canvas.getContext('2d');
            const img = new Image();
            img.onload = () => {
                ctx.clearRect(0, 0, canvas.width, canvas.height);
                const ratio = Math.min((canvas.width - 20) / img.width, (canvas.height - 20) / img.height, 1);
                const w = img.width * ratio;
                const h = img.height * ratio;
                ctx.drawImage(img, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
            };
            img.src = dataUrl;
        },

        applySavedSignature(dataUrl) {
            this.signatureData = dataUrl;
            this.drawImageOnCanvas(dataUrl);
        },

        async loadSignatureFile(event) {
            const file = event.target.files?.[0];
            if (!file) return;
            if (window.PrismSignatureImage && typeof window.PrismSignatureImage.fromFile === 'function') {
                try {
                    const cleaned = await window.PrismSignatureImage.fromFile(file);
                    if (cleaned) {
                        this.signatureData = cleaned;
                        this.drawImageOnCanvas(cleaned);
                        return;
                    }
                } catch (e) {
                    // Fallback to raw FileReader + server-side GD normalization if paper check rejects
                }
            }
            const reader = new FileReader();
            reader.onload = () => {
                if (typeof reader.result === 'string') {
                    this.signatureData = reader.result;
                    this.drawImageOnCanvas(reader.result);
                }
            };
            reader.readAsDataURL(file);
        },

        openPreviewModal() {
            this.previewTimestamp = new Date().toLocaleString('en-US');
            this.previewModalOpen = true;
        },

        previewDateText() {
            const d = new Date();
            const mm = String(d.getMonth() + 1).padStart(2, '0');
            const dd = String(d.getDate()).padStart(2, '0');
            return mm + '/' + dd + '/' + d.getFullYear();
        },

        previewRisRows() {
            const rows = [];
            const fmtPeso = (n) => '₱' + Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            const hasAnyFilledItem = (this.items || []).some((it) => {
                if (this.itemDisplayName(it) || it.uom_id || Number(it.quantity || 0) > 0) return true;
                return (it.suppliers || []).some((s) => s.supplier_id || (s.offers || []).some((o) => o.brand_id || this.parseMoney(o.unit_price) > 0));
            });

            (this.items || []).forEach(item => {
                const rawName = this.itemDisplayName(item);
                const reqQty = Number(item.quantity || 0);
                const hasOfferData = (item.suppliers || []).some((s) => s.supplier_id || (s.offers || []).some((o) => o.brand_id || this.parseMoney(o.unit_price) > 0));
                if (hasAnyFilledItem && !rawName && !item.uom_id && reqQty <= 0 && !hasOfferData) {
                    return;
                }
                const itemName = rawName || '\u00A0';
                const itemUom = item.uom_id ? this.uomName(item.uom_id) : '\u00A0';
                const requestedText = reqQty > 0 ? String(reqQty) : '\u00A0';

                const rawOffers = [];
                (item.suppliers || []).forEach(s => {
                    const supLabel = s.supplier_id ? this.supplierName(s.supplier_id) : '';
                    (s.offers || []).forEach(o => {
                        const priceNum = this.parseMoney(o.unit_price);
                        const hasAny = s.supplier_id || o.brand_id || priceNum > 0;
                        if (!hasAny) return;
                        const stats = typeof this.computeOfferStats === 'function'
                            ? this.computeOfferStats(item, o)
                            : null;
                        const offerUnits = (stats && stats.offerUnits > 0)
                            ? stats.offerUnits
                            : Math.max(1, reqQty || 1);
                        const lineTotal = priceNum > 0 ? (offerUnits * priceNum) : 0;
                        const offerUomName = o.offer_uom_id ? this.uomName(o.offer_uom_id) : itemUom;
                        const packNum = this.parseMoney(o.units_per_pack);
                        const diffUom = Boolean(item.uom_id && o.offer_uom_id && String(o.offer_uom_id) !== String(item.uom_id));
                        const unitLabel = (diffUom && packNum > 0)
                            ? (offerUomName + ' (' + packNum + ' ' + itemUom + ')')
                            : offerUomName;
                        rawOffers.push({
                            brand: o.brand_id ? this.brandName(o.brand_id) : '\u00A0',
                            unit: unitLabel,
                            supplier: supLabel || '\u00A0',
                            supplierKey: (supLabel || '').toLowerCase(),
                            unitCost: priceNum > 0 ? fmtPeso(priceNum) : '\u00A0',
                            amount: lineTotal > 0 ? fmtPeso(lineTotal) : '\u00A0',
                            amountNum: lineTotal > 0 ? lineTotal : 0,
                        });
                    });
                });

                if (rawOffers.length === 0) {
                    rows.push({
                        itemName,
                        brand: '\u00A0',
                        unit: itemUom,
                        supplier: '\u00A0',
                        requested: requestedText,
                        unitCost: '\u00A0',
                        amount: '\u00A0',
                        amountNum: 0,
                        showItem: true,
                        itemSpan: 1,
                        showSupplier: true,
                        supplierSpan: 1,
                    });
                    return;
                }

                rawOffers.forEach((of, idx) => {
                    const prev = idx > 0 ? rawOffers[idx - 1] : null;
                    const sameSup = prev && of.supplierKey !== '' && of.supplierKey === prev.supplierKey;
                    let supplierSpan = 1;
                    if (!sameSup && of.supplierKey !== '') {
                        for (let j = idx + 1; j < rawOffers.length; j++) {
                            if (rawOffers[j].supplierKey !== of.supplierKey) break;
                            supplierSpan++;
                        }
                    }
                    rows.push({
                        itemName,
                        brand: of.brand,
                        unit: of.unit,
                        supplier: of.supplier,
                        requested: requestedText,
                        unitCost: of.unitCost,
                        amount: of.amount,
                        amountNum: of.amountNum || 0,
                        showItem: idx === 0,
                        itemSpan: rawOffers.length,
                        showSupplier: !sameSup,
                        supplierSpan,
                    });
                });
            });

            return rows;
        },

        previewRisAmountTotalText() {
            const sum = (this.previewRisRows() || []).reduce((acc, row) => acc + (Number(row.amountNum) || 0), 0);
            return '₱' + sum.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        lowestTotalAmount() {
            let sum = 0;
            (this.items || []).forEach(item => {
                const cmp = this.itemComparisonSummary(item);
                const lowest = cmp.find(r => r.isLowest);
                if (lowest && lowest.total > 0) sum += lowest.total;
            });
            return Math.round(sum * 100) / 100;
        },

        hasSelectedItem() {
            return (this.items || []).some(it => Boolean(it && (it.item_id || String(it.item_name || '').trim() !== '')));
        },

        previewLowestTotalText() {
            const sum = this.lowestTotalAmount();
            return '₱' + sum.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        previewItemCards() {
            return this.items.map(item => {
                const qtyText = item.quantity
                    ? (item.quantity + (item.uom_id ? ' ' + this.uomName(item.uom_id) : ''))
                    : '—';
                const offers = [];
                item.suppliers.forEach(s => {
                    const supLabel = s.supplier_id ? this.supplierName(s.supplier_id) : '';
                    s.offers.forEach(o => {
                        const priceNum = this.parseMoney(o.unit_price);
                        const hasAny = s.supplier_id || o.brand_id || (priceNum > 0);
                        if (!hasAny) return;
                        offers.push({
                            brand: o.brand_id ? this.brandName(o.brand_id) : '—',
                            supplier: supLabel || '—',
                            soldAs: o.offer_uom_id ? this.uomName(o.offer_uom_id) : (item.uom_id ? this.uomName(item.uom_id) : '—'),
                            price: priceNum > 0
                                ? ('₱' + priceNum.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }))
                                : '₱0.00',
                        });
                    });
                });
                return {
                    itemName: this.itemDisplayName(item) || 'Untitled item',
                    requestedQtyText: qtyText,
                    offers,
                };
            });
        },

        validateForSubmit() {
            const errs = [];
            let firstInvalidItemIdx = null;
            let firstInvalidSupIdx = null;

            const markInvalid = (iIdx, sIdx = null) => {
                if (firstInvalidItemIdx === null) {
                    firstInvalidItemIdx = iIdx;
                    firstInvalidSupIdx = sIdx;
                }
            };

            if (!this.items || this.items.length < 1) {
                errs.push('Add at least one item to the canvass.');
            } else {
                const seenItems = new Map();
                this.items.forEach((item, iIdx) => {
                    const label = 'Item ' + (iIdx + 1);
                    if (!item.item_id && !String(item.item_name || '').trim()) {
                        errs.push(label + ': Please select an item.');
                        markInvalid(iIdx);
                    } else {
                        const itemKey = item.item_id
                            ? ('id:' + String(item.item_id))
                            : ('name:' + String(item.item_name || '').trim().replace(/\s+/g, ' ').toLowerCase());
                        if (seenItems.has(itemKey)) {
                            errs.push(label + ': This item is already added in Item ' + seenItems.get(itemKey) + '.');
                            markInvalid(iIdx);
                        } else {
                            seenItems.set(itemKey, iIdx + 1);
                        }
                    }
                    if (!item.uom_id) {
                        errs.push(label + ': Please select a unit (Unit).');
                        markInvalid(iIdx);
                    }
                    const qty = parseInt(item.quantity, 10);
                    if (!qty || qty < 1) {
                        errs.push(label + ': Requested quantity must be at least 1.');
                        markInvalid(iIdx);
                    }

                    const seenSuppliers = new Set();
                    let validSupplierCount = 0;

                    (item.suppliers || []).forEach((sup, sIdx) => {
                        const supLabel = label + ', Supplier ' + (sIdx + 1);
                        if (!sup.supplier_id) {
                            errs.push(supLabel + ': Please select a supplier.');
                            markInvalid(iIdx, sIdx);
                            return;
                        }
                        if (!sup.payment_method) {
                            errs.push(supLabel + ': Please select a payment method.');
                            markInvalid(iIdx, sIdx);
                        }
                        if (seenSuppliers.has(String(sup.supplier_id))) {
                            errs.push(label + ': Each supplier can only be added once per item.');
                            markInvalid(iIdx, sIdx);
                            return;
                        }
                        seenSuppliers.add(String(sup.supplier_id));
                        validSupplierCount++;

                        const offers = sup.offers || [];
                        if (offers.length < 1) {
                            errs.push(supLabel + ': Add at least 1 brand offer.');
                            markInvalid(iIdx, sIdx);
                            return;
                        }

                        const seenPairs = new Set();
                        offers.forEach((offer, oIdx) => {
                            const offLabel = supLabel + ', Brand offer ' + (oIdx + 1);
                            const effectiveUom = offer.offer_uom_id || item.uom_id;
                            const price = this.parseMoney(offer.unit_price);
                            const pack = this.parseMoney(offer.units_per_pack);

                            if (!offer.brand_id) {
                                errs.push(offLabel + ': Select a brand.');
                                markInvalid(iIdx, sIdx);
                            }
                            if (!effectiveUom) {
                                errs.push(offLabel + ': Select a "Sold as" unit.');
                                markInvalid(iIdx, sIdx);
                            }
                            if (item.uom_id && effectiveUom && String(effectiveUom) !== String(item.uom_id) && pack <= 0) {
                                errs.push(offLabel + ': Units per offer unit must be greater than 0.');
                                markInvalid(iIdx, sIdx);
                            }
                            if (price <= 0) {
                                errs.push(offLabel + ': Price must be greater than ₱0.00.');
                                markInvalid(iIdx, sIdx);
                            }
                            if (offer.brand_id && effectiveUom) {
                                const key = String(offer.brand_id) + ':' + String(effectiveUom);
                                if (seenPairs.has(key)) {
                                    errs.push(supLabel + ': A brand and unit combination can only be listed once per supplier.');
                                    markInvalid(iIdx, sIdx);
                                } else {
                                    seenPairs.add(key);
                                }
                            }
                        });
                    });

                    if (item.is_sole_source && !String(item.sole_source_reason || '').trim()) {
                        errs.push(label + ': Please enter a justification note for Sole Source.');
                        markInvalid(iIdx);
                    }

                    if (item.is_sole_source && validSupplierCount > 1) {
                        errs.push(label + ': Sole Source items can only have 1 supplier.');
                        markInvalid(iIdx);
                    }

                    const minRequiredSuppliers = item.is_sole_source ? 1 : 2;
                    if (validSupplierCount < minRequiredSuppliers) {
                        errs.push(
                            item.is_sole_source
                                ? (label + ': Add at least 1 supplier for this Sole Source item before submitting.')
                                : (label + ': Add at least 2 distinct suppliers before submitting.')
                        );
                        markInvalid(iIdx);
                    }
                });
            }

            if (!String(this.purpose || '').trim()) {
                this.purposeError = 'Purpose is required before submitting.';
                this.purposeCardOpen = true;
                errs.push('Purpose is required before submitting.');
            }
            if (this.totalAttachmentCount() < 1) {
                this.attachmentError = 'Please attach at least 1 supporting quotation file before submitting.';
                this.purposeCardOpen = true;
                errs.push('Please attach at least 1 supporting quotation file before submitting.');
            }
            if (!this.signatureData) {
                this.sigPadOpen = true;
                errs.push('Purchaser signature is required before submitting.');
            }

            if (errs.length > 0 && firstInvalidItemIdx !== null && this.items[firstInvalidItemIdx]) {
                this.activeItemIdx = firstInvalidItemIdx;
                this.items[firstInvalidItemIdx].collapsed = false;
                if (firstInvalidSupIdx !== null) {
                    this.items[firstInvalidItemIdx].activeSupplierIdx = firstInvalidSupIdx;
                }
            }

            return errs;
        },

        submitForm(action) {
            this.saveAction = action;
            this.purposeError = '';
            this.clientErrors = [];
            if (this.attachmentError && this.totalAttachmentCount() > 0) {
                this.clientErrors = [this.attachmentError];
                this.$nextTick(() => this.$refs.clientErrorBanner?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                return;
            }
            if (action === 'submit') {
                if (this.isReturnedRevision && !this.hasRevisionChanges()) {
                    this.clientErrors = ['No changes detected. Please make at least one modification before resubmitting for review.'];
                    this.$nextTick(() => this.$refs.clientErrorBanner?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                    return;
                }
                this.validationAttempted = true;
                const errs = this.validateForSubmit();
                if (errs.length > 0) {
                    this.clientErrors = [];
                    this.$nextTick(() => {
                        const firstErr = this.$refs.canvassForm?.querySelector('[data-canvass-error-active="1"]');
                        if (firstErr) {
                            firstErr.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    });
                    return;
                }
                this.validationAttempted = false;
                this.submitConfirmModalOpen = true;
                return;
            }
            this.$nextTick(() => this.$refs.canvassForm.submit());
        },

        confirmFinalSubmit() {
            if (this.isSubmitting) return;
            this.isSubmitting = true;
            this.saveAction = 'submit';
            this.$nextTick(() => this.$refs.canvassForm.submit());
        },

        onFormSubmit(event) {
            if (this.attachmentError) {
                event.preventDefault();
                alert(this.attachmentError);
            }
        },
    };
}
</script>
@endpush
@endsection
