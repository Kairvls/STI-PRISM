@php
    $dark = (bool) ($dark ?? false);
    $status = (string) ($currentStatus ?? '');
    $includeProcessingOptions = in_array($status, ['Processing', 'Waiting for Parts'], true) || ! empty($hasOpenItems);

    $options = [];
    if ($status === 'Pending') {
        $options = [
            [
                'value' => 'Processing',
                'label' => 'In Progress',
                'hint' => 'Start working on this report',
                'dot' => 'bg-blue-500',
                'checkedLight' => 'peer-checked:border-blue-600 peer-checked:bg-blue-50/60 peer-checked:ring-1 peer-checked:ring-blue-600',
                'checkedDark' => 'peer-checked:border-blue-400 peer-checked:bg-blue-500/15',
            ],
            [
                'value' => 'Rejected',
                'label' => 'Rejected',
                'hint' => 'Invalid, duplicate, or out-of-scope report',
                'dot' => 'bg-rose-500',
                'checkedLight' => 'peer-checked:border-rose-500 peer-checked:bg-rose-50/60 peer-checked:ring-1 peer-checked:ring-rose-500',
                'checkedDark' => 'peer-checked:border-rose-400 peer-checked:bg-rose-500/15',
            ],
            [
                'value' => 'Closed / Cancelled',
                'label' => 'Closed / Cancelled',
                'hint' => 'Close without maintenance action',
                'dot' => 'bg-slate-500',
                'checkedLight' => 'peer-checked:border-slate-500 peer-checked:bg-slate-100/80 peer-checked:ring-1 peer-checked:ring-slate-500',
                'checkedDark' => 'peer-checked:border-slate-400 peer-checked:bg-slate-500/20',
            ],
        ];
    } elseif ($includeProcessingOptions) {
        if ($status === 'Waiting for Parts') {
            $options[] = [
                'value' => 'Processing',
                'label' => 'In Progress',
                'hint' => 'Parts arrived — resume active repair',
                'dot' => 'bg-blue-500',
                'checkedLight' => 'peer-checked:border-blue-600 peer-checked:bg-blue-50/60 peer-checked:ring-1 peer-checked:ring-blue-600',
                'checkedDark' => 'peer-checked:border-blue-400 peer-checked:bg-blue-500/15',
            ];
        } else {
            $options[] = [
                'value' => 'Waiting for Parts',
                'label' => 'Waiting for Parts',
                'hint' => 'Repair paused while waiting for spare parts or supplies',
                'dot' => 'bg-orange-500',
                'checkedLight' => 'peer-checked:border-orange-500 peer-checked:bg-orange-50/70 peer-checked:ring-1 peer-checked:ring-orange-500',
                'checkedDark' => 'peer-checked:border-orange-400 peer-checked:bg-orange-500/15',
            ];
        }

        $options[] = [
            'value' => 'Resolved',
            'label' => 'Resolved',
            'hint' => 'Issue fixed and equipment restored',
            'dot' => 'bg-emerald-500',
            'checkedLight' => 'peer-checked:border-emerald-600 peer-checked:bg-emerald-50/60 peer-checked:ring-1 peer-checked:ring-emerald-600',
            'checkedDark' => 'peer-checked:border-emerald-400 peer-checked:bg-emerald-500/15',
        ];
        $options[] = [
            'value' => 'For Replacement',
            'label' => 'For Replacement',
            'hint' => 'Unrepairable — swap from stock or send to Purchaser',
            'dot' => 'bg-amber-500',
            'checkedLight' => 'peer-checked:border-amber-500 peer-checked:bg-amber-50/70 peer-checked:ring-1 peer-checked:ring-amber-500',
            'checkedDark' => 'peer-checked:border-amber-400 peer-checked:bg-amber-500/15',
        ];
    }
@endphp

@if ($options !== [])
    <div class="space-y-2.5" role="radiogroup" aria-label="New Status">
        @foreach ($options as $opt)
            <label class="relative block cursor-pointer">
                <input
                    type="radio"
                    name="status"
                    value="{{ $opt['value'] }}"
                    required
                    class="peer sr-only"
                />
                <div class="flex items-center justify-between gap-3 rounded-xl border px-4 py-3 transition {{ $dark ? 'border-white/10 bg-[#0F172A] hover:border-white/25 ' . $opt['checkedDark'] : 'border-slate-200 bg-white hover:border-slate-300 hover:bg-slate-50/60 ' . $opt['checkedLight'] }} peer-checked:[&_.status-dot]:opacity-100 peer-checked:[&_.status-ring]:border-current">
                    <div class="flex min-w-0 items-center gap-3">
                        <span class="h-2.5 w-2.5 shrink-0 rounded-full {{ $opt['dot'] }}"></span>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold {{ $dark ? 'text-white' : 'text-slate-900' }}">
                                {{ $opt['label'] }}
                            </p>
                            <p class="text-xs {{ $dark ? 'text-slate-400' : 'text-slate-500' }}">
                                {{ $opt['hint'] }}
                            </p>
                        </div>
                    </div>
                    <span class="status-ring flex h-4 w-4 shrink-0 items-center justify-center rounded-full border {{ $dark ? 'border-white/30 text-white/60' : 'border-slate-300 text-slate-400' }} transition">
                        <span class="status-dot h-2 w-2 rounded-full opacity-0 transition {{ $opt['dot'] }}"></span>
                    </span>
                </div>
            </label>
        @endforeach
    </div>
@else
    <div class="rounded-xl border px-4 py-3 text-sm {{ $dark ? 'border-white/10 bg-[#0F172A] text-slate-300' : 'border-slate-200 bg-slate-50 text-slate-600' }}">
        {{ \App\Support\ReportStatuses::label($status) }}
    </div>
@endif
