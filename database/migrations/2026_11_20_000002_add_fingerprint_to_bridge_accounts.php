<?php

use App\Models\Bridge\BridgeAccount;
use App\Models\Bridge\BridgeOperation;
use App\Services\Bridge\BridgeService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identifies the bank account behind a beneficiary so the same account can't be saved twice.
        Schema::table('bridge_accounts', function (Blueprint $table) {
            $table->string('fingerprint', 64)->nullable()->after('resource_key');
            $table->unique(['bridge_customer_id', 'kind', 'fingerprint'], 'bridge_account_fingerprint_unique');
        });

        // Backfill from the original create requests. If a customer already has duplicates, only the
        // oldest beneficiary gets the fingerprint; the others stay as they are.
        BridgeOperation::where('type', 'beneficiary')->where('status', 'succeeded')->orderBy('created_at')->each(function ($operation) {
            try {
                $accountId = $operation->result['account_id'] ?? null;
                $payload = Arr::except($operation->payload ?? [], ['_provider_request']);
                if (!$accountId || !isset($payload['currency'])) {
                    return;
                }
                $account = BridgeAccount::whereKey($accountId)->where('kind', 'beneficiary')->whereNull('deleted_at')->whereNull('fingerprint')->first();
                $fingerprint = BridgeService::beneficiaryFingerprint($payload);
                if ($account && !BridgeAccount::where('bridge_customer_id', $account->bridge_customer_id)->where('kind', 'beneficiary')
                    ->where('fingerprint', $fingerprint)->exists()) {
                    $account->update(['fingerprint' => $fingerprint]);
                }
            } catch (\Throwable) {
                // Unreadable payload (e.g. rotated app key): leave this beneficiary without a fingerprint.
            }
        });
    }

    public function down(): void
    {
        Schema::table('bridge_accounts', function (Blueprint $table) {
            $table->dropUnique('bridge_account_fingerprint_unique');
            $table->dropColumn('fingerprint');
        });
    }
};
