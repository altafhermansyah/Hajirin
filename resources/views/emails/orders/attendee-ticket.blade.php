@extends('emails.layouts.hajirin', [
    'subject' => 'E-Tiket Anda untuk ' . ($payload['eventTitle'] ?? 'Event Hajirin'),
    'categoryLabel' => 'E-Tiket Peserta',
    'accentColor' => '#059669',
    'preheader' => 'Anda terdaftar sebagai peserta untuk ' . ($payload['eventTitle'] ?? 'Event Hajirin') . '.',
])

@section('content')
    <h1 style="margin:0 0 10px 0;font-size:22px;line-height:1.3;font-weight:700;letter-spacing:-0.01em;color:#0F172A;">
        E-Tiket Acara Anda Sudah Siap
    </h1>
    <p style="margin:0 0 22px 0;font-size:14px;line-height:1.65;color:#334155;">
        Halo <strong style="color:#0F172A;">{{ $payload['attendeeName'] ?? 'Peserta' }}</strong>, tiket untuk acara berikut telah dipesankan atas nama Anda oleh <strong style="color:#0F172A;">{{ $payload['buyerName'] ?? 'Pemesan' }}</strong> melalui Hajirin.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:12px;margin:0 0 22px 0;">
        <tr>
            <td style="padding:20px 22px;">
                <p style="margin:0 0 3px 0;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#64748B;">
                    Detail Acara
                </p>
                <p style="margin:0 0 12px 0;font-size:16px;font-weight:700;color:#0F172A;line-height:1.35;">
                    {{ $payload['eventTitle'] ?? '-' }}
                </p>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="font-size:13px;line-height:1.6;color:#334155;border-top:1px solid #E2E8F0;">
                    <tr>
                        <td style="padding:8px 0 4px 0;color:#64748B;width:120px;">Jadwal</td>
                        <td style="padding:8px 0 4px 0;color:#0F172A;">{{ $payload['eventDate'] ?? '-' }} ({{ $payload['eventTime'] ?? '-' }})</td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0;color:#64748B;">Lokasi</td>
                        <td style="padding:4px 0;color:#0F172A;">{{ $payload['eventLocation'] ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td style="padding:4px 0 0 0;color:#64748B;">Jenis Tiket</td>
                        <td style="padding:4px 0 0 0;color:#0F172A;">{{ $payload['ticketSummary'] ?? '-' }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    @if(!empty($payload['tickets']))
        <p style="margin:0 0 10px 0;font-size:13px;font-weight:700;color:#0F172A;">
            Kode E-Tiket Check-in Anda
        </p>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #E2E8F0;border-radius:10px;margin:0 0 22px 0;border-collapse:separate;overflow:hidden;">
            @foreach($payload['tickets'] as $idx => $ticket)
                <tr>
                    <td style="padding:12px 16px;font-size:13px;color:#0F172A;background-color:#FFFFFF;{{ $idx > 0 ? 'border-top:1px solid #E2E8F0;' : '' }}">
                        <strong>{{ $ticket['ticket_type_name'] ?? 'Tiket' }}</strong>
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

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#F8FAFC;border:1px solid #E2E8F0;border-radius:10px;">
        <tr>
            <td style="padding:12px 16px;font-size:12px;line-height:1.6;color:#475569;">
                Tunjukkan kode tiket di atas kepada petugas check-in saat tiba di lokasi acara. Lampiran <strong style="color:#0F172A;">hajirin-event.ics</strong> disertakan untuk menyimpan jadwal ke kalender Anda.
            </td>
        </tr>
    </table>
@endsection
