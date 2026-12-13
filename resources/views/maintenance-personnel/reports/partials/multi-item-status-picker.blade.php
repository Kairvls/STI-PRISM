@php
    $pickerItems = collect($items ?? [])->values();
    $openStatuses = ['Pending', 'Processing', 'Waiting for Parts'];
    $openItems = $pickerItems->filter(fn ($i) => in_array((string) ($i->report_item_status ?? ''), $openStatuses, true))->values();
    $closedItems = $pickerItems->reject(fn ($i) => in_array((string) ($i->report_item_status ?? ''), $openStatuses, true))->values();
    $hasWaitingItem = $openItems->contains(fn ($i) => (string) ($i->report_item_status ?? '') === 'Waiting for Parts');

    $notesTargetId = $notesTargetId ?? null;
    $imageTargetId = $imageTargetId ?? null;
    $replacementWarnTargetId = $replacementWarnTargetId ?? null;
    $submitBtnTargetId = $submitBtnTargetId ?? null;
@endphp

@once
<style>
    .mi-pill {
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        transition: all 0.15s ease;
    }
    .mi-pill:hover {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }
    .mi-pill[data-active="1"][data-val="Processing"] {
        border-color: #2563eb;
        background: #eff6ff;
        color: #1d4ed8;
        box-shadow: 0 0 0 1px #2563eb;
    }
    .mi-pill[data-active="1"][data-val="Waiting for Parts"] {
        border-color: #f97316;
        background: #fff7ed;
        color: #c2410c;
        box-shadow: 0 0 0 1px #f97316;
    }
    .mi-pill[data-active="1"][data-val="Resolved"] {
        border-color: #059669;
        background: #ecfdf5;
        color: #047857;
        box-shadow: 0 0 0 1px #059669;
    }
    .mi-pill[data-active="1"][data-val="For Replacement"] {
        border-color: #d97706;
        background: #fffbeb;
        color: #b45309;
        box-shadow: 0 0 0 1px #d97706;
    }
