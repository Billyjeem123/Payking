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
        Schema::create('eligibility_settings', function (Blueprint $table) {
            $table->id();
            $table->decimal('assessment_fee', 12, 2)->default(8900.00); // e.g. ₦8,900
            $table->string('currency', 5)->default('NGN');
            $table->text('description')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('eligibility_settings');
    }
};
