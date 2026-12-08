@php
    $pcLimit = \App\Support\PettyCashSettings::limit();
    $pcFundName = \App\Support\PettyCashSettings::fundName();
    $pcCustodianName = \App\Support\PettyCashSettings::custodianName();
    $pcCategories = \App\Http\Controllers\PettyCashController::EXPENSE_CATEGORIES;
    $pcDefaultSig = (string) (optional(($savedSignatures ?? collect())->first())->preview_url ?? '');
    $pcUomNames = collect($uoms ?? [])->map(fn ($u) => is_object($u) ? ($u->uom_name ?? $u->name ?? '') : (string) $u)->filter()->values()->all();
    if ($pcUomNames === []) {
        $pcUomNames = ['pcs', 'box', 'pack', 'set', 'bottle', 'roll', 'ream', 'unit', 'kg', 'liter', 'meter'];
    }
@endphp

<div
    x-data="{
        open: false,
        discardOpen: false,
        removeItemModalOpen: false,
        pendingRemoveItemIdx: null,
        dirty: false,
        initialSnapshot: '',
        editFund: false,
        submitAction: 'submit',
        limit: {{ (float) $pcLimit }},
        form: {
            request_type: 'advance',
            petty_cash_fund_name: @js($pcFundName),
            petty_cash_custodian_name: @js($pcCustodianName),
            expense_category: 'Office Supplies',
            purpose: '',
            payee_name: @js(auth()->user()->user_full_name ?? ''),
            expense_date: @js(now()->format('Y-m-d')),
            or_number: '',
            requester_signature: @js($pcDefaultSig),
            items: [{ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' }],
        },
        openWithPrefill(detail) {
            this.form = {
                request_type: 'advance',
                petty_cash_fund_name: @js($pcFundName),
                petty_cash_custodian_name: @js($pcCustodianName),
                expense_category: 'Office Supplies',
                purpose: (detail && detail.purpose) ? String(detail.purpose) : '',
                payee_name: @js(auth()->user()->user_full_name ?? ''),
                expense_date: @js(now()->format('Y-m-d')),
                or_number: '',
                requester_signature: @js($pcDefaultSig),
                items: (detail && Array.isArray(detail.items) && detail.items.length > 0)
                    ? detail.items.map(i => ({
                        item_description: i.item_description || '',
                        unit: i.unit || 'pcs',
                        quantity: i.quantity || 1,
                        unit_cost: i.unit_cost || '',
                    }))
                    : [{ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' }],
            };
            this.initialSnapshot = JSON.stringify(this.form);
            this.dirty = false;
            this.editFund = false;
            this.discardOpen = false;
            this.removeItemModalOpen = false;
            this.pendingRemoveItemIdx = null;
            this.open = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        hasPendingChanges() {
            return this.dirty || (this.initialSnapshot !== '' && JSON.stringify(this.form) !== this.initialSnapshot);
        },
        attemptClose() {
            if (this.hasPendingChanges()) {
                this.discardOpen = true;
            } else {
                this.open = false;
            }
        },
        itemHasActions(item) {
            if (!item) return false;
            const desc = String(item.item_description || '').trim();
            const unit = String(item.unit || '').trim().toLowerCase();
            const qty = Number(item.quantity);
            const cost = String(item.unit_cost ?? '').trim();
            return desc !== ''
                || (unit !== '' && unit !== 'pcs')
                || (!Number.isNaN(qty) && qty !== 1)
                || (cost !== '' && Number(cost) > 0);
        },
        addItem() {
            this.form.items.push({ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' });
            this.dirty = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        requestRemoveItem(idx) {
            if (this.form.items.length <= 1) return;
            const item = this.form.items[idx];
            if (this.itemHasActions(item)) {
                this.pendingRemoveItemIdx = idx;
                this.removeItemModalOpen = true;
                return;
            }
            this.confirmRemoveItem(idx);
        },
        confirmRemoveItem(idx = null) {
            const targetIdx = idx !== null ? idx : this.pendingRemoveItemIdx;
            if (targetIdx === null || targetIdx === undefined || this.form.items.length <= 1) {
                this.cancelRemoveItem();
                return;
            }
            this.form.items.splice(targetIdx, 1);
            this.dirty = true;
            this.pendingRemoveItemIdx = null;
            this.removeItemModalOpen = false;
        },
        cancelRemoveItem() {
            this.pendingRemoveItemIdx = null;
            this.removeItemModalOpen = false;
        },
        pendingRemoveItemLabel() {
            if (this.pendingRemoveItemIdx === null) return '';
            const item = this.form.items[this.pendingRemoveItemIdx];
            return item ? String(item.item_description || '').trim() : '';
        },
        totalAmount() {
            return Math.round(
                (this.form.items || []).reduce((sum, it) => sum + ((Number(it.quantity) || 0) * (Number(it.unit_cost) || 0)), 0) * 100
            ) / 100;
        },
    }"
    @open-canvass-petty-cash.window="openWithPrefill($event.detail)"
>
    <template x-teleport="body">
        <div
            x-cloak
            x-show="open"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (open && !discardOpen && !removeItemModalOpen) attemptClose()"
            @click.self="attemptClose()"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[90vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                {{-- Header --}}
                <div class="flex shrink-0 items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h3 class="text-base font-semibold text-slate-900">New Petty Cash / Reimbursement</h3>
                            <span class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-medium text-slate-600">
                                Limit ≤ ₱{{ number_format((float) $pcLimit, 2) }}
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-slate-500">
                            After release: Receiving Report (Receiving Officer) → Liquidation Report (Accounting).
                        </p>
                    </div>
                    <button type="button" @click="attemptClose()" class="rounded-lg p-1.5 text-slate-400 transition hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    action="{{ route('purchaser.pc.store') }}"
                    method="POST"
                    enctype="multipart/form-data"
                    @input="dirty = true"
                    @change="dirty = true"
                    class="flex min-h-0 flex-1 flex-col"
                >
                    @csrf
                    <input type="hidden" name="action" x-model="submitAction">
                    <input type="hidden" name="requester_signature" x-model="form.requester_signature">

                    {{-- Scrollable Body --}}
                    <div class="flex-1 space-y-5 overflow-y-auto px-6 py-5">
                        {{-- Request Type Selector --}}
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition"
                                :class="form.request_type === 'advance' ? 'border-[#0025cc] bg-blue-50/40 ring-1 ring-[#0025cc]' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                            >
                                <input type="radio" name="request_type" value="advance" x-model="form.request_type" class="sr-only">
                                <span
                                    class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition"
                                    :class="form.request_type === 'advance' ? 'border-[#0025cc] bg-[#0025cc]' : 'border-slate-300 bg-white'"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="form.request_type === 'advance'"></span>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-slate-900">Petty Cash Request (Advance)</div>
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">Request cash upfront, buy items, then submit Receiving Report &amp; Liquidation.</p>
                                </div>
                            </label>

                            <label
                                class="flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition"
                                :class="form.request_type === 'reimbursement' ? 'border-purple-600 bg-purple-50/40 ring-1 ring-purple-600' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'"
                            >
                                <input type="radio" name="request_type" value="reimbursement" x-model="form.request_type" class="sr-only">
                                <span
                                    class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border transition"
                                    :class="form.request_type === 'reimbursement' ? 'border-purple-600 bg-purple-600' : 'border-slate-300 bg-white'"
                                >
                                    <span class="h-1.5 w-1.5 rounded-full bg-white" x-show="form.request_type === 'reimbursement'"></span>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-xs font-semibold text-slate-900">Reimbursement (Already Paid)</div>
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-slate-500">Paid out of pocket; after release, submit Receiving Report &amp; Liquidation.</p>
                                </div>
                            </label>
                        </div>

                        {{-- Compact Fund & Custodian Bar (expandable on click) --}}
                        <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-slate-600">
                                    <span>
                                        <span class="text-slate-400">Fund:</span>
                                        <span class="font-medium text-slate-800" x-text="form.petty_cash_fund_name || 'Not set'"></span>
                                    </span>
                                    <span class="hidden text-slate-300 sm:inline">•</span>
                                    <span>
                                        <span class="text-slate-400">Custodian:</span>
                                        <span class="font-medium text-slate-800" x-text="form.petty_cash_custodian_name || 'Petty Cash Officer'"></span>
                                    </span>
                                </div>
                                <button
                                    type="button"
                                    @click="editFund = !editFund"
                                    class="text-[11px] font-semibold text-[#0025cc] hover:underline"
                                    x-text="editFund ? 'Done' : 'Edit'"
                                ></button>
                            </div>

                            <div x-show="editFund" x-cloak class="mt-3 grid grid-cols-1 gap-3 border-t border-slate-200/80 pt-3 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-medium text-slate-600">Petty Cash Fund</label>
                                    <input
                                        type="text"
                                        name="petty_cash_fund_name"
                                        data-no-max-limit
                                        x-model="form.petty_cash_fund_name"
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-medium text-slate-600">Petty Cash Custodian / Officer</label>
                                    <input
                                        type="text"
                                        name="petty_cash_custodian_name"
                                        data-no-max-limit
                                        x-model="form.petty_cash_custodian_name"
                                        placeholder="Petty Cash Officer"
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                            </div>
                        </div>

                        {{-- Section 1: Expense Details --}}
                        <div class="space-y-3.5">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Expense Details</div>

                            <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-3">
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Expense Category <span class="text-rose-500">*</span></label>
                                    <select
                                        name="expense_category"
                                        x-model="form.expense_category"
                                        required
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                        @foreach($pcCategories as $cat)
                                            <option value="{{ $cat }}">{{ $cat }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Date <span class="text-rose-500">*</span></label>
                                    <input
                                        type="date"
                                        name="expense_date"
                                        x-model="form.expense_date"
                                        required
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-medium text-slate-700">Payee / Purchaser <span class="text-rose-500">*</span></label>
                                    <input
                                        type="text"
                                        name="payee_name"
                                        x-model="form.payee_name"
                                        required
                                        class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                    >
                                </div>
                            </div>

                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-slate-700">Purpose / Justification <span class="text-rose-500">*</span></label>
                                <textarea
                                    name="purpose"
                                    x-model="form.purpose"
                                    rows="2"
                                    required
                                    placeholder="Briefly explain what this petty cash expense is for..."
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                ></textarea>
                            </div>

                            {{-- Official Receipt No. (for Reimbursement) --}}
                            <div x-show="form.request_type === 'reimbursement'" x-cloak>
                                <label class="mb-1.5 block text-xs font-medium text-slate-700">Official Receipt (OR) No. <span class="text-rose-500">*</span></label>
                                <input
                                    type="text"
                                    name="or_number"
                                    data-no-max-limit
                                    x-model="form.or_number"
                                    :required="form.request_type === 'reimbursement' && submitAction === 'submit'"
                                    placeholder="e.g. OR-2026-00142"
                                    class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                >
                            </div>
                        </div>

                        {{-- Section 2: Line Items --}}
                        <div class="space-y-2.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Items &amp; Breakdown</span>
                                <button
                                    type="button"
                                    @click="addItem()"
                                    class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-blue-50/50 px-2.5 py-1 text-[11px] font-semibold text-[#0025cc] transition hover:bg-blue-50"
                                >
                                    <i data-lucide="plus" class="h-3 w-3"></i> Add Item
                                </button>
                            </div>

                            <div class="overflow-hidden rounded-xl border border-slate-200 bg-white">
                                <div class="hidden border-b border-slate-100 bg-slate-50/80 px-3.5 py-2 text-[11px] font-medium text-slate-500 sm:grid sm:grid-cols-[minmax(0,1fr)_88px_72px_136px_32px] sm:gap-2.5">
                                    <span>Item Description</span>
                                    <span>Unit</span>
                                    <span>Qty</span>
                                    <span>Unit Cost</span>
                                    <span></span>
                                </div>

                                <div class="divide-y divide-slate-100">
                                    <template x-for="(item, idx) in form.items" :key="idx">
                                        <div class="grid grid-cols-12 items-center gap-2.5 p-3 sm:grid-cols-[minmax(0,1fr)_88px_72px_136px_32px] sm:px-3.5 sm:py-2.5">
                                            <div class="col-span-12 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Description</label>
                                                <input
                                                    type="text"
                                                    :name="'items[' + idx + '][item_description]'"
                                                    x-model="item.item_description"
                                                    required
                                                    placeholder="e.g. Door knob, bond paper"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-4 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Unit</label>
                                                <input
                                                    type="text"
                                                    :name="'items[' + idx + '][unit]'"
                                                    x-model="item.unit"
                                                    required
                                                    list="canvassPcUomList"
                                                    placeholder="pcs"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-3 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Qty</label>
                                                <input
                                                    type="number"
                                                    step="1"
                                                    min="1"
                                                    :name="'items[' + idx + '][quantity]'"
                                                    x-model="item.quantity"
                                                    required
                                                    placeholder="1"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-4 sm:col-span-1">
                                                <label class="mb-1 block text-[11px] font-medium text-slate-500 sm:hidden">Unit Cost</label>
                                                <input
                                                    type="number"
                                                    step="0.01"
                                                    min="0.01"
                                                    :name="'items[' + idx + '][unit_cost]'"
                                                    x-model="item.unit_cost"
                                                    required
                                                    placeholder="0.00"
                                                    class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                                                >
                                            </div>
                                            <div class="col-span-1 flex justify-end self-end sm:self-center">
                                                <button
                                                    type="button"
                                                    @click="requestRemoveItem(idx)"
                                                    :disabled="form.items.length <= 1"
                                                    class="rounded-lg p-1.5 text-slate-400 transition hover:bg-rose-50 hover:text-rose-600 disabled:cursor-not-allowed disabled:opacity-30"
                                                    title="Remove item"
                                                >
                                                    <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <datalist id="canvassPcUomList">
                                @foreach($pcUomNames as $u)
                                    <option value="{{ $u }}"></option>
                                @endforeach
                            </datalist>

                            <div x-show="totalAmount() > limit" x-cloak class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700">
                                Total exceeds the Petty Cash limit of ₱{{ number_format((float) $pcLimit, 2) }}. Please continue using Purchase Canvass instead.
                            </div>
                        </div>

                        {{-- Section 3: Attachments --}}
                        <div class="space-y-2">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Supporting Documents</div>
                            @include('partials.multi-file-upload', [
                                'name' => 'attachments[]',
                                'title' => 'Official Receipt / Supporting Documents',
                                'subtitle' => 'Required for Reimbursement · Optional for Advance · PDF or image, up to 10 files (5 MB max).',
                                'maxFiles' => 10,
                                'maxMb' => 5,
                                'accept' => '.pdf,.jpg,.jpeg,.png,.webp',
                                'class' => 'w-full overflow-hidden rounded-xl border border-slate-200 bg-white',
                            ])
                        </div>
                    </div>

                    {{-- Pinned Footer --}}
                    <div class="flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-slate-100 bg-slate-50/70 px-6 py-3.5">
                        <div class="flex items-baseline gap-2">
                            <span class="text-xs text-slate-500">Total</span>
                            <span class="text-base font-bold tabular-nums" :class="totalAmount() > limit ? 'text-rose-600' : 'text-slate-900'">
                                ₱<span x-text="totalAmount().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            </span>
                            <span class="text-[11px] text-slate-400">/ ₱{{ number_format((float) $pcLimit, 2) }}</span>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="button" @click="attemptClose()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">Cancel</button>
                            <button
                                type="submit"
                                @click="submitAction = 'draft'"
                                :disabled="totalAmount() > limit || totalAmount() <= 0"
                                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Save Draft
                            </button>
                            <button
                                type="submit"
                                @click="submitAction = 'submit'"
                                :disabled="totalAmount() > limit || totalAmount() <= 0"
                                class="rounded-xl bg-[#0025cc] px-5 py-2 text-xs font-semibold text-white transition hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40"
                            >
                                Submit to School Admin
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Remove Item Confirmation --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="removeItemModalOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (removeItemModalOpen) cancelRemoveItem()"
            @click.self="cancelRemoveItem()"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Remove this item?</h3>
                <p class="mt-1.5 text-xs text-slate-500">
                    <template x-if="pendingRemoveItemLabel()">
                        <span>Are you sure you want to remove "<span class="font-semibold text-slate-700" x-text="pendingRemoveItemLabel()"></span>" from the item breakdown?</span>
                    </template>
                    <template x-if="!pendingRemoveItemLabel()">
                        <span>This item row already has entered details. Are you sure you want to remove it?</span>
                    </template>
                </p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="cancelRemoveItem()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">Cancel</button>
                    <button type="button" @click="confirmRemoveItem()" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700">Remove Item</button>
                </div>
            </div>
        </div>
    </template>

    {{-- Discard Confirmation --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="discardOpen"
            x-transition.opacity
            data-no-backdrop-close
            @keydown.escape.window="if (discardOpen) discardOpen = false"
            @click.self="discardOpen = false"
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Discard unsaved changes?</h3>
                <p class="mt-1.5 text-xs text-slate-500">You have unsaved details in this Petty Cash form. Closing now will discard them.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="discardOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50">Keep Editing</button>
                    <button type="button" @click="discardOpen = false; open = false; dirty = false;" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700">Discard</button>
                </div>
            </div>
        </div>
    </template>
</div>
