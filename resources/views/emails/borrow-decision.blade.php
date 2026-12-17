<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Borrow {{ $slipNo }} {{ $statusLabel }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f6ff;font-family:'Segoe UI',Arial,sans-serif;color:#1a1a2e;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f6ff;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e8ecf4;">
                    <tr>
                        <td style="padding:28px 28px 8px;">
                            <div style="font-weight:800;letter-spacing:.08em;font-size:13px;color:#0025cc;">PAAYO</div>
                            <h1 style="margin:12px 0 8px;font-size:22px;line-height:1.3;">
                                @if ($decision === 'submitted')
                                    Borrow request received
                                @elseif ($decision === 'logged')
                                    Equipment borrow recorded
                                @elseif ($decision === 'released')
                                    Equipment released for borrowing
                                @elseif ($decision === 'returned')
                                    Equipment return recorded
                                @elseif ($decision === 'fee_update')
                                    Borrowing fine update
                                @else
                                    Borrow request {{ strtolower($statusLabel) }}
                                @endif
                            </h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#6b7280;">
                                @if ($decision === 'submitted')
                                    Hi {{ $name }}, we received your online borrow request under employee ID
                                    <strong style="color:#1a1a2e;">{{ $employeeId }}</strong>.
                                    It is currently <strong style="color:#1a1a2e;">pending approval</strong>.
                                @elseif ($decision === 'logged')
                                    Hi {{ $name }}, a borrowing record has been logged under employee ID
                                    <strong style="color:#1a1a2e;">{{ $employeeId }}</strong>.
                                @elseif ($decision === 'released')
                                    Hi {{ $name }}, your approved borrow slip under employee ID
                                    <strong style="color:#1a1a2e;">{{ $employeeId }}</strong>
                                    has been <strong style="color:#1a1a2e;">released and marked as borrowed</strong>.
                                @elseif ($decision === 'returned')
                                    Hi {{ $name }}, a return update has been recorded for your borrow slip under employee ID
                                    <strong style="color:#1a1a2e;">{{ $employeeId }}</strong>.
                                @elseif ($decision === 'fee_update')
                                    Hi {{ $name }}, a fine update has been recorded for your borrow slip under employee ID
                                    <strong style="color:#1a1a2e;">{{ $employeeId }}</strong>.
                                @else
                                    Hi {{ $name }}, your online borrow request under employee ID
                                    <strong style="color:#1a1a2e;">{{ $employeeId }}</strong>
                                    was
                                    <strong style="color:#1a1a2e;">{{ strtolower($statusLabel) }}</strong>.
                                @endif
                            </p>

                            <div style="margin:0 0 16px;padding:16px 18px;border-radius:14px;background:#f8fafc;border:1px solid #e8ecf4;">
                                <p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#6b7280;">Reference #</p>
                                <p style="margin:0;font-size:18px;font-weight:800;color:#0025cc;letter-spacing:.02em;">{{ $slipNo }}</p>
                                <p style="margin:12px 0 0;font-size:13px;color:#6b7280;">
                                    <strong style="color:#1a1a2e;">Status:</strong> {{ $statusLabel }}
                                </p>
                                <p style="margin:6px 0 0;font-size:13px;color:#6b7280;">
                                    <strong style="color:#1a1a2e;">Borrow date:</strong> {{ $borrowFrom }}
                                </p>
                                <p style="margin:6px 0 0;font-size:13px;color:#6b7280;">
                                    <strong style="color:#1a1a2e;">Expected return:</strong> {{ $expectedReturn }}
                                </p>
                                @if (in_array($decision, ['returned', 'fee_update'], true) && !empty($returnedAt))
                                    <p style="margin:6px 0 0;font-size:13px;color:#6b7280;">
                                        <strong style="color:#1a1a2e;">Actual return:</strong> {{ $returnedAt }}
                                    </p>
                                @endif
                                @if (!empty($reason) && in_array($decision, ['denied', 'returned', 'fee_update'], true))
                                    <p style="margin:10px 0 0;font-size:13px;color:#6b7280;">
                                        <strong style="color:#1a1a2e;">{{ $decision === 'denied' ? 'Reason:' : 'Details:' }}</strong> {{ $reason }}
                                    </p>
                                @endif
                            </div>

                            @if (!empty($returnIncident))
                                <div style="margin:0 0 16px;padding:14px 16px;border-radius:12px;background:#fff7ed;border:1px solid #fed7aa;font-size:13px;color:#9a3412;">
                                    <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#c2410c;">Condition &amp; Assessed Fees</p>
                                    @if (($returnIncident['damaged_count'] ?? 0) > 0)
                                        <p style="margin:4px 0;"><strong>Damaged items:</strong> {{ $returnIncident['damaged_count'] }}@if (($returnIncident['damage_fine'] ?? 0) > 0) · Fine: ₱{{ number_format((float) $returnIncident['damage_fine'], 2) }}@endif</p>
                                    @endif
                                    @if (($returnIncident['missing_count'] ?? 0) > 0)
                                        <p style="margin:4px 0;"><strong>Missing items:</strong> {{ $returnIncident['missing_count'] }}@if (($returnIncident['missing_fine'] ?? 0) > 0) · Fine: ₱{{ number_format((float) $returnIncident['missing_fine'], 2) }}@endif</p>
                                    @endif
                                    @if (($returnIncident['late_fee'] ?? 0) > 0)
                                        <p style="margin:4px 0;"><strong>Late fee ({{ $returnIncident['late_days'] ?? 0 }} day(s) overdue):</strong> ₱{{ number_format((float) $returnIncident['late_fee'], 2) }}</p>
                                    @endif
                                    @if (($returnIncident['fee_total'] ?? 0) > 0)
                                        <p style="margin:8px 0 0;padding-top:8px;border-top:1px dashed #fdba74;font-size:14px;font-weight:700;color:#7c2d12;">Total Amount Due: ₱{{ number_format((float) $returnIncident['fee_total'], 2) }}</p>
                                    @endif
                                </div>
                            @endif

                            <p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#6b7280;">Equipment</p>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:0 0 18px;">
                                @foreach ($items as $item)
                                    <tr>
                                        <td style="padding:10px 0;border-bottom:1px solid #eef2f7;font-size:14px;line-height:1.5;">
                                            <strong style="color:#1a1a2e;">{{ $item['name'] }}</strong>
                                            <span style="color:#9aa3b5;"> · ×{{ $item['qty'] }}</span>
                                            @if (!empty($item['identity']))
                                                <div style="margin-top:3px;font-size:12px;color:#64748b;font-family:Consolas,'Courier New',monospace;">
                                                    {{ $item['identity'] }}
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </table>

                            <div style="margin:0 0 22px;padding:12px 14px;border-radius:12px;background:#f8fafc;border:1px solid #e8ecf4;font-size:13px;line-height:1.6;color:#475569;">
                                <strong style="color:#1a1a2e;">Next step:</strong> {{ $nextStep }}
                            </div>

                            <a href="{{ $appUrl }}"
                               style="display:inline-block;background:#0025cc;color:#fff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 22px;border-radius:999px;">
                                Open PaAyo
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
