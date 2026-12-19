<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('global_action_requests', function (Blueprint $table) {
            $table->id();

            // Hardcoded Module Type ('passport', 'visa', 'citizenship', 'eligibility')
            $table->string('module_type');

            // Morphic columns to target PassportApplication or VisaApplication
            $table->string('requestable_type');
            $table->unsignedBigInteger('requestable_id');

            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('title');
            $table->text('description')->nullable();

            // Dynamic Form Schema (JSON array)
            $table->json('form_fields');

            // Applicant Responses (JSON array/object)
            $table->json('user_responses')->nullable();

            $table->enum('status', ['pending', 'submitted', 'resolved'])->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->index(['requestable_type', 'requestable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_action_requests');
    }
};
