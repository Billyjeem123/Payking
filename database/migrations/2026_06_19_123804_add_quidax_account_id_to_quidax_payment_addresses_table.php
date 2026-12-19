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
        Schema::table('quidax_payment_addresses', function (Blueprint $table) {
            $table->unsignedBigInteger('quidax_account_id')
                ->nullable()
                ->after('id');

            $table->index('quidax_account_id');

            $table->foreign('quidax_account_id')
                ->references('id')
                ->on('quidax_accounts')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quidax_payment_addresses', function (Blueprint $table) {
            $table->dropForeign(['quidax_account_id']);
            $table->dropColumn('quidax_account_id');
        });
    }
};
