<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCheckoutRequest;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\TicketPrice;
use App\Models\TicketType;
use App\Support\AuditLog;
use App\Support\Midtrans;
use App\Support\OrderQuota;
use App\Support\OrderSettlement;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class CheckoutController extends Controller
{
    /**
     * Tampilkan halaman checkout pemesanan tiket.
     */
    public function show(Request $request): Response
    {
        $eventSlug = $request->query('event');
        $ticketTypeId = $request->query('ticket_id');
        $priceId = $request->query('price_id');
        $requestedQty = (int) $request->query('qty', 1);

        // 1. Cari data event yang berstatus PUBLISHED atau ONGOING dari database
        $event = Event::with('category')
            ->where('slug', $eventSlug)
            ->whereIn('status', ['PUBLISHED', 'ONGOING'])
            ->firstOrFail();

        // 2. Ambil semua tipe tiket aktif untuk event ini
        $allTicketTypes = TicketType::where('event_id', $event->id)
            ->where('status', 'ACTIVE')
            ->where('quota', '>', 0)
            ->with(['activePrice'])
            ->get();

        if ($allTicketTypes->isEmpty()) {
            abort(404, 'Maaf, seluruh tiket untuk event ini sudah habis.');
        }

        // Parse query items jika ada pilihan banyak tiket (misal ?items=[{"ticket_id":"...","qty":2}])
        $itemsQuery = $request->query('items');
        $selectedItemsMap = [];
        if (! empty($itemsQuery)) {
            $parsed = is_string($itemsQuery) ? json_decode($itemsQuery, true) : $itemsQuery;
            if (is_array($parsed)) {
                foreach ($parsed as $it) {
                    $tId = $it['ticket_id'] ?? $it['ticket_type_id'] ?? null;
                    $q = (int) ($it['qty'] ?? $it['quantity'] ?? 0);
                    if ($tId && $q > 0) {
                        $selectedItemsMap[$tId] = $q;
                    }
                }
            }
        }

        // Tipe tiket utama (fallback atau dari query ticket_id)
        $primaryTicketType = $ticketTypeId
            ? $allTicketTypes->firstWhere('id', $ticketTypeId) ?? $allTicketTypes->first()
            : $allTicketTypes->first();

        // Jika tidak ada multi items dari query, buat dari ticket_id dan qty
        if (empty($selectedItemsMap)) {
            $maxPerOrder = max(1, (int) ($primaryTicketType->max_per_order ?: 10));
            $maxQty = $primaryTicketType->quota > 0 ? min($primaryTicketType->quota, $maxPerOrder) : 1;
            $selectedItemsMap[$primaryTicketType->id] = max(1, min($requestedQty, $maxQty));
        }

        // Format daftar tiket yang tersedia untuk event ini beserta kuantitas terpilih
        $ticketTypesList = $allTicketTypes->map(function ($tt) use ($selectedItemsMap, $priceId) {
            $ticketPrice = ($priceId && $tt->activePrice?->id === $priceId)
                ? $tt->activePrice
                : $tt->activePrice;

            $unitPrice = (float) ($ticketPrice?->price ?? 0);
            $qty = $selectedItemsMap[$tt->id] ?? 0;
            $maxPerOrder = max(1, (int) ($tt->max_per_order ?: 10));
            $maxQty = min((int) $tt->quota, $maxPerOrder);

            return [
                'id' => $tt->id,
                'price_id' => $ticketPrice?->id,
                'name' => $tt->name,
                'description' => $tt->description,
                'quota' => (int) $tt->quota,
                'max_qty' => $maxQty,
                'unit_price' => $unitPrice,
                'formatted_unit_price' => $unitPrice > 0 ? 'Rp'.number_format($unitPrice, 0, ',', '.') : 'Gratis',
                'selected_quantity' => $qty,
            ];
        });

        // Hitung total harga dan total kuantitas dari semua tiket terpilih
        $totalAmount = 0;
        $totalQuantity = 0;
        foreach ($ticketTypesList as $tItem) {
            if ($tItem['selected_quantity'] > 0) {
                $totalAmount += $tItem['unit_price'] * $tItem['selected_quantity'];
                $totalQuantity += $tItem['selected_quantity'];
            }
        }

        // Untuk backward compatibility dengan prop 'ticket'
        $primaryPrice = $primaryTicketType->activePrice;
        $primaryUnitPrice = (float) ($primaryPrice?->price ?? 0);
        $primaryQty = $selectedItemsMap[$primaryTicketType->id] ?? 1;

        $startDate = Carbon::parse($event->starts_at)->timezone(config('app.timezone'))->locale('id');
        $endDate = Carbon::parse($event->ends_at)->timezone(config('app.timezone'))->locale('id');

        return Inertia::render('Event/Checkout', [
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'slug' => $event->slug,
                'category' => $event->category?->name ?? 'Acara',
                'date' => $startDate->translatedFormat('l, d F Y'),
                'time' => $startDate->format('H:i').' - '.$endDate->format('H:i').' WIB',
                'location' => $event->venue_name ?: ($event->event_type === 'ONLINE' ? 'Online Event' : 'Lokasi Diumumkan'),
                'address' => $event->address ?: '',
                'image' => $event->banner_path ?: '/images/events/tech_hero.webp',
                'event_type' => $event->event_type,
            ],
            // Backward compatibility untuk tes dan single selection
            'ticket' => [
                'id' => $primaryTicketType->id,
                'price_id' => $primaryPrice?->id,
                'name' => $primaryTicketType->name,
                'description' => $primaryTicketType->description,
                'quota' => (int) $primaryTicketType->quota,
                'unit_price' => $primaryUnitPrice,
                'formatted_unit_price' => $primaryUnitPrice > 0 ? 'Rp'.number_format($primaryUnitPrice, 0, ',', '.') : 'Gratis',
            ],
            'ticketTypes' => $ticketTypesList,
            'initialQuantity' => $totalQuantity > 0 ? $totalQuantity : $primaryQty,
            'total_amount' => $totalAmount,
            'formatted_total_amount' => $totalAmount > 0 ? 'Rp'.number_format($totalAmount, 0, ',', '.') : 'Gratis',
            'idempotencyKey' => (string) Str::uuid(),
            'orderSuccess' => session('order_success'),
            'midtransEnabled' => Midtrans::isConfigured(),
        ]);
    }

    /**
     * Proses transaksi pemesanan tiket dengan idempotency key dan alur pembayaran simulasi 15 menit.
     */
    public function store(StoreCheckoutRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'email_verification' => 'Silakan verifikasi alamat email akun Anda dengan kode OTP 6 digit terlebih dahulu sebelum melanjutkan pembayaran tiket.',
            ]);
        }

        $idempotencyKey = ! empty($validated['idempotency_key'])
            ? trim((string) $validated['idempotency_key'])
            : null;

        // 1. Cek idempotency key sebelum memulai transaksi baru
        if ($idempotencyKey !== null) {
            $existingOrder = Order::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existingOrder) {
                return $this->redirectForExistingOrder($existingOrder);
            }
        }

        // Normalisasi items (apakah kirim multi-ticket 'items' atau single ticket 'ticket_type_id')
        $itemsToProcess = [];
        if (! empty($validated['items']) && is_array($validated['items'])) {
            $itemsToProcess = $validated['items'];
        } else {
            $itemsToProcess = [
                [
                    'ticket_type_id' => $validated['ticket_type_id'],
                    'ticket_price_id' => $validated['ticket_price_id'] ?? null,
                    'quantity' => (int) $validated['quantity'],
                ],
            ];
        }

        try {
            $result = DB::transaction(function () use ($user, $validated, $itemsToProcess, $idempotencyKey): array {
                if ($idempotencyKey !== null) {
                    $existing = Order::query()
                        ->where('user_id', $user->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        return [
                            'reused' => true,
                            'order' => $existing,
                        ];
                    }
                }

                $event = Event::where('id', $validated['event_id'])
                    ->whereIn('status', ['PUBLISHED', 'ONGOING'])
                    ->where('ends_at', '>', now())
                    ->firstOrFail();

                $totalAmount = 0;
                $totalQuantity = 0;
                $processedItems = [];

                // Urutkan item berdasarkan ticket_type_id sebelum lockForUpdate untuk mencegah deadlock
                usort(
                    $itemsToProcess,
                    fn (array $a, array $b): int => strcmp((string) ($a['ticket_type_id'] ?? ''), (string) ($b['ticket_type_id'] ?? ''))
                );

                // Kunci dan validasi kuota setiap jenis tiket
                foreach ($itemsToProcess as $item) {
                    $qty = (int) ($item['quantity'] ?? 0);
                    if ($qty <= 0) {
                        continue;
                    }

                    $ticketType = TicketType::where('id', $item['ticket_type_id'])
                        ->where('event_id', $event->id)
                        ->where('status', 'ACTIVE')
                        ->where(fn ($query) => $query->whereNull('sale_start')->orWhere('sale_start', '<=', now()))
                        ->where(fn ($query) => $query->whereNull('sale_end')->orWhere('sale_end', '>=', now()))
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($ticketType->max_per_order > 0 && $qty > (int) $ticketType->max_per_order) {
                        throw ValidationException::withMessages([
                            'quantity' => "Maksimal pembelian tiket '{$ticketType->name}' adalah {$ticketType->max_per_order} tiket per transaksi.",
                        ]);
                    }

                    if ($ticketType->quota < $qty) {
                        throw ValidationException::withMessages([
                            'quantity' => "Maaf, sisa kuota tiket '{$ticketType->name}' tidak mencukupi (tersisa {$ticketType->quota}).",
                        ]);
                    }

                    $ticketPriceQuery = TicketPrice::where('ticket_type_id', $ticketType->id)
                        ->where('status', 'ACTIVE')
                        ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
                        ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()));

                    $ticketPrice = ! empty($item['ticket_price_id'])
                        ? $ticketPriceQuery->where('id', $item['ticket_price_id'])->firstOrFail()
                        : $ticketPriceQuery->orderBy('price', 'asc')->first();

                    if (! $ticketPrice) {
                        throw ValidationException::withMessages([
                            'quantity' => "Harga aktif untuk tiket '{$ticketType->name}' saat ini tidak tersedia.",
                        ]);
                    }

                    $unitPrice = (float) $ticketPrice->price;
                    $subtotal = $unitPrice * $qty;

                    // Tahan kuota segera untuk mencegah overselling selama jendela 15 menit
                    $ticketType->decrement('quota', $qty);

                    $totalAmount += $subtotal;
                    $totalQuantity += $qty;

                    $processedItems[] = [
                        'ticket_type' => $ticketType,
                        'ticket_price' => $ticketPrice,
                        'unit_price' => $unitPrice,
                        'quantity' => $qty,
                        'subtotal' => $subtotal,
                    ];
                }

                if (empty($processedItems)) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Pilih minimal satu tiket untuk melanjutkan pemesanan.',
                    ]);
                }

                $isFree = $totalAmount <= 0;
                $orderReference = 'HJR-'.date('Ymd').'-'.strtoupper(Str::random(6));
                $attendeePhone = $validated['attendee_phone'] ?? $user->phone;

                $order = Order::create([
                    'user_id' => $user->id,
                    'event_id' => $event->id,
                    'order_reference' => $orderReference,
                    'idempotency_key' => $idempotencyKey,
                    'status' => $isFree ? 'PAID' : 'PENDING',
                    'total_amount' => $totalAmount,
                    'attendee_name' => $validated['attendee_name'],
                    'attendee_email' => $validated['attendee_email'],
                    'attendee_phone' => $attendeePhone,
                    'expires_at' => now()->addMinutes(15),
                    'paid_at' => $isFree ? now() : null,
                ]);

                $createdOrderItems = [];
                foreach ($processedItems as $pItem) {
                    $orderItem = OrderItem::create([
                        'order_id' => $order->id,
                        'ticket_type_id' => $pItem['ticket_type']->id,
                        'ticket_price_id' => $pItem['ticket_price']?->id,
                        'quantity' => $pItem['quantity'],
                        'unit_price' => $pItem['unit_price'],
                    ]);
                    $orderItem->setRelation('ticketType', $pItem['ticket_type']);
                    $createdOrderItems[] = $orderItem;
                }

                $paymentMethod = $isFree
                    ? 'FREE'
                    : match ($validated['payment_method'] ?? 'qris') {
                        'qris' => 'QRIS',
                        'transfer' => 'BANK_TRANSFER',
                        'card' => 'CARD',
                        default => 'MOCK',
                    };

                Payment::create([
                    'order_id' => $order->id,
                    'payment_reference' => 'PAY-'.date('Ymd').'-'.strtoupper(Str::random(8)),
                    'method' => $paymentMethod,
                    'status' => $isFree ? 'SUCCESS' : 'PENDING',
                    'amount' => $totalAmount,
                    'paid_at' => $isFree ? now() : null,
                ]);

                if ($isFree) {
                    $orderSuccess = OrderSettlement::issueTicketsAndNotify(
                        $order,
                        $event,
                        $user,
                        $createdOrderItems,
                        $paymentMethod
                    );

                    return [
                        'reused' => false,
                        'is_free' => true,
                        'order' => $order,
                        'order_success' => $orderSuccess,
                    ];
                }

                return [
                    'reused' => false,
                    'is_free' => false,
                    'order' => $order,
                ];
            });
        } catch (UniqueConstraintViolationException) {
            if ($idempotencyKey !== null) {
                $existingOrder = Order::query()
                    ->where('user_id', $user->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingOrder) {
                    return $this->redirectForExistingOrder($existingOrder);
                }
            }

            throw ValidationException::withMessages([
                'checkout' => 'Permintaan transaksi ganda terdeteksi. Silakan cek riwayat pesanan Anda.',
            ]);
        }

        if ($result['reused']) {
            return $this->redirectForExistingOrder($result['order']);
        }

        if (! empty($result['is_free'])) {
            return back()->with('order_success', $result['order_success']);
        }

        return redirect()
            ->route('orders.pay', $result['order']->order_reference)
            ->with('success', 'Pesanan berhasil dibuat! Selesaikan pembayaran dalam 15 menit sebelum batas waktu habis.');
    }

    /**
     * Tampilkan halaman instruksi pembayaran simulasi dengan countdown 15 menit.
     */
    public function pay(Request $request, string $orderReference): Response|RedirectResponse
    {
        $user = $request->user();

        $order = Order::query()
            ->with(['event', 'items.ticketType', 'payment'])
            ->where('order_reference', $orderReference)
            ->where('user_id', $user->id)
            ->first();

        if (! $order) {
            return redirect()->route('dashboard')->with('error', 'Pesanan tidak ditemukan.');
        }

        // Lazy-expiration: jika sudah melewati batas 15 menit, kedaluwarsakan & kembalikan kuota seketika
        if ($order->status === 'PENDING' && $order->expires_at && $order->expires_at->isPast()) {
            $this->expireOrderAndRestoreQuota($order->id);
            $order->refresh();
            $order->load(['event', 'items.ticketType', 'payment']);
        }

        if ($order->status === 'PAID') {
            return redirect()
                ->route('my-tickets.show', $order->order_reference)
                ->with('success', 'Pesanan ini sudah lunas. E-tiket Anda siap digunakan.')
                ->with('payment_completed', true);
        }

        $event = $order->event;
        $payment = $order->payment;
        $method = $payment?->method ?? 'QRIS';
        $totalAmount = (float) $order->total_amount;
        $midtransEnabled = Midtrans::isConfigured();
        $midtransError = null;

        // Buat Snap Token Midtrans secara lazy di luar DB lock dan simpan agar refresh halaman tidak membuat token ganda
        if ($order->status === 'PENDING' && $midtransEnabled && $totalAmount > 0) {
            if (! $payment) {
                $payment = Payment::create([
                    'order_id' => $order->id,
                    'payment_reference' => 'PAY-'.date('Ymd').'-'.strtoupper(Str::random(8)),
                    'method' => $method,
                    'status' => 'PENDING',
                    'amount' => $totalAmount,
                ]);
            }

            if (empty($payment->snap_token)) {
                try {
                    $snap = Midtrans::createSnapTransaction($order, $order->items->all());
                    $payment->forceFill([
                        'snap_token' => $snap['token'],
                        'snap_redirect_url' => $snap['redirect_url'],
                    ])->save();
                } catch (RuntimeException $exception) {
                    $midtransError = $exception->getMessage();
                }
            }
        }

        // Data simulasi pembayaran realistis sesuai metode pilihan (fallback ketika Midtrans belum diaktifkan)
        $numericHash = sprintf('%010u', crc32($order->order_reference.($payment?->payment_reference ?? '')));
        $vaNumber = '8808'.substr($numericHash, 0, 10).substr(sprintf('%04u', abs(crc32($order->id)) % 10000), 0, 2);
        $qrisPayload = sprintf(
            '00020126220010ID.HAJIRIN0108%s5303360540%d5802ID5907HAJIRIN62%02d%s',
            strtoupper(substr(md5($order->order_reference), 0, 8)),
            (int) round($totalAmount),
            strlen($order->order_reference),
            $order->order_reference
        );

        $startCarbon = Carbon::parse($event->starts_at)->timezone(config('app.timezone'))->locale('id');
        $expiresAt = $order->expires_at
            ? $order->expires_at->copy()->timezone(config('app.timezone'))
            : now()->addMinutes(15);

        return Inertia::render('Order/Pay', [
            'order' => [
                'id' => $order->id,
                'orderReference' => $order->order_reference,
                'status' => $order->status,
                'totalAmount' => $totalAmount,
                'formattedTotalAmount' => $totalAmount > 0 ? 'Rp'.number_format($totalAmount, 0, ',', '.') : 'Gratis',
                'attendeeName' => $order->attendee_name ?: $user->name,
                'attendeeEmail' => $order->attendee_email ?: $user->email,
                'attendeePhone' => $order->attendee_phone ?: ($user->phone ?: '-'),
                'expiresAtIso' => $expiresAt->toIso8601String(),
                'expiresAtFormatted' => $expiresAt->copy()->locale('id')->translatedFormat('d M Y, H:i').' WIB',
                'createdAtFormatted' => Carbon::parse($order->created_at)->timezone(config('app.timezone'))->locale('id')->translatedFormat('d M Y, H:i').' WIB',
            ],
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'slug' => $event->slug,
                'dateFormatted' => $startCarbon->translatedFormat('l, d F Y • H:i').' WIB',
                'location' => $event->venue_name ?: ($event->event_type === 'ONLINE' ? 'Online Event' : 'Lokasi Diumumkan'),
                'banner' => $event->banner_path ?: '/images/events/tech_hero.webp',
            ],
            'items' => $order->items->map(function (OrderItem $item): array {
                $unitPrice = (float) $item->unit_price;
                $subtotal = (float) ($item->subtotal ?? ($unitPrice * $item->quantity));

                return [
                    'id' => $item->id,
                    'ticketName' => $item->ticketType?->name ?? 'Tiket Acara',
                    'quantity' => (int) $item->quantity,
                    'formattedUnitPrice' => $unitPrice > 0 ? 'Rp'.number_format($unitPrice, 0, ',', '.') : 'Gratis',
                    'formattedSubtotal' => $subtotal > 0 ? 'Rp'.number_format($subtotal, 0, ',', '.') : 'Gratis',
                ];
            })->values(),
            'payment' => [
                'method' => $method,
                'status' => $payment?->status ?? 'PENDING',
                'paymentReference' => $payment?->payment_reference ?? '-',
                'qrisPayload' => $qrisPayload,
                'merchantName' => 'HAJIRIN OFFICIAL',
                'vaNumber' => $vaNumber,
                'vaBanks' => ['BCA Virtual Account', 'Mandiri Virtual Account', 'BRI Virtual Account', 'BNI Virtual Account'],
                'cardAuthRef' => '3DS-'.strtoupper(substr(md5($order->order_reference), 0, 8)),
                'gatewayPaymentTypeLabel' => Midtrans::formatPaymentTypeLabel($payment?->gateway_payment_type),
                'gatewayStatus' => $payment?->gateway_status,
            ],
            'midtrans' => [
                'enabled' => $midtransEnabled,
                'isProduction' => Midtrans::isProduction(),
                'clientKey' => $midtransEnabled ? Midtrans::clientKey() : null,
                'snapScriptUrl' => $midtransEnabled ? Midtrans::snapScriptUrl() : null,
                'snapToken' => $midtransEnabled ? $payment?->snap_token : null,
                'redirectUrl' => $midtransEnabled ? $payment?->snap_redirect_url : null,
                'error' => $midtransError,
            ],
            'serverNowIso' => now()->timezone(config('app.timezone'))->toIso8601String(),
        ]);
    }

    /**
     * Sinkronisasi status transaksi terbaru dari Midtrans Status API (fallback jika webhook tertunda atau lokal).
     */
    public function syncPayment(Request $request, string $orderReference): RedirectResponse
    {
        $user = $request->user();

        $order = Order::query()
            ->where('order_reference', $orderReference)
            ->where('user_id', $user->id)
            ->first();

        if (! $order) {
            return redirect()->route('dashboard')->with('error', 'Pesanan tidak ditemukan.');
        }

        if ($order->status === 'PAID') {
            return redirect()
                ->route('my-tickets.show', $orderReference)
                ->with('success', 'Pembayaran pesanan ini sudah lunas. E-tiket Anda siap digunakan.')
                ->with('payment_completed', true);
        }

        if ($order->status !== 'PENDING') {
            return redirect()
                ->route('orders.show', $orderReference)
                ->with('error', 'Pesanan ini sudah tidak berada dalam status menunggu pembayaran.');
        }

        if (! Midtrans::isConfigured()) {
            return redirect()
                ->route('orders.pay', $orderReference)
                ->with('error', 'Payment gateway Midtrans belum aktif pada konfigurasi server.');
        }

        $gatewayStatus = Midtrans::fetchTransactionStatus($orderReference);

        if ($gatewayStatus === null) {
            return redirect()
                ->route('orders.pay', $orderReference)
                ->with('error', 'Status pembayaran belum tercatat di Midtrans. Silakan selesaikan pembayaran melalui tombol Bayar Sekarang.');
        }

        $transactionStatus = (string) ($gatewayStatus['transaction_status'] ?? '');
        $fraudStatus = isset($gatewayStatus['fraud_status']) ? (string) $gatewayStatus['fraud_status'] : null;
        $classification = Midtrans::classifyTransactionStatus($transactionStatus, $fraudStatus);
        $gatewayData = [
            'transaction_id' => isset($gatewayStatus['transaction_id']) ? (string) $gatewayStatus['transaction_id'] : null,
            'payment_type' => isset($gatewayStatus['payment_type']) ? (string) $gatewayStatus['payment_type'] : null,
            'transaction_status' => $transactionStatus,
        ];
        $grossAmount = (float) ($gatewayStatus['gross_amount'] ?? 0);

        $outcome = DB::transaction(function () use ($user, $orderReference, $classification, $gatewayData, $grossAmount, $request): string {
            $lockedOrder = Order::query()
                ->with(['event', 'user', 'items.ticketType', 'payment'])
                ->where('order_reference', $orderReference)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder) {
                return 'not_found';
            }

            if ($lockedOrder->status === 'PAID') {
                return 'paid';
            }

            if ($lockedOrder->status !== 'PENDING') {
                return 'invalid_status';
            }

            if ($classification === 'paid') {
                if (abs((float) $lockedOrder->total_amount - $grossAmount) >= 1.0) {
                    return 'amount_mismatch';
                }

                $mappedMethod = Midtrans::mapPaymentMethod($gatewayData['payment_type']);
                OrderSettlement::markLockedOrderPaid($lockedOrder, $mappedMethod, $gatewayData);

                AuditLog::record(
                    action: 'payment.midtrans_synced',
                    actorId: $user->id,
                    subjectType: 'order',
                    subjectId: $lockedOrder->id,
                    metadata: [
                        'order_reference' => $lockedOrder->order_reference,
                        'transaction_id' => $gatewayData['transaction_id'],
                        'payment_type' => $gatewayData['payment_type'],
                    ],
                    ipAddress: $request->ip(),
                );

                return 'paid';
            }

            if ($classification === 'expired' || $classification === 'cancelled') {
                $targetStatus = $classification === 'expired' ? 'EXPIRED' : 'CANCELLED';
                OrderSettlement::failLockedOrderAndRestoreQuota($lockedOrder, $targetStatus, $gatewayData);

                return strtolower($targetStatus);
            }

            if ($lockedOrder->payment) {
                $mappedMethod = Midtrans::mapPaymentMethod($gatewayData['payment_type']);
                $updates = [
                    'gateway_transaction_id' => $gatewayData['transaction_id'] ?: $lockedOrder->payment->gateway_transaction_id,
                    'gateway_payment_type' => $gatewayData['payment_type'] ?: $lockedOrder->payment->gateway_payment_type,
                    'gateway_status' => $gatewayData['transaction_status'],
                ];

                if ($mappedMethod !== null) {
                    $updates['method'] = $mappedMethod;
                }

                $lockedOrder->payment->forceFill($updates)->save();
            }

            return 'pending';
        });

        return match ($outcome) {
            'paid' => redirect()
                ->route('my-tickets.show', $orderReference)
                ->with('success', 'Pembayaran berhasil diverifikasi via Midtrans! E-tiket resmi Anda kini telah aktif.')
                ->with('payment_completed', true),
            'expired' => redirect()
                ->route('orders.pay', $orderReference)
                ->with('error', 'Transaksi di Midtrans telah kedaluwarsa. Kuota tiket telah dikembalikan.'),
            'cancelled' => redirect()
                ->route('orders.pay', $orderReference)
                ->with('error', 'Pembayaran dibatalkan atau ditolak oleh Midtrans. Kuota tiket telah dikembalikan.'),
            'amount_mismatch' => redirect()
                ->route('orders.pay', $orderReference)
                ->with('error', 'Nominal pembayaran tidak cocok dengan tagihan pesanan. Hubungi penyelenggara atau admin.'),
            'invalid_status' => redirect()
                ->route('orders.show', $orderReference)
                ->with('error', 'Pesanan ini sudah tidak dapat diperbarui.'),
            default => redirect()
                ->route('orders.pay', $orderReference)
                ->with('success', 'Status terbaru: pembayaran masih menunggu penyelesaian di Midtrans. Selesaikan transfer lalu cek kembali.'),
        };
    }

    /**
     * Konfirmasi simulasi pembayaran demo -> ubah status PAID, terbitkan tiket, dan kirim email.
     */
    public function confirmPayment(Request $request, string $orderReference): RedirectResponse
    {
        if (Midtrans::isConfigured()) {
            return redirect()
                ->route('orders.pay', $orderReference)
                ->with('error', 'Konfirmasi manual tidak tersedia saat payment gateway Midtrans aktif. Selesaikan pembayaran melalui Midtrans.');
        }

        $user = $request->user();

        $outcome = DB::transaction(function () use ($user, $orderReference): array {
            $order = Order::query()
                ->with(['event', 'user', 'items.ticketType', 'payment'])
                ->where('order_reference', $orderReference)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return ['state' => 'not_found'];
            }

            // Idempoten: jika sudah lunas, langsung arahkan ke e-tiket tanpa menerbitkan tiket ganda
            if ($order->status === 'PAID') {
                return ['state' => 'already_paid', 'order' => $order];
            }

            if ($order->status !== 'PENDING') {
                return ['state' => 'invalid_status', 'order' => $order];
            }

            if ($order->expires_at && $order->expires_at->isPast()) {
                OrderSettlement::failLockedOrderAndRestoreQuota($order, 'EXPIRED');

                return ['state' => 'expired', 'order' => $order];
            }

            OrderSettlement::markLockedOrderPaid($order);

            return ['state' => 'confirmed', 'order' => $order];
        });

        return match ($outcome['state']) {
            'not_found' => redirect()->route('dashboard')->with('error', 'Pesanan tidak ditemukan.'),
            'already_paid' => redirect()
                ->route('my-tickets.show', $orderReference)
                ->with('success', 'Pembayaran pesanan ini sudah terkonfirmasi sebelumnya.'),
            'expired' => redirect()
                ->route('orders.pay', $orderReference)
                ->with('error', 'Batas waktu pembayaran 15 menit telah habis. Kuota tiket telah dikembalikan.'),
            'invalid_status' => redirect()
                ->route('orders.show', $orderReference)
                ->with('error', 'Pesanan ini sudah tidak dapat dibayar.'),
            default => redirect()
                ->route('my-tickets.show', $orderReference)
                ->with('success', 'Pembayaran berhasil dikonfirmasi! E-tiket resmi Anda kini telah aktif.')
                ->with('payment_completed', true),
        };
    }

    /**
     * Batalkan pesanan PENDING oleh pengguna dan kembalikan kuota tiket seketika.
     */
    public function cancelPending(Request $request, string $orderReference): RedirectResponse
    {
        $user = $request->user();

        $cancelled = DB::transaction(function () use ($user, $orderReference): string {
            $order = Order::query()
                ->with(['items.ticketType'])
                ->where('order_reference', $orderReference)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if (! $order) {
                return 'not_found';
            }

            if ($order->status !== 'PENDING') {
                return 'not_pending';
            }

            $order->forceFill(['status' => 'CANCELLED'])->save();

            DB::table('payments')
                ->where('order_id', $order->id)
                ->where('status', 'PENDING')
                ->update([
                    'status' => 'FAILED',
                    'updated_at' => now(),
                ]);

            OrderQuota::restoreForOrder($order);

            return 'cancelled';
        });

        if ($cancelled === 'not_found') {
            return redirect()->route('dashboard')->with('error', 'Pesanan tidak ditemukan.');
        }

        if ($cancelled === 'not_pending') {
            return redirect()
                ->route('orders.show', $orderReference)
                ->with('error', 'Hanya pesanan yang masih menunggu pembayaran yang dapat dibatalkan.');
        }

        Midtrans::cancelTransaction($orderReference);

        return redirect()
            ->route('orders.show', $orderReference)
            ->with('success', 'Pesanan berhasil dibatalkan dan kuota tiket telah dikembalikan.');
    }

    /**
     * Arahkan ulang dengan aman ketika idempotency key cocok dengan order yang sudah ada.
     */
    private function redirectForExistingOrder(Order $order): RedirectResponse
    {
        if ($order->status === 'PENDING') {
            return redirect()->route('orders.pay', $order->order_reference);
        }

        if ($order->status === 'PAID') {
            return redirect()->route('my-tickets.show', $order->order_reference);
        }

        return redirect()->route('orders.show', $order->order_reference);
    }

    /**
     * Kedaluwarsakan pesanan PENDING dan kembalikan kuota tiket dalam transaksi terkunci.
     */
    private function expireOrderAndRestoreQuota(string $orderId): void
    {
        DB::transaction(function () use ($orderId): void {
            $lockedOrder = Order::query()
                ->with(['items.ticketType', 'event:id,title'])
                ->whereKey($orderId)
                ->lockForUpdate()
                ->first();

            if (! $lockedOrder || $lockedOrder->status !== 'PENDING' || ! $lockedOrder->expires_at?->isPast()) {
                return;
            }

            OrderSettlement::failLockedOrderAndRestoreQuota($lockedOrder, 'EXPIRED');
        });
    }
}
