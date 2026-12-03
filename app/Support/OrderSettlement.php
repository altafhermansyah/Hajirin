<?php

namespace App\Support;

use App\Mail\AttendeeTicketMail;
use App\Mail\OrderConfirmedMail;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class OrderSettlement
{
    /**
     * Tandai pesanan yang sudah dikunci (lockForUpdate) sebagai PAID, perbarui payment,
     * terbitkan e-tiket secara idempoten, dan antrekan notifikasi serta email konfirmasi.
     *
     * @param  array{transaction_id?: ?string, payment_type?: ?string, transaction_status?: ?string}  $gatewayData
     * @return array<string, mixed>
     */
    public static function markLockedOrderPaid(
        Order $order,
        ?string $mappedPaymentMethod = null,
        array $gatewayData = []
    ): array {
        $wasAlreadyPaid = $order->status === 'PAID';
        $now = now();

        $order->forceFill([
            'status' => 'PAID',
            'paid_at' => $order->paid_at ?? $now,
        ])->save();

        $resolvedMethod = $mappedPaymentMethod ?: ($order->payment?->method ?? 'MOCK');

        $paymentUpdates = [
            'method' => $resolvedMethod,
            'status' => 'SUCCESS',
            'paid_at' => $order->payment?->paid_at ?? $now,
        ];

        if (! empty($gatewayData['transaction_id'])) {
            $paymentUpdates['gateway_transaction_id'] = (string) $gatewayData['transaction_id'];
        }
        if (! empty($gatewayData['payment_type'])) {
            $paymentUpdates['gateway_payment_type'] = (string) $gatewayData['payment_type'];
        }
        if (! empty($gatewayData['transaction_status'])) {
            $paymentUpdates['gateway_status'] = (string) $gatewayData['transaction_status'];
        }

        if ($order->payment) {
            $order->payment->forceFill($paymentUpdates)->save();
        } else {
            Payment::create(array_merge([
                'order_id' => $order->id,
                'payment_reference' => 'PAY-'.date('Ymd').'-'.strtoupper(Str::random(8)),
                'amount' => $order->total_amount,
            ], $paymentUpdates));
        }

        $order->loadMissing(['event', 'user', 'items.ticketType']);

        return self::issueTicketsAndNotify(
            $order,
            $order->event,
            $order->user,
            $order->items->all(),
            $resolvedMethod,
            ! $wasAlreadyPaid
        );
    }

    /**
     * Terbitkan tiket, simpan notifikasi, dan antrekan email konfirmasi setelah pembayaran lunas.
     *
     * @param  list<OrderItem>  $orderItems
     * @return array<string, mixed>
     */
    public static function issueTicketsAndNotify(
        Order $order,
        Event $event,
        User $user,
        array $orderItems,
        string $paymentMethod,
        bool $sendNotifications = true
    ): array {
        $attendeeName = $order->attendee_name ?: $user->name;
        $attendeeEmail = $order->attendee_email ?: $user->email;
        $attendeePhone = $order->attendee_phone ?: $user->phone;

        $existingTickets = Ticket::query()
            ->where('order_id', $order->id)
            ->get();

        $allTicketNames = [];
        $tickets = [];
        $totalQuantity = 0;

        foreach ($orderItems as $orderItem) {
            $ticketTypeName = $orderItem->ticketType?->name ?? 'Tiket Acara';
            $qty = (int) $orderItem->quantity;
            $totalQuantity += $qty;
            $allTicketNames[] = $ticketTypeName.' ('.$qty.'x)';

            if ($existingTickets->isNotEmpty()) {
                continue;
            }

            for ($i = 1; $i <= $qty; $i++) {
                $ticketCode = 'HJR-TKT-'.date('Y').'-'.strtoupper(Str::random(8));

                $ticket = Ticket::create([
                    'order_id' => $order->id,
                    'order_item_id' => $orderItem->id,
                    'holder_user_id' => $user->id,
                    'ticket_code' => $ticketCode,
                    'attendee_name' => $attendeeName,
                    'attendee_email' => $attendeeEmail,
                    'attendee_phone' => $attendeePhone,
                    'status' => 'ACTIVE',
                ]);

                $tickets[] = [
                    'code' => $ticket->ticket_code,
                    'attendee_name' => $ticket->attendee_name,
                    'attendee_email' => $ticket->attendee_email,
                    'attendee_phone' => $ticket->attendee_phone,
                    'ticket_type_name' => $ticketTypeName,
                ];
            }
        }

        $startCarbon = Carbon::parse($event->starts_at)->timezone(config('app.timezone'))->locale('id');
        $endCarbon = Carbon::parse($event->ends_at)->timezone(config('app.timezone'))->locale('id');
        $eventLocation = $event->venue_name ?: ($event->event_type === 'ONLINE' ? 'Online Event' : 'Lokasi Diumumkan');
        $totalAmount = (float) $order->total_amount;
        $formattedTotal = $totalAmount > 0 ? 'Rp'.number_format($totalAmount, 0, ',', '.') : 'Gratis';
        $ticketSummary = implode(', ', $allTicketNames);

        if ($existingTickets->isNotEmpty()) {
            $tickets = $existingTickets->map(fn (Ticket $ticket): array => [
                'code' => $ticket->ticket_code,
                'attendee_name' => $ticket->attendee_name,
                'attendee_email' => $ticket->attendee_email,
                'attendee_phone' => $ticket->attendee_phone,
                'ticket_type_name' => $ticketSummary,
            ])->all();
        }

        if (! $sendNotifications) {
            return [
                'order_reference' => $order->order_reference,
                'event_title' => $event->title,
                'event_date' => $startCarbon->translatedFormat('l, d F Y'),
                'event_location' => $eventLocation,
                'ticket_name' => $ticketSummary,
                'quantity' => $totalQuantity,
                'total_amount' => $formattedTotal,
                'primary_ticket_code' => $tickets[0]['code'] ?? $order->order_reference,
                'tickets' => $tickets,
            ];
        }

        InAppNotification::send(
            userId: $user->id,
            type: 'PAYMENT_SUCCESS',
            title: 'Pembayaran Tiket Berhasil!',
            message: 'Pesanan '.$order->order_reference.' untuk event '.$event->title.' telah berhasil dibayar. E-tiket sudah aktif.',
            actionUrl: '/my-tickets/'.$order->order_reference,
        );

        $mailPayload = [
            'buyerName' => $user->name,
            'attendeeName' => $attendeeName,
            'orderReference' => $order->order_reference,
            'eventTitle' => $event->title,
            'eventSlug' => $event->slug,
            'eventDate' => $startCarbon->translatedFormat('l, d F Y'),
            'eventTime' => $startCarbon->format('H:i').' - '.$endCarbon->format('H:i').' WIB',
            'eventLocation' => $eventLocation,
            'startsAtIso' => $event->starts_at?->toIso8601String() ?? Carbon::parse($event->starts_at)->toIso8601String(),
            'endsAtIso' => $event->ends_at?->toIso8601String() ?? Carbon::parse($event->ends_at)->toIso8601String(),
            'ticketSummary' => $ticketSummary,
            'totalAmountFormatted' => $formattedTotal,
            'paymentMethod' => Midtrans::formatPaymentMethodLabel(
                $paymentMethod,
                $order->payment?->gateway_payment_type,
                $totalAmount
            ),
            'tickets' => $tickets,
            'ticketUrl' => url('/my-tickets/'.$order->order_reference),
            'orderUrl' => url('/orders/'.$order->order_reference),
        ];

        Mail::to($user->email)->send((new OrderConfirmedMail($mailPayload))->afterCommit());

        $normalizedAttendeeEmail = mb_strtolower(trim((string) $attendeeEmail));
        if ($normalizedAttendeeEmail !== '' && $normalizedAttendeeEmail !== mb_strtolower(trim((string) $user->email))) {
            Mail::to($normalizedAttendeeEmail)->send((new AttendeeTicketMail($mailPayload))->afterCommit());
        }

        return [
            'order_reference' => $order->order_reference,
            'event_title' => $event->title,
            'event_date' => $startCarbon->translatedFormat('l, d F Y'),
            'event_location' => $eventLocation,
            'ticket_name' => $ticketSummary,
            'quantity' => $totalQuantity,
            'total_amount' => $formattedTotal,
            'primary_ticket_code' => $tickets[0]['code'] ?? $order->order_reference,
            'tickets' => $tickets,
        ];
    }

    /**
     * Kedaluwarsakan atau batalkan objek Order yang sudah dikunci (lockForUpdate) dan kembalikan kuota.
     *
     * @param  array{transaction_id?: ?string, payment_type?: ?string, transaction_status?: ?string}  $gatewayData
     */
    public static function failLockedOrderAndRestoreQuota(
        Order $order,
        string $orderStatus = 'EXPIRED',
        array $gatewayData = [],
        ?string $notificationTitle = null,
        ?string $notificationMessage = null
    ): void {
        $order->forceFill(['status' => $orderStatus])->save();

        $paymentUpdates = [
            'status' => 'FAILED',
            'updated_at' => now(),
        ];

        if (! empty($gatewayData['transaction_id'])) {
            $paymentUpdates['gateway_transaction_id'] = (string) $gatewayData['transaction_id'];
        }
        if (! empty($gatewayData['payment_type'])) {
            $paymentUpdates['gateway_payment_type'] = (string) $gatewayData['payment_type'];
        }
        if (! empty($gatewayData['transaction_status'])) {
            $paymentUpdates['gateway_status'] = (string) $gatewayData['transaction_status'];
        }

        DB::table('payments')
            ->where('order_id', $order->id)
            ->where('status', 'PENDING')
            ->update($paymentUpdates);

        OrderQuota::restoreForOrder($order);

        $eventTitle = $order->event?->title ?? 'acara ini';
        $isCancelled = $orderStatus === 'CANCELLED';

        InAppNotification::send(
            userId: $order->user_id,
            type: 'PAYMENT_FAILED',
            title: $notificationTitle ?? ($isCancelled ? 'Pembayaran Pesanan Dibatalkan' : 'Pesanan Tiket Kedaluwarsa'),
            message: $notificationMessage ?? ($isCancelled
                ? "Pembayaran pesanan {$order->order_reference} untuk event \"{$eventTitle}\" tidak berhasil atau dibatalkan. Kuota tiket telah dikembalikan."
                : "Batas waktu pembayaran pesanan {$order->order_reference} untuk event \"{$eventTitle}\" telah berakhir. Kuota tiket telah dikembalikan."),
            actionUrl: '/dashboard#pesanan',
        );
    }
}
