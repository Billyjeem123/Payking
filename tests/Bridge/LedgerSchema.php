<?php

namespace BridgeTests;

use App\Models\Ledger\CurrencyBalance;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Minimal NGN wallet / transaction log tables plus the real ledger migration. */
final class LedgerSchema
{
    public static function create(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->decimal('amount', 20, 2)->default(0);
            $table->decimal('locked_amount', 20, 2)->default(0);
            $table->string('status')->default('active');
            $table->string('currency')->default('NGN');
            $table->timestamps();
        });
        Schema::create('transaction_logs', function (Blueprint $table) {
            $table->id();
            $table->string('category')->nullable();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('wallet_id')->nullable();
            $table->string('transaction_reference');
            $table->string('service_type')->nullable();
            $table->decimal('amount', 20, 2)->default(0);
            $table->string('currency')->default('NGN');
            $table->decimal('charges', 20, 2)->default(0);
            $table->decimal('amount_before', 20, 2)->nullable();
            $table->decimal('amount_after', 20, 2)->default(0);
            $table->text('payload')->nullable();
            $table->text('description')->nullable();
            $table->string('status')->default('pending');
            $table->string('provider')->nullable();
            $table->string('channel')->nullable();
            $table->string('type')->nullable();
            $table->string('tx_hash')->nullable();
            $table->string('network')->nullable();
            $table->timestamps();
        });
        (require __DIR__.'/../../database/migrations/2026_11_17_000001_create_currency_ledger_and_fx_tables.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_20_000001_add_deleted_at_to_bridge_accounts.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_20_000002_add_fingerprint_to_bridge_accounts.php')->up();
        (require __DIR__.'/../../database/migrations/2026_11_24_000001_add_source_to_bridge_deposits.php')->up();
    }

    public static function fund(int $userId, string $currency, string $amount): void
    {
        if ($currency === 'ngn') {
            DB::table('wallets')->updateOrInsert(['user_id' => $userId], ['amount' => $amount, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            return;
        }
        CurrencyBalance::updateOrCreate(['user_id' => $userId, 'currency' => $currency], ['balance' => $amount]);
    }
}
