<?php

use App\Models\Bridge\BridgeDeposit;
use App\Models\Ledger\LedgerEntry;
use App\Models\TransactionLog;
use App\Services\Ledger\LedgerService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * USD/EUR/GBP ledger movements used to be recorded only in currency_ledger_entries, so they
     * were missing from the transaction history (transaction_logs). Adds the missing rows; re-running is safe.
     */
    public function up(): void
    {
        LedgerEntry::where('currency', '!=', 'ngn')->whereIn('action', LedgerService::HISTORY_ACTIONS)->orderBy('id')
            ->chunkById(500, function ($entries) {
                foreach ($entries as $entry) {
                    $log = LedgerService::logToHistory($entry);
                    if ($entry->reference_type === 'bridge_deposit' && !$log->tx_hash
                        && ($deposit = BridgeDeposit::find($entry->reference_id)) && $deposit->source === 'wallet') {
                        $hash = $deposit->data['destination']['tx_hash'] ?? null;
                        $log->update(array_filter(['tx_hash' => $hash && !TransactionLog::where('tx_hash', $hash)->exists() ? $hash : null,
                            'network' => $deposit->data['source']['payment_rail'] ?? null]));
                    }
                }
            });
    }

    public function down(): void
    {
        // The rows are real history; nothing to undo.
    }
};
