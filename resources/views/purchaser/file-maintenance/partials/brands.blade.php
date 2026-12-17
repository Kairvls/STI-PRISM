<div
    x-data="{
        openModal: {{ ($errors->any() && old('items.0.brand_name') !== null) ? "'create'" : 'null' }},
        discardConfirmOpen: false,
        formInitial: '',
        form: { id: null, name: '', status: 'Active', in_use: false },
        rows: [{ name: '', status: 'Active' }],
        deleteTarget: { id: null, name: '' },
        maxRows: 20,
        isFormDirty() {
            if (this.openModal === 'create') {
                if (this.rows.length > 1) return true;
                return this.rows.some(r => String(r.name || '').trim() !== '' || r.status !== 'Active');
            }
            if (this.openModal === 'edit') {
                return JSON.stringify(this.form) !== this.formInitial;
            }
            return false;
        },
        requestCloseForm() {
            if (this.discardConfirmOpen) { this.discardConfirmOpen = false; return; }
            if (this.openModal !== 'create' && this.openModal !== 'edit') return;
            if (this.isFormDirty()) {
                this.discardConfirmOpen = true;
                return;
            }
            this.openModal = null;
        },
        confirmDiscardForm() {
            this.discardConfirmOpen = false;
            this.openModal = null;
        },
        openCreate() {
            this.form = { id: null, name: '', status: 'Active', in_use: false };
            this.rows = [{ name: '', status: 'Active' }];
            this.discardConfirmOpen = false;
            this.openModal = 'create';
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        addRow() {
            if (this.rows.length >= this.maxRows) return;
            this.rows.push({ name: '', status: 'Active' });
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        removeRow(index) {
            if (this.rows.length <= 1) return;
            this.rows.splice(index, 1);
        },
        openEdit(record) {
            this.form = { id: record.id, name: record.name, status: record.status, in_use: !!record.in_use };
            this.formInitial = JSON.stringify(this.form);
            this.discardConfirmOpen = false;
            this.openModal = 'edit';
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        },
        openDelete(record) {
            this.deleteTarget = record;
            this.openModal = 'delete';
            this.$nextTick(() => window.lucide && window.lucide.createIcons());
        }
    }"
>
    <div class="mb-6 flex flex-wrap items-center justify-end gap-3">
        <button
            type="button"
            @click="openCreate()"
            class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-4 py-2.5 text-[13px] font-semibold text-white shadow-sm transition hover:bg-blue-800"
        >
            <i data-lucide="plus" class="h-4 w-4"></i>
            Add brand
        </button>
    </div>

    <div class="pur-card">
        <div class="border-b border-gray-100 px-5 py-5">
            <div class="flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
                <div>
                    <div class="flex items-center gap-3">
                        <h2 class="text-base font-semibold text-gray-950">Brand Records</h2>
                        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-[11px] font-semibold text-gray-500">{{ $brands->total() }}</span>
                    </div>
                </div>
                <form data-auto-filter data-list-panel="#purchaser-fm-brands-list-panel" method="GET" action="{{ route(($pp ?? 'purchaser').'.file-maintenance.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                    <input type="hidden" name="tab" value="brands">
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.35-4.35m1.35-5.65a7 7 0 1 1-14 0 7 7 0 0 1 14 0Z" />
                        </svg>
                        <input
                            type="text"
                            name="search"
                            value="{{ request('search') }}"
                            placeholder="Search brands..."
                            class="box-border h-9 w-full rounded-lg border border-gray-200 bg-gray-50 pl-10 pr-4 text-sm leading-none text-gray-700 outline-none transition focus:border-gray-300 focus:bg-white sm:w-64"
                        >
                    </div>
                    <select name="status" class="box-border h-9 rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm leading-none text-gray-600 outline-none transition focus:border-gray-300 focus:bg-white">
                        <option value="">All statuses</option>
                        <option value="Active" @selected(request('status') === 'Active')>Active</option>
                        <option value="Inactive" @selected(request('status') === 'Inactive')>Inactive</option>
                    </select>
                    <button type="submit" class="box-border inline-flex h-9 shrink-0 items-center justify-center gap-2 rounded-lg bg-[#0025cc] px-4 text-[13px] font-semibold leading-none text-white transition hover:bg-blue-800">
                        <i data-lucide="filter" class="h-4 w-4 shrink-0"></i>
                        Apply
                    </button>
                    @if(request()->filled('search') || request()->filled('status'))
                        <a href="{{ route(($pp ?? 'purchaser').'.file-maintenance.index', ['tab' => 'brands']) }}" class="box-border inline-flex h-9 shrink-0 items-center justify-center rounded-lg border border-gray-200 px-4 text-sm font-medium leading-none text-gray-600 transition hover:bg-gray-50">Clear</a>
                    @endif
                </form>
            </div>
        </div>

        <div id="purchaser-fm-brands-list-panel" data-list-panel-root class="relative">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50/70">
                    <tr class="border-b border-gray-100">
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Brand Name</th>
                        <th class="px-5 py-3 text-left text-xs font-medium uppercase tracking-wide text-gray-500">Status</th>
                        <th class="px-5 py-3 text-center text-xs font-medium uppercase tracking-wide text-gray-500">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse($brands as $brand)
                        @php $brandInUse = ! empty($brand->in_use); @endphp
                        <tr class="transition hover:bg-gray-50/70">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-gray-200 bg-gray-50 text-gray-500">
                                        <i data-lucide="tag" class="h-4 w-4"></i>
                                    </div>
                                    <div>
                                        <p class="font-semibold text-gray-900">{{ $brand->brand_name }}</p>
                                        <p class="mt-0.5 text-xs text-gray-400">Brand ID: {{ $brand->brand_id }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-4">
                                @if (strcasecmp((string) $brand->brand_status, 'Active') !== 0)
                                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-500">
                                        <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                                        Inactive
                                    </span>
                                @elseif ($brandInUse)
                                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-50 px-2.5 py-1.5 text-xs font-semibold text-emerald-700">
                                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span>
                                        In Use
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-500">
                                        <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span>
                                        Unused
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4">
                                <div class="flex justify-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="openEdit({ id: {{ $brand->brand_id }}, name: @js($brand->brand_name), status: @js($brand->brand_status), in_use: {{ $brandInUse ? 'true' : 'false' }} })"
                                        @if ($brandInUse)
                                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-300 bg-white text-slate-700 transition hover:bg-slate-50"
                                            title="In use — change status (deactivate / reactivate)"
                                            aria-label="Change status"
                                        @else
                                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-[#0025cc] text-white transition hover:bg-[#001db3]"
                                            title="Edit"
                                            aria-label="Edit"
                                        @endif
                                    >
                                        <i data-lucide="{{ $brandInUse ? 'power' : 'pencil' }}" class="h-4 w-4"></i>
                                    </button>
                                    <button
                                        type="button"
                                        @if ($brandInUse)
                                            disabled
                                            aria-disabled="true"
                                            title="In use — cannot delete"
                                            class="inline-flex h-9 w-9 cursor-not-allowed items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-300"
                                        @else
                                            @click="openDelete({ id: {{ $brand->brand_id }}, name: @js($brand->brand_name) })"
                                            class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-red-700 transition hover:bg-slate-50"
                                            title="Delete"
                                            aria-label="Delete"
                                        @endif
                                    >
                                        <i data-lucide="trash-2" class="h-4 w-4"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-6 py-16 text-center">
                                <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl border border-gray-200 bg-gray-50 text-gray-400">
                                    <i data-lucide="tag" class="h-5 w-5"></i>
                                </div>
                                <p class="mt-4 font-medium text-gray-700">No brands found</p>
                                <p class="mt-1 text-sm text-gray-400">Add a brand or adjust the current filters.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($brands->hasPages())
            <div class="border-t border-gray-100 px-5 py-4">{{ $brands->links() }}</div>
        @endif
        </div>
    </div>

    {{-- CREATE / EDIT MODAL --}}
    <template x-teleport="body">
    <div
        x-cloak
        x-show="openModal === 'create' || openModal === 'edit'"
        x-transition.opacity
        class="fixed inset-0 z-[200] flex items-start justify-center overflow-y-auto bg-black/50 p-4 md:p-8"
        x-effect="window.purDialog && window.purDialog.sync(openModal === 'create' || openModal === 'edit', $el)"
        @keydown.tab="window.purDialog && window.purDialog.trap($event, $el)"
        @keydown.escape.window="requestCloseForm()"
    >
        <div @click.self="requestCloseForm()" class="flex min-h-full w-full justify-center">
            <div class="my-auto w-full overflow-hidden rounded-2xl bg-white shadow-2xl" :class="openModal === 'create' ? 'max-w-2xl' : 'max-w-lg'" role="dialog" aria-modal="true" aria-labelledby="brand-form-title">
                <form method="POST" :action="openModal === 'create' ? @js(route(($pp ?? 'purchaser').'.brands.store')) : (`{{ url('/'.($pp ?? 'purchaser').'/brands') }}/${form.id}`)">
                    @csrf
                    <template x-if="openModal === 'edit'">
                        <input type="hidden" name="_method" value="PUT">
                    </template>

                    <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4">
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-[#0025cc] text-white">
                                <i data-lucide="tag" class="h-5 w-5"></i>
                            </div>
                            <div>
                                <h3 id="brand-form-title" class="text-lg font-semibold tracking-tight text-gray-950" x-text="openModal === 'create' ? 'Add Brands' : 'Edit Brand'"></h3>
                                <p class="mt-0.5 text-sm text-gray-500" x-text="openModal === 'create' ? 'Adds to the shared Equipment Catalog used by Admin and Purchaser.' : 'Updates the shared Equipment Catalog brand.'"></p>
                            </div>
                        </div>
                        <button type="button" @click="requestCloseForm()" class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-gray-400 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close">
                            <i data-lucide="x" class="h-4 w-4"></i>
                        </button>
                    </div>

                    <template x-if="openModal === 'create'">
                        <div class="space-y-3 px-5 py-5">
                            @if($errors->has('items') || $errors->has('items.*'))
                                <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-sm text-rose-700">
                                    {{ $errors->first('items') ?: $errors->first('items.*') }}
                                </div>
                            @endif
                            <template x-for="(row, index) in rows" :key="index">
                                <div class="rounded-xl border border-gray-200 bg-gray-50/60 p-3">
                                    <div class="mb-2 flex items-center justify-between gap-2">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-400" x-text="'Brand ' + (index + 1)"></p>
                                        <button
                                            type="button"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-lg text-rose-500 transition hover:bg-rose-50 disabled:opacity-30"
                                            @click="removeRow(index)"
                                            :disabled="rows.length <= 1"
                                            title="Remove row"
                                        >
                                            <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                        </button>
                                    </div>
                                    <div class="grid gap-3 sm:grid-cols-[1fr_8rem]">
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-gray-600">Brand Name <span class="text-red-500">*</span></label>
                                            <input type="text" :name="`items[${index}][brand_name]`" x-model="row.name" required placeholder="Enter brand name" class="box-border h-10 w-full rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition placeholder:text-gray-400 focus:border-gray-300">
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-xs font-medium text-gray-600">Status <span class="text-red-500">*</span></label>
                                            <select :name="`items[${index}][brand_status]`" x-model="row.status" class="box-border h-10 w-full rounded-lg border border-gray-200 bg-white px-3 text-sm text-gray-800 outline-none transition focus:border-gray-300">
                                                <option value="Active">Active</option>
                                                <option value="Inactive">Inactive</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <button
                                type="button"
                                @click="addRow()"
                                :disabled="rows.length >= maxRows"
                                class="inline-flex w-full items-center justify-center gap-2 rounded-lg border border-dashed border-gray-300 bg-white hover:text-gray-50 px-3 py-2.5 text-sm font-medium text-gray-700 transition hover:border-gray-400 hover:bg-blue-[#0025cc] disabled:opacity-50"
                            >
                                <i data-lucide="plus" class="h-4 w-4"></i>
                                Add another brand
                            </button>
                        </div>
                    </template>

                    <template x-if="openModal === 'edit'">
                        <div class="space-y-4 px-5 py-5">
                            <template x-if="form.in_use">
                                <div class="rounded-lg border px-3 py-2 text-xs leading-5" style="background:#fffbeb;border-color:#fde68a;color:#78350f;">
                                    This brand is referenced by existing records. Its name is locked to protect history, but you can deactivate or reactivate its status.
                                </div>
                            </template>
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-gray-600">Brand Name <span class="text-red-500">*</span></label>
                                <input type="text" name="brand_name" x-model="form.name" :readonly="form.in_use" required placeholder="Enter brand name" class="box-border h-10 w-full rounded-lg border border-gray-200 px-3 text-sm outline-none transition placeholder:text-gray-400" :class="form.in_use ? 'cursor-not-allowed bg-slate-100 text-slate-500' : 'bg-gray-50 text-gray-800 focus:border-gray-300 focus:bg-white'">
                            </div>
                            <div>
                                <label class="mb-1.5 block text-xs font-medium text-gray-600">Status <span class="text-red-500">*</span></label>
                                <select name="brand_status" x-model="form.status" class="box-border h-10 w-full rounded-lg border border-gray-200 bg-gray-50 px-3 text-sm text-gray-800 outline-none transition focus:border-gray-300 focus:bg-white">
                                    <option value="Active">Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </template>

                    <div class="flex justify-end gap-3 border-t border-gray-100 bg-gray-50 px-5 py-4">
                        <button type="button" @click="requestCloseForm()" class="rounded-lg px-3 py-2 text-sm font-medium text-gray-600 transition hover:text-gray-950">Cancel</button>
                        <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-[#0025cc] px-4 py-2.5 text-[13px] font-semibold text-white shadow-sm transition hover:bg-blue-800">
                            <i data-lucide="check" class="h-4 w-4"></i>
                            <span x-text="openModal === 'create' ? (rows.length > 1 ? 'Save Brands' : 'Save Brand') : 'Update Brand'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </template>

    {{-- DISCARD CHANGES MODAL --}}
    <template x-teleport="body">
        <div
            x-cloak
            x-show="discardConfirmOpen"
            x-transition.opacity
            class="fixed inset-0 z-[250] flex items-center justify-center bg-black/50 p-4 backdrop-blur-[1px]"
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
                    <button type="button" @click="confirmDiscardForm()" class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-amber-700">Discard &amp; close</button>
                </div>
            </div>
        </div>
    </template>

    {{-- DELETE MODAL --}}
    <template x-teleport="body">
    <div
        x-cloak
        x-show="openModal === 'delete'"
        x-transition.opacity
        class="fixed inset-0 z-[200] flex items-start justify-center overflow-y-auto bg-black/50 p-4 md:p-8"
        x-effect="window.purDialog && window.purDialog.sync(openModal === 'delete', $el)"
        @keydown.tab="window.purDialog && window.purDialog.trap($event, $el)"
        @keydown.escape.window="if (openModal === 'delete') openModal = null"
    >
        <div @click.self="openModal = null" class="flex min-h-full w-full justify-center">
            <div class="my-auto w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="brand-delete-title">
                <form method="POST" :action="`{{ url('/'.($pp ?? 'purchaser').'/brands') }}/${deleteTarget.id}`">
                    @csrf
                    @method('DELETE')
                    <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-5 py-4">
                        <div class="flex items-center gap-3">
                            <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-red-50 text-red-600">
                                <i data-lucide="trash-2" class="h-5 w-5"></i>
                            </div>
                            <div>
                                <h3 id="brand-delete-title" class="text-lg font-semibold tracking-tight text-gray-950">Delete Brand</h3>
                                <p class="mt-0.5 text-sm text-gray-500">This action cannot be undone.</p>
                            </div>
                        </div>
                        <button type="button" @click="openModal = null" class="inline-flex h-9 w-9 items-center justify-center rounded-xl text-gray-400 transition hover:bg-gray-100 hover:text-gray-700" aria-label="Close">
                            <i data-lucide="x" class="h-4 w-4"></i>
                        </button>
                    </div>
                    <div class="px-5 py-5 text-sm text-gray-600">
                        Are you sure you want to delete <span class="font-semibold text-gray-900" x-text="deleteTarget.name"></span>?
                    </div>
                    <div class="flex justify-end gap-3 border-t border-gray-100 bg-gray-50 px-5 py-4">
                        <button type="button" @click="openModal = null" class="rounded-lg px-3 py-2 text-sm font-medium text-gray-600 transition hover:text-gray-950">Cancel</button>
                        <button type="submit" class="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-4 py-2.5 text-[13px] font-semibold text-red-700 transition hover:bg-slate-50">
                            Delete
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </template>
</div>
