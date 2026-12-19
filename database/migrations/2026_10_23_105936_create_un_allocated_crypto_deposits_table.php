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
        Schema::create('unallocated_crypto_deposits', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();       // evt_p5bLkUNUYH0vdMy7vbQ3
            $table->string('deposit_tx_hash')->nullable()->index(); // On-chain hash
            $table->string('asset', 20);
            $table->string('network', 30);
            $table->decimal('crypto_amount', 24, 8);
            $table->decimal('ngn_amount', 18, 2);
            $table->string('reason');                   // e.g. 'NO_MATCHING_INTENT', 'MULTIPLE_MATCHES', 'EXPIRED'
            $table->json('raw_payload');
            $table->enum('status', ['pending_review', 'manually_resolved'])->default('pending_review');
            $table->foreignId('resolved_by_user_id')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('un_allocated_crypto_deposits');
    }
};
