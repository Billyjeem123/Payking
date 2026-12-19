<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("
            ALTER TABLE `transaction_logs`
                MODIFY COLUMN `amount` DECIMAL(24,8) NOT NULL DEFAULT '0.00000000',
                MODIFY COLUMN `charges` DECIMAL(24,8) NOT NULL DEFAULT '0.00000000',
                MODIFY COLUMN `amount_before` DECIMAL(24,8) NOT NULL DEFAULT '0.00000000',
                MODIFY COLUMN `amount_after` DECIMAL(24,8) NOT NULL DEFAULT '0.00000000';
        ");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement("
            ALTER TABLE `transaction_logs`
                MODIFY COLUMN `amount` DECIMAL(15,2) NOT NULL DEFAULT '0.00',
                MODIFY COLUMN `charges` DECIMAL(15,2) NOT NULL DEFAULT '0.00',
                MODIFY COLUMN `amount_before` DECIMAL(15,2) NOT NULL DEFAULT '0.00',
                MODIFY COLUMN `amount_after` DECIMAL(15,2) NOT NULL DEFAULT '0.00';
        ");
    }
};
