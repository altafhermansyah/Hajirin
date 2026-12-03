@php
    $accent = $accentColor ?? '#1D4ED8';
    $badgeBg = match ($accent) {
        '#059669' => '#ECFDF5',
        '#DC2626' => '#FEF2F2',
        '#D97706' => '#FFFBEB',
        default => '#EFF6FF',
    };
    $badgeBorder = match ($accent) {
        '#059669' => '#A7F3D0',
        '#DC2626' => '#FECACA',
        '#D97706' => '#FDE68A',
        default => '#DBEAFE',
    };
    $logoFile = public_path('images/hajirin-logo-email.png');
    $logoSrc = (isset($message) && method_exists($message, 'embed') && is_file($logoFile))
        ? $message->embed($logoFile)
        : asset('images/hajirin-logo-email.png');
@endphp
<!DOCTYPE html>
<html lang="id" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="x-apple-disable-message-reformatting">
    <meta name="color-scheme" content="light">
    <meta name="supported-color-schemes" content="light">
    <title>{{ $subject ?? 'Hajirin Ticketing' }}</title>
    <style>
        @media only screen and (max-width: 620px) {
            .email-wrapper { padding: 16px 10px !important; }
            .email-header { padding: 18px 20px !important; }
            .email-body { padding: 24px 20px !important; }
            .email-footer { padding: 18px 20px !important; }
            .email-cta-stack td { display: block !important; width: 100% !important; text-align: center !important; }
            .email-cta-spacer { height: 10px !important; width: 100% !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#F1F5F9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,'Helvetica Neue',Arial,sans-serif;color:#0F172A;-webkit-font-smoothing:antialiased;-moz-osx-font-smoothing:grayscale;">
    @if(!empty($preheader))
        <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;font-size:1px;line-height:1px;color:transparent;">
            {{ $preheader }}&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;&zwnj;&nbsp;
        </div>
    @endif

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="email-wrapper" style="background-color:#F1F5F9;padding:36px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background-color:#FFFFFF;border:1px solid #E2E8F0;border-radius:14px;overflow:hidden;box-shadow:0 1px 3px rgba(15,23,42,0.04);">
                    {{-- Top Brand Accent Strip --}}
                    <tr>
                        <td style="height:4px;line-height:4px;font-size:4px;background-color:{{ $accent }};">&nbsp;</td>
                    </tr>

                    {{-- Brand Header with Hajirin Logo --}}
                    <tr>
                        <td class="email-header" style="background-color:#FFFFFF;padding:22px 32px;border-bottom:1px solid #E2E8F0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td valign="middle">
                                        <a href="{{ config('app.url') }}" style="text-decoration:none;display:inline-block;">
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                                <tr>
                                                    <td valign="middle" style="padding-right:10px;">
                                                        <img src="{{ $logoSrc }}" alt="Hajirin" width="32" height="32" style="display:block;width:32px;height:32px;border:0;outline:none;border-radius:6px;">
                                                    </td>
                                                    <td valign="middle">
                                                        <span style="font-size:17px;font-weight:800;letter-spacing:0.06em;color:#0D1B2A;line-height:1;">HAJIRIN</span>
                                                    </td>
                                                </tr>
                                            </table>
                                        </a>
                                    </td>
                                    @if(!empty($categoryLabel))
                                        <td align="right" valign="middle">
                                            <span style="display:inline-block;background-color:{{ $badgeBg }};border:1px solid {{ $badgeBorder }};color:{{ $accent }};font-size:11px;font-weight:600;letter-spacing:0.03em;padding:4px 11px;border-radius:999px;white-space:nowrap;">
                                                {{ $categoryLabel }}
                                            </span>
                                        </td>
                                    @endif
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Main Content Body --}}
                    <tr>
                        <td class="email-body" style="padding:32px 32px 30px 32px;">
                            @yield('content')
                        </td>
                    </tr>

                    {{-- Footer --}}
                    <tr>
                        <td class="email-footer" style="background-color:#F8FAFC;border-top:1px solid #E2E8F0;padding:22px 32px;font-size:12px;line-height:1.65;color:#64748B;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 12px 0;">
                                <tr>
                                    <td style="font-size:12px;color:#475569;">
                                        <a href="{{ url('/') }}" style="color:#475569;text-decoration:none;font-weight:600;">Beranda</a>
                                        <span style="color:#CBD5E1;padding:0 6px;">&middot;</span>
                                        <a href="{{ url('/dashboard#tiket') }}" style="color:#475569;text-decoration:none;font-weight:600;">Tiket Saya</a>
                                        <span style="color:#CBD5E1;padding:0 6px;">&middot;</span>
                                        <a href="{{ url('/syarat-ketentuan') }}" style="color:#475569;text-decoration:none;">Ketentuan Layanan</a>
                                        <span style="color:#CBD5E1;padding:0 6px;">&middot;</span>
                                        <a href="{{ url('/kebijakan-privasi') }}" style="color:#475569;text-decoration:none;">Kebijakan Privasi</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0 0 6px 0;font-size:12px;color:#64748B;">
                                Email ini dikirim otomatis oleh sistem <strong style="color:#334155;">Hajirin</strong>. Mohon tidak membalas langsung ke alamat ini.
                            </p>
                            <p style="margin:0;font-size:11px;color:#94A3B8;">
                                &copy; {{ date('Y') }} Hajirin Ticketing &amp; Event Management. Seluruh hak cipta dilindungi.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
