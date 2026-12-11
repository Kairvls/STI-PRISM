@extends('layouts.purchaser-layout')

@section('title', 'Payment Methods')

@section('content')
@php
    $colorPalettes = $colors ?? \App\Support\ProcurementPaymentPath::BADGE_COLORS;
    $iconOptions = $icons ?? \App\Http\Controllers\PaymentMethodController::ICONS;
@endphp

<div
    class="space-y-5"
    x-data="{
        modalOpen: false,
        discardConfirmOpen: false,
        formInitial: '',
        mode: 'create',
        formAction: '{{ route('purchaser.payment-methods.store') }}',
        form: {
            id: null,
            name: '',
            short_label: '',
            description: '',
            workflow_end: 'rr',
            back_order_policy: 'original_supplier',
            default_payee: 'supplier',
            badge_color: 'emerald',
            icon: 'landmark',
            sort_order: 40,
            is_core: false
        },
        colors: @js($colorPalettes),
        snapshotForm() {
            return JSON.stringify({ ...this.form, sort_order: String(this.form.sort_order ?? '') });
        },
        isDirty() {
            return this.snapshotForm() !== this.formInitial;
        },
        requestClose() {
            if (this.discardConfirmOpen) { this.discardConfirmOpen = false; return; }
            if (!this.modalOpen) return;
            if (this.isDirty()) {
                this.discardConfirmOpen = true;
                return;
            }
            this.modalOpen = false;
        },
        confirmDiscard() {
            this.discardConfirmOpen = false;
            this.modalOpen = false;
        },
        openCreate() {
            this.mode = 'create';
            this.formAction = '{{ route('purchaser.payment-methods.store') }}';
            this.form = {
                id: null,
                name: '',
                short_label: '',
                description: '',
                workflow_end: 'rr',
                back_order_policy: 'original_supplier',
                default_payee: 'supplier',
                badge_color: 'emerald',
                icon: 'landmark',
                sort_order: {{ ((int) ($methods->max('payment_method_sort_order') ?? 30)) + 10 }},
                is_core: false
            };
            this.formInitial = this.snapshotForm();
            this.discardConfirmOpen = false;
            this.modalOpen = true;
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        openEdit(m) {
            this.mode = 'edit';
            this.formAction = '{{ url('/purchaser/payment-methods') }}/' + m.payment_method_id;
            this.form = {
                id: m.payment_method_id,
                name: m.payment_method_name || '',
                short_label: m.payment_method_short_label || '',
                description: m.payment_method_description || '',
                workflow_end: m.payment_method_requires_liquidation ? 'lr' : 'rr',
                back_order_policy: m.payment_method_allows_multi_supplier ? 'allow_replacement' : 'original_supplier',
                default_payee: m.payment_method_payee_is_purchaser ? 'purchaser' : 'supplier',
                badge_color: m.payment_method_badge_color || 'blue',
                icon: m.payment_method_icon || 'credit-card',
                sort_order: m.payment_method_sort_order ?? 100,
                is_core: !!m.payment_method_is_core
            };
            this.formInitial = this.snapshotForm();
            this.discardConfirmOpen = false;
            this.modalOpen = true;
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        previewPalette() {
            return this.colors[this.form.badge_color] || this.colors.blue;
        }
    }"
    @keydown.escape.window="requestClose()"
>
    @if(session('success'))
        <div class="flex items-center gap-2.5 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-semibold text-emerald-800">
            <i data-lucide="check-circle-2" class="h-4 w-4 shrink-0 text-emerald-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="flex items-center gap-2.5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-semibold text-rose-800">
            <i data-lucide="alert-circle" class="h-4 w-4 shrink-0 text-rose-600"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800">
            <p class="font-bold">Please fix the following:</p>
            <ul class="mt-1 list-disc pl-4 space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="pur-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-6 py-4">
            <h2 class="text-base font-bold text-slate-900">Payment Methods &amp; Workflow Policies</h2>
            <button
                type="button"
                @click="openCreate()"
                class="inline-flex items-center gap-2 rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white shadow-xs transition hover:bg-[#001db3]"
            >
                <i data-lucide="plus" class="h-4 w-4"></i>
                <span>Add Payment Method</span>
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[920px] text-sm">
                <thead class="bg-slate-50/80">
                    <tr class="border-b border-slate-100 text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                        <th class="px-6 py-3 text-left">Payment Method</th>
                        <th class="px-4 py-3 text-left">Workflow End</th>
                        <th class="px-4 py-3 text-left">Back Order Policy</th>
                        <th class="px-4 py-3 text-left">Default Payee</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-6 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($methods as $method)
                        @php
                            $palette = $colorPalettes[$method->payment_method_badge_color ?? 'slate'] ?? $colorPalettes['slate'];
                            $used = (int) ($usageCounts[$method->payment_method_code] ?? 0);
                        @endphp
                        <tr class="transition hover:bg-slate-50/70 {{ empty($method->payment_method_is_active) ? 'opacity-60' : '' }}">
                            <td class="px-6 py-4">
                                <div class="flex items-start gap-3">
                                    <div
                                        class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border"
                                        style="background:{{ $palette['bg'] }};color:{{ $palette['fg'] }};border-color:{{ $palette['border'] }};"
                                    >
                                        <i data-lucide="{{ $method->payment_method_icon ?: 'credit-card' }}" class="h-4 w-4"></i>
                                    </div>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span
                                                class="inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-bold"
                                                style="background:{{ $palette['bg'] }};color:{{ $palette['fg'] }};border-color:{{ $palette['border'] }};"
                                            >
                                                {{ $method->payment_method_name }}
                                            </span>
                                            @if(!empty($method->payment_method_is_core))
                                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-500">Built-in</span>
                                            @endif
                                            @if($used > 0)
                                                <span class="text-[11px] text-slate-400">{{ $used }} {{ $used === 1 ? 'record' : 'records' }}</span>
                                            @endif
                                        </div>
                                        @if(!empty($method->payment_method_description))
                                            <p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $method->payment_method_description }}</p>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                @if(!empty($method->payment_method_requires_liquidation))
                                    <span
                                        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                        style="background:#f3e8ff !important;color:#7e22ce !important;box-shadow:inset 0 0 0 1px #d8b4fe !important;"
                                    >
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:#9333ea !important;"></span>
                                        <span>Requires Liquidation (LR)</span>
                                    </span>
                                @else
                                    <span
                                        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                        style="background:#eff6ff !important;color:#1d4ed8 !important;box-shadow:inset 0 0 0 1px #bfdbfe !important;"
                                    >
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:#2563eb !important;"></span>
                                        <span>Ends at Receiving (RR)</span>
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-4">
                                @if(!empty($method->payment_method_allows_multi_supplier))
                                    <span
                                        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                        style="background:#ecfdf5 !important;color:#047857 !important;box-shadow:inset 0 0 0 1px #a7f3d0 !important;"
                                    >
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:#059669 !important;"></span>
                                        <span>Refund &amp; New Supplier</span>
                                    </span>
                                @else
                                    <span
                                        class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                        style="background:#f1f5f9 !important;color:#475569 !important;box-shadow:inset 0 0 0 1px #cbd5e1 !important;"
                                    >
                                        <span class="h-1.5 w-1.5 shrink-0 rounded-full" style="background:#64748b !important;"></span>
                                        <span>Original Supplier Only</span>
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-xs font-medium text-slate-700">
                                {{ !empty($method->payment_method_payee_is_purchaser) ? 'Purchaser / Employee' : 'Supplier' }}
                            </td>
                            <td class="px-4 py-4">
                                @include('partials.status-pill', ['status' => !empty($method->payment_method_is_active) ? 'Active' : 'Inactive'])
                            </td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-end gap-1.5">
                                    @if($used > 0)
                                        <span
                                            class="inline-flex h-8 w-8 cursor-not-allowed items-center justify-center rounded-lg border border-slate-200/80 bg-slate-50 text-slate-300"
                                            data-tip="Locked — already used by {{ $used }} {{ $used === 1 ? 'record' : 'records' }}. Deactivate and add a new payment method if you need a different policy."
                                            aria-label="Edit locked for {{ $method->payment_method_name }}"
                                        >
                                            <i data-lucide="lock" class="h-3.5 w-3.5"></i>
                                        </span>
                                    @else
                                        <button
                                            type="button"
                                            @click='openEdit(@json($method))'
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-[#0025cc]"
                                            data-tip="Edit policy"
                                            aria-label="Edit {{ $method->payment_method_name }}"
                                        >
                                            <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                        </button>
                                    @endif
                                    <form
                                        method="POST"
                                        action="{{ route('purchaser.payment-methods.toggle', $method->payment_method_id) }}"
                                        data-pur-confirm="{{ !empty($method->payment_method_is_active) ? 'Deactivate ' . $method->payment_method_name . '? It will be hidden for new ATPs while keeping existing records intact.' : 'Activate ' . $method->payment_method_name . ' so it can be selected on new ATPs?' }}"
                                        data-pur-confirm-title="{{ !empty($method->payment_method_is_active) ? 'Deactivate Payment Method?' : 'Activate Payment Method?' }}"
                                        data-pur-confirm-ok="{{ !empty($method->payment_method_is_active) ? 'Deactivate' : 'Activate' }}"
                                    >
                                        @csrf
                                        <button
                                            type="submit"
                                            class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 transition hover:bg-slate-50 hover:text-slate-900"
                                            data-tip="{{ !empty($method->payment_method_is_active) ? 'Deactivate' : 'Activate' }}"
                                            aria-label="{{ !empty($method->payment_method_is_active) ? 'Deactivate' : 'Activate' }}"
                                        >
                                            <i data-lucide="{{ !empty($method->payment_method_is_active) ? 'eye-off' : 'eye' }}" class="h-3.5 w-3.5"></i>
                                        </button>
                                    </form>
                                    @if(empty($method->payment_method_is_core) && $used === 0)
                                        <form
                                            method="POST"
                                            action="{{ route('purchaser.payment-methods.destroy', $method->payment_method_id) }}"
                                            data-pur-confirm="Permanently delete {{ $method->payment_method_name }}?"
                                            data-pur-confirm-title="Delete Payment Method?"
                                            data-pur-confirm-ok="Delete"
                                        >
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-rose-200 bg-white text-rose-600 transition hover:bg-rose-50"
                                                data-tip="Delete"
                                                aria-label="Delete {{ $method->payment_method_name }}"
                                            >
                                                <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-xs text-slate-500">No payment methods configured yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Add / Edit Modal --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="modalOpen"
            x-transition.opacity
            class="fixed inset-0 z-[12000] !mt-0 flex items-center justify-center bg-black/50 p-4 backdrop-blur-[1px]"
            @click.self="requestClose()"
        >
        <div class="w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl" @click.stop>
            <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                <h3 class="text-base font-bold text-slate-900" x-text="mode === 'create' ? 'Add Payment Method' : 'Edit Payment Method'"></h3>
                <button type="button" @click="requestClose()" class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600">
                    <i data-lucide="x" class="h-4 w-4"></i>
                </button>
            </div>

            <form method="POST" :action="formAction" class="divide-y divide-slate-100">
                @csrf
                <template x-if="mode === 'edit'">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="max-h-[70vh] space-y-4 overflow-y-auto px-6 py-5 text-xs">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block font-semibold text-slate-700">Payment Method Name <span class="text-rose-500">*</span></label>
                            <input
                                type="text"
                                name="payment_method_name"
                                x-model="form.name"
                                required
                                maxlength="100"
                                placeholder="e.g., Bank Transfer, Petty Cash, GCash"
                                class="h-9 w-full rounded-xl border border-slate-200 px-3 text-xs text-slate-900 outline-none focus:border-[#0025cc] focus:ring-2 focus:ring-blue-100"
                            >
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Short Label</label>
                            <input
                                type="text"
                                name="payment_method_short_label"
                                x-model="form.short_label"
                                maxlength="40"
                                placeholder="e.g., Bank"
                                class="h-9 w-full rounded-xl border border-slate-200 px-3 text-xs text-slate-900 outline-none focus:border-[#0025cc] focus:ring-2 focus:ring-blue-100"
                            >
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block font-semibold text-slate-700">Description</label>
                        <input
                            type="text"
                            name="payment_method_description"
                            x-model="form.description"
                            maxlength="255"
                            placeholder="Short explanation of when this payment method is used"
                            class="h-9 w-full rounded-xl border border-slate-200 px-3 text-xs text-slate-900 outline-none focus:border-[#0025cc] focus:ring-2 focus:ring-blue-100"
                        >
                    </div>

                    {{-- Policy 1: Workflow End --}}
                    <div>
                        <label class="mb-1.5 block font-semibold text-slate-700">Workflow End Policy <span class="text-rose-500">*</span></label>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 transition"
                                :class="form.workflow_end === 'rr' ? 'border-[#0025cc] bg-blue-50/60' : 'border-slate-200 hover:bg-slate-50'"
                            >
                                <input type="radio" name="workflow_end" value="rr" x-model="form.workflow_end" class="accent-[#0025cc]">
                                <span class="font-semibold text-slate-900">Ends at Receiving Report (RR)</span>
                            </label>
                            <label
                                class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 transition"
                                :class="form.workflow_end === 'lr' ? 'border-purple-600 bg-purple-50/60' : 'border-slate-200 hover:bg-slate-50'"
                            >
                                <input type="radio" name="workflow_end" value="lr" x-model="form.workflow_end" class="accent-purple-600">
                                <span class="font-semibold text-slate-900">Requires Liquidation Report (LR)</span>
                            </label>
                        </div>
                    </div>

                    {{-- Policy 2: Back Order --}}
                    <div>
                        <label class="mb-1.5 block font-semibold text-slate-700">Back Order Policy <span class="text-rose-500">*</span></label>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <label
                                class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 transition"
                                :class="form.back_order_policy === 'original_supplier' ? 'border-[#0025cc] bg-blue-50/60' : 'border-slate-200 hover:bg-slate-50'"
                            >
                                <input type="radio" name="back_order_policy" value="original_supplier" x-model="form.back_order_policy" class="accent-[#0025cc]">
                                <span class="font-semibold text-slate-900">Stick to Original Supplier</span>
                            </label>
                            <label
                                class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 transition"
                                :class="form.back_order_policy === 'allow_replacement' ? 'border-emerald-600 bg-emerald-50/60' : 'border-slate-200 hover:bg-slate-50'"
                            >
                                <input type="radio" name="back_order_policy" value="allow_replacement" x-model="form.back_order_policy" class="accent-emerald-600">
                                <span class="font-semibold text-slate-900">Allow Refund &amp; New Supplier</span>
                            </label>
                        </div>
                    </div>

                    {{-- Policy 3: Default Payee --}}
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Default RFC Payee</label>
                            <select name="default_payee" x-model="form.default_payee" class="h-9 w-full rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 outline-none focus:border-[#0025cc]">
                                <option value="supplier">Supplier</option>
                                <option value="purchaser">Purchaser / Employee</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Icon</label>
                            <select name="payment_method_icon" x-model="form.icon" class="h-9 w-full rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 outline-none focus:border-[#0025cc]">
                                @foreach($iconOptions as $iconKey => $iconLabel)
                                    <option value="{{ $iconKey }}">{{ $iconLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block font-semibold text-slate-700">Display Order</label>
                            <input
                                type="number"
                                name="payment_method_sort_order"
                                x-model="form.sort_order"
                                min="0"
                                max="9999"
                                class="h-9 w-full rounded-xl border border-slate-200 px-3 text-xs text-slate-900 outline-none focus:border-[#0025cc]"
                            >
                        </div>
                    </div>

                    {{-- Badge Color & Preview --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/70 px-4 py-3">
                        <div>
                            <span class="block text-[11px] font-semibold text-slate-600">Badge Color</span>
                            <div class="mt-1.5 flex items-center gap-2">
                                @foreach($colorPalettes as $cKey => $cMeta)
                                    <label class="cursor-pointer" title="{{ $cMeta['label'] }}">
                                        <input type="radio" name="payment_method_badge_color" value="{{ $cKey }}" x-model="form.badge_color" class="sr-only">
                                        <span
                                            class="inline-flex h-6 w-6 items-center justify-center rounded-full border-2 transition"
                                            style="background:{{ $cMeta['dot'] }};"
                                            :style="'background:{{ $cMeta['dot'] }};border-color:' + (form.badge_color === '{{ $cKey }}' ? '#0f172a' : 'transparent') + ';transform:' + (form.badge_color === '{{ $cKey }}' ? 'scale(1.12)' : 'scale(1)')"
                                        ></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="block text-[11px] font-semibold text-slate-500">Badge Preview</span>
                            <span
                                class="mt-1 inline-flex items-center rounded-full border px-3 py-0.5 text-xs font-bold"
                                :style="'background:' + previewPalette().bg + ';color:' + previewPalette().fg + ';border-color:' + previewPalette().border + ';'"
                                x-text="form.name || 'Payment Method'"
                            ></span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 bg-slate-50 px-6 py-3.5">
                    <button type="button" @click="requestClose()" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">Cancel</button>
                    <button type="submit" class="rounded-xl bg-[#0025cc] px-4 py-2 text-xs font-semibold text-white shadow-xs hover:bg-[#001db3]" x-text="mode === 'create' ? 'Save Payment Method' : 'Save Changes'"></button>
                </div>
            </form>
        </div>
        </div>
    </template>

    {{-- Confirm Discard Unsaved Changes --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="discardConfirmOpen"
            x-transition.opacity
            class="fixed inset-0 z-[12100] !mt-0 flex items-center justify-center bg-black/50 p-4 backdrop-blur-[1px]"
            @click.self="discardConfirmOpen = false"
        >
            <div class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" @click.stop>
                <div class="px-6 pt-6 pb-5">
                    <div class="flex items-start gap-3.5">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/></svg>
                        </div>
                        <div class="min-w-0">
                            <h4 class="text-base font-semibold text-gray-900">Discard unsaved changes?</h4>
                            <p class="mt-1.5 text-sm leading-relaxed text-gray-500">
                                You have unsaved changes in this form. Closing now will discard them.
                            </p>
                        </div>
                    </div>
                </div>
                <div class="flex justify-end gap-2.5 border-t border-gray-100 bg-gray-50 px-6 py-4">
                    <button type="button" @click="discardConfirmOpen = false" class="rounded-lg px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-200/60 hover:text-gray-900">Keep editing</button>
                    <button type="button" @click="confirmDiscard()" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-amber-700">Discard &amp; close</button>
                </div>
            </div>
        </div>
    </template>
</div>
@endsection
