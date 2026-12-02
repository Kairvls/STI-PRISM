<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Urgent Borrow Request {{ $approved ? 'Approved' : 'Not Approved' }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f6ff;font-family:'Segoe UI',Arial,sans-serif;color:#1a1a2e;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f6ff;padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e8ecf4;">
                    <tr>
                        <td style="padding:28px 28px 24px;">
                            <div style="font-weight:800;letter-spacing:.08em;font-size:13px;color:#0025cc;">PAAYO</div>
                            <h1 style="margin:12px 0 8px;font-size:22px;line-height:1.3;">
                                {{ $approved ? 'Temporary urgent borrow pass approved' : 'Urgent borrow request not approved' }}
                            </h1>
                            <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#6b7280;">
                                Hi {{ $name }}, the System Administrator reviewed your urgent borrowing request under employee ID
                                <strong style="color:#1a1a2e;">{{ $employeeId }}</strong>.
                            </p>

                            @if ($approved)
                                <div style="margin:0 0 16px;padding:16px 18px;border-radius:14px;background:#ecfdf5;border:1px solid #a7f3d0;">
                                    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#047857;">Temporary Pass Active</p>
                                    <p style="margin:0;font-size:15px;font-weight:700;color:#065f46;">
                                        Valid until {{ $expiresAt }} ({{ $durationMinutes }} mins)
                                    </p>
                                    <p style="margin:8px 0 0;font-size:13px;line-height:1.5;color:#047857;">
                                        Open PaAyo and verify your Employee ID and PIN before the pass expires to submit your borrow request. Your borrowed item will be closely monitored for on-time return.
                                    </p>
                                </div>
                            @else
                                <div style="margin:0 0 16px;padding:16px 18px;border-radius:14px;background:#fff1f2;border:1px solid #fecdd3;">
                                    <p style="margin:0 0 6px;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#be123c;">Not Approved</p>
                                    <p style="margin:0;font-size:13px;line-height:1.6;color:#9f1239;">
                                        {{ $remarks !== '' ? $remarks : 'Please return your unreturned equipment to Property / Maintenance first so your borrowing access can be restored.' }}
                                    </p>
                                </div>
                            @endif

                            <div style="margin:0 0 20px;padding:12px 14px;border-radius:12px;background:#f8fafc;border:1px solid #e8ecf4;font-size:13px;line-height:1.6;color:#475569;">
                                <strong style="color:#1a1a2e;">Your stated purpose:</strong> {{ $purpose }}
                                @if ($approved && $remarks !== '')
                                    <div style="margin-top:8px;padding-top:8px;border-top:1px solid #e8ecf4;">
                                        <strong style="color:#1a1a2e;">Admin note:</strong> {{ $remarks }}
                                    </div>
                                @endif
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
