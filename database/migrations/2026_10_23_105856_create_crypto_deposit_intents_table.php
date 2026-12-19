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
        Schema::create('crypto_deposit_intents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('asset', 20);
            $table->string('network', 30);
            $table->decimal('expected_amount', 24, 8);
            $table->enum('status', ['open', 'completed', 'expired', 'cancelled'])->default('open');
            $table->timestamp('expires_at');
            $table->timestamps();

            // Pass a short custom index name as the 2nd argument (e.g., 'idx_intent_lookup')
            $table->index(['asset', 'network', 'status', 'expected_amount'], 'idx_intent_lookup');
            $table->index(['user_id', 'status'], 'idx_intent_user_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crypto_deposit_intents');
    }
};
