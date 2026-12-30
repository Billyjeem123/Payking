
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('safe_haven_transactions', function (Blueprint $table) {
            $table->string('safe_haven_transaction_id')
                ->nullable()
                ->change();
        });
    }

    public function down(): void
    {
        Schema::table('safe_haven_transactions', function (Blueprint $table) {
            $table->string('safe_haven_transaction_id')
                ->nullable(false)
                ->change();
        });
    }
};
