<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('sugo_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_key', 191); // Keyed as "sugo:{event}:{reference}"
            $table->string('event_type', 64);
            $table->longText('payload');
            $table->string('status', 32)->default('received'); // received, processed, failed, pending_reconciliation
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();

            $table->unique(['event_key'], 'idx_sugo_event_key');
            $table->index(['status', 'created_at'], 'idx_sugo_status_created');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sugo_webhook_events');
    }
};
