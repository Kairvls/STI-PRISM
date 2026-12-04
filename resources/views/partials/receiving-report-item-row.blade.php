@php
    $itemId = (int) (is_array($row) ? ($row['item_id'] ?? 0) : ($row->receiving_report_item_id ?? 0));
    $isVerified = $itemId > 0 && in_array($itemId, $verifiedItemIds, true);
    if ($isVerified && is_array($row)) {
        $row = collect($rows)->firstWhere('receiving_report_item_id', $itemId) ?? $row;
    }
    $cellsEditable = $editable && !$isVerified;
    $qty = is_array($row) ? ($row['quantity'] ?? '') : ($row->receiving_report_item_quantity ?? '');
    $orderedQty = is_array($row) ? ($row['ordered_qty'] ?? '') : ($row->receiving_report_item_ordered_qty ?? '');
    $condition = is_array($row) ? ($row['condition'] ?? 'ok') : ($row->receiving_report_item_condition ?? 'ok');
    $conditionRemarks = is_array($row) ? ($row['condition_remarks'] ?? '') : ($row->receiving_report_item_condition_remarks ?? '');
    $unit = is_array($row) ? ($row['unit'] ?? '') : ($row->receiving_report_item_unit ?? '');
    $article = is_array($row) ? ($row['article'] ?? '') : ($row->receiving_report_item_article ?? '');
    $serialNumber = is_array($row) ? ($row['serial_number'] ?? '') : ($row->receiving_report_item_serial_number ?? '');
    $brand = is_array($row) ? ($row['brand'] ?? '') : ($row->receiving_report_item_brand ?? '');
    $unitPrice = is_array($row) ? ($row['unit_price'] ?? '') : ($row->receiving_report_item_unit_price ?? '');
    $supplierId = is_array($row) ? ($row['supplier_id'] ?? '') : ($row->receiving_report_item_supplier_id ?? '');
    $supplierName = is_array($row) ? ($row['supplier_name'] ?? '') : ($row->receiving_report_item_supplier_name ?? '');
    $backOrderId = is_array($row) ? ($row['back_order_id'] ?? '') : ($row->receiving_report_item_back_order_id ?? '');
    $damagedQty = (int) (is_array($row) ? ($row['damaged_qty'] ?? 0) : ($row->receiving_report_item_damaged_qty ?? 0));
    $damageRemarks = is_array($row) ? '' : (string) ($row->receiving_report_item_damage_remarks ?? '');
    $replacement = $backOrderId !== '' && $backOrderId !== null ? ($replacementLabels[(int) $backOrderId] ?? null) : null;
    $orderedHasValue = $orderedQty !== '' && $orderedQty !== null;
    $orderedLocked = $editable && ($orderedHasValue || !$cellsEditable);
    $unitHasValue = trim((string) $unit) !== '';
    $unitLocked = $editable && ($unitHasValue || !$cellsEditable);
    $supplierLocked = $editable && !($isCashAdvanceRr ?? false);
    $resolvedSupplierName = trim((string) $supplierName);
    if ($resolvedSupplierName === '' && $supplierId !== '' && $supplierId !== null && isset($suppliers)) {
        $matchedSupplier = $suppliers->firstWhere('supplier_id', (int) $supplierId);
        if ($matchedSupplier) {
            $resolvedSupplierName = $matchedSupplier->supplier_store_type === 'Physical Store'
                ? (string) ($matchedSupplier->company_name ?? '')
                : (string) ($matchedSupplier->shop_name ?? '');
        }
    }
@endphp
<tr
    class="h-8 {{ $replacement ? 'bg-sky-50/60' : '' }}"
    data-rr-row
    @if($editable) data-doc-row @endif
    @if($editable && $isVerified) data-doc-row-locked title="Verified at second count — this row cannot be deleted" @endif
