@php
    $itemId = (int) (is_array($row) ? ($row['item_id'] ?? 0) : ($row->receiving_report_item_id ?? 0));
    $isVerified = $itemId > 0 && in_array($itemId, $verifiedItemIds, true);
    if ($isVerified && is_array($row)) {
        $row = collect($rows)->firstWhere('receiving_report_item_id', $itemId) ?? $row;
    }
    $cellsEditable = $editable && !$isVerified;
    $scEditable = !$editable && (bool) ($secondCountEditable ?? false) && !$isVerified && $itemId > 0;
    $scRowAttr = $secondCountRowAttr ?? 'data-single-inspect-row';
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
    $isCaRow = (bool) ($isCashAdvanceRr ?? false);
    $isLinkedProcurement = $orderedHasValue
        || !empty($rr?->receiving_report_request_check_id)
        || !empty($rr?->receiving_report_atp_id);
    $unitHasValue = trim((string) $unit) !== '';
    $unitLocked = $editable && (!$cellsEditable || ($isLinkedProcurement && !$isCaRow && $unitHasValue));
    $articleLocked = $editable && (!$cellsEditable || ($isLinkedProcurement && trim((string) $article) !== ''));
    $brandLocked = $editable && (!$cellsEditable || ($isLinkedProcurement && !$isCaRow));
    $unitPriceLocked = $editable && (!$cellsEditable || ($isLinkedProcurement && !$isCaRow));
    $supplierLocked = $editable && !$isCaRow;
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
    data-rr-standalone="{{ (!$orderedLocked && !$unitLocked) ? '1' : '0' }}"
    @if($editable) data-doc-row @endif
    @if($editable && $isVerified) data-doc-row-locked title="Verified at second count — this row cannot be deleted" @endif
    @if($scEditable)
        data-sc-row
        data-sc-item-id="{{ $itemId }}"
        data-ordered="{{ $orderedHasValue ? (int) $orderedQty : '' }}"
        data-purchaser-rec="{{ ($qty !== '' && $qty !== null) ? (int) $qty : 0 }}"
        data-sc-article="{{ $article ?: 'Item' }}"
        {{ $scRowAttr }}
    @endif
