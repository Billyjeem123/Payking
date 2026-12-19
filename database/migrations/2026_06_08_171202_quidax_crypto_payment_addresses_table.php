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
        if (Schema::hasTable('quidax_payment_addresses')) {
            return;
        }
        Schema::create('quidax_payment_addresses', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('img')->nullable();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('quidax_user_id')->nullable();
            $table->string('currency')->index(); // 'usdt', 'btc', 'eth'
            $table->string('network')->nullable();  // 'trc20', 'erc20', 'bep20'
            $table->string('address')->unique()->index(); // The actual blockchain string
            $table->string('quidax_address_id')->nullable(); // Storing Quidax's data.id ("v2txrv7q")
            $table->string('destination_tag')->nullable(); // For Ripple (XRP) or Stellar (XLM) if needed later
            $table->string('status')->default('ready'); // 'generating', 'ready'
            $table->json('provider_response')->nullable();
            $table->timestamps();

            // Safety check: Ensure a user can only have one saved address per currency network pair
            $table->unique(['user_id', 'currency', 'network']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {

        Schema::dropIfExists('quidax_payment_addresses');
    }
};
