<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // e.g., Failed or Pending Transaction
            $table->string('slug')->unique();
            $table->string('subtitle')->nullable(); // e.g., Money has not arrived
            $table->string('icon')->default('uil-question-circle'); // Unicon or mobile icon key
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_categories');
    }
};
