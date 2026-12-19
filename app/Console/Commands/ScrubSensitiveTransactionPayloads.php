<?php

namespace App\Console\Commands;

use App\Models\TransactionLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ScrubSensitiveTransactionPayloads extends Command
{
    protected $signature = 'security:scrub-transaction-pins
                            {--dry-run : Count affected rows without modifying the database}';

    protected $description = 'Remove plaintext transaction_pin, pin, password, and cvv fields from historical transaction_logs JSON columns';

    public function handle(): int
    {
        $dryRun   = (bool) $this->option('dry-run');
        $scanned  = 0;
        $scrubbed = 0;

        $patterns = [
            '"transaction_pin"',
            '"card_pin"',
            '"pin"',
            '"password"',
            '"cvv"',
            '"cvc"',
            '"secret_key"',
            '"private_key"',
        ];

        $query = DB::table('transaction_logs')
            ->select(['id', 'payload'])
            ->where(function ($q) use ($patterns) {
                foreach ($patterns as $needle) {
                    $q->orWhere('payload', 'like', "%{$needle}%");
                }
            })
            ->orderBy('id');

        $query->chunkById(200, function ($rows) use ($dryRun, &$scanned, &$scrubbed) {
            foreach ($rows as $row) {
                $scanned++;
                $raw = $row->payload;
                if (!is_string($raw) || trim($raw) === '') {
                    continue;
                }

                $decoded = json_decode($raw, true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    continue;
                }

                if (is_string($decoded)) {
                    $inner = json_decode($decoded, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($inner)) {
                        $decoded = $inner;
                    }
                }

                if (!is_array($decoded)) {
                    continue;
                }

                $cleaned = TransactionLog::stripSensitiveData($decoded);
                $encoded = json_encode($cleaned);

                if ($encoded !== $raw) {
                    $scrubbed++;
                    if (!$dryRun) {
                        DB::table('transaction_logs')->where('id', $row->id)->update(['payload' => $encoded]);
                    }
                }
            }
        });

        $this->info(sprintf(
            'TransactionLog Secret Scrub %s — Scanned: %d | %s: %d',
            $dryRun ? '(DRY RUN)' : 'Complete',
            $scanned,
            $dryRun ? 'Would scrub' : 'Scrubbed',
            $scrubbed
        ));

        return self::SUCCESS;
    }
}
