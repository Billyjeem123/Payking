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
        Schema::create('passport_applications', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique(); // e.g. 'PAS-2026-004121', 'REN-2026-008421', 'CBI-2026-009102'
            $table->foreignId('passport_service_id')->nullable()->constrained('passport_services')->nullOnDelete();
            $table->string('status_of_current_passport')->nullable();

            // Applicant Personal Identification Data (Screens 1-4)
            $table->string('first_name');
            $table->string('middle_name')->nullable();
            $table->string('last_name');
            $table->string('user_email');
            $table->string('user_phone');
            $table->date('date_of_birth')->nullable();
            $table->enum('gender', ['Male', 'Female'])->nullable();
            $table->string('place_of_birth')->nullable();

            // Location & Citizenship Metadata
            $table->string('nationality')->default('Nigeria');
            $table->string('state_of_origin')->nullable();
            $table->string('lga')->nullable();
            $table->text('residential_address')->nullable();

            // Existing Passport & Verification Details (Renewal & Renewal Verification Screens)
            $table->string('current_passport_number')->nullable();
            $table->date('passport_issuing_date')->nullable();
            $table->date('passport_expiring_date')->nullable();
            $table->string('nin_number')->nullable();

            // Service, Tier & Financial Breakdown (Checkout & Review Screens)
            $table->string('service_category'); // 'Apply For New Passport', 'Renew Passport', 'Second Citizenship / Passport'
            $table->string('passport_type'); // e.g. 'Standard Passport (32 Page)', 'CBI Investment Passport'
            $table->string('processing_type'); // e.g. 'Standard Speed', 'Expedited Speed', 'Investment Tier (<$100k)'
            $table->decimal('government_fee', 12, 2)->default(0.00); // Renewal / Official Statutory Fee
            $table->decimal('processing_fee', 12, 2)->default(0.00); // Service / Agency Handling Fee
            $table->decimal('amount_paid', 12, 2)->default(0.00); // Total Order Sum
            $table->enum('status', ['pending', 'action_required', 'approved'])->default('pending');

            // Attachments & CBI Dynamic Flow Payloads
            $table->json('submitted_documents')->nullable(); // Uploaded document titles/paths
            $table->json('cbi_details')->nullable(); // Target region, investment budget bracket, dual citizenship flag, dynamic screening answers
            $table->text('admin_remarks')->nullable(); // Optional admin instructions for 'action_required'

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('passport_applications');
    }
};
