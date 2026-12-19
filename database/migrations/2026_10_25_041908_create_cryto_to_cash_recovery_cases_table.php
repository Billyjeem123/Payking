
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cryto_to_cash_recovery_cases', function (Blueprint $table) {
            $table->id();

            $table->string('provider')->default('sogo');
            $table->string('provider_transaction_id')->unique();
            $table->string('provider_reference')->nullable()->index();

            $table->unsignedBigInteger('user_id')->nullable()->index();

            $table->string('crypto_asset', 20);
            $table->string('network', 30);
            $table->decimal('crypto_amount', 36, 18);

            $table->string('deposit_address')->nullable();
            $table->string('deposit_tx_hash', 191)->nullable()->index();

            $table->string('status')->default('pending_review')->index();
            $table->text('cancellation_reason')->nullable();

            $table->json('provider_payload')->nullable();

            $table->decimal('recovered_amount', 36, 18)->nullable();
            $table->string('recovery_tx_hash', 191)->nullable();
            $table->timestamp('recovered_at')->nullable();

            $table->text('resolution_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cryto_to_cash_recovery_cases');
    }
};
