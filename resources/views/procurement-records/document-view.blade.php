@extends('layouts.document-viewer', ['title' => $title ?? 'Document Preview'])

@section('document')
    @php
        $printPage = match ($type) {
            'ris' => 'landscape; margin: 0.25in',
            'rfc', 'liq' => 'A4 landscape; margin: 8mm',
            default => 'A4 portrait; margin: 8mm',
        };
    @endphp
    @push('head')
        <style>@media print { @page { size: {{ $printPage }}; } }</style>
    @endpush

    @switch($type)
        @case('ris')
            @include('partials.ris-document-paper-styles', [
                'ris' => $ris,
                'risItems' => $risItems,
                'presidentName' => $presidentName ?? 'President',
                'isScreenPreview' => true,
            ])
            @break

        @case('atp')
            @include('partials.authority-to-purchase-paper', [
                'editable' => false,
                'atp' => $atp,
                'items' => $items,
            ])
            @break

        @case('rfc')
            @include('partials.request-check-paper', [
                'editable' => false,
                'rfc' => $rfc,
            ])
            @break

        @case('dv')
            @include('partials.disbursement-voucher-paper', [
                'editable' => false,
                'dv' => $dv,
            ])
            @break

        @case('rr')
            @include('partials.receiving-report-paper', [
                'editable' => false,
                'rr' => $rr,
                'rows' => $rows,
                'paymentPath' => $paymentPath ?? null,
                'allowMultiSupplier' => $allowMultiSupplier ?? true,
                // PR archive view: pure RR form for non-purchasers (photos stay on Purchaser RR module).
                'showItemPhotos' => \App\Support\RoleAccess::hasRole(\App\Support\RoleAccess::PURCHASER),
            ])
            @break

        @case('liq')
            @include('partials.liquidation-report-paper', [
                'editable' => false,
                'liq' => $liq,
                'rows' => $items,
            ])
            @break
    @endswitch
@endsection
