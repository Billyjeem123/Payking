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
        Schema::create('quidax_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_log_id')->constrained('transaction_logs')->onDelete('cascade');
            $table->string('reference')->unique()->index(); # Internal system txRef string
            $table->string('quidax_transaction_id')->nullable()->index(); # Maps to data.id from Quidax payload
            $table->enum('type', ['deposit', 'withdrawal', 'swap']); # Tracks transaction direction
            $table->decimal('amount', 36, 18);
            $table->string('currency');
            $table->string('network');
            $table->string('destination_address')->nullable(); # Nullable because deposits track inbound targets
            $table->string('status')->default('pending'); # pending, successful, failed
            $table->text('narration')->nullable();
            $table->json('payload')->nullable();
            $table->enum('type', ['deposit', 'withdrawal', 'swap'])->change();
            $table->string('from_currency')->nullable();
            $table->string('to_currency')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quidax_transactions');
    }
};
