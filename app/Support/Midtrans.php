<?php

namespace App\Support;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

final class Midtrans
{
    public static function isConfigured(): bool
    {
        return self::serverKey() !== '' && self::clientKey() !== '';
    }

    public static function isProduction(): bool
    {
        return (bool) config('services.midtrans.is_production', false);
    }

    public static function serverKey(): string
    {
        return trim((string) config('services.midtrans.server_key', ''));
    }

    public static function clientKey(): string
    {
        return trim((string) config('services.midtrans.client_key', ''));
    }

    public static function signatureKey(): string
    {
        $configured = trim((string) config('services.midtrans.signature_key', ''));

        return $configured !== '' ? $configured : self::serverKey();
    }

    public static function snapScriptUrl(): string
    {
        return self::isProduction()
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';
    }

    public static function snapApiBaseUrl(): string
    {
        return self::isProduction()
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }

    public static function coreApiBaseUrl(): string
    {
        return self::isProduction()
            ? 'https://api.midtrans.com'
            : 'https://api.sandbox.midtrans.com';
    }

    /**
     * Buat transaksi Midtrans Snap dan kembalikan token beserta redirect URL cadangan.
     *
     * @param  list<OrderItem>  $items
     * @return array{token: string, redirect_url: ?string}
     */
    public static function createSnapTransaction(Order $order, array $items): array
    {
        if (! self::isConfigured()) {
            throw new RuntimeException('Konfigurasi Midtrans belum lengkap.');
        }

        $grossAmount = (int) round((float) $order->total_amount);

        if ($grossAmount <= 0) {
            throw new RuntimeException('Nominal pesanan harus lebih dari Rp0 untuk transaksi Midtrans.');
        }

        $itemDetails = [];
        $itemsSum = 0;

        foreach ($items as $item) {
            $unitPrice = (int) round((float) $item->unit_price);
            $qty = (int) $item->quantity;

            if ($qty <= 0 || $unitPrice < 0) {
                continue;
            }

            $itemsSum += $unitPrice * $qty;
            $itemDetails[] = [
                'id' => substr((string) ($item->ticket_type_id ?: $item->id), 0, 50),
                'price' => $unitPrice,
                'quantity' => $qty,
                'name' => Str::limit(trim((string) ($item->ticketType?->name ?? 'Tiket Acara')), 50, ''),
            ];
        }

        if ($itemDetails === [] || $itemsSum !== $grossAmount) {
            $itemDetails = [[
                'id' => substr($order->order_reference, 0, 50),
                'price' => $grossAmount,
                'quantity' => 1,
                'name' => Str::limit(trim((string) ($order->event?->title ?? 'Tiket Event Hajirin')), 50, ''),
            ]];
        }

        $remainingSeconds = $order->expires_at
            ? now()->diffInSeconds($order->expires_at, false)
            : 900;
        $expiryMinutes = max(1, min(15, (int) floor($remainingSeconds / 60)));

        $customerDetails = [
            'first_name' => Str::limit(trim((string) ($order->attendee_name ?: 'Pembeli Hajirin')), 100, ''),
            'email' => trim((string) ($order->attendee_email ?: '')),
        ];

        $phone = preg_replace('/[^0-9+]/', '', (string) ($order->attendee_phone ?? ''));
        if ($phone !== '') {
            $customerDetails['phone'] = substr($phone, 0, 19);
        }

        $payload = [
            'transaction_details' => [
                'order_id' => $order->order_reference,
                'gross_amount' => $grossAmount,
            ],
            'item_details' => $itemDetails,
            'customer_details' => $customerDetails,
            'expiry' => [
                'start_time' => now()->timezone(config('app.timezone', 'Asia/Jakarta'))->format('Y-m-d H:i:s O'),
                'unit' => 'minute',
                'duration' => $expiryMinutes,
            ],
            'callbacks' => [
                'finish' => route('orders.pay', $order->order_reference),
            ],
        ];

        $response = Http::withBasicAuth(self::serverKey(), '')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->post(self::snapApiBaseUrl().'/snap/v1/transactions', $payload);

        if (! $response->successful()) {
            Log::warning('Midtrans Snap transaction creation failed.', [
                'order_reference' => $order->order_reference,
                'status' => $response->status(),
                'body' => $response->json() ?? $response->body(),
            ]);

            throw new RuntimeException('Gagal membuat sesi pembayaran Midtrans. Silakan coba muat ulang halaman.');
        }

        $token = trim((string) $response->json('token', ''));
        $redirectUrl = trim((string) $response->json('redirect_url', ''));

        if ($token === '') {
            Log::warning('Midtrans Snap response missing token.', [
                'order_reference' => $order->order_reference,
                'body' => $response->json(),
            ]);

            throw new RuntimeException('Token pembayaran Midtrans tidak tersedia.');
        }

        return [
            'token' => $token,
            'redirect_url' => $redirectUrl !== '' ? $redirectUrl : null,
        ];
    }

