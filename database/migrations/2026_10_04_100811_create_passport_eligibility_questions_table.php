<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        schema::dropIfExists('passport_eligibility_questions');
        Schema::create('passport_eligibility_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passport_service_id')->constrained('passport_services')->onDelete('cascade');
            $table->text('question_text');
            $table->boolean('reject_if')->default(false); // Flag if answer is YES
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passport_eligibility_questions');
    }
};
