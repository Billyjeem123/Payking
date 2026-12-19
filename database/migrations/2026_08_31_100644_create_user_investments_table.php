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
        Schema::create('user_investments', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();

            $table->unsignedBigInteger('user_id');

            $table->foreignId('investment_plan_id')
                ->constrained('investment_plans');

            // Fixed snapshot values at time of subscription
            $table->decimal('amount', 18, 2);
            $table->decimal('roi_percentage', 8, 2);
            $table->decimal('expected_roi_amount', 18, 2);
            $table->decimal('expected_total_return', 18, 2);
            $table->integer('duration_days');

            // Dates & Lifecycle
            $table->timestamp('subscribed_at')->useCurrent();
            $table->timestamp('start_date')->nullable();
            $table->timestamp('maturity_date')->nullable();
            $table->timestamp('completed_at')->nullable();

            $table->enum('status', [
                'pending',
                'active',
                'due',
                'matured',
                'cancelled',
            ])->default('pending');

            $table->text('admin_notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_investments');
    }
};
