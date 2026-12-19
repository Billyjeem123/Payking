<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('help_center_support_agents', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('whatsapp_number', 30);
            $table->string('avatar_path')->nullable();
            $table->enum('status', ['online', 'offline'])->default('online');
            $table->string('availability_label')->default('Available now');
            $table->string('default_message')->nullable();
            $table->string('phone_number', 30)->nullable();
            $table->string('support_email')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'status', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('help_center_support_agents');
    }
};
