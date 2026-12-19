<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quidax_wallets', function (Blueprint $table) {
            if (!Schema::hasColumn('quidax_wallets', 'unswept_platform_fees')) {
                $table->decimal('unswept_platform_fees', 20, 8)->default(0)->after('locked_amount');
            }
            if (!Schema::hasColumn('quidax_wallets', 'last_fee_swept_at')) {
                $table->timestamp('last_fee_swept_at')->nullable()->after('unswept_platform_fees');
            }
        });
    }

    public function down(): void
    {
        Schema::table('quidax_wallets', function (Blueprint $table) {
            if (Schema::hasColumn('quidax_wallets', 'last_fee_swept_at')) {
                $table->dropColumn('last_fee_swept_at');
            }
            if (Schema::hasColumn('quidax_wallets', 'unswept_platform_fees')) {
                $table->dropColumn('unswept_platform_fees');
            }
        });
    }
};
