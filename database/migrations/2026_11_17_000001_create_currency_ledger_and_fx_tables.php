<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Per-user balances for the non-NGN ledger currencies. NGN stays in `wallets`.
        Schema::create('currency_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('currency', 3);
            $table->decimal('balance', 20, 2)->default(0);
            $table->decimal('locked_balance', 20, 2)->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'currency']);
        });

        // Append-only audit trail for every ledger movement (all currencies, including NGN).
        Schema::create('currency_ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('currency', 3);
            $table->string('action', 16); // credit, debit, hold, release, settle
            $table->decimal('amount', 20, 2);
            $table->decimal('balance_before', 20, 2);
            $table->decimal('balance_after', 20, 2);
            $table->decimal('locked_before', 20, 2)->default(0);
            $table->decimal('locked_after', 20, 2)->default(0);
            $table->string('reference_type', 32);
            $table->string('reference_id', 64);
            $table->string('description')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'currency', 'id']);
            // Makes every movement idempotent per business reference.
            $table->unique(['reference_type', 'reference_id', 'currency', 'action'], 'ledger_entry_reference_unique');
        });

        // Admin-set rates. One row per directed pair: 1 unit of from_currency = rate units of to_currency.
        Schema::create('fx_rates', function (Blueprint $table) {
            $table->id();
            $table->string('from_currency', 3);
            $table->string('to_currency', 3);
            $table->decimal('rate', 24, 10);
            $table->boolean('active')->default(false);
            $table->decimal('min_amount', 20, 2)->default(0);
            $table->decimal('max_amount', 20, 2)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
            $table->unique(['from_currency', 'to_currency']);
        });

        Schema::create('fx_rate_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fx_rate_id')->constrained()->restrictOnDelete();
            $table->string('from_currency', 3);
            $table->string('to_currency', 3);
            $table->decimal('old_rate', 24, 10)->nullable();
            $table->decimal('new_rate', 24, 10);
            $table->boolean('active');
            $table->decimal('min_amount', 20, 2)->default(0);
            $table->decimal('max_amount', 20, 2)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamps();
        });

        Schema::create('fx_quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('fx_rate_change_id')->constrained()->restrictOnDelete();
            $table->string('from_currency', 3);
            $table->string('to_currency', 3);
            $table->decimal('from_amount', 20, 2);
            $table->decimal('to_amount', 20, 2);
            $table->decimal('rate', 24, 10);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('fx_conversions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('quote_id')->unique()->constrained('fx_quotes')->restrictOnDelete();
            $table->string('idempotency_key', 128);
            $table->string('from_currency', 3);
            $table->string('to_currency', 3);
            $table->decimal('from_amount', 20, 2);
            $table->decimal('to_amount', 20, 2);
            $table->decimal('rate', 24, 10);
            $table->string('status', 16)->default('completed');
            $table->timestamps();
            $table->unique(['user_id', 'idempotency_key']);
        });

        // Pay-ins received through Bridge virtual accounts, credited once per provider activity.
        Schema::create('bridge_deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bridge_customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('virtual_account_id')->constrained('bridge_accounts')->restrictOnDelete();
            $table->string('provider_id');
            $table->string('currency', 3);
            $table->decimal('gross_amount', 20, 2);
            $table->decimal('fee_amount', 20, 2)->default(0);
            $table->decimal('net_amount', 20, 2);
            $table->string('state', 32);
            $table->timestamp('credited_at')->nullable();
            $table->text('data')->nullable();
            $table->timestamps();
            $table->unique(['bridge_customer_id', 'provider_id']);
        });

        // Payouts now debit the ledger in the payout currency; source_* is what is sent from USDC.
        Schema::table('bridge_quotes', function (Blueprint $table) {
            $table->decimal('source_amount', 20, 2)->nullable()->after('total_debit');
            $table->decimal('source_fee', 20, 2)->nullable()->after('source_amount');
            $table->decimal('source_total', 20, 2)->nullable()->after('source_fee');
        });
        Schema::table('bridge_payouts', function (Blueprint $table) {
            $table->decimal('source_total', 20, 2)->nullable()->after('total_debit');
            $table->string('ledger_state', 16)->nullable()->after('reserved');
        });
        DB::table('bridge_quotes')->update(['source_amount' => DB::raw('amount'), 'source_fee' => DB::raw('fee'), 'source_total' => DB::raw('total_debit')]);
        DB::table('bridge_payouts')->update(['source_total' => DB::raw('total_debit')]);
    }

    public function down(): void
    {
        Schema::table('bridge_payouts', function (Blueprint $table) {
            $table->dropColumn(['source_total', 'ledger_state']);
        });
        Schema::table('bridge_quotes', function (Blueprint $table) {
            $table->dropColumn(['source_amount', 'source_fee', 'source_total']);
        });
        foreach (['bridge_deposits', 'fx_conversions', 'fx_quotes', 'fx_rate_changes', 'fx_rates', 'currency_ledger_entries', 'currency_balances'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
