@extends('emails.layouts.hajirin', [
    'subject' => 'E-Tiket & Invoice Anda Siap - ' . ($payload['eventTitle'] ?? 'Event Hajirin'),
    'categoryLabel' => 'E-Tiket & Invoice',
    'accentColor' => '#059669',
    'preheader' => 'Pembayaran lunas untuk ' . ($payload['eventTitle'] ?? 'Event Hajirin') . ' (#' . ($payload['orderReference'] ?? '') . ').',
])

@section('content')
    <h1 style="margin:0 0 10px 0;font-size:22px;line-height:1.3;font-weight:700;letter-spacing:-0.01em;color:#0F172A;">
        Pembayaran Berhasil &amp; E-Tiket Aktif
    </h1>
    <p style="margin:0 0 22px 0;font-size:14px;line-height:1.65;color:#334155;">
        Halo <strong style="color:#0F172A;">{{ $payload['buyerName'] ?? 'Peserta' }}</strong>, terima kasih telah memesan tiket melalui Hajirin. Pesanan Anda telah lunas dan e-tiket resmi siap digunakan.
    </p>

    {{-- Kartu Detail Event & Pembayaran --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 22px 0;">
        <tr>
            <td style="padding:20px 22px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 12px 0;">
                    <tr>
                        <td valign="middle">
                            <p style="margin:0 0 3px 0;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#64748B;">
                                Detail Acara
                            </p>
                            <p style="margin:0;font-size:16px;font-weight:700;color:#0F172A;line-height:1.35;">
                                {{ $payload['eventTitle'] ?? '-' }}
                            </p>
                        </td>
                        <td align="right" valign="top" style="padding-left:12px;">
                            <span style="display:inline-block;background-color:#ECFDF5;border:1px solid #A7F3D0;color:#047857;font-size:11px;font-weight:700;padding:3px 10px;border-radius:999px;white-space:nowrap;">
                                LUNAS
                            </span>
                        </td>
                    </tr>
                </table>

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:13px;line-height:1.6;color:#334155;border-top:1px solid #E2E8F0;">
                    <tr>
                        <td style="padding:8px 0 4px 0;color:#64748B;width:128px;">No. Pesanan</td>
                        <td style="padding:8px 0 4px 0;font-weight:700;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;color:#0F172A;">{{ $payload['orderReference'] ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0;color:#64748B;">Jadwal</td>
                        <td style="padding:4px 0;color:#0F172A;">{{ $payload['eventDate'] ?? '-' }} ({{ $payload['eventTime'] ?? '-' }})</td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0;color:#64748B;">Lokasi</td>
                        <td style="padding:4px 0;color:#0F172A;">{{ $payload['eventLocation'] ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0;color:#64748B;">Jenis Tiket</td>
                        <td style="padding:4px 0;color:#0F172A;">{{ $payload['ticketSummary'] ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td style="padding:8px 0 0 0;color:#64748B;border-top:1px solid #E2E8F0;">Total Bayar</td>
                        <td style="padding:8px 0 0 0;font-weight:700;font-size:14px;color:#0F172A;border-top:1px solid #E2E8F0;">
                            {{ $payload['totalAmountFormatted'] ?? 'Gratis' }}
                            <span style="font-weight:500;font-size:12px;color:#64748B;">({{ $payload['paymentMethod'] ?? '-' }})</span>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Daftar Kode E-Tiket --}}
    @if(!empty($payload['tickets']))
        <p style="margin:0 0 10px 0;font-size:13px;font-weight:700;color:#0F172A;">
            Daftar Kode E-Tiket ({{ count($payload['tickets']) }} Tiket)
        </p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E2E8F0;border-radius:10px;margin:0 0 24px 0;border-collapse:separate;overflow:hidden;">
            @foreach($payload['tickets'] as $idx => $ticket)
                <tr>
                    <td style="padding:12px 16px;font-size:13px;color:#0F172A;background-color:#FFFFFF;{{ $idx > 0 ? 'border-top:1px solid #E2E8F0;' : '' }}">
                        <strong>{{ $ticket['ticket_type_name'] ?? 'Tiket' }}</strong><br>
                        <span style="font-size:12px;color:#64748B;">{{ $ticket['attendee_name'] ?? '-' }}</span>
                    </td>
                    <td align="right" valign="middle" style="padding:12px 16px;background-color:#FFFFFF;{{ $idx > 0 ? 'border-top:1px solid #E2E8F0;' : '' }}">
                        <span style="display:inline-block;background-color:#EFF6FF;border:1px solid #DBEAFE;color:#1D4ED8;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:12px;font-weight:700;padding:4px 10px;border-radius:6px;white-space:nowrap;">
                            {{ $ticket['code'] ?? '-' }}
                        </span>
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="email-cta-stack" style="margin:0 0 22px 0;">
        <tr>
            <td style="border-radius:8px;background-color:#1D4ED8;">
                <a href="{{ $payload['ticketUrl'] ?? url('/dashboard#tiket') }}" style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:600;color:#FFFFFF;text-decoration:none;border-radius:8px;">
                    Buka E-Tiket &amp; Kode QR
                </a>
            </td>
            <td class="email-cta-spacer" style="width:10px;"></td>
            <td style="border-radius:8px;border:1px solid #CBD5E1;background-color:#FFFFFF;">
                <a href="{{ $payload['orderUrl'] ?? url('/dashboard#pesanan') }}" style="display:inline-block;padding:11px 20px;font-size:13px;font-weight:600;color:#0F172A;text-decoration:none;border-radius:8px;">
                    Lihat Invoice
                </a>
            </td>
        </tr>
    </table>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;">
        <tr>
            <td style="padding:12px 16px;font-size:12px;line-height:1.6;color:#475569;">
                Lampiran <strong style="color:#0F172A;">hajirin-event.ics</strong> disertakan pada email ini agar Anda dapat langsung menyimpan jadwal acara ke Google Calendar, Apple Calendar, atau Outlook.
            </td>
        </tr>
    </table>
@endsection
