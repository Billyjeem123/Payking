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
//        schema::dropIfExists('eligibility_questions');
        Schema::create('eligibility_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('destination_country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();

            // Array of graded questions:
            // [
            //   {
            //     "id": "q1",
            //     "question": "Have you ever been denied a visa to any country?",
            //     "correct_answer": "No",
            //     "points": 25,
            //     "is_critical": true  // If wrong, instantly fails eligibility
            //   },
            //   ...
            // ]
            $table->json('questions_schema');
            $table->integer('pass_score_percentage')->default(70); // Min threshold to pass (e.g. 70%)
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eligibility_questions');
    }
};