>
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
        $roSerials = $serialNumber !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', (string) $serialNumber) ?: []), fn ($s) => $s !== ''))
            : [];
        $roDamagedIdx = [];
        if ($damagedQty > 0 && preg_match_all('/#(\d+)/', (string) $conditionRemarks, $roDmgMatches)) {
            foreach ($roDmgMatches[1] as $n) {
                $roDamagedIdx[((int) $n) - 1] = true;
            }
        }
        $roAllDamaged = $receivedInt > 0 && $damagedQty >= $receivedInt;
    @endphp
    @php
        $sm = (!$editable && is_array($spanMeta ?? null)) ? $spanMeta : null;
        $skipItem = (bool) ($sm['skip_item'] ?? false);
        $itemSpan = (int) ($sm['item_span'] ?? 1);
        $skipUnit = (bool) ($sm['skip_unit'] ?? false);
        $unitSpan = (int) ($sm['unit_span'] ?? 1);
        $skipBrand = (bool) ($sm['skip_brand'] ?? false);
        $brandSpan = (int) ($sm['brand_span'] ?? 1);
        $skipSup = (bool) ($sm['skip_supplier'] ?? false);
        $supSpan = (int) ($sm['supplier_span'] ?? 1);
        $roOrdDisplay = $sm ? ($sm['has_ord'] ? $sm['ord_sum'] : '—') : ($orderedHasValue ? $orderedQty : '—');
        $roRecDisplay = $sm ? ($sm['has_rec'] ? $sm['rec_sum'] : (($article !== '' || $orderedHasValue) ? '0' : '')) : ($qty !== '' && $qty !== null ? $qty : (($article !== '' || $orderedHasValue) ? '0' : ''));
        $roDmgSum = $sm ? (int) $sm['dmg_sum'] : $damagedQty;
        $rowGoodQty = max(0, $receivedInt - $damagedQty);
        $rowLackingVal = $orderedHasValue ? max(0, (int) $orderedQty - $rowGoodQty) : null;
        $roLackingVal = $sm
            ? ($sm['has_ord'] ? (int) ($sm['lacking_sum'] ?? 0) : null)
            : $rowLackingVal;
        $roArticleDisplay = $sm ? ($sm['item_display'] ?? $article) : $article;
    @endphp
    @if(!$skipItem)
    <td
        @if($itemSpan > 1) rowspan="{{ $itemSpan }}" @endif
        class="border border-black align-middle {{ $orderedLocked ? 'bg-slate-50/80' : '' }}"
        @if($orderedLocked) title="Ordered qty is locked from the purchase authority" @endif
        data-rr-ordered-cell
    >
        @if($editable && $itemId > 0)
            <input type="hidden" name="items[{{ $i }}][item_id]" value="{{ $itemId }}">
        @endif
        @if($cellsEditable && !$orderedHasValue)
            <input type="number" {!! $rrQtyAttrs !!} name="items[{{ $i }}][ordered_qty]" value="" data-rr-ordered-input class="h-7 w-full border-0 bg-transparent text-center text-[12px] font-semibold tabular-nums text-slate-800 outline-none">
        @elseif($editable)
            <input type="hidden" name="items[{{ $i }}][ordered_qty]" value="{{ $orderedQty }}" data-rr-ordered-input>
            <span data-rr-ordered-display class="block text-center text-[12px] font-semibold tabular-nums text-slate-800">{{ $orderedHasValue ? $orderedQty : '—' }}</span>
        @else
            <span class="text-[12px] font-semibold tabular-nums">{{ $roOrdDisplay }}</span>
        @endif
    </td>
    <td @if($itemSpan > 1) rowspan="{{ $itemSpan }}" @endif class="border border-black bg-blue-50/20 align-middle">
        @if($cellsEditable)
            <input type="number" {!! $rrQtyAttrs !!} name="items[{{ $i }}][quantity]" value="{{ $qty }}" placeholder="0" class="h-7 w-full border-0 bg-transparent text-center text-[12px] font-semibold tabular-nums text-slate-900 outline-none">
        @elseif($scEditable)
            <div class="flex flex-col items-center justify-center py-0.5">
                <input
                    type="number"
                    min="0"
                    @if($orderedHasValue) max="{{ (int) $orderedQty }}" @endif
                    step="1"
                    inputmode="numeric"
                    name="received[{{ $itemId }}]"
                    value="{{ $receivedInt }}"
                    data-sc-rec-input
                    class="h-7 w-full border-0 bg-transparent text-center text-[12px] font-semibold tabular-nums text-slate-900 outline-none focus:bg-blue-50/60"
                >
                <span data-sc-purchaser-hint class="hidden text-[9px] font-medium leading-none text-slate-400">Purchaser: {{ $receivedInt }}</span>
            </div>
        @else
            <span class="text-[12px] font-semibold tabular-nums">{{ $roRecDisplay }}</span>
        @endif
    </td>
    <td @if($itemSpan > 1) rowspan="{{ $itemSpan }}" @endif class="border border-black bg-rose-50/15 align-middle">
        @if($cellsEditable)
            <input type="number" {!! $rrQtyAttrs !!} name="items[{{ $i }}][damaged_qty]" value="{{ $damagedQty ?: '' }}" placeholder="0" title="Units received but damaged" class="h-7 w-full border-0 bg-transparent text-center text-[12px] tabular-nums outline-none {{ $damagedQty > 0 ? 'font-bold text-red-700' : 'font-semibold text-slate-900' }}">
        @elseif($scEditable)
            <input
                type="number"
                min="0"
                max="{{ $receivedInt }}"
                step="1"
                inputmode="numeric"
                name="damaged[{{ $itemId }}]"
                value="{{ $damagedQty }}"
                data-sc-dmg-input
                title="Damaged units found at second count"
                class="h-7 w-full border-0 bg-transparent text-center text-[12px] tabular-nums outline-none focus:bg-rose-50/70 {{ $damagedQty > 0 ? 'font-bold text-red-700' : 'font-semibold text-slate-900' }}"
            >
        @else
            <span class="text-[12px] tabular-nums {{ $roDmgSum > 0 ? 'font-bold text-red-700' : 'font-semibold' }}">{{ $roDmgSum > 0 ? $roDmgSum : ($article !== '' ? '0' : '') }}</span>
        @endif
    </td>
    <td @if($itemSpan > 1) rowspan="{{ $itemSpan }}" @endif class="border border-black bg-amber-50/20 align-middle" data-rr-lacking-cell>
        @if($cellsEditable)
            <span data-rr-lacking-display class="block text-center text-[12px] tabular-nums {{ $rowLackingVal === null ? 'font-semibold text-slate-400' : ($rowLackingVal > 0 ? 'font-bold text-amber-700' : 'font-semibold text-slate-700') }}">{{ $rowLackingVal !== null ? $rowLackingVal : '—' }}</span>
        @elseif($scEditable)
            <span data-sc-lacking-display class="block text-center text-[12px] tabular-nums {{ $rowLackingVal === null ? 'font-semibold text-slate-400' : ($rowLackingVal > 0 ? 'font-bold text-amber-700' : 'font-semibold text-slate-700') }}">{{ $rowLackingVal !== null ? $rowLackingVal : '—' }}</span>
        @else
            <span class="text-[12px] tabular-nums {{ $roLackingVal === null ? 'font-semibold text-slate-400' : ($roLackingVal > 0 ? 'font-bold text-amber-700' : 'font-semibold text-slate-700') }}">{{ $roLackingVal !== null ? $roLackingVal : ($article !== '' ? '—' : '') }}</span>
        @endif
    </td>
    @endif
    @if(!$skipUnit)
    <td
        @if($unitSpan > 1) rowspan="{{ $unitSpan }}" @endif
        class="border border-black align-middle {{ $unitLocked ? 'bg-slate-50/80' : '' }}"
        @if($unitLocked) title="Unit is locked from the purchase authority" @endif
        data-rr-unit-cell
    >
        @if($cellsEditable)
            <div data-rr-unit-picker class="{{ $unitLocked ? 'hidden' : '' }}">
                <input type="hidden" name="items[{{ $i }}][unit]" value="{{ $unit }}" data-rr-unit-single>
                <button
                    type="button"
                    data-rr-unit-btn
                    onclick="window.rrOpenUnitPicker && window.rrOpenUnitPicker(this)"
                    class="flex min-h-[1.75rem] w-full items-center justify-between gap-0.5 bg-transparent px-1 py-0.5 text-center text-[11px] leading-snug outline-none hover:bg-slate-50"
                >
                    <span data-rr-unit-btn-label class="min-w-0 flex-1 truncate {{ trim((string) $unit) !== '' ? 'font-medium text-slate-800' : 'text-slate-400' }}">{{ trim((string) $unit) !== '' ? $unit : 'Unit' }}</span>
                    <svg class="h-3 w-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
                </button>
            </div>
            <div data-rr-unit-slots class="hidden"></div>
            <span data-rr-unit-display class="{{ $unitLocked ? 'block' : 'hidden' }} text-center text-[11px] text-slate-700">{{ $unitHasValue ? $unit : '—' }}</span>
        @else
            <span class="text-[11px]">{{ $unit }}</span>
        @endif
    </td>
    @endif
    @if(!$skipItem)
    <td
        @if($itemSpan > 1) rowspan="{{ $itemSpan }}" @endif
        class="border border-black px-1.5 py-0.5 text-left align-middle {{ $articleLocked ? 'bg-slate-50/80' : '' }}"
        @if($articleLocked) title="Item is locked from the purchase authority" @endif
        data-rr-article-cell
    >
        @if($cellsEditable)
            <textarea name="items[{{ $i }}][article]" rows="1" data-rr-autogrow maxlength="{{ \App\Support\InputLimits::NAME }}" placeholder="Item name" @if($articleLocked) readonly @endif class="block min-h-[1.75rem] w-full resize-none overflow-hidden break-words [overflow-wrap:anywhere] border-0 bg-transparent py-1 text-[12px] leading-snug outline-none {{ $articleLocked ? 'cursor-default text-slate-700' : '' }}">{{ $article }}</textarea>
            <input type="hidden" name="items[{{ $i }}][equipment_id]" value="" data-rr-equipment-id>
            @if($backOrderId !== '' && $backOrderId !== null)
                <input type="hidden" name="items[{{ $i }}][back_order_id]" value="{{ $backOrderId }}">
            @endif
        @else
            <span class="block break-words [overflow-wrap:anywhere] text-[12px] leading-snug">{{ $roArticleDisplay }}</span>
        @endif
        @if($replacement)
            <span class="block text-[10px] font-semibold {{ $replacement['new'] ? 'text-violet-700' : 'text-sky-700' }}">↳ {{ $replacement['label'] }}</span>
        @endif
        @if(($editable || ($secondCountEditable ?? false)) && $isVerified)
            <span class="block text-[10px] font-medium text-emerald-700">Verified at second count · locked</span>
        @endif
    </td>
    @endif
    @if(!$skipBrand)
    <td
        @if($brandSpan > 1) rowspan="{{ $brandSpan }}" @endif
        class="border border-black px-1 py-0.5 align-middle {{ $brandLocked ? 'bg-slate-50/80' : '' }}"
        @if($brandLocked) title="Brand is locked from the purchase authority (editable for Cash Advance / Petty Cash only)" @endif
        data-rr-brand-cell
    >
        @if($cellsEditable)
            <input type="hidden" name="items[{{ $i }}][brand]" value="{{ $brand }}" data-rr-brand-single>
            <button
                type="button"
                data-rr-brand-btn
                onclick="window.rrOpenBrandPicker && window.rrOpenBrandPicker(this)"
                class="{{ $brandLocked ? 'hidden' : 'flex' }} min-h-[1.75rem] w-full items-center justify-between gap-1 bg-transparent px-1 py-0.5 text-center text-[11px] leading-snug outline-none hover:bg-slate-50"
            >
                <span data-rr-brand-btn-label class="min-w-0 flex-1 break-words [overflow-wrap:anywhere] {{ trim((string) $brand) !== '' ? 'font-medium text-slate-800' : 'text-slate-400' }}">{{ trim((string) $brand) !== '' ? $brand : 'Select brand' }}</span>
                <svg class="h-3 w-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
            </button>
            <span data-rr-brand-display class="{{ $brandLocked ? 'block' : 'hidden' }} break-words [overflow-wrap:anywhere] px-1 text-center text-[11px] leading-snug text-slate-700">{{ trim((string) $brand) !== '' ? $brand : '—' }}</span>
            <div data-rr-brand-slots class="hidden"></div>
        @elseif($scEditable && trim((string) $brand) === '')
            <input type="hidden" name="brands[{{ $itemId }}]" value="" data-sc-brand-input>
            <button
                type="button"
                data-sc-brand-btn
                onclick="window.rrScOpenBrandPicker && window.rrScOpenBrandPicker(this)"
                class="flex min-h-[1.75rem] w-full items-center justify-between gap-1 bg-transparent px-1 py-0.5 text-center text-[11px] leading-snug outline-none hover:bg-slate-50"
            >
                <span data-sc-brand-label class="min-w-0 flex-1 break-words [overflow-wrap:anywhere] text-slate-400">Select brand</span>
                <svg class="h-3 w-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
            </button>
        @else
            <span class="block break-words [overflow-wrap:anywhere] text-[11px] leading-snug">{{ $brand !== '' ? $brand : '—' }}</span>
        @endif
    </td>
    @endif
    @if($allowMultiSupplier && $editable && !$cellsEditable)
        <td data-rr-supplier-col class="border border-black px-1 py-0.5 text-center text-[11px] leading-snug break-words [overflow-wrap:anywhere] {{ ($isCashAdvanceRr ?? false) ? '' : 'hidden' }}">{{ $supplierName ?: '—' }}</td>
    @elseif($allowMultiSupplier && $editable)
        <td
            data-rr-supplier-col
            class="border border-black px-1 py-0.5 align-middle {{ $supplierLocked ? 'bg-slate-50/80' : '' }} {{ ($isCashAdvanceRr ?? false) ? '' : 'hidden' }}"
            @if($supplierLocked) title="Supplier is locked (editable for Cash Advance / Petty Cash only)" @endif
            data-rr-supplier-cell
        >
            <select
                data-rr-supplier-select
                name="items[{{ $i }}][supplier_id]"
                class="hidden"
                @if($supplierLocked) disabled @endif
                onchange="window.rrOnSupplierSelectChange && window.rrOnSupplierSelectChange(this)"
            >
                <option value="" data-name="" data-address="">—</option>
                @foreach($suppliers as $supplier)
                    @php
                        $sName = $supplier->supplier_store_type === 'Physical Store'
                            ? ($supplier->company_name ?? '')
                            : ($supplier->shop_name ?? '');
                        $sAddr = trim((string) ($supplier->company_address ?? $supplier->store_url ?? ''));
                    @endphp
                    <option value="{{ $supplier->supplier_id }}" data-name="{{ $sName }}" data-address="{{ $sAddr }}" {{ (string) $supplierId === (string) $supplier->supplier_id ? 'selected' : '' }}>{{ $sName }}</option>
                @endforeach
            </select>
            <button
                type="button"
                data-rr-supplier-btn
                onclick="window.rrOpenSupplierPicker && window.rrOpenSupplierPicker(this)"
                class="{{ $supplierLocked ? 'hidden' : 'flex' }} min-h-[1.75rem] w-full items-center justify-between gap-1 bg-transparent px-1 py-0.5 text-center text-[11px] leading-snug outline-none hover:bg-slate-50"
            >
                <span data-rr-supplier-btn-label class="min-w-0 flex-1 break-words [overflow-wrap:anywhere] {{ $resolvedSupplierName !== '' ? 'font-medium text-slate-800' : 'text-slate-400' }}">{{ $resolvedSupplierName !== '' ? $resolvedSupplierName : 'Select supplier' }}</span>
                <svg class="h-3 w-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m6 9 6 6 6-6"/></svg>
            </button>
            <input type="hidden" data-rr-supplier-hidden name="items[{{ $i }}][supplier_id]" value="{{ $supplierId }}" @if(!$supplierLocked) disabled @endif>
            <span data-rr-supplier-display class="{{ $supplierLocked ? 'block' : 'hidden' }} break-words [overflow-wrap:anywhere] px-1 text-center text-[11px] leading-snug text-slate-700">{{ $resolvedSupplierName !== '' ? $resolvedSupplierName : '—' }}</span>
            <input type="hidden" name="items[{{ $i }}][supplier_name]" value="{{ $resolvedSupplierName }}">
        </td>
    @elseif($allowMultiSupplier && !$editable)
        @if(!$skipSup)
            <td @if($supSpan > 1) rowspan="{{ $supSpan }}" @endif data-rr-supplier-col class="border border-black px-1 py-0.5 text-center align-middle text-[11px] leading-snug break-words [overflow-wrap:anywhere] {{ ($isCashAdvanceRr ?? false) ? '' : 'hidden' }}">{{ $supplierName ?: '—' }}</td>
        @endif
    @endif
    @if($cellsEditable)
        @php
            $unitPriceClean = str_replace(',', '', (string) $unitPrice);
            $unitPriceFormatted = ($unitPriceClean !== '' && is_numeric($unitPriceClean))
                ? number_format((float) $unitPriceClean, 2)
                : '';
        @endphp
        <td
            class="border border-black px-1 {{ $unitPriceLocked ? 'bg-slate-50/80' : '' }}"
            @if($unitPriceLocked) title="Unit cost is locked from the purchase authority (editable for Cash Advance only)" @endif
            data-rr-unit-price-cell
        >
            <div data-rr-price-single-wrap>
                <input type="text" inputmode="decimal" data-money data-rr-price-single name="items[{{ $i }}][unit_price]" value="{{ $unitPriceFormatted }}" placeholder="0.00" @if($unitPriceLocked) readonly @endif class="h-7 w-full border-0 bg-transparent text-right outline-none text-[11px] tabular-nums {{ $unitPriceLocked ? 'cursor-default text-slate-700' : '' }}">
            </div>
            <div data-rr-price-slots class="hidden"></div>
        </td>
    @else
        @php
            $unitPriceRoClean = str_replace(',', '', (string) $unitPrice);
        @endphp
        <td class="border border-black px-1.5 text-right text-xs tabular-nums">{{ $unitPriceRoClean !== '' && is_numeric($unitPriceRoClean) ? '₱'.number_format((float) $unitPriceRoClean, 2) : ($hasRowData ? '—' : '') }}</td>
    @endif
    <td class="border border-black {{ ($cellsEditable || $scEditable) ? 'p-0 align-middle' : (count($roSerials) > 1 ? 'p-0 align-top' : 'px-1.5 py-1 align-middle text-center') }}" data-rr-serial-cell>
        @if($cellsEditable)
            <input type="hidden" name="items[{{ $i }}][serial_number]" value="{{ $serialNumber }}" data-rr-serial-hidden>
            <div data-rr-serial-slots></div>
        @elseif($scEditable)
            <input type="hidden" name="serial_numbers[{{ $itemId }}]" value="{{ $serialNumber }}" data-sc-serial-hidden>
            <div data-sc-serial-slots></div>
        @elseif(count($roSerials) > 1)
            <div class="divide-y divide-black/30 text-center">
                @foreach($roSerials as $sIdx => $sn)
                    <div class="flex min-h-[36px] items-center justify-center px-1.5 py-1 text-[12px] leading-tight">
                        <span class="min-w-0 break-all font-mono text-[12px] text-slate-900">{{ $sn }}</span>
                    </div>
                @endforeach
            </div>
        @else
            <span class="block break-words text-center font-mono text-[12px]">{{ $roSerials[0] ?? '—' }}</span>
        @endif
    </td>
    @php
        $goodQty = max(0, $receivedInt - $damagedQty);
        $roShowPerUnitCond = ! $cellsEditable && $receivedInt > 1 && $receivedInt <= 10 && ($roAllDamaged || $roDamagedIdx !== [] || count($roSerials) > 1);
    @endphp
    <td class="border border-black {{ ($cellsEditable || $scEditable) ? 'p-0 align-middle' : ($roShowPerUnitCond ? 'p-0 align-top' : 'px-1.5 py-1 align-middle') }} text-center" data-rr-condition-cell>
        @if($cellsEditable)
            <input type="hidden" name="items[{{ $i }}][condition]" value="{{ $condition }}" data-rr-condition-input data-rr-condition-original="{{ $condition }}">
            <input type="hidden" name="items[{{ $i }}][condition_remarks]" value="{{ $conditionRemarks }}" data-rr-condition-remarks>
            <div data-rr-condition-stack class="flex flex-col items-center justify-center">
                <span
                    data-rr-condition-label
                    class="inline-block max-w-full whitespace-normal break-words rounded px-1.5 py-0.5 text-[10px] leading-tight {{ $conditionLabel === 'Good' ? 'bg-emerald-50 font-semibold text-emerald-700' : ($conditionLabel === '' ? 'bg-slate-100 text-slate-500' : 'bg-amber-50 font-semibold text-amber-700') }}"
                    title="Worked out from Ordered, Received and Damaged"
                >{{ $conditionLabel !== '' ? $conditionLabel : '—' }}</span>
            </div>
        @elseif($scEditable)
            @php
                $scInitDmgUnits = [];
                if ($damagedQty > 0) {
                    if ($roDamagedIdx !== []) {
                        $scInitDmgUnits = array_map(fn ($k) => ((int) $k) + 1, array_keys($roDamagedIdx));
                        sort($scInitDmgUnits);
                    }
                    if (count($scInitDmgUnits) !== $damagedQty) {
                        $scInitDmgUnits = range(1, min($damagedQty, max(1, $receivedInt)));
                    }
                }
            @endphp
            <input type="hidden" name="damaged_units[{{ $itemId }}]" value="{{ implode(',', $scInitDmgUnits) }}" data-sc-damaged-units-hidden>
            <div data-sc-condition-slots class="flex flex-col items-center justify-center"></div>
        @elseif($roShowPerUnitCond)
            <div class="divide-y divide-black/25 text-center">
                @for($uIdx = 0; $uIdx < $receivedInt; $uIdx++)
                    @php $uDmg = $roAllDamaged || isset($roDamagedIdx[$uIdx]); @endphp
                    <div class="flex h-[36px] items-center justify-center px-1.5 {{ $uDmg ? 'bg-rose-50/50' : '' }}">
                        <span class="rounded-full border px-2.5 py-0.5 text-[10px] font-semibold leading-none {{ $uDmg ? 'border-rose-300 bg-rose-100 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' }}">
                            {{ $uDmg ? 'Damaged' : 'Good' }}
                        </span>
                    </div>
                @endfor
            </div>
        @else
            <div class="flex flex-col items-center justify-center gap-1">
                @if($hasRowData)
                    @php
                        $roSingleUnit = ($orderedQty !== '' && $orderedQty !== null && (int) $orderedQty === 1)
                            || (($orderedQty === '' || $orderedQty === null) && $receivedInt <= 1);
                    @endphp
                    @if($damagedQty === 0 && !$isMissing && $condition !== 'bad_order')
                        <span class="inline-block rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-emerald-700">Good</span>
                    @else
                        @if($goodQty > 0)
                            <span class="inline-block rounded bg-emerald-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-emerald-700">{{ ($roSingleUnit && $goodQty === 1) ? 'Good' : ($goodQty.' Good') }}</span>
                        @endif
                        @if($damagedQty > 0)
                            <span class="inline-block rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-rose-700">{{ ($roSingleUnit && $damagedQty === 1) ? 'Damaged' : ($damagedQty.' Damaged') }}</span>
                        @elseif($condition === 'bad_order')
                            <span class="inline-block rounded bg-rose-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-rose-700">Bad Order</span>
                        @endif
                        @if($isMissing)
                            <span class="inline-block rounded bg-amber-50 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-amber-700">{{ ($roSingleUnit && $missingQty === 1) ? 'Missing' : ($missingQty > 0 ? $missingQty.' Missing' : 'Missing') }}</span>
                        @endif
                    @endif
                    @if($conditionRemarks)
                        <span class="block max-w-full break-words [overflow-wrap:anywhere] text-[9px] leading-tight text-slate-600">{{ $conditionRemarks }}</span>
                    @endif
                @else
                    <span class="text-[11px] text-slate-400">—</span>
                @endif
            </div>
        @endif
    </td>
</tr>
@if($scEditable)
    <tr data-sc-damage-remarks-row="{{ $itemId }}" class="bg-rose-50/40 {{ $damagedQty > 0 ? '' : 'hidden' }}">
        <td colspan="{{ ($allowMultiSupplier && ($isCashAdvanceRr ?? false)) ? 11 : 10 }}" class="border border-black px-2.5 py-1.5 text-left">
            <div class="flex items-center gap-2">
                <span class="shrink-0 text-[10px] font-semibold uppercase tracking-wide text-rose-700">Damage remarks:</span>
                <input
                    type="text"
                    maxlength="500"
                    name="damaged_remarks[{{ $itemId }}]"
                    value="{{ $damageRemarks }}"
                    placeholder="e.g. cracked casing, missing accessory"
                    class="h-7 min-w-0 flex-1 rounded border border-rose-200 bg-white px-2 text-xs text-slate-800 outline-none placeholder:text-slate-400 focus:border-rose-400"
                >
            </div>
        </td>
    </tr>
@endif
