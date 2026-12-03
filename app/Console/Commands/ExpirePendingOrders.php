<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Support\Midtrans;
use App\Support\OrderSettlement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpirePendingOrders extends Command
{
    /**
     * @var string
     */
    protected $signature = 'hajirin:expire-pending-orders';

    /**
     * @var string
     */
    protected $description = 'Kedaluwarsakan pesanan PENDING yang melewati batas waktu dan kembalikan kuota tiket';

    public function handle(): int
    {
        $expiredOrderIds = Order::query()
            ->where('status', 'PENDING')
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit(100)
            ->pluck('id');

        $processedCount = 0;

        foreach ($expiredOrderIds as $orderId) {
            $expiredReference = DB::transaction(function () use ($orderId, &$processedCount): ?string {
                $order = Order::query()
                    ->with(['items.ticketType', 'event:id,title'])
                    ->whereKey($orderId)
                    ->lockForUpdate()
                    ->first();

                if (! $order || $order->status !== 'PENDING' || $order->expires_at->isFuture()) {
                    return null;
                }

                OrderSettlement::failLockedOrderAndRestoreQuota($order, 'EXPIRED');
                $processedCount++;

                return $order->order_reference;
            });

            if ($expiredReference !== null) {
                Midtrans::cancelTransaction($expiredReference);
            }
        }

        $this->info("Berhasil mengkedaluwarsakan {$processedCount} pesanan PENDING.");

        return self::SUCCESS;
    }
}
