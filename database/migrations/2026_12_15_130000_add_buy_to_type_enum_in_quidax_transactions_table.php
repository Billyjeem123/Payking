<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("
                ALTER TABLE quidax_transactions
                MODIFY COLUMN type ENUM('deposit', 'withdrawal', 'swap', 'sell', 'buy') NULL
            ");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            if (DB::table('quidax_transactions')->where('type', 'buy')->exists()) {
                throw new \RuntimeException(
                    "Cannot remove 'buy' from quidax_transactions.type because buy records exist."
                );
            }

            DB::statement("
                ALTER TABLE quidax_transactions
                MODIFY COLUMN type ENUM('deposit', 'withdrawal', 'swap', 'sell') NULL
            ");
        }
    }
};
