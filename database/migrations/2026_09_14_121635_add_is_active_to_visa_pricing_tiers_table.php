<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('visa_pricing_tiers', 'is_active')) {
            Schema::table('visa_pricing_tiers', function (Blueprint $table) {
                $table->boolean('is_active')
                    ->default(true)
                    ->after('processing_time');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('visa_pricing_tiers', 'is_active')) {
            Schema::table('visa_pricing_tiers', function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};
