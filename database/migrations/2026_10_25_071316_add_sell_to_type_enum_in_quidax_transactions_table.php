
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE quidax_transactions
            MODIFY COLUMN type ENUM('deposit', 'withdrawal', 'swap', 'sell')
            NOT NULL
        ");
    }

    public function down(): void
    {
        // Prevent rollback from silently losing existing 'sell' records.
        if (DB::table('quidax_transactions')->where('type', 'sell')->exists()) {
            throw new RuntimeException(
                "Cannot remove 'sell' from quidax_transactions.type because sell records exist."
            );
        }

        DB::statement("
            ALTER TABLE quidax_transactions
            MODIFY COLUMN type ENUM('deposit', 'withdrawal', 'swap')
            NOT NULL
        ");
    }
};
