<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('investment_wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->decimal('balance', 18, 2)->default(0.00);          // Unlocked funds (available for withdrawal to Main Wallet)
            $table->decimal('locked_balance', 18, 2)->default(0.00);   // Active invested capital currently running
            $table->decimal('total_roi_earned', 18, 2)->default(0.00);  // Lifetime ROI accumulated
            $table->string('currency', 10)->default('NGN');
            $table->enum('status', ['active', 'frozen'])->default('active');
            $table->timestamps();

            $table->unique(['user_id', 'currency']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_wallets');
    }
};