</style>
<script>
    window.miSyncPicker = function (root) {
        if (!root) return;
        const inputs = Array.from(root.querySelectorAll('input[data-mi-input]'));
        let selectedCount = 0;
        let hasReplacement = false;

        inputs.forEach((input) => {
            const val = (input.value || '').trim();
            if (val !== '') {
                selectedCount++;
                if (val === 'For Replacement') hasReplacement = true;
            }
            const card = input.closest('[data-mi-card]');
            if (card) {
                card.querySelectorAll('[data-mi-pill]').forEach((btn) => {
                    btn.dataset.active = (btn.dataset.val === val) ? '1' : '0';
                });
            }
        });

        const errEl = root.querySelector('[data-mi-error]');
        if (errEl && selectedCount > 0) {
            errEl.classList.add('hidden');
        }

        const countBadge = root.querySelector('[data-mi-selected-count]');
        if (countBadge) {
            countBadge.textContent = selectedCount > 0 ? `${selectedCount} selected` : 'None selected';
            countBadge.className = selectedCount > 0
                ? 'rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700'
                : 'rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-500';
        }

        const notesId = root.dataset.notesTarget;
        const imageId = root.dataset.imageTarget;
        const warnId = root.dataset.warnTarget;
        const submitId = root.dataset.submitTarget;

        if (notesId) {
            const el = document.getElementById(notesId);
            if (el) el.classList.toggle('hidden', selectedCount === 0);
        }
        if (imageId) {
            const el = document.getElementById(imageId);
            if (el) el.classList.toggle('hidden', selectedCount === 0);
        }
        if (warnId) {
            const el = document.getElementById(warnId);
            if (el) el.classList.toggle('hidden', !hasReplacement);
        }
        if (submitId) {
            const btn = document.getElementById(submitId);
            if (btn) {
                btn.textContent = selectedCount > 0
                    ? `Update status (${selectedCount})`
                    : 'Update status';
            }
        }
    };

    window.miToggleItemStatus = function (btn) {
        const card = btn.closest('[data-mi-card]');
        const root = btn.closest('[data-mi-root]');
        if (!card || !root) return;
        const input = card.querySelector('input[data-mi-input]');
        if (!input) return;
        const nextVal = btn.dataset.val || '';
        input.value = (input.value === nextVal) ? '' : nextVal;
        window.miSyncPicker(root);
    };

    window.miApplyAllStatus = function (btn, val) {
        const root = btn.closest('[data-mi-root]');
        if (!root) return;
        root.querySelectorAll('[data-mi-card]').forEach((card) => {
            const input = card.querySelector('input[data-mi-input]');
            if (!input) return;
            const current = card.dataset.currentStatus || '';
            if (val === '') {
                input.value = '';
            } else if (val === current) {
                input.value = '';
            } else {
                input.value = val;
            }
        });
        window.miSyncPicker(root);
    };

    window.miToggleItemDetails = function (btn) {
        const card = btn.closest('[data-mi-card]');
        if (!card) return;
        const panel = card.querySelector('[data-mi-details]');
        if (!panel) return;
        const isHidden = panel.classList.toggle('hidden');
        btn.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
        const label = btn.querySelector('[data-mi-details-label]');
        if (label) label.textContent = isHidden ? 'Details' : 'Hide';
    };

    document.addEventListener('submit', function (event) {
        const form = event.target;
        if (!form || typeof form.querySelector !== 'function') return;
        const root = form.querySelector('[data-mi-root]');
        if (!root) return;
        const anyPicked = Array.from(root.querySelectorAll('input[data-mi-input]'))
            .some((input) => (input.value || '').trim() !== '');
        if (!anyPicked) {
            event.preventDefault();
            const errEl = root.querySelector('[data-mi-error]');
            if (errEl) {
                errEl.classList.remove('hidden');
                errEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }
    }, true);
</script>
@endonce

<div
    data-mi-root
    data-notes-target="{{ $notesTargetId ?? '' }}"
    data-image-target="{{ $imageTargetId ?? '' }}"
    data-warn-target="{{ $replacementWarnTargetId ?? '' }}"
    data-submit-target="{{ $submitBtnTargetId ?? '' }}"
    class="space-y-3"
>
    {{-- Header + Quick Apply All Bar --}}
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <p class="text-sm font-semibold text-slate-800">
                Equipment decisions
            </p>
            <span data-mi-selected-count class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-500">
                None selected
            </span>
        </div>
        <span class="text-[11px] text-slate-400">
            {{ $openItems->count() }} open {{ \Illuminate\Support\Str::plural('item', $openItems->count()) }}
        </span>
    </div>

    <div class="flex flex-wrap items-center gap-1.5 rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-2">
        <span class="mr-1 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Apply all:</span>
        @if ($hasWaitingItem)
            <button
                type="button"
                onclick="miApplyAllStatus(this, 'Processing')"
                class="rounded-lg border border-blue-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-blue-700 transition hover:bg-blue-50"
            >
                In Progress
            </button>
        @endif
        <button
            type="button"
            onclick="miApplyAllStatus(this, 'Waiting for Parts')"
            class="rounded-lg border border-orange-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-orange-700 transition hover:bg-orange-50"
        >
            Waiting for Parts
        </button>
        <button
            type="button"
            onclick="miApplyAllStatus(this, 'Resolved')"
            class="rounded-lg border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-50"
        >
            Resolved
        </button>
        <button
            type="button"
            onclick="miApplyAllStatus(this, 'For Replacement')"
            class="rounded-lg border border-amber-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-amber-700 transition hover:bg-amber-50"
        >
            For Replacement
        </button>
        <button
            type="button"
            onclick="miApplyAllStatus(this, '')"
            class="ml-auto text-[11px] font-medium text-slate-400 transition hover:text-slate-700"
        >
            Clear
        </button>
    </div>

    <p data-mi-error class="hidden rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-medium text-rose-700">
        Select a new status for at least one open equipment item before updating.
    </p>

    {{-- Compact Open Item Decision Cards --}}
    <div class="space-y-2">
        @foreach ($openItems as $item)
            @php
                $itemId = (int) ($item->report_item_id ?? 0);
                $itemStatus = (string) ($item->report_item_status ?? 'Processing');
                $itemTag = trim((string) ($item->equipment_asset_tag ?? ''));
                $itemIssue = trim((string) (\App\Support\ReportItems::itemIssue($item) ?? ''));
                $hasRepeat = ! empty($item->repeat_report_count) && (int) $item->repeat_report_count > 1;
                $currentPillClass = match ($itemStatus) {
                    'Waiting for Parts' => 'bg-orange-50 text-orange-700',
                    'Processing' => 'bg-blue-50 text-blue-700',
                    default => 'bg-amber-50 text-amber-700',
                };
            @endphp
            <div
                data-mi-card
                data-current-status="{{ $itemStatus }}"
                class="rounded-xl border border-slate-200 bg-white p-3 transition hover:border-slate-300"
            >
                <input type="hidden" name="item_statuses[{{ $itemId }}]" value="" data-mi-input>

                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="truncate text-sm font-semibold text-slate-900">
                                {{ \App\Support\ReportItems::displayName($item) }}
                            </span>
                            @if ($itemTag !== '')
                                <span class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10.5px] font-medium text-slate-600">
                                    {{ $itemTag }}
                                </span>
                            @endif
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $currentPillClass }}">
                                {{ \App\Support\ReportStatuses::label($itemStatus) }}
                            </span>
                            @if ($hasRepeat)
                                <span class="rounded-full bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-rose-700">
                                    Prioritize
                                </span>
                            @endif
                        </div>
                        @if ($itemIssue !== '')
                            <p class="mt-0.5 truncate text-xs text-slate-500" title="{{ $itemIssue }}">
                                {{ $itemIssue }}
                            </p>
                        @endif
                    </div>

                    <button
                        type="button"
                        onclick="miToggleItemDetails(this)"
                        aria-expanded="false"
                        class="inline-flex shrink-0 items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
                    >
                        <span data-mi-details-label>Details</span>
                        <span aria-hidden="true">▾</span>
                    </button>
                </div>

                {{-- Per-Item Status Choice Pills --}}
                <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                    @if ($itemStatus === 'Waiting for Parts')
                        <button
                            type="button"
                            data-mi-pill
                            data-val="Processing"
                            data-active="0"
                            onclick="miToggleItemStatus(this)"
                            class="mi-pill inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold"
                        >
                            <span class="h-1.5 w-1.5 rounded-full bg-blue-500"></span>
                            In Progress
                        </button>
                    @else
                        <button
                            type="button"
                            data-mi-pill
                            data-val="Waiting for Parts"
                            data-active="0"
                            onclick="miToggleItemStatus(this)"
                            class="mi-pill inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold"
                        >
                            <span class="h-1.5 w-1.5 rounded-full bg-orange-500"></span>
                            Waiting for Parts
                        </button>
                    @endif

                    <button
                        type="button"
                        data-mi-pill
                        data-val="Resolved"
                        data-active="0"
                        onclick="miToggleItemStatus(this)"
                        class="mi-pill inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                        Resolved
                    </button>

                    <button
                        type="button"
                        data-mi-pill
                        data-val="For Replacement"
                        data-active="0"
                        onclick="miToggleItemStatus(this)"
                        class="mi-pill inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                        For Replacement
                    </button>
                </div>

                {{-- Collapsible Equipment Specs & Repeat Alert --}}
                <div data-mi-details class="mt-2.5 hidden border-t border-slate-100 pt-2.5">
                    @include('components.tables.partials.report-item-equipment-details', [
                        'item' => $item,
                        'compact' => true,
                    ])
                    @include('components.tables.partials.report-item-repeat-badge', ['item' => $item])
                </div>
            </div>
        @endforeach
    </div>

    {{-- Already-Finalized Items (Compact Read-Only Summary) --}}
    @if ($closedItems->isNotEmpty())
        <div class="rounded-xl border border-slate-200/70 bg-slate-50/70 px-3 py-2">
            <p class="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-slate-400">
                Already completed ({{ $closedItems->count() }})
            </p>
            <div class="space-y-1">
                @foreach ($closedItems as $done)
                    <div class="flex items-center justify-between gap-2 text-xs text-slate-600">
                        <span class="truncate font-medium">
                            {{ \App\Support\ReportItems::displayName($done) }}
                            @if (! empty($done->equipment_asset_tag))
                                <span class="font-mono text-[10.5px] text-slate-400">· {{ $done->equipment_asset_tag }}</span>
                            @endif
                        </span>
                        <span class="shrink-0 rounded-full bg-slate-200/70 px-2 py-0.5 text-[10px] font-semibold text-slate-700">
                            {{ \App\Support\ReportStatuses::label((string) ($done->report_item_status ?? '')) }}
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
