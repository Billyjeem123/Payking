<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Deleted beneficiaries are kept (quotes reference them) but hidden and unusable.
        Schema::table('bridge_accounts', function (Blueprint $table) {
            $table->timestamp('deleted_at')->nullable()->after('synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('bridge_accounts', function (Blueprint $table) {
            $table->dropColumn('deleted_at');
        });
    }
};
