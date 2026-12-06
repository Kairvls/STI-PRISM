@php
    $name = $name ?? 'attachments[]';
    $deleteName = $deleteName ?? 'delete_attachments[]';
    $maxFiles = (int) ($maxFiles ?? 10);
    $maxMb = (int) ($maxMb ?? 10);
    $accept = $accept ?? '.pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx';
    $title = $title ?? 'Supporting Documents';
    $subtitle = $subtitle ?? 'Images, PDF, Word, or Excel · Up to ' . $maxFiles . ' files · Max ' . $maxMb . ' MB each.';
    $required = ! empty($required);
    $wrapperClass = $class ?? 'mx-auto mt-4 w-full max-w-[1095px] overflow-hidden rounded-xl border border-slate-200 bg-white';
    $existingList = collect($existing ?? [])->map(fn ($f) => [
        'id' => $f['id'] ?? null,
        'name' => (string) ($f['name'] ?? 'Attachment'),
        'url' => (string) ($f['url'] ?? '#'),
    ])->values()->all();
@endphp

<div
    class="{{ $wrapperClass }} p-4"
    x-data="{
        existingFiles: @js($existingList),
        removedIds: [],
        newFiles: [],
        newFileUrls: [],
        errorMsg: '',
        maxFiles: {{ $maxFiles }},
        maxBytes: {{ $maxMb }} * 1024 * 1024,
        get keptExisting() {
            return this.existingFiles.filter(f => !this.removedIds.includes(f.id));
        },
        get totalCount() {
            return this.keptExisting.length + this.newFiles.length;
        },
        formatSize(bytes) {
            const kb = Number(bytes || 0) / 1024;
            if (kb >= 1024) return (kb / 1024).toFixed(2) + ' MB';
            return kb.toFixed(1) + ' KB';
        },
        syncInput() {
            const input = this.$refs.hiddenInput;
            if (!input || typeof DataTransfer === 'undefined') return;
            const dt = new DataTransfer();
            this.newFiles.forEach(f => dt.items.add(f));
            input.files = dt.files;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        },
        addFiles(event) {
            this.errorMsg = '';
            const incoming = Array.from((event && event.target && event.target.files) || []);
            for (const f of incoming) {
                const dup = this.newFiles.some(e => e.name === f.name && e.size === f.size && e.lastModified === f.lastModified);
                if (dup) continue;
                if (this.totalCount >= this.maxFiles) {
                    this.errorMsg = 'Maximum of ' + this.maxFiles + ' files allowed.';
                    break;
                }
                if (f.size > this.maxBytes) {
                    this.errorMsg = '&quot;' + f.name + '&quot; exceeds the {{ $maxMb }} MB per-file limit.';
                    continue;
                }
                this.newFiles.push(f);
                this.newFileUrls.push(URL.createObjectURL(f));
            }
            this.syncInput();
            if (this.$refs.pickerInput) this.$refs.pickerInput.value = '';
        },
        removeNew(idx) {
            const url = this.newFileUrls[idx];
            if (url) { try { URL.revokeObjectURL(url); } catch (e) {} }
            this.newFiles.splice(idx, 1);
            this.newFileUrls.splice(idx, 1);
            this.errorMsg = '';
            this.syncInput();
        },
        removeExisting(id) {
            if (!this.removedIds.includes(id)) {
                this.removedIds.push(id);
            }
            this.errorMsg = '';
        }
    }"
>
    <div class="mb-2 flex items-baseline justify-between gap-2">
        <label class="text-sm font-semibold text-slate-800">
            {{ $title }}
            @if($required)<span class="text-red-500">*</span>@endif
        </label>
        <span
            class="text-xs font-semibold"
            :class="totalCount > 0 ? 'text-[#0025cc]' : 'font-normal text-slate-400'"
            x-text="totalCount > 0 ? (totalCount + (totalCount === 1 ? ' file' : ' files')) : 'Up to {{ $maxFiles }} files · {{ $maxMb }} MB max'"
        ></span>
    </div>

    <input type="file" x-ref="hiddenInput" name="{{ $name }}" multiple class="hidden">
    <input type="file" x-ref="pickerInput" accept="{{ $accept }}" multiple @change="addFiles($event)" class="hidden">

    <template x-for="rId in removedIds" :key="'rm-' + rId">
        <input type="hidden" name="{{ $deleteName }}" :value="rId">
    </template>

    <div
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 transition hover:border-slate-400"
        :style="errorMsg ? 'border-color:#dc2626;' : ''"
        @dragover.prevent
        @drop.prevent="if ($event.dataTransfer && $event.dataTransfer.files) addFiles({ target: { files: $event.dataTransfer.files } })"
    >
        <div class="flex min-w-0 items-center gap-2.5">
            <button
                type="button"
                @click="$refs.pickerInput && $refs.pickerInput.click()"
                class="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-700 transition hover:bg-slate-100"
            >
                <span x-text="totalCount > 0 ? '+ Add More Files' : 'Choose Files'"></span>
            </button>
            <span
                class="truncate text-xs text-slate-500"
                x-text="newFiles.length > 0
                    ? (newFiles.length + (newFiles.length === 1 ? ' file ready' : ' files ready') + ' · Click any file below to preview')
                    : 'Select multiple files at once or drag &amp; drop'"
            ></span>
        </div>
        <span
            x-show="totalCount > 0"
            x-cloak
            class="shrink-0 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-[11px] font-bold text-[#0025cc]"
            x-text="totalCount + (totalCount === 1 ? ' file' : ' files')"
        ></span>
    </div>

    <p class="mt-1.5 text-[11px] text-slate-500">{{ $subtitle }}</p>
    <p x-show="errorMsg" x-text="errorMsg" class="mt-1.5 text-xs font-semibold text-red-600"></p>

    <ul class="mt-2.5 space-y-1.5" x-show="totalCount > 0" x-cloak>
        <template x-for="file in keptExisting" :key="'saved-' + file.id">
            <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                <a
                    :href="file.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="min-w-0 truncate font-semibold text-[#0025cc] hover:underline"
                    title="Open in new tab"
                    x-text="file.name"
                ></a>
                <div class="flex shrink-0 items-center gap-3">
                    <span class="text-slate-400">Saved</span>
                    <a
                        :href="file.url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-semibold text-[#0025cc] hover:underline"
                    >View</a>
                    <button
                        type="button"
                        @click="removeExisting(file.id)"
                        class="font-semibold text-red-600 hover:underline"
                    >Remove</button>
                </div>
            </li>
        </template>
        <template x-for="(file, fIdx) in newFiles" :key="'new-' + file.name + '-' + file.size + '-' + fIdx">
            <li class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs">
                <a
                    :href="newFileUrls[fIdx] || '#'"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="min-w-0 truncate font-semibold text-[#0025cc] hover:underline"
                    title="Open in new tab"
                    x-text="file.name"
                ></a>
                <div class="flex shrink-0 items-center gap-3">
                    <span class="text-slate-400" x-text="formatSize(file.size)"></span>
                    <a
                        :href="newFileUrls[fIdx] || '#'"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="font-semibold text-[#0025cc] hover:underline"
                    >View</a>
                    <button
                        type="button"
                        @click="removeNew(fIdx)"
                        class="font-semibold text-red-600 hover:underline"
                    >Remove</button>
                </div>
            </li>
        </template>
    </ul>
</div>
