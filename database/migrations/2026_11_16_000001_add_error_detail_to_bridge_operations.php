<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bridge_operations', function (Blueprint $table) {
            $table->json('error_detail')->nullable()->after('error_code');
        });
    }

    public function down(): void
    {
        Schema::table('bridge_operations', function (Blueprint $table) {
            $table->dropColumn('error_detail');
        });
    }
};
