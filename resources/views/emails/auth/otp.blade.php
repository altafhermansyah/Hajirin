@extends('emails.layouts.hajirin', [
    'subject' => "{$code} adalah kode verifikasi Hajirin Anda",
    'categoryLabel' => 'Keamanan Akun',
    'accentColor' => '#1D4ED8',
    'preheader' => "Gunakan kode {$code} untuk menyelesaikan {$purposeLabel}. Berlaku {$expiresInMinutes} menit.",
])

@section('content')
    <h1 style="margin:0 0 10px 0;font-size:22px;line-height:1.3;font-weight:700;letter-spacing:-0.01em;color:#0F172A;">
        {{ $purposeLabel }}
    </h1>
    <p style="margin:0 0 22px 0;font-size:14px;line-height:1.65;color:#334155;">
        Halo <strong style="color:#0F172A;">{{ $userName }}</strong>, masukkan 6 digit kode verifikasi berikut pada halaman Hajirin untuk mengonfirmasi alamat email Anda:
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px 0;background-color:#F8FAFC;border:1px solid #CBD5E1;border-radius:12px;">
        <tr>
            <td align="center" style="padding:24px 16px;">
                <p style="margin:0 0 8px 0;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.08em;color:#64748B;">
                    Kode Verifikasi (OTP)
                </p>
                <p style="margin:0 0 10px 0;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:34px;font-weight:800;letter-spacing:0.32em;color:#0D1B2A;line-height:1.1;">
                    {{ $code }}
                </p>
                <p style="margin:0;font-size:12px;color:#475569;">
                    Berlaku selama <strong style="color:#0F172A;">{{ $expiresInMinutes }} menit</strong> &middot; Sekali pakai
                </p>
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#FFFBEB;border:1px solid #FDE68A;border-radius:10px;">
        <tr>
            <td style="padding:14px 16px;font-size:12px;line-height:1.6;color:#92400E;">
                <strong>Peringatan Keamanan:</strong> Jangan pernah membagikan kode ini kepada siapa pun, termasuk pihak yang mengaku dari tim Hajirin. Jika Anda tidak meminta kode ini, cukup abaikan email ini.
            </td>
        </tr>
    </table>
@endsection
