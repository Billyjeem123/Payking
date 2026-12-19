<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crypto_to_cash_deposit_address', function (Blueprint $table) {
            if (!Schema::hasColumn('crypto_to_cash_deposit_address', 'provider')) {
                $table->string('provider', 32)->default('sogo')->after('user_id');
            }
            if (!Schema::hasColumn('crypto_to_cash_deposit_address', 'provider_wallet_id')) {
                $table->string('provider_wallet_id', 100)->nullable()->after('provider');
            }
            if (!Schema::hasColumn('crypto_to_cash_deposit_address', 'provider_asset_id')) {
                $table->string('provider_asset_id', 64)->nullable()->after('provider_wallet_id');
            }
            if (!Schema::hasColumn('crypto_to_cash_deposit_address', 'label')) {
                $table->string('label', 100)->nullable()->after('destination_tag');
            }

            $table->unique(
                ['provider', 'user_id', 'asset', 'network'],
                'uq_crypto_deposit_addr_provider_user_asset_net'
            );
            $table->index(['provider', 'address'], 'idx_crypto_deposit_addr_provider_address');
            $table->index(['provider', 'label'], 'idx_crypto_deposit_addr_provider_label');
        });
    }

    public function down(): void
    {
        Schema::table('crypto_to_cash_deposit_address', function (Blueprint $table) {
            $table->dropUnique('uq_crypto_deposit_addr_provider_user_asset_net');
            $table->dropIndex('idx_crypto_deposit_addr_provider_address');
            $table->dropIndex('idx_crypto_deposit_addr_provider_label');
            $table->dropColumn(['provider', 'provider_wallet_id', 'provider_asset_id', 'label']);
        });
    }
};
