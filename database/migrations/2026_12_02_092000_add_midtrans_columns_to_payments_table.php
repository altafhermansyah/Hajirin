<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('snap_token', 255)->nullable();
            $table->text('snap_redirect_url')->nullable();
            $table->string('gateway_transaction_id', 100)->nullable()->index();
            $table->string('gateway_payment_type', 60)->nullable();
            $table->string('gateway_status', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex(['gateway_transaction_id']);
            $table->dropColumn([
                'snap_token',
                'snap_redirect_url',
                'gateway_transaction_id',
                'gateway_payment_type',
                'gateway_status',
            ]);
        });
    }
};
