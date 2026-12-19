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
        Schema::table('crypto_transactions', function (Blueprint $table) {
            $table->foreignId('quidax_transaction_id')
                ->nullable()
                ->after('user_id')
                ->constrained('quidax_transactions')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('crypto_transactions', function (Blueprint $table) {
            $table->dropForeign(['quidax_transaction_id']);
            $table->dropColumn('quidax_transaction_id');
        });
    }
};
