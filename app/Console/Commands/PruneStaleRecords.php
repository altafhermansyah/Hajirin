<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneStaleRecords extends Command
{
    /**
     * @var string
     */
    protected $signature = 'hajirin:prune-stale-records {--notification-days=90 : Retensi notifikasi yang sudah dibaca (dalam hari)}';

    /**
     * @var string
     */
    protected $description = 'Bersihkan OTP kedaluwarsa, token reset sandi usang, undangan transfer kedaluwarsa, dan notifikasi lama yang sudah dibaca';

    public function handle(): int
    {
        $now = now();
        $notificationDays = max(7, (int) $this->option('notification-days'));

        $deletedOtps = DB::table('email_verification_codes')
            ->where('expires_at', '<', $now)
            ->delete();

        $expiredTransfers = DB::table('ticket_transfers')
            ->where('status', 'PENDING')
            ->where('expires_at', '<=', $now)
            ->update([
                'status' => 'EXPIRED',
                'updated_at' => $now,
            ]);

        $deletedResetTokens = DB::table('password_reset_tokens')
            ->where('created_at', '<', $now->copy()->subDay())
            ->delete();

        $deletedNotifications = DB::table('notifications')
            ->whereNotNull('read_at')
            ->where('read_at', '<', $now->copy()->subDays($notificationDays))
            ->delete();

        $this->info(
            "Pembersihan rutin selesai: {$deletedOtps} OTP, {$expiredTransfers} transfer kedaluwarsa, {$deletedResetTokens} token reset, {$deletedNotifications} notifikasi lama."
        );

        return self::SUCCESS;
    }
}
