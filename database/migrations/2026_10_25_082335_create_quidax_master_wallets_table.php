
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quidax_master_wallets', function (Blueprint $table) {
            $table->id();

            $table->string('quidax_wallet_id', 100)->unique();
            $table->string('quidax_user_id', 100)->index();

            $table->string('name')->nullable();
            $table->string('currency', 30)->index();

            $table->decimal('balance', 36, 18)->default(0);
            $table->decimal('locked_balance', 36, 18)->default(0);
            $table->decimal('staked_balance', 36, 18)->default(0);
            $table->decimal('converted_balance', 36, 18)->nullable();

            $table->string('reference_currency', 30)->nullable();
            $table->boolean('is_crypto')->default(false);
            $table->boolean('blockchain_enabled')->nullable();

            $table->string('default_network')->nullable();
            $table->json('networks')->nullable();
            $table->text('deposit_address')->nullable();
            $table->string('destination_tag')->nullable();

            $table->timestamp('provider_created_at')->nullable();
            $table->timestamp('provider_updated_at')->nullable();

            // Retain the provider response for debugging and reconciliation.
            $table->json('raw_payload')->nullable();

            $table->timestamps();

            $table->index(
                ['quidax_user_id', 'currency'],
                'quidax_master_user_currency_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quidax_master_wallets');
    }
};