    /**
     * Ambil status transaksi terkini dari Midtrans Core API.
     *
     * @return array<string, mixed>|null
     */
    public static function fetchTransactionStatus(string $orderReference): ?array
    {
        if (! self::isConfigured()) {
            return null;
        }

        try {
            $response = Http::withBasicAuth(self::serverKey(), '')
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(10)
                ->get(self::coreApiBaseUrl().'/v2/'.rawurlencode($orderReference).'/status');
        } catch (Throwable $exception) {
            Log::warning('Midtrans status check request failed.', [
                'order_reference' => $orderReference,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json();

        if (! is_array($data)) {
            return null;
        }

        if ((string) ($data['status_code'] ?? '') === '404' || empty($data['transaction_status'])) {
            return null;
        }

        return $data;
    }

    /**
     * Kirim pembatalan best-effort ke Midtrans ketika pesanan PENDING dibatalkan pengguna.
     */
    public static function cancelTransaction(string $orderReference): void
    {
        if (! self::isConfigured()) {
            return;
        }

        try {
            Http::withBasicAuth(self::serverKey(), '')
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(5)
                ->post(self::coreApiBaseUrl().'/v2/'.rawurlencode($orderReference).'/cancel');
        } catch (Throwable $exception) {
            Log::info('Midtrans cancel request skipped after network error.', [
                'order_reference' => $orderReference,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Verifikasi SHA-512 signature_key dari webhook notifikasi Midtrans.
     */
    public static function verifyWebhookSignature(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $receivedSignature
    ): bool {
        $secret = self::signatureKey();

        if ($secret === '' || $receivedSignature === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$secret);

        return hash_equals($expected, strtolower(trim($receivedSignature)));
    }

    /**
     * Klasifikasikan transaction_status & fraud_status Midtrans menjadi status internal ringkas.
     */
    public static function classifyTransactionStatus(string $transactionStatus, ?string $fraudStatus = null): string
    {
        $status = strtolower(trim($transactionStatus));
        $fraud = strtolower(trim((string) $fraudStatus));

        return match ($status) {
            'settlement' => 'paid',
            'capture' => match ($fraud) {
                'deny' => 'cancelled',
                'challenge' => 'pending',
                default => 'paid',
            },
            'pending' => 'pending',
            'expire' => 'expired',
            'cancel', 'deny', 'failure' => 'cancelled',
            default => 'unknown',
        };
    }

    /**
     * Petakan payment_type Midtrans ke ENUM payment_method PostgreSQL pada tabel payments.
     */
    public static function mapPaymentMethod(?string $paymentType): ?string
    {
        if ($paymentType === null || trim($paymentType) === '') {
            return null;
        }

        return match (strtolower(trim($paymentType))) {
            'qris', 'gopay', 'shopeepay', 'dana' => 'QRIS',
            'bank_transfer', 'echannel', 'permata', 'cstore', 'bca_klikpay', 'cimb_clicks', 'bri_epay', 'danamon_online' => 'BANK_TRANSFER',
            'credit_card' => 'CARD',
            default => null,
        };
    }

    /**
     * Label metode pembayaran yang ramah dibaca pengguna untuk invoice dan riwayat pesanan.
     */
    public static function formatPaymentMethodLabel(?string $method, ?string $gatewayPaymentType = null, float $totalAmount = 0.0): string
    {
        $gatewayLabel = self::formatPaymentTypeLabel($gatewayPaymentType);
        if ($gatewayLabel !== null) {
            return $gatewayLabel;
        }

        if ($totalAmount <= 0 && ($method === null || $method === '' || strtoupper($method) === 'FREE')) {
            return 'Gratis';
        }

        return match (strtoupper(trim((string) $method))) {
            'FREE' => 'Gratis',
            'QRIS' => 'QRIS',
            'BANK_TRANSFER' => 'Transfer Virtual Account',
            'CARD' => 'Kartu Debit / Kredit',
            'MOCK' => 'Simulasi Demo',
            default => '-',
        };
    }

    /**
     * Label metode pembayaran Midtrans yang ramah dibaca pengguna.
     */
    public static function formatPaymentTypeLabel(?string $paymentType): ?string
    {
        if ($paymentType === null || trim($paymentType) === '') {
            return null;
        }

        return match (strtolower(trim($paymentType))) {
            'qris' => 'QRIS',
            'gopay' => 'GoPay',
            'shopeepay' => 'ShopeePay',
            'dana' => 'DANA',
            'bank_transfer' => 'Transfer Virtual Account',
            'echannel' => 'Mandiri Bill Payment',
            'permata' => 'Permata Virtual Account',
            'credit_card' => 'Kartu Debit / Kredit',
            'cstore' => 'Gerai Minimarket',
            default => strtoupper(str_replace('_', ' ', $paymentType)),
        };
    }
}
