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
        Schema::create('visa_types', function (Blueprint $table) {
            $table->id();
            $table->string('country_code', 5); // US, UK, GH
            $table->string('country_name');
            $table->string('visa_name'); // e.g. Standard Visitor Visa
            $table->string('validity'); // 6 Months
            $table->string('stay_per_entry'); // 180 days
            $table->string('entry_type'); // Multiple / Single
            $table->json('required_documents')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('processing_summary')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visa_types');
    }
};
