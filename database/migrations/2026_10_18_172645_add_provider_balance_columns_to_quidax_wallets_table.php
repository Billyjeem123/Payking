<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quidax_wallets', function (Blueprint $table) {
            $table->decimal('provider_reported_balance', 36, 18)
                ->nullable()
                ->default(null)
                ->after('locked_amount');

            $table->timestamp('provider_synced_at')
                ->nullable()
                ->default(null)
                ->after('provider_reported_balance');
        });
    }

    public function down(): void
    {
        Schema::table('quidax_wallets', function (Blueprint $table) {
            $table->dropColumn([
                'provider_synced_at',
                'provider_reported_balance',
            ]);
        });
    }
};
