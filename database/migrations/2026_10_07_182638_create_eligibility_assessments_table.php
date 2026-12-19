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
//        schema::dropIfExists('eligibility_assessments');
        Schema::create('eligibility_assessments', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique(); // e.g. ELIG-88421
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('citizenship_country_id')->constrained('countries');
            $table->foreignId('destination_country_id')->constrained('countries');
            $table->string('travel_purpose');
            $table->date('travel_date');

            $table->json('user_answers'); // What user answered
            $table->decimal('fee_paid', 12, 2);
            $table->integer('calculated_score'); // e.g. 95 (%)
            $table->boolean('passed_eligibility')->default(true); // true = show "Continue to Apply", false = block
            $table->enum('status', ['eligible', 'needs_review', 'ineligible'])->default('eligible');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eligibility_assessments');
    }
};
