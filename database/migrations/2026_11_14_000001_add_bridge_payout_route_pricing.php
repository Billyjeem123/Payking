<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bridge_quotes', function (Blueprint $table) {
            $table->string('payment_rail', 64)->nullable()->after('currency');
            $table->decimal('fee', 20, 2)->default(0)->after('payment_rail');
            $table->decimal('total_debit', 20, 2)->default(0)->after('fee');
        });
        Schema::table('bridge_payouts', function (Blueprint $table) {
            $table->string('payment_rail', 64)->nullable()->after('currency');
            $table->decimal('fee', 20, 2)->default(0)->after('payment_rail');
            $table->decimal('total_debit', 20, 2)->default(0)->after('fee');
        });

        DB::table('bridge_quotes')->update(['total_debit' => DB::raw('amount')]);
        DB::table('bridge_payouts')->update(['total_debit' => DB::raw('amount')]);
    }

    public function down(): void
    {
        Schema::table('bridge_payouts', function (Blueprint $table) {
            $table->dropColumn(['payment_rail', 'fee', 'total_debit']);
        });
        Schema::table('bridge_quotes', function (Blueprint $table) {
            $table->dropColumn(['payment_rail', 'fee', 'total_debit']);
        });
    }
};
