<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passport_pricing_tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('passport_service_id')->constrained('passport_services')->onDelete('cascade');
            $table->string('tier_name'); // e.g. 'Standard (32 Page)'
            $table->decimal('renewal_fee', 12, 2)->default(0.00); // Government / Base Fee
            $table->decimal('processing_fee', 12, 2)->default(0.00); // Agency / Processing Fee
            $table->decimal('total_amount', 12, 2)->default(0.00);
            $table->string('processing_time'); // e.g. '10 - 15 Days'
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passport_pricing_tiers');
    }
};
