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
        Schema::create('passport_application_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passport_application_id')->constrained('passport_applications')->onDelete('cascade');

            // Tracking Step Information
            $table->string('stage_title'); // e.g. 'Application Submitted & Fee Paid', 'Document Verification', 'Embassy Processing', 'Printing', 'Ready for Dispatch'
            $table->text('stage_description')->nullable();
            $table->enum('status', ['pending', 'in_progress', 'completed', 'failed'])->default('pending');
            $table->timestamp('completed_at')->nullable();
            $table->integer('sort_order')->default(0);

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('passport_application_stages');
    }
};
