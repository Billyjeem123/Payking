<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passport_services', function (Blueprint $table) {
            $table->id();
            $table->string('service_category'); // 'Apply For New Passport', 'Renew Passport', 'Second Citizenship / Passport'
            $table->string('country_name');
            $table->string('country_code', 5);
            $table->string('passport_type'); // e.g. 'Standard Passport'
            $table->json('page_options')->nullable(); // Cast array: ['32 Page', '64 Page']
            $table->json('target_regions')->nullable(); // Cast array: ['United States', 'Caribbean']
            $table->json('investment_brackets')->nullable(); // Cast array: ['Under $100k', '$100k-$250k']
            $table->json('required_documents')->nullable(); // Cast array: ['Passport Page', 'Birth Certificate']
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passport_services');
    }
};
