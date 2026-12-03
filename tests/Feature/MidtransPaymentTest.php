<?php

namespace Tests\Feature;

use App\Mail\OrderConfirmedMail;
use App\Models\Event;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketType;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Database\Seeders\EventSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const TEST_SERVER_KEY = 'SB-Mid-server-test-key-12345';

    private const TEST_CLIENT_KEY = 'SB-Mid-client-test-key-12345';

    private const TEST_SIGNATURE_KEY = 'SB-Mid-signature-secret-67890';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(CategorySeeder::class);
        $this->seed(EventSeeder::class);

        config([
            'services.midtrans.server_key' => self::TEST_SERVER_KEY,
            'services.midtrans.client_key' => self::TEST_CLIENT_KEY,
            'services.midtrans.signature_key' => self::TEST_SIGNATURE_KEY,
            'services.midtrans.is_production' => false,
        ]);
    }

    /**
     * @return array{user: User, order: Order, ticketType: TicketType, initialQuota: int}
     */
    private function createPendingPaidOrder(int $quantity = 2): array
    {
        $user = User::factory()->create([
            'name' => 'Rina Kartika',
            'email' => 'rina@example.com',
            'phone' => '081234567890',
        ]);

        $event = Event::where('slug', 'indonesia-tech-conference-2026')->firstOrFail();
        $ticketType = TicketType::where('event_id', $event->id)->where('quota', '>=', $quantity)->firstOrFail();
        $initialQuota = (int) $ticketType->quota;
        $activePrice = $ticketType->activePrice;

        $response = $this->actingAs($user)->post('/checkout', [
            'event_id' => $event->id,
            'ticket_type_id' => $ticketType->id,
            'ticket_price_id' => $activePrice?->id,
            'quantity' => $quantity,
            'payment_method' => 'qris',
            'attendee_name' => 'Rina Kartika',
            'attendee_email' => 'rina@example.com',
            'attendee_phone' => '081234567890',
        ]);

        $response->assertSessionHasNoErrors();

        $order = Order::with('payment')->where('user_id', $user->id)->firstOrFail();

        return [
            'user' => $user,
            'order' => $order,
            'ticketType' => $ticketType,
            'initialQuota' => $initialQuota,
        ];
    }

    private function signWebhook(string $orderId, string $statusCode, string $grossAmount, ?string $secret = null): string
    {
        return hash('sha512', $orderId.$statusCode.$grossAmount.($secret ?? self::TEST_SIGNATURE_KEY));
    }

    public function test_pay_page_lazily_creates_and_caches_midtrans_snap_token(): void
    {
        ['user' => $user, 'order' => $order] = $this->createPendingPaidOrder(2);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-abc-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-abc-123',
            ], 201),
        ]);

        $firstVisit = $this->actingAs($user)->get(route('orders.pay', $order->order_reference));

        $firstVisit->assertOk();
        $firstVisit->assertInertia(fn (Assert $page) => $page
            ->component('Order/Pay')
            ->where('midtrans.enabled', true)
            ->where('midtrans.isProduction', false)
            ->where('midtrans.clientKey', self::TEST_CLIENT_KEY)
            ->where('midtrans.snapToken', 'snap-token-abc-123')
            ->where('midtrans.redirectUrl', 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-abc-123')
            ->where('midtrans.error', null)
        );

        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'snap_token' => 'snap-token-abc-123',
        ]);

        // Refresh halaman harus menggunakan snap_token tersimpan tanpa menembak Midtrans lagi
        $secondVisit = $this->actingAs($user)->get(route('orders.pay', $order->order_reference));
        $secondVisit->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $request) use ($order): bool {
            $body = $request->data();

            return $request->url() === 'https://app.sandbox.midtrans.com/snap/v1/transactions'
                && ($body['transaction_details']['order_id'] ?? null) === $order->order_reference
                && ($body['transaction_details']['gross_amount'] ?? null) === (int) round((float) $order->total_amount);
        });
    }

    public function test_manual_confirm_payment_is_blocked_when_midtrans_is_active(): void
    {
        ['user' => $user, 'order' => $order] = $this->createPendingPaidOrder(1);

        $response = $this->actingAs($user)->post(route('orders.confirm-payment', $order->order_reference));

        $response->assertRedirect(route('orders.pay', $order->order_reference));
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'PENDING',
        ]);
        $this->assertSame(0, Ticket::where('order_id', $order->id)->count());
    }

    public function test_webhook_rejects_invalid_signature_with_403(): void
    {
        ['order' => $order] = $this->createPendingPaidOrder(1);

        $response = $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $order->order_reference,
            'status_code' => '200',
            'gross_amount' => number_format((float) $order->total_amount, 2, '.', ''),
            'signature_key' => 'signature-palsu-tidak-valid',
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'transaction_id' => 'mt-tx-invalid-1',
        ]);

        $response->assertStatus(403)
            ->assertJson(['status' => 'invalid_signature']);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'PENDING',
        ]);
    }

    public function test_webhook_rejects_gross_amount_mismatch_with_422(): void
    {
        ['order' => $order] = $this->createPendingPaidOrder(2);

        $tamperedAmount = '1000.00';
        $response = $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $order->order_reference,
            'status_code' => '200',
            'gross_amount' => $tamperedAmount,
            'signature_key' => $this->signWebhook($order->order_reference, '200', $tamperedAmount),
            'transaction_status' => 'settlement',
            'payment_type' => 'qris',
            'transaction_id' => 'mt-tx-tampered-1',
        ]);

        $response->assertStatus(422)
            ->assertJson(['status' => 'amount_mismatch']);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'PENDING',
        ]);
    }

    public function test_webhook_settlement_marks_order_paid_issues_tickets_and_is_idempotent(): void
    {
        Mail::fake();

        ['order' => $order] = $this->createPendingPaidOrder(2);
        $grossAmount = number_format((float) $order->total_amount, 2, '.', '');

        $payload = [
            'order_id' => $order->order_reference,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => $this->signWebhook($order->order_reference, '200', $grossAmount),
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'payment_type' => 'bank_transfer',
            'transaction_id' => 'mt-tx-settled-999',
        ];

        $firstWebhook = $this->postJson(route('webhooks.midtrans'), $payload);
        $firstWebhook->assertOk()->assertJson(['status' => 'settled']);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => 'SUCCESS',
            'method' => 'BANK_TRANSFER',
            'gateway_transaction_id' => 'mt-tx-settled-999',
            'gateway_payment_type' => 'bank_transfer',
            'gateway_status' => 'settlement',
        ]);
        $this->assertSame(2, Ticket::where('order_id', $order->id)->count());

        // Webhook duplikat dari Midtrans tidak boleh menerbitkan tiket ganda atau mengirim email ulang
        $duplicateWebhook = $this->postJson(route('webhooks.midtrans'), $payload);
        $duplicateWebhook->assertOk()->assertJson(['status' => 'already_paid']);

        $this->assertSame(2, Ticket::where('order_id', $order->id)->count());
        Mail::assertQueued(OrderConfirmedMail::class, 1);
    }

    public function test_webhook_expire_marks_order_expired_and_restores_quota(): void
    {
        ['order' => $order, 'ticketType' => $ticketType, 'initialQuota' => $initialQuota] = $this->createPendingPaidOrder(3);
        $this->assertSame($initialQuota - 3, (int) $ticketType->fresh()->quota);

        $grossAmount = number_format((float) $order->total_amount, 2, '.', '');
        $response = $this->postJson(route('webhooks.midtrans'), [
            'order_id' => $order->order_reference,
            'status_code' => '202',
            'gross_amount' => $grossAmount,
            'signature_key' => $this->signWebhook($order->order_reference, '202', $grossAmount),
            'transaction_status' => 'expire',
            'payment_type' => 'qris',
            'transaction_id' => 'mt-tx-expired-1',
        ]);

        $response->assertOk()->assertJson(['status' => 'expired']);

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'EXPIRED',
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'status' => 'FAILED',
            'gateway_status' => 'expire',
        ]);
        $this->assertSame($initialQuota, (int) $ticketType->fresh()->quota);
    }

    public function test_sync_payment_fetches_midtrans_status_and_settles_paid_order(): void
    {
        Mail::fake();

        ['user' => $user, 'order' => $order] = $this->createPendingPaidOrder(2);
        $grossAmount = number_format((float) $order->total_amount, 2, '.', '');

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/'.$order->order_reference.'/status' => Http::response([
                'status_code' => '200',
                'order_id' => $order->order_reference,
                'gross_amount' => $grossAmount,
                'transaction_id' => 'mt-tx-sync-777',
                'payment_type' => 'qris',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
            ], 200),
        ]);

        $response = $this->actingAs($user)->post(route('orders.sync-payment', $order->order_reference));

        $response->assertRedirect(route('my-tickets.show', $order->order_reference));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'PAID',
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $order->id,
            'method' => 'QRIS',
            'status' => 'SUCCESS',
            'gateway_transaction_id' => 'mt-tx-sync-777',
        ]);
        $this->assertSame(2, Ticket::where('order_id', $order->id)->count());
        Mail::assertQueued(OrderConfirmedMail::class, 1);
    }

    public function test_cancelling_pending_order_restores_quota_and_calls_midtrans_cancel(): void
    {
        ['user' => $user, 'order' => $order, 'ticketType' => $ticketType, 'initialQuota' => $initialQuota] = $this->createPendingPaidOrder(2);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/'.$order->order_reference.'/cancel' => Http::response([
                'status_code' => '200',
                'transaction_status' => 'cancel',
            ], 200),
        ]);

        $response = $this->actingAs($user)->post(route('orders.cancel', $order->order_reference));

        $response->assertRedirect(route('orders.show', $order->order_reference));

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'status' => 'CANCELLED',
        ]);
        $this->assertSame($initialQuota, (int) $ticketType->fresh()->quota);

        Http::assertSent(fn (HttpClientRequest $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://api.sandbox.midtrans.com/v2/'.$order->order_reference.'/cancel'
        );
    }
}
