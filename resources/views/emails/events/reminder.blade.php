@extends('emails.layouts.hajirin', [
    'subject' => "Pengingat Besok: {$eventTitle}",
    'categoryLabel' => 'Pengingat Acara',
    'accentColor' => '#1D4ED8',
    'preheader' => "{$eventTitle} dimulai pada {$eventDate} ({$eventTime}). Siapkan kode QR e-tiket Anda.",
])

@section('content')
    <h1 style="margin:0 0 10px 0;font-size:22px;line-height:1.3;font-weight:700;letter-spacing:-0.01em;color:#0F172A;">
        Acara Anda Segera Dimulai
    </h1>
    <p style="margin:0 0 22px 0;font-size:14px;line-height:1.65;color:#334155;">
        Halo <strong style="color:#0F172A;">{{ $recipientName }}</strong>, ini adalah pengingat bahwa acara berikut akan berlangsung dalam waktu kurang dari 24 jam. Pastikan e-tiket dan kode QR Anda sudah siap sebelum tiba di lokasi.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 22px 0;">
        <tr>
            <td style="padding:20px 22px;">
                <p style="margin:0 0 3px 0;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#64748B;">
                    Detail Acara
                </p>
                <p style="margin:0 0 12px 0;font-size:16px;font-weight:700;color:#0F172A;line-height:1.35;">
                    {{ $eventTitle }}
                </p>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:13px;line-height:1.6;color:#334155;border-top:1px solid #E2E8F0;">
                    <tr>
                        <td style="padding:8px 0 4px 0;color:#64748B;width:132px;">Jadwal</td>
                        <td style="padding:8px 0 4px 0;color:#0F172A;">{{ $eventDate }} ({{ $eventTime }})</td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0;color:#64748B;">Lokasi</td>
                        <td style="padding:4px 0;color:#0F172A;">{{ $eventLocation }}</td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0;color:#64748B;">Gerbang Check-in</td>
                        <td style="padding:4px 0;color:#0F172A;">Dibuka mulai <strong>{{ $checkInOpensFormatted }}</strong></td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0 0 0;color:#64748B;">Tiket Aktif</td>
                        <td style="padding:4px 0 0 0;color:#0F172A;">
                            <strong>{{ $ticketCount }} Tiket</strong>
                            <span style="color:#64748B;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:12px;">(#{{ $orderReference }})</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 20px 0;">
        <tr>
            <td style="border-radius:8px;background-color:#1D4ED8;">
                <a href="{{ $ticketUrl }}" style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:8px;">
                    Buka E-Tiket &amp; Kode QR
                </a>
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;">
        <tr>
            <td style="padding:12px 16px;font-size:12px;line-height:1.6;color:#475569;">
                Simpan tangkapan layar kode QR Anda atau buka halaman e-tiket sebelum memasuki area venue agar proses check-in berjalan cepat.
            </td>
        </tr>
    </table>
@endsection
