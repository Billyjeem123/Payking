<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bridge_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('environment', 16);
            $table->string('provider_id')->nullable();
            $table->string('kyc_link_id')->nullable();
            $table->string('status')->default('not_started');
            $table->text('data')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'environment']);
            $table->unique(['environment', 'provider_id']);
        });
        Schema::create('bridge_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bridge_customer_id')->constrained()->restrictOnDelete();
            $table->string('kind', 24);
            $table->string('resource_key', 64);
            $table->string('provider_id');
            $table->string('currency', 12)->nullable();
            $table->string('chain', 32)->nullable();
            $table->boolean('active')->default(true);
            $table->text('data');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['bridge_customer_id', 'kind', 'resource_key'], 'bridge_account_resource_unique');
            $table->unique(['bridge_customer_id', 'kind', 'provider_id'], 'bridge_account_provider_unique');
        });
        Schema::create('bridge_operations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('bridge_customer_id')->constrained()->restrictOnDelete();
            $table->string('type', 32);
            $table->string('client_key', 128);
            $table->string('payload_hash', 64);
            $table->uuid('provider_key')->unique();
            $table->longText('payload');
            $table->text('result')->nullable();
            $table->string('status', 24)->default('pending')->index();
            $table->string('error_code')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('first_attempt_at')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamps();
            $table->unique(['bridge_customer_id', 'type', 'client_key'], 'bridge_operation_key_unique');
        });
        Schema::create('bridge_quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('bridge_customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained('bridge_accounts')->restrictOnDelete();
            $table->foreignId('beneficiary_id')->constrained('bridge_accounts')->restrictOnDelete();
            $table->decimal('amount', 20, 2);
            $table->string('currency', 12);
            $table->text('data');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('bridge_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('bridge_customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained('bridge_accounts')->restrictOnDelete();
            $table->foreignUuid('quote_id')->unique()->constrained('bridge_quotes')->restrictOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('bridge_operations')->restrictOnDelete();
            $table->string('provider_id')->nullable();
            $table->unique(['bridge_customer_id', 'provider_id'], 'bridge_payout_provider_unique');
            $table->decimal('amount', 20, 2);
            $table->string('currency', 12);
            $table->string('status', 32)->default('queued')->index();
            $table->string('provider_state')->nullable();
            $table->boolean('reserved')->default(true);
            $table->text('data')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
        Schema::create('bridge_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('environment', 16);
            $table->string('event_id');
            $table->string('category');
            $table->longText('payload');
            $table->string('status', 24)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('error_code')->nullable();
            $table->timestamps();
            $table->unique(['environment', 'event_id']);
        });
    }

    public function down(): void
    {
        foreach (['bridge_webhook_events', 'bridge_payouts', 'bridge_quotes', 'bridge_operations', 'bridge_accounts', 'bridge_customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
