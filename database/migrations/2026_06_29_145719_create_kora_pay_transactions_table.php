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
        Schema::create('korapay_transactions', function (Blueprint $table) {
            $table->id();

            // Link directly to your primary application transaction ledger and user model
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->unsignedBigInteger('transaction_log_id')->nullable()->comment('Links to main application transactions table');

            // Unique internal tracking identifiers
            $table->string('merchant_reference')->unique()->comment('Our internal unique tracking ID passed to Korapay');
            $table->string('korapay_reference')->nullable()->unique()->comment('Korapay\'s unique tracking hash (starts with KPY-...)');

            // Financial pricing information
            $table->decimal('amount', 15, 2);
            $table->decimal('fee', 15, 2)->default(0.00);
            $table->decimal('total_amount', 15, 2);
            $table->string('currency', 5)->default('NGN');

            // Transaction category and lifecycle status tracking
            $table->string('type')->comment('pay_in = collection/virtual account deposit, payout = disbursement/withdrawal');
            $table->string('status')->default('pending');

            // Destination Counterparty details (Saves who received or sent the money)
            $table->string('account_number', 20)->nullable();
            $table->string('account_name')->nullable();
            $table->string('bank_code', 10)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('narration')->nullable();

            // Error Context tracking (if Korapay rejects the transaction)
            $table->string('failure_reason')->nullable()->comment('Stores clear readable validation text if a payout reverses');

            // Audit Trail properties
            $table->json('raw_response_payload')->nullable()->comment('Stores initial API server communication metrics');
            $table->json('raw_webhook_payload')->nullable()->comment('Stores final incoming webhook payload signature updates');

            $table->timestamps();

            // Performance Database Optimization Indexes
            $table->index('status');
            $table->index('type');
            $table->index('merchant_reference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('korapay_transactions');
    }
};
