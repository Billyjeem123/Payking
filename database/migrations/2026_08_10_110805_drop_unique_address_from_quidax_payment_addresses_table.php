<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $indexExists = DB::selectOne("
            SELECT COUNT(*) AS count
            FROM information_schema.statistics
            WHERE table_schema = DATABASE()
              AND table_name = 'quidax_payment_addresses'
              AND index_name = 'quidax_payment_addresses_address_unique'
        ");

        if ($indexExists->count > 0) {
            Schema::table('quidax_payment_addresses', function (Blueprint $table) {
                $table->dropUnique('quidax_payment_addresses_address_unique');
            });
        }
    }

    public function down(): void
    {
        $indexExists = DB::selectOne("
            SELECT COUNT(*) AS count
            FROM information_schema.statistics
            WHERE table_schema = DATABASE()
              AND table_name = 'quidax_payment_addresses'
              AND index_name = 'quidax_payment_addresses_address_unique'
        ");

        if ($indexExists->count === 0) {
            Schema::table('quidax_payment_addresses', function (Blueprint $table) {
                $table->unique(
                    'address',
                    'quidax_payment_addresses_address_unique'
                );
            });
        }
    }
};
