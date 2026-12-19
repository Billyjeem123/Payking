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
        Schema::create('visa_applications', function (Blueprint $table) {
            $table->id();
            $table->string('application_reference')->unique(); // e.g. RV-004821
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('visa_type_id')->constrained()->onDelete('cascade');
            $table->foreignId('pricing_tier_id')->nullable()->constrained('visa_pricing_tiers');
            $table->decimal('total_amount', 15, 2)->default(0.00);

            $table->enum('status', [
                'payment_pending',
                'incomplete',
                'submitted',
                'in_review',
                'action_required',
                'government_review',
                'approved',
                'rejected'
            ])->default('incomplete');

            // Form Data Payload Buckets
            $table->json('travel_info')->nullable();
            $table->json('employment_info')->nullable();
            $table->json('accommodation_info')->nullable();
            $table->text('admin_action_note')->nullable(); // Instructions if action_required
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visa_applications');
    }
};
