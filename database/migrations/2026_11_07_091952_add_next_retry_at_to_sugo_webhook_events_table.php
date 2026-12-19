<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sugo_webhook_events', function (Blueprint $table) {
            $table->timestamp('next_retry_at')->nullable()->after('last_attempt_at');
        });
    }

    public function down(): void
    {
        Schema::table('sugo_webhook_events', function (Blueprint $table) {
            $table->dropColumn('next_retry_at');
        });
    }
};
