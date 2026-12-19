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
        Schema::table('quidax_wallets', function (Blueprint $table) {
            $table->decimal('locked_amount', 36, 18)->after('amount')->default(0.00000000); // High precision for crypto values
            $table->string('status')->default('active')->after('amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quidax_wallets', function (Blueprint $table) {
            //
        });
    }
};
