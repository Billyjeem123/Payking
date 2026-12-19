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
        Schema::create('virtual_cards', function (Blueprint $table) {
            $table->id();
            $table->string('customerId')->nullable();
            $table->string('type')->nullable();
            $table->string('status')->nullable();
            $table->string('name')->nullable();
            $table->string('owner_id')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('country')->nullable();
            $table->string('state')->nullable();
            $table->string('city')->nullable();
            $table->string('provider')->nullable();
            $table->text('address');
            $table->string('id_type', 191)->nullable();
            $table->string('id_number')->nullable();
            $table->string('provider_user_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('card_status')->nullable();
            $table->json('api_response')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->softDeletes(); // Adds deleted_at timestamp column
            $table->string('reference')->nullable();
            $table->string('customer_id')->nullable();

            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('virtual_cards');
    }
};
