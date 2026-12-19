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
        Schema::create('visa_pricing_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visa_type_id')->constrained()->onDelete('cascade');
            $table->string('tier_name'); // Standard, Priority, Express
            $table->decimal('amount', 15, 2);
            $table->string('processing_time'); // 10-15 Days
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('visa_pricing_tiers');
    }
};
