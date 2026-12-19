<?php


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('crypto_to_cash_deposit_address', function (Blueprint $table) {
            $table->id();

            // Link address to your internal user
            $table->unsignedBigInteger('user_id')->nullable();

            // Asset and network metadata
            $table->string('asset', 20)->index(); // e.g., usdt, btc, eth
            $table->string('network', 30)->nullable()->index(); // e.g., trc20, erc20, bep20

            // Blockchain wallet details
            $table->string('address')->index();
            $table->string('destination_tag')->nullable(); // For XRP / XLM memos if applicable

            // Unique tracking key sent to Sogo
            $table->uuid('idempotency_key')->unique();

            // Status tracking
            $table->boolean('is_active')->default(true);
            $table->json('raw_response')->nullable(); // Stores original provider response payload

            $table->timestamps();

            // Compound index for fast lookup during webhook handling
            $table->index(['address', 'asset']);
            $table->index(['user_id', 'asset', 'network']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crypto_to_cash_deposit_address');
    }
};
