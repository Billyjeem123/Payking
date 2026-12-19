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
        schema::dropIfExists('buy_gift_card_profits');
        Schema::create('buy_gift_card_profits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('transaction_log_id');
//            $table->foreignId('user_id')->constrained()->onDelete('cascade');
//            $table->foreignId('transaction_log_id')->nullable()->constrained('transaction_logs')->onDelete('set null');
            $table->string('transaction_reference')->unique();
            $table->string('provider_reference')->nullable();
            $table->string('provider_name')->default('sogo');
            $table->unsignedBigInteger('product_id');
            $table->string('product_name')->nullable();

            // Financials (NGN)
            $table->decimal('face_value', 15, 2)->comment('Card face value in foreign currency');
            $table->string('currency_code', 10)->default('USD');
            $table->integer('quantity')->default(1);
            $table->decimal('provider_cost_ngn', 15, 2)->comment('Raw base price from provider');
            $table->decimal('user_charged_ngn', 15, 2)->comment('Final price paid by user including markup');
            $table->decimal('markup_percentage', 5, 2)->default(2.00)->comment('Applied markup %');
            $table->decimal('profit_ngn', 15, 2)->comment('Profit = user_charged_ngn - provider_cost_ngn');

            $table->enum('status', ['processing', 'completed', 'failed', 'refunded'])->default('processing');
            $table->timestamps();

            // Indexes for fast analytics queries
            $table->index(['provider_name', 'status']);
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('buy_gift_card_profits');
    }
};
