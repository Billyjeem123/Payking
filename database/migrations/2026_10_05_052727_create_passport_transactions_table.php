<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passport_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('passport_application_id')->constrained('passport_applications')->onDelete('cascade');
            $table->unsignedBigInteger('transaction_log_id')->nullable();
            $table->string('reference')->unique();
            $table->string('service_category'); // 'Apply For New Passport', 'Renew Passport', 'Second Citizenship / Passport'
            $table->string('passport_type');
            $table->decimal('government_fee', 24, 8)->default(0.00000000);
            $table->decimal('processing_fee', 24, 8)->default(0.00000000); // Company Gross Margin
            $table->decimal('total_amount', 24, 8)->default(0.00000000);
            $table->string('currency', 10)->default('NGN');
            $table->string('status')->default('successful');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passport_transactions');
    }
};