>
    <td
        class="border border-black {{ $orderedLocked ? 'bg-slate-50/80' : '' }}"
        @if($orderedLocked) title="Ordered qty is locked from the purchase authority" @endif
        data-rr-ordered-cell
    >
        @if($editable && $itemId > 0)
            <input type="hidden" name="items[{{ $i }}][item_id]" value="{{ $itemId }}">
        @endif
        @if($cellsEditable && !$orderedHasValue)
            <input type="number" {!! $rrQtyAttrs !!} name="items[{{ $i }}][ordered_qty]" value="" data-rr-ordered-input class="h-7 w-full border-0 bg-transparent text-center outline-none text-[11px]">
        @elseif($editable)
            <input type="hidden" name="items[{{ $i }}][ordered_qty]" value="{{ $orderedQty }}" data-rr-ordered-input>
            <span data-rr-ordered-display class="block text-center text-[11px] text-slate-700">{{ $orderedHasValue ? $orderedQty : '—' }}</span>
        @else
            {{ $orderedHasValue ? $orderedQty : '—' }}
        @endif
    </td>
    <td class="border border-black">
        @if($cellsEditable)
            <input type="number" {!! $rrQtyAttrs !!} name="items[{{ $i }}][quantity]" value="{{ $qty }}" placeholder="0" class="h-7 w-full border-0 bg-transparent text-center outline-none text-[11px]">
        @else
            {{ $qty !== '' && $qty !== null ? $qty : (($article !== '' || $orderedHasValue) ? '0' : '') }}
        @endif
    </td>
    <td class="border border-black">
        @if($cellsEditable)
            <input type="number" {!! $rrQtyAttrs !!} name="items[{{ $i }}][damaged_qty]" value="{{ $damagedQty ?: '' }}" placeholder="0" title="Units received but damaged" class="h-7 w-full border-0 bg-transparent text-center outline-none text-[11px] {{ $damagedQty > 0 ? 'font-semibold text-red-700' : 'text-slate-900' }}">
        @else
            <span class="{{ $damagedQty > 0 ? 'font-semibold text-red-700' : '' }}">{{ $damagedQty > 0 ? $damagedQty : ($article !== '' ? '0' : '') }}</span>
        @endif
    </td>
    <td
        class="border border-black {{ $unitLocked ? 'bg-slate-50/80' : '' }}"
        @if($unitLocked) title="Unit is locked from the purchase authority" @endif
        data-rr-unit-cell
    >
        @if($cellsEditable)
            <div data-rr-unit-picker class="{{ $unitLocked ? 'hidden' : '' }}">
                @include('partials.procurement-uom-select', [
                    'unit' => $unit,
                    'inputName' => 'items['.$i.'][unit]',
                    'uomNames' => $uomNames,
                    'pp' => $pp ?? null,
                    'buttonClass' => 'flex h-7 w-full min-w-0 items-center justify-between gap-0.5 border-0 bg-transparent px-1 text-center text-[11px] outline-none focus:ring-0',
                ])
            </div>
            <span data-rr-unit-display class="{{ $unitLocked ? 'block' : 'hidden' }} text-center text-[11px] text-slate-700">{{ $unitHasValue ? $unit : '—' }}</span>
        @else
            <span class="text-[11px]">{{ $unit }}</span>
        @endif
    </td>
    <td class="border border-black px-1.5 text-left" data-rr-article-cell>
        @if($cellsEditable)
            <input type="text" name="items[{{ $i }}][article]" value="{{ $article }}" maxlength="{{ \App\Support\InputLimits::NAME }}" placeholder="Item name" class="h-7 w-full border-0 bg-transparent text-[12px] outline-none">
            <input type="hidden" name="items[{{ $i }}][equipment_id]" value="" data-rr-equipment-id>
            @if($backOrderId !== '' && $backOrderId !== null)
                <input type="hidden" name="items[{{ $i }}][back_order_id]" value="{{ $backOrderId }}">
            @endif
        @else
            <span class="text-[12px]">{{ $article }}</span>
        @endif
        @if($replacement)
            <span class="block text-[10px] font-semibold {{ $replacement['new'] ? 'text-violet-700' : 'text-sky-700' }}">↳ {{ $replacement['label'] }}</span>
        @endif
        @if($editable && $isVerified)
            <span class="block text-[10px] font-medium text-emerald-700">Verified at second count · locked</span>
        @endif
    </td>
    <td class="border border-black px-1">
        @if($cellsEditable)
            <input type="text" name="items[{{ $i }}][brand]" value="{{ $brand }}" maxlength="150" placeholder="Brand" class="h-7 w-full border-0 bg-transparent text-center text-[11px] outline-none">
        @else
            <span class="text-[11px]">{{ $brand !== '' ? $brand : '—' }}</span>
        @endif
    </td>
    @php
        $roSerials = $serialNumber !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) $serialNumber) ?: []), fn ($s) => $s !== ''))
            : [];
    @endphp
    <td class="border border-black {{ $cellsEditable || count($roSerials) > 1 ? 'p-0 align-top' : 'px-1.5 py-1 align-middle' }} text-left" data-rr-serial-cell>
        @if($cellsEditable)
            <input type="hidden" name="items[{{ $i }}][serial_number]" value="{{ $serialNumber }}" data-rr-serial-hidden>
            <div data-rr-serial-slots></div>
        @elseif(count($roSerials) > 1)
            <div class="divide-y divide-black/30">
                @foreach($roSerials as $sIdx => $sn)
                    <div class="flex items-center gap-1.5 px-1.5 py-1 text-[11px] leading-tight">
                        <span class="shrink-0 font-mono text-[9px] font-semibold text-slate-400">#{{ $sIdx + 1 }}</span>
                        <span class="min-w-0 break-all font-mono text-[11px] text-slate-900">{{ $sn }}</span>
                    </div>
                @endforeach
            </div>
        @else
            <span class="block break-words text-[11px]">{{ $roSerials[0] ?? '—' }}</span>
        @endif
    </td>
    @php
        $receivedInt = ($qty !== '' && $qty !== null) ? (int) $qty : 0;
        $missingQty = ($orderedQty !== '' && $orderedQty !== null)
            ? max(0, (int) $orderedQty - $receivedInt)
            : 0;
        $isMissing = $condition === 'short' || $missingQty > 0;
        $conditionParts = [];
        if ($condition === 'bad_order' && $damagedQty === 0) {
            $conditionParts[] = 'Bad Order';
        }
        if ($isMissing) {
            $conditionParts[] = $missingQty > 0 ? $missingQty.' Missing' : 'Missing';
        }
        if ($damagedQty > 0) {
            $conditionParts[] = $damagedQty.' Damaged';
        }
        $hasRowData = $article !== '' || ($qty !== '' && $qty !== null);
        $conditionLabel = $conditionParts !== [] ? implode(' · ', $conditionParts) : ($hasRowData ? 'Good' : '');
    @endphp
    @if($allowMultiSupplier && $editable && !$cellsEditable)
        <td data-rr-supplier-col class="border border-black px-1 text-xs {{ ($isCashAdvanceRr ?? false) ? '' : 'hidden' }}">{{ $supplierName ?: '—' }}</td>
    @elseif($allowMultiSupplier && $editable)
        <td
            data-rr-supplier-col
            class="border border-black px-1 {{ $supplierLocked ? 'bg-slate-50/80' : '' }} {{ ($isCashAdvanceRr ?? false) ? '' : 'hidden' }}"
            @if($supplierLocked) title="Supplier is locked (editable for Cash Advance only)" @endif
            data-rr-supplier-cell
        >
            <select
                data-rr-supplier-select
                name="items[{{ $i }}][supplier_id]"
                class="h-7 w-full border-0 bg-transparent text-xs outline-none {{ $supplierLocked ? 'hidden' : '' }}"
                @if($supplierLocked) disabled @endif
                onchange="const o=this.options[this.selectedIndex]; const cell=this.closest('[data-rr-supplier-cell]'); const n=cell && cell.querySelector('[name$=\'[supplier_name]\']'); if(n) n.value=o.dataset.name||''; const h=cell && cell.querySelector('[data-rr-supplier-hidden]'); if(h) h.value=this.value; const d=cell && cell.querySelector('[data-rr-supplier-display]'); if(d) d.textContent=o.dataset.name||'—';"
            >
                <option value="">—</option>
                @foreach($suppliers as $supplier)
                    @php
                        $sName = $supplier->supplier_store_type === 'Physical Store'
                            ? ($supplier->company_name ?? '')
                            : ($supplier->shop_name ?? '');
                    @endphp
                    <option value="{{ $supplier->supplier_id }}" data-name="{{ $sName }}" {{ (string) $supplierId === (string) $supplier->supplier_id ? 'selected' : '' }}>{{ $sName }}</option>
                @endforeach
            </select>
            <input type="hidden" data-rr-supplier-hidden name="items[{{ $i }}][supplier_id]" value="{{ $supplierId }}" @if(!$supplierLocked) disabled @endif>
            <span data-rr-supplier-display class="{{ $supplierLocked ? 'block' : 'hidden' }} truncate px-1 text-center text-xs text-slate-700">{{ $resolvedSupplierName !== '' ? $resolvedSupplierName : '—' }}</span>
            <input type="hidden" name="items[{{ $i }}][supplier_name]" value="{{ $resolvedSupplierName }}">
        </td>
    @elseif($allowMultiSupplier && !$editable)
        <td data-rr-supplier-col class="border border-black px-1 text-xs {{ ($isCashAdvanceRr ?? false) ? '' : 'hidden' }}">{{ $supplierName ?: '—' }}</td>
    @endif
    @if($cellsEditable)
        @php
            $unitPriceClean = str_replace(',', '', (string) $unitPrice);
            $unitPriceFormatted = ($unitPriceClean !== '' && is_numeric($unitPriceClean))
                ? number_format((float) $unitPriceClean, 2)
                : '';
        @endphp
        <td class="border border-black px-1">
            <input type="text" inputmode="decimal" data-money name="items[{{ $i }}][unit_price]" value="{{ $unitPriceFormatted }}" placeholder="0.00" class="h-7 w-full border-0 bg-transparent text-right outline-none text-[11px] tabular-nums">
        </td>
    @else
        @php
            $unitPriceRoClean = str_replace(',', '', (string) $unitPrice);
        @endphp
        <td class="border border-black px-1.5 text-right text-xs tabular-nums">{{ $unitPriceRoClean !== '' && is_numeric($unitPriceRoClean) ? '₱'.number_format((float) $unitPriceRoClean, 2) : ($hasRowData ? '—' : '') }}</td>
    @endif
    <td class="border border-black px-1.5 py-0.5 text-left">
        @if($cellsEditable)
            <input type="hidden" name="items[{{ $i }}][condition]" value="{{ $condition }}" data-rr-condition-input data-rr-condition-original="{{ $condition }}">
            <div class="flex items-center gap-1.5">
                <span
                    data-rr-condition-label
                    class="shrink-0 rounded px-1.5 py-0.5 text-[9px] leading-tight {{ $conditionLabel === 'Good' ? 'bg-emerald-50 font-semibold text-emerald-700' : ($conditionLabel === '' ? 'bg-slate-100 text-slate-500' : 'bg-amber-50 font-semibold text-amber-700') }}"
                    title="Worked out from Ordered, Received and Damaged"
                >{{ $conditionLabel !== '' ? $conditionLabel : '—' }}</span>
                <input type="text" name="items[{{ $i }}][condition_remarks]" value="{{ $conditionRemarks }}" maxlength="{{ \App\Support\InputLimits::NOTES }}" placeholder="Specs, notes, or damage remarks" class="h-7 min-w-0 flex-1 border-0 bg-transparent text-[11px] text-slate-700 outline-none">
            </div>
        @else
            <div class="flex flex-wrap items-center gap-1.5">
                @if($conditionLabel !== '')
                    <span class="shrink-0 rounded px-1.5 py-0.5 text-[9px] leading-tight {{ $conditionLabel === 'Good' ? 'bg-emerald-50 font-semibold text-emerald-700' : 'bg-amber-50 font-semibold text-amber-700' }}">{{ $conditionLabel }}</span>
                @endif
                @if($conditionRemarks)
                    <span class="text-[11px] text-slate-700">{{ $conditionRemarks }}</span>
                @endif
                @if($damagedQty > 0 && $damageRemarks !== '' && $damageRemarks !== $conditionRemarks)
                    <span class="text-[10px] text-red-700">{{ $damageRemarks }}</span>
                @endif
                @if($conditionLabel === '' && !$conditionRemarks && !($damagedQty > 0 && $damageRemarks !== ''))
                    <span class="text-[11px] text-slate-400">{{ $hasRowData ? '—' : '' }}</span>
                @endif
            </div>
        @endif
    </td>
</tr>
