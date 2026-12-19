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
        Schema::create('quidax_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('quidax_user_id')->unique()->index(); // The 'id' returned by Quidax (usr_...)
            $table->string('sn')->unique()->nullable();          // Quidax unique reference sequence number
            $table->string('status')->default('active');         // active, suspended, etc.
            $table->json('provider_response')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quidax_accounts');
    }
};
