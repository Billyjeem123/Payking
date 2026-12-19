<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('investment_wallet_id')->constrained('investment_wallets')->onDelete('cascade');
            $table->foreignId('user_investment_id')->nullable()->constrained('user_investments')->onDelete('set null');
            $table->enum('type', ['credit', 'debit']); // credit (ROI/payout/refund), debit (withdrawal to main)
            $table->string('category'); // e.g., 'maturity_payout', 'capital_lock', 'withdrawal_to_main', 'refund'
            $table->decimal('amount', 18, 2);
            $table->decimal('amount_before', 18, 2);
            $table->decimal('amount_after', 18, 2);
            $table->string('transaction_reference')->unique();
            $table->string('description');
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_transactions');
    }
};
