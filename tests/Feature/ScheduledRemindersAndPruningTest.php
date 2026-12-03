<?php

namespace Tests\Feature;

use App\Mail\EventReminderMail;
use App\Models\Category;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketPrice;
use App\Models\TicketType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ScheduledRemindersAndPruningTest extends TestCase
{
    use RefreshDatabase;

    private function createPublishedEventWithTicketHolder(CarbonInterface $startsAt): array
    {
        $eo = User::factory()->create(['role' => 'EO']);
        $buyer = User::factory()->create([
            'role' => 'USER',
            'name' => 'Dina Peserta',
            'email' => 'dina-'.Str::lower(Str::random(6)).'@example.com',
        ]);
        $category = Category::firstOrCreate(
            ['slug' => 'seminar-test'],
            ['name' => 'Seminar Test']
        );

        $event = Event::create([
            'eo_id' => $eo->id,
            'category_id' => $category->id,
            'title' => 'Workshop Laravel Production',
            'slug' => 'workshop-laravel-'.Str::lower(Str::random(6)),
            'description' => 'Workshop praktik deploy Laravel.',
            'event_type' => 'OFFLINE',
            'city' => 'Jakarta',
            'venue_name' => 'Balai Kartini',
            'address' => 'Jl. Gatot Subroto, Jakarta',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(3),
            'status' => 'PUBLISHED',
        ]);

        $ticketType = TicketType::create([
            'event_id' => $event->id,
            'name' => 'Regular Pass',
            'quota' => 48,
            'initial_quota' => 50,
            'max_per_order' => 5,
            'status' => 'ACTIVE',
        ]);

        $price = TicketPrice::create([
            'ticket_type_id' => $ticketType->id,
            'name' => 'Harga Resmi',
            'price' => 150000,
            'status' => 'ACTIVE',
        ]);

        $order = Order::create([
            'user_id' => $buyer->id,
            'event_id' => $event->id,
            'order_reference' => 'HJR-'.date('Ymd').'-'.strtoupper(Str::random(6)),
            'status' => 'PAID',
            'total_amount' => 300000,
            'attendee_name' => $buyer->name,
            'attendee_email' => $buyer->email,
            'paid_at' => now()->subDay(),
            'expires_at' => now()->subDay()->addMinutes(15),
        ]);

        $orderItem = OrderItem::create([
            'order_id' => $order->id,
            'ticket_type_id' => $ticketType->id,
            'ticket_price_id' => $price->id,
            'quantity' => 2,
            'unit_price' => 150000,
        ]);

        for ($i = 0; $i < 2; $i++) {
            Ticket::create([
                'order_id' => $order->id,
                'order_item_id' => $orderItem->id,
                'holder_user_id' => $buyer->id,
                'ticket_code' => 'HJR-TKT-2026-'.strtoupper(Str::random(8)),
                'attendee_name' => $buyer->name,
                'attendee_email' => $buyer->email,
                'status' => 'ACTIVE',
            ]);
        }

        return compact('event', 'buyer', 'order', 'ticketType', 'price');
    }

    public function test_send_event_reminders_notifies_active_holders_within_24_hours_and_is_idempotent(): void
    {
        Mail::fake();

        ['event' => $upcomingEvent, 'buyer' => $buyer, 'order' => $order] = $this->createPublishedEventWithTicketHolder(
            now()->addHours(12)
        );

        // Event masih 3 hari lagi tidak boleh dikirimi pengingat H-1
        ['event' => $farEvent] = $this->createPublishedEventWithTicketHolder(
            now()->addDays(3)
        );

        $this->artisan('hajirin:send-event-reminders')
            ->assertSuccessful();

        $this->assertNotNull($upcomingEvent->fresh()->reminder_h1_sent_at);
        $this->assertNull($farEvent->fresh()->reminder_h1_sent_at);

        Mail::assertQueued(EventReminderMail::class, 1);
        Mail::assertQueued(EventReminderMail::class, fn (EventReminderMail $mail): bool => $mail->hasTo($buyer->email)
            && $mail->orderReference === $order->order_reference
            && $mail->ticketCount === 2
        );

        $this->assertDatabaseHas('notifications', [
            'user_id' => $buyer->id,
            'type' => 'EVENT_UPDATED',
            'action_url' => '/my-tickets/'.$order->order_reference,
        ]);

        // Jalankan ulang command tidak boleh mengirim pengingat ganda
        $this->artisan('hajirin:send-event-reminders')
            ->assertSuccessful();

        Mail::assertQueued(EventReminderMail::class, 1);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $buyer->id)->count());
    }

    public function test_prune_stale_records_cleans_expired_otps_transfers_tokens_and_old_read_notifications(): void
    {
        ['buyer' => $buyer, 'order' => $order] = $this->createPublishedEventWithTicketHolder(now()->addDays(5));
        $ticket = Ticket::where('order_id', $order->id)->firstOrFail();

        // 1. OTP kedaluwarsa & OTP masih aktif
        DB::table('email_verification_codes')->insert([
            [
                'id' => Str::uuid()->toString(),
                'user_id' => $buyer->id,
                'email' => $buyer->email,
                'code_hash' => hash('sha256', '111111'),
                'attempts' => 0,
                'expires_at' => now()->subMinutes(30),
                'created_at' => now()->subHour(),
            ],
            [
                'id' => Str::uuid()->toString(),
                'user_id' => $buyer->id,
                'email' => $buyer->email,
                'code_hash' => hash('sha256', '222222'),
                'attempts' => 0,
                'expires_at' => now()->addMinutes(10),
                'created_at' => now(),
            ],
        ]);

        // 2. Undangan transfer PENDING yang sudah kedaluwarsa
        $expiredTransferId = Str::uuid()->toString();
        DB::table('ticket_transfers')->insert([
            'id' => $expiredTransferId,
            'ticket_id' => $ticket->id,
            'from_user_id' => $buyer->id,
            'recipient_name' => 'Budi',
            'recipient_email' => 'budi@example.com',
            'token' => Str::random(40),
            'code_hash' => hash('sha256', 'ABC123'),
            'status' => 'PENDING',
            'expires_at' => now()->subHour(),
            'created_at' => now()->subHours(2),
            'updated_at' => now()->subHours(2),
        ]);

        // 3. Password reset token usang (> 24 jam)
        DB::table('password_reset_tokens')->insert([
            'email' => $buyer->email,
            'token' => 'stale-token-hash',
            'created_at' => now()->subDays(2),
        ]);

        // 4. Notifikasi lama sudah dibaca (> 90 hari) vs belum dibaca (> 90 hari)
        $oldReadId = Str::uuid()->toString();
        $oldUnreadId = Str::uuid()->toString();
        DB::table('notifications')->insert([
            [
                'id' => $oldReadId,
                'user_id' => $buyer->id,
                'type' => 'EVENT_UPDATED',
                'title' => 'Lama Dibaca',
                'message' => 'Sudah dibaca lama.',
                'read_at' => now()->subDays(100),
                'created_at' => now()->subDays(105),
            ],
            [
                'id' => $oldUnreadId,
                'user_id' => $buyer->id,
                'type' => 'EVENT_UPDATED',
                'title' => 'Lama Belum Dibaca',
                'message' => 'Belum dibaca.',
                'read_at' => null,
                'created_at' => now()->subDays(105),
            ],
        ]);

        $this->artisan('hajirin:prune-stale-records')
            ->assertSuccessful();

        $this->assertSame(1, DB::table('email_verification_codes')->where('user_id', $buyer->id)->count());
        $this->assertDatabaseHas('ticket_transfers', [
            'id' => $expiredTransferId,
            'status' => 'EXPIRED',
        ]);
        $this->assertDatabaseMissing('password_reset_tokens', [
            'email' => $buyer->email,
        ]);
        $this->assertDatabaseMissing('notifications', ['id' => $oldReadId]);
        $this->assertDatabaseHas('notifications', ['id' => $oldUnreadId]);
    }

    public function test_expire_pending_orders_marks_overdue_orders_expired_and_restores_quota(): void
    {
        ['event' => $event, 'buyer' => $buyer, 'ticketType' => $ticketType, 'price' => $price] = $this->createPublishedEventWithTicketHolder(
            now()->addDays(4)
        );

        $pendingOrder = Order::create([
            'user_id' => $buyer->id,
            'event_id' => $event->id,
            'order_reference' => 'HJR-EXP-'.strtoupper(Str::random(6)),
            'status' => 'PENDING',
            'total_amount' => 300000,
            'attendee_name' => $buyer->name,
            'attendee_email' => $buyer->email,
            'expires_at' => now()->subMinutes(5),
        ]);

        OrderItem::create([
            'order_id' => $pendingOrder->id,
            'ticket_type_id' => $ticketType->id,
            'ticket_price_id' => $price->id,
            'quantity' => 2,
            'unit_price' => 150000,
        ]);

        Payment::create([
            'order_id' => $pendingOrder->id,
            'payment_reference' => 'PAY-EXP-'.strtoupper(Str::random(6)),
            'method' => 'QRIS',
            'status' => 'PENDING',
            'amount' => 300000,
        ]);

        $this->artisan('hajirin:expire-pending-orders')
            ->assertSuccessful();

        $this->assertDatabaseHas('orders', [
            'id' => $pendingOrder->id,
            'status' => 'EXPIRED',
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $pendingOrder->id,
            'status' => 'FAILED',
        ]);
        $this->assertSame(50, (int) $ticketType->fresh()->quota);
    }
}
