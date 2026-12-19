<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
        public function up(): void
    {
        Schema::table('crypto_providers', function (Blueprint $table) {
            $table->dropColumn(['name', 'image', 'qr_code', 'symbol', 'network']);

            // Add our programmatic tracking columns
            $table->string('service_id')->nullable()->unique()->after('id');
            $table->decimal('transfer_fee', 5, 2)->default(0.00)->after('rate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
