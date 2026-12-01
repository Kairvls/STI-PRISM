<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Equipment Asset Report — {{ $equipment['name'] ?? ('#'.$equipment['id']) }}</title>
    <style>
        @page { margin: 28px 32px 36px; }
        body {
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #111827;
            line-height: 1.45;
            margin: 0;
        }
        .header {
            border-bottom: 1.5px solid #111827;
            padding-bottom: 8px;
            margin-bottom: 14px;
        }
        .header-table { width: 100%; border-collapse: collapse; }
        .header-table td { border: none; padding: 0; vertical-align: bottom; }
        .property-tag {
            font-size: 9px;
            font-weight: bold;
            letter-spacing: 0.12em;
            text-transform: uppercase;
            color: #111827;
            margin: 0 0 2px;
        }
        .doc-title {
            font-size: 16px;
            font-weight: bold;
            color: #111827;
            margin: 0;
        }
        .header-meta {
            text-align: right;
            font-size: 9px;
            color: #374151;
            line-height: 1.5;
        }
        .header-meta strong { color: #111827; }

        .asset-headline {
            border: 1px solid #111827;
            padding: 9px 12px;
            margin-bottom: 14px;
        }
        .asset-headline-table { width: 100%; border-collapse: collapse; }
        .asset-headline-table td { border: none; padding: 0; vertical-align: middle; }
        .asset-name {
            font-size: 14px;
            font-weight: bold;
            color: #111827;
            margin: 0 0 2px;
        }
        .asset-sub {
            font-size: 9.5px;
            color: #374151;
            margin: 0;
        }
        .status-box {
            text-align: right;
            font-size: 9.5px;
            color: #111827;
            line-height: 1.6;
        }
        .status-label {
            font-size: 8px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #4b5563;
        }

        .section-title {
            font-size: 9.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #111827;
            border-bottom: 1px solid #111827;
            padding-bottom: 3px;
            margin: 14px 0 7px;
        }

        .kv-grid { width: 100%; border-collapse: collapse; }
        .kv-grid td {
            border: 1px solid #9ca3af;
            padding: 5px 8px;
            vertical-align: top;
            width: 25%;
        }
        .kv-label {
            font-size: 8px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #4b5563;
            display: block;
            margin-bottom: 2px;
        }
        .kv-value {
            font-size: 10px;
            color: #111827;
            font-weight: 600;
        }
        .kv-sub {
            font-size: 8.5px;
            color: #4b5563;
            font-weight: normal;
            display: block;
            margin-top: 1px;
        }
        .mono { font-family: DejaVu Sans Mono, monospace; font-size: 9px; }

        .timeline { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .timeline th {
            background: #f3f4f6;
            color: #111827;
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            text-align: left;
            padding: 5px 7px;
            border: 1px solid #9ca3af;
        }
        .timeline td {
            border: 1px solid #d1d5db;
            padding: 5px 7px;
            vertical-align: top;
            font-size: 9.5px;
            color: #111827;
        }
        .type-text {
            font-size: 8.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #374151;
        }
        .muted { color: #4b5563; }

        .signoff-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 26px;
            page-break-inside: avoid;
        }
        .signoff-table td {
            border: none;
            width: 50%;
            padding: 0 18px 0 0;
            vertical-align: top;
        }
        .signoff-table td:last-child { padding: 0 0 0 18px; }
        .signoff-label {
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #4b5563;
            margin-bottom: 24px;
        }
        .signoff-line {
            border-top: 1px solid #111827;
            padding-top: 4px;
            font-size: 9px;
            color: #374151;
        }

        .footer {
            position: fixed;
            bottom: -16px;
            left: 0;
            right: 0;
            border-top: 1px solid #9ca3af;
            padding-top: 4px;
            font-size: 8px;
            color: #4b5563;
        }
        .footer-table { width: 100%; border-collapse: collapse; }
        .footer-table td { border: none; padding: 0; }
    </style>
</head>
<body>
@php
    $fmtDate = function ($value, bool $withTime = false): string {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return '';
        }
        try {
            $dt = \Carbon\Carbon::parse($raw);
            if ($withTime && preg_match('/\d{1,2}:\d{2}/', $raw) && $dt->format('H:i:s') !== '00:00:00') {
                return $dt->format('M j, Y g:i A');
            }
            return $dt->format('M j, Y');
        } catch (\Throwable $e) {
            return $raw;
        }
    };

    $condition = trim((string) ($equipment['condition_status'] ?? '')) ?: '—';
    $invStatus = \App\Support\EquipmentInventoryStatuses::display(trim((string) ($equipment['inventory_status'] ?? ''))) ?: '—';
    $poDate = $fmtDate($equipment['purchase_order_date'] ?? null);
    $rrDate = $fmtDate($equipment['receiving_report_date'] ?? null);
    $acqDate = $fmtDate($equipment['acquired_date'] ?? null);
@endphp

    {{-- Official Monochrome Header --}}
    <div class="header">
        <table class="header-table">
            <tr>
                <td width="64%">
                    <p class="property-tag">Property of STI College Ormoc</p>
                    <h1 class="doc-title">Equipment Asset Report</h1>
                </td>
                <td width="36%" class="header-meta">
                    <div><strong>Generated:</strong> {{ $generatedAt->format('M j, Y g:i A') }}</div>
                    <div>PaAyo Asset Management</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Asset Headline Box (No Color Badges) --}}
    <div class="asset-headline">
        <table class="asset-headline-table">
            <tr>
                <td width="65%">
                    <p class="asset-name">{{ $equipment['name'] ?: 'Equipment #'.$equipment['id'] }}</p>
                    <p class="asset-sub">
                        Asset Tag: <span class="mono">{{ $equipment['asset_tag'] ?: '—' }}</span>
                        &nbsp;|&nbsp;
                        QR Code: <span class="mono">{{ $equipment['qr_code'] ?: '—' }}</span>
                    </p>
                </td>
                <td width="35%" class="status-box">
                    <div><span class="status-label">Condition:</span> <strong>{{ $condition }}</strong></div>
                    <div><span class="status-label">Status:</span> <strong>{{ $invStatus }}</strong></div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Asset Profile --}}
    <div class="section-title">Asset Profile</div>
    <table class="kv-grid">
        <tr>
            <td>
                <span class="kv-label">Asset ID</span>
                <span class="kv-value">#{{ $equipment['id'] }}</span>
            </td>
            <td>
                <span class="kv-label">Classification</span>
                <span class="kv-value">{{ $equipment['category'] ?: '—' }}</span>
            </td>
            <td>
                <span class="kv-label">Tracking &amp; Quantity</span>
                <span class="kv-value">{{ $equipment['tracking_mode'] ?: '—' }} · Qty {{ $equipment['quantity'] ?? 1 }}</span>
            </td>
            <td>
                <span class="kv-label">Current Room</span>
                <span class="kv-value">{{ $equipment['room_name'] ?: '—' }}</span>
            </td>
        </tr>
        <tr>
            <td>
                <span class="kv-label">Supplier</span>
                <span class="kv-value">{{ $equipment['supplier_name'] ?: '—' }}</span>
            </td>
            <td>
                <span class="kv-label">Purchase Cost</span>
                <span class="kv-value">{{ \App\Support\Money::format($equipment['purchase_cost'] ?? null, '—') }}</span>
            </td>
            <td>
                <span class="kv-label">Acquired Date</span>
                <span class="kv-value">{{ $acqDate !== '' ? $acqDate : '—' }}</span>
            </td>
            <td>
                <span class="kv-label">Stock Lot</span>
                <span class="kv-value mono">{{ $equipment['stock_lot_code'] ?: '—' }}</span>
            </td>
        </tr>
    </table>

    {{-- Procurement References --}}
    <div class="section-title">Procurement References</div>
    <table class="kv-grid">
        <tr>
            <td>
                <span class="kv-label">Purchase Order (PO)</span>
                <span class="kv-value">{{ $equipment['purchase_order_number'] ?: '—' }}</span>
                @if ($poDate !== '')
                    <span class="kv-sub">{{ $poDate }}</span>
                @endif
            </td>
            <td>
                <span class="kv-label">Authority to Purchase (ATP)</span>
                <span class="kv-value mono">{{ $equipment['atp_number'] ?: '—' }}</span>
            </td>
            <td>
                <span class="kv-label">Requisition (RIS)</span>
                <span class="kv-value mono">{{ $equipment['ris_number'] ?: '—' }}</span>
            </td>
            <td>
                <span class="kv-label">Receiving Report (RR)</span>
                <span class="kv-value mono">{{ $equipment['receiving_report_number'] ?: '—' }}</span>
                @if ($rrDate !== '')
                    <span class="kv-sub">{{ $rrDate }}</span>
                @endif
            </td>
        </tr>
        <tr>
            <td colspan="2">
                <span class="kv-label">Received By</span>
                <span class="kv-value">{{ $equipment['received_by'] ?: '—' }}</span>
            </td>
            <td colspan="2">
                <span class="kv-label">Added to Inventory By</span>
                <span class="kv-value">
                    {{ $equipment['stocked_by_name'] ?: '—' }}
                    @if ($acqDate !== '')
                        <span class="muted" style="font-weight: normal;"> · {{ $acqDate }}</span>
                    @endif
                </span>
            </td>
        </tr>
    </table>

    {{-- Lifecycle Timeline --}}
    <div class="section-title">Lifecycle Timeline</div>
    @if (empty($events))
        <p class="muted" style="margin-top: 6px;">No timeline events recorded.</p>
    @else
        <table class="timeline">
            <thead>
                <tr>
                    <th width="20%">Date</th>
                    <th width="14%">Type</th>
                    <th width="23%">Event</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($events as $event)
                    @php
                        $eventWhen = $fmtDate($event['occurred_at'] ?? null, true);
                        $eventType = trim((string) ($event['type'] ?? ''));
                    @endphp
                    <tr>
                        <td style="white-space: nowrap;">{{ $eventWhen !== '' ? $eventWhen : '—' }}</td>
                        <td>
                            <span class="type-text">{{ $eventType !== '' ? str_replace('_', ' ', $eventType) : '—' }}</span>
                        </td>
                        <td><strong>{{ $event['title'] ?? '—' }}</strong></td>
                        <td>{{ $event['description'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    {{-- Practical Print Sign-Off --}}
    <table class="signoff-table">
        <tr>
            <td>
                <div class="signoff-label">Prepared / Verified By:</div>
                <div class="signoff-line">Signature over Printed Name &amp; Date</div>
            </td>
            <td>
                <div class="signoff-label">Noted By:</div>
                <div class="signoff-line">Property Custodian / Administrator &amp; Date</div>
            </td>
        </tr>
    </table>

    {{-- Fixed Monochrome Footer --}}
    <div class="footer">
        <table class="footer-table">
            <tr>
                <td><strong>PROPERTY OF STI COLLEGE ORMOC</strong> · PaAyo Asset Management</td>
                <td style="text-align: right;">Asset #{{ $equipment['id'] }} · {{ $equipment['asset_tag'] ?: 'Untagged' }}</td>
            </tr>
        </table>
    </div>
</body>
</html>
