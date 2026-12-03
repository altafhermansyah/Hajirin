<?php

namespace App\Console\Commands;

use App\Mail\EventReminderMail;
use App\Models\Event;
use App\Support\InAppNotification;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendEventReminders extends Command
{
    /**
     * @var string
     */
    protected $signature = 'hajirin:send-event-reminders';

    /**
     * @var string
     */
    protected $description = 'Kirim pengingat otomatis H-1 (email & notifikasi in-app) ke pemegang tiket aktif';

    public function handle(): int
    {
        $now = now();
        $windowEnd = $now->copy()->addHours(24);

        $eventIds = Event::query()
            ->where('status', 'PUBLISHED')
            ->whereNull('reminder_h1_sent_at')
            ->where('starts_at', '>', $now)
            ->where('starts_at', '<=', $windowEnd)
            ->orderBy('starts_at')
            ->limit(50)
            ->pluck('id');

        $remindedEvents = 0;
        $notifiedHolders = 0;

        foreach ($eventIds as $eventId) {
            $claimedEvent = DB::transaction(function () use ($eventId): ?Event {
                $event = Event::query()
                    ->whereKey($eventId)
                    ->where('status', 'PUBLISHED')
                    ->whereNull('reminder_h1_sent_at')
                    ->lockForUpdate()
                    ->first();

                if (! $event) {
                    return null;
                }

                $event->forceFill(['reminder_h1_sent_at' => now()])->save();

                return $event;
            });

            if (! $claimedEvent) {
                continue;
            }

            $remindedEvents++;

            $tz = config('app.timezone', 'Asia/Jakarta');
            $startCarbon = Carbon::parse($claimedEvent->starts_at)->timezone($tz)->locale('id');
            $endCarbon = Carbon::parse($claimedEvent->ends_at)->timezone($tz)->locale('id');
            $checkInCarbon = $claimedEvent->checkInOpensAt()->locale('id');

            $eventDate = $startCarbon->translatedFormat('l, d F Y');
            $eventTime = $startCarbon->format('H:i').' - '.$endCarbon->format('H:i').' WIB';
            $eventLocation = $claimedEvent->venue_name ?: ($claimedEvent->event_type === 'ONLINE' ? 'Online Event' : 'Lokasi Diumumkan');
            $checkInOpensFormatted = $checkInCarbon->translatedFormat('d M Y, H:i').' WIB';

            $holders = DB::table('tickets')
                ->join('orders', 'orders.id', '=', 'tickets.order_id')
                ->join('users', 'users.id', '=', DB::raw('COALESCE(tickets.holder_user_id, orders.user_id)'))
                ->where('orders.event_id', $claimedEvent->id)
                ->where('orders.status', 'PAID')
                ->where('tickets.status', 'ACTIVE')
                ->where('users.status', 'ACTIVE')
                ->groupBy('users.id', 'users.name', 'users.email', 'orders.order_reference')
                ->selectRaw('users.id as user_id, users.name as user_name, users.email as user_email, orders.order_reference, COUNT(tickets.id) as ticket_count')
                ->get();

            foreach ($holders as $holder) {
                $ticketUrl = url('/my-tickets/'.$holder->order_reference);

                InAppNotification::send(
                    userId: (string) $holder->user_id,
                    type: 'EVENT_UPDATED',
                    title: "Pengingat H-1: {$claimedEvent->title}",
                    message: "Acara dimulai {$eventDate} ({$eventTime}) di {$eventLocation}. Gerbang check-in dibuka mulai {$checkInOpensFormatted}.",
                    actionUrl: '/my-tickets/'.$holder->order_reference,
                );

                if (is_string($holder->user_email) && trim($holder->user_email) !== '') {
                    Mail::to($holder->user_email)->send(new EventReminderMail(
                        recipientName: (string) $holder->user_name,
                        eventTitle: $claimedEvent->title,
                        eventDate: $eventDate,
                        eventTime: $eventTime,
                        eventLocation: $eventLocation,
                        checkInOpensFormatted: $checkInOpensFormatted,
                        orderReference: (string) $holder->order_reference,
                        ticketCount: (int) $holder->ticket_count,
                        ticketUrl: $ticketUrl,
                    ));
                }

                $notifiedHolders++;
            }
        }

        $this->info("Pengingat H-1 diproses untuk {$remindedEvents} event ({$notifiedHolders} pemegang tiket).");

        return self::SUCCESS;
    }
}
