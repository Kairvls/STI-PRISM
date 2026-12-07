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
        dirty: false,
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
            this.dirty = false;
            this.open = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        attemptClose() {
            if (this.dirty) {
                this.discardOpen = true;
            } else {
                this.open = false;
            }
        },
        addItem() {
            this.form.items.push({ item_description: '', unit: 'pcs', quantity: 1, unit_cost: '' });
            this.dirty = true;
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        removeItem(idx) {
            if (this.form.items.length <= 1) return;
            this.form.items.splice(idx, 1);
            this.dirty = true;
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
            @keydown.escape.window="if (open && !discardOpen) attemptClose()"
            @click.self="attemptClose()"
            class="fixed inset-0 z-[110] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]"
        >
            <div class="flex max-h-[92vh] w-full max-w-2xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 class="text-base font-semibold text-slate-900">New Petty Cash / Reimbursement</h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Handles purchases ≤ ₱{{ number_format((float) $pcLimit, 2) }}. Official Receipt &amp; Liquidation Report are required to close.
                        </p>
                    </div>
                    <button type="button" @click="attemptClose()" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700">
                        <i data-lucide="x" class="h-4 w-4"></i>
                    </button>
                </div>

                <form
                    action="{{ route('purchaser.pc.store') }}"
                    method="POST"
                    enctype="multipart/form-data"
                    @input="dirty = true"
                    @change="dirty = true"
                    class="flex-1 overflow-y-auto px-6 py-5 space-y-4"
                >
                    @csrf
                    <input type="hidden" name="action" x-model="submitAction">
                    <input type="hidden" name="requester_signature" x-model="form.requester_signature">

                    {{-- Request Type Selector --}}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label
                            class="cursor-pointer rounded-xl border p-3.5 transition"
                            :class="form.request_type === 'advance' ? 'border-[#0025cc] bg-blue-50/50 ring-1 ring-[#0025cc]' : 'border-slate-200 hover:bg-slate-50'"
                        >
                            <input type="radio" name="request_type" value="advance" x-model="form.request_type" class="sr-only">
                            <div class="flex items-center gap-2 text-xs font-semibold text-slate-900">
                                <span class="h-2.5 w-2.5 rounded-full" :class="form.request_type === 'advance' ? 'bg-[#0025cc]' : 'bg-slate-300'"></span>
                                Petty Cash Request (Advance)
                            </div>
                            <p class="mt-1 text-[11px] text-slate-500">Request funds first → School Admin approves → Officer releases cash → Purchase &amp; liquidate with OR.</p>
                        </label>

                        <label
                            class="cursor-pointer rounded-xl border p-3.5 transition"
                            :class="form.request_type === 'reimbursement' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-slate-200 hover:bg-slate-50'"
                        >
                            <input type="radio" name="request_type" value="reimbursement" x-model="form.request_type" class="sr-only">
                            <div class="flex items-center gap-2 text-xs font-semibold text-slate-900">
                                <span class="h-2.5 w-2.5 rounded-full" :class="form.request_type === 'reimbursement' ? 'bg-purple-600' : 'bg-slate-300'"></span>
                                Reimbursement (Already Paid)
                            </div>
                            <p class="mt-1 text-[11px] text-slate-500">Bought with own money + Official Receipt → School Admin approves → Officer releases exact OR amount → Liquidate.</p>
                        </label>
                    </div>

                    {{-- Fund & Custodian --}}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Petty Cash Fund</label>
                            <input
                                type="text"
                                name="petty_cash_fund_name"
                                data-no-max-limit
                                x-model="form.petty_cash_fund_name"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:bg-white focus:outline-none"
                            >
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Petty Cash Custodian / Officer</label>
                            <input
                                type="text"
                                name="petty_cash_custodian_name"
                                data-no-max-limit
                                x-model="form.petty_cash_custodian_name"
                                placeholder="Petty Cash Officer"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:bg-white focus:outline-none"
                            >
                        </div>
                    </div>

                    {{-- Category / Date / Payee --}}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Expense Category <span class="text-rose-500">*</span></label>
                            <select
                                name="expense_category"
                                x-model="form.expense_category"
                                required
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                            >
                                @foreach($pcCategories as $cat)
                                    <option value="{{ $cat }}">{{ $cat }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Date <span class="text-rose-500">*</span></label>
                            <input
                                type="date"
                                name="expense_date"
                                x-model="form.expense_date"
                                required
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                            >
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-slate-700">Payee / Purchaser <span class="text-rose-500">*</span></label>
                            <input
                                type="text"
                                name="payee_name"
                                x-model="form.payee_name"
                                required
                                class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                            >
                        </div>
                    </div>

                    {{-- Purpose --}}
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">Expense Purpose / Justification <span class="text-rose-500">*</span></label>
                        <textarea
                            name="purpose"
                            x-model="form.purpose"
                            rows="2"
                            required
                            placeholder="Explain what the petty cash expense is for..."
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                        ></textarea>
                    </div>

                    {{-- Line Items --}}
                    <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-3.5">
                        <div class="mb-2.5 flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-800">Items / Expense Breakdown</span>
                            <button
                                type="button"
                                @click="addItem()"
                                class="inline-flex items-center gap-1 rounded-lg border border-blue-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-[#0025cc] hover:bg-blue-50"
                            >
                                <i data-lucide="plus" class="h-3 w-3"></i> Add Item
                            </button>
                        </div>

                        <div class="space-y-2">
                            <template x-for="(item, idx) in form.items" :key="idx">
                                <div class="grid grid-cols-12 items-center gap-2 rounded-xl border border-slate-200 bg-white p-2">
                                    <div class="col-span-5">
                                        <input
                                            type="text"
                                            :name="'items[' + idx + '][item_description]'"
                                            x-model="item.item_description"
                                            required
                                            placeholder="Item description (e.g. Door knob)"
                                            class="w-full rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs focus:border-[#0025cc] focus:outline-none"
                                        >
                                    </div>
                                    <div class="col-span-2">
                                        <input
                                            type="text"
                                            :name="'items[' + idx + '][unit]'"
                                            x-model="item.unit"
                                            required
                                            list="canvassPcUomList"
                                            placeholder="Unit"
                                            class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs focus:border-[#0025cc] focus:outline-none"
                                        >
                                    </div>
                                    <div class="col-span-2">
                                        <input
                                            type="number"
                                            step="1"
                                            min="1"
                                            :name="'items[' + idx + '][quantity]'"
                                            x-model="item.quantity"
                                            required
                                            placeholder="Qty"
                                            class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs focus:border-[#0025cc] focus:outline-none"
                                        >
                                    </div>
                                    <div class="col-span-2">
                                        <input
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            :name="'items[' + idx + '][unit_cost]'"
                                            x-model="item.unit_cost"
                                            required
                                            placeholder="Unit Cost"
                                            class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-xs focus:border-[#0025cc] focus:outline-none"
                                        >
                                    </div>
                                    <div class="col-span-1 flex justify-end">
                                        <button
                                            type="button"
                                            @click="removeItem(idx)"
                                            :disabled="form.items.length <= 1"
                                            class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-30"
                                            title="Remove row"
                                        >
                                            <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <datalist id="canvassPcUomList">
                            @foreach($pcUomNames as $u)
                                <option value="{{ $u }}"></option>
                            @endforeach
                        </datalist>

                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-2.5 text-xs">
                            <span class="text-slate-500">Petty Cash Limit: ₱{{ number_format((float) $pcLimit, 2) }}</span>
                            <div class="font-bold" :class="totalAmount() > limit ? 'text-rose-600' : 'text-slate-900'">
                                Total: ₱<span x-text="totalAmount().toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })"></span>
                            </div>
                        </div>

                        <div x-show="totalAmount() > limit" x-cloak class="mt-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-medium text-rose-700">
                            Total exceeds the Petty Cash limit of ₱{{ number_format((float) $pcLimit, 2) }}. Please continue using Purchase Canvass instead.
                        </div>
                    </div>

                    {{-- Official Receipt No. (for Reimbursement) --}}
                    <div x-show="form.request_type === 'reimbursement'" x-cloak>
                        <label class="mb-1 block text-xs font-semibold text-slate-700">Official Receipt (OR) No. <span class="text-rose-500">*</span></label>
                        <input
                            type="text"
                            name="or_number"
                            data-no-max-limit
                            x-model="form.or_number"
                            :required="form.request_type === 'reimbursement' && submitAction === 'submit'"
                            placeholder="e.g. OR-2026-00142"
                            class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-800 focus:border-[#0025cc] focus:outline-none"
                        >
                    </div>

                    @include('partials.multi-file-upload', [
                        'name' => 'attachments[]',
                        'title' => 'Official Receipt / Supporting Documents',
                        'subtitle' => 'Required for Reimbursement (optional for Advance). Images or PDF · Up to 10 files · Max 5 MB each.',
                        'maxFiles' => 10,
                        'maxMb' => 5,
                        'accept' => '.pdf,.jpg,.jpeg,.png,.webp',
                        'class' => 'w-full overflow-hidden rounded-xl border border-slate-200 bg-white',
                    ])

                    <div class="flex items-center justify-end gap-2.5 border-t border-slate-100 pt-4">
                        <button type="button" @click="attemptClose()" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Cancel</button>
                        <button
                            type="submit"
                            @click="submitAction = 'draft'"
                            :disabled="totalAmount() > limit || totalAmount() <= 0"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40"
                        >
                            Save Draft
                        </button>
                        <button
                            type="submit"
                            @click="submitAction = 'submit'"
                            :disabled="totalAmount() > limit || totalAmount() <= 0"
                            class="rounded-xl bg-[#0025cc] px-5 py-2 text-xs font-semibold text-white hover:bg-[#001da8] disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            Submit to School Admin
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Discard Confirmation --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="discardOpen"
            x-transition.opacity
            class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/50 p-4"
        >
            <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
                <h3 class="text-base font-semibold text-slate-900">Discard unsaved changes?</h3>
                <p class="mt-1.5 text-xs text-slate-500">You have unsaved details in this Petty Cash form. Closing now will discard them.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" @click="discardOpen = false" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Keep Editing</button>
                    <button type="button" @click="discardOpen = false; open = false; dirty = false;" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-semibold text-white hover:bg-rose-700">Discard</button>
                </div>
            </div>
        </div>
    </template>
</div>
