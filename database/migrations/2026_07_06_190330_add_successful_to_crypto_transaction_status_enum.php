<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("
            ALTER TABLE crypto_transactions
            MODIFY COLUMN status ENUM(
                'pending',
                'processing',
                'successful',
                'failed',
                'cancelled'
            ) NOT NULL DEFAULT 'pending'
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("
            ALTER TABLE crypto_transactions
            MODIFY COLUMN status ENUM(
                'pending',
                'processing',
                'failed',
                'cancelled'
            ) NOT NULL DEFAULT 'pending'
        ");
    }
};
