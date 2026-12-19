<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('help_category_id')->constrained('help_categories')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('subtitle')->nullable(); // Optional short summary / tag label
            $table->longText('content'); // Supports HTML or Markdown
            $table->unsignedTinyInteger('read_time_minutes')->default(2);
            $table->boolean('is_popular')->default(false); // Shown under "Popular Articles" on Help Center home
            $table->boolean('is_published')->default(true);
            $table->unsignedBigInteger('views_count')->default(0);
            $table->unsignedBigInteger('helpful_yes_count')->default(0);
            $table->unsignedBigInteger('helpful_no_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_articles');
    }
};
