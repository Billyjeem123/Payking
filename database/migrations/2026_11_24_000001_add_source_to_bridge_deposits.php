<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Deposits can now also be crypto sent straight to a customer's Bridge wallet. For those,
        // virtual_account_id holds the receiving wallet's bridge_accounts id and `asset` the stablecoin.
        Schema::table('bridge_deposits', function (Blueprint $table) {
            $table->string('source', 32)->default('virtual_account')->after('virtual_account_id');
            $table->string('asset', 16)->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        Schema::table('bridge_deposits', function (Blueprint $table) {
            $table->dropColumn(['source', 'asset']);
        });
    }
};
