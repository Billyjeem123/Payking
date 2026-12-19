<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Create the webhook event inbox only if it does not exist.
         * Never delete existing webhook events during a migration retry.
         */
        if (!Schema::hasTable('quidax_webhook_events')) {
            Schema::create('quidax_webhook_events', function (Blueprint $table) {$table->id();

                $table->string('event_key')->unique();
                $table->string('event_type');$table->json('payload');

                $table->string('status', 32)->default('received');
                $table->unsignedInteger('attempts')->default(0);$table->text('last_error')->nullable();

                $table->timestamp('created_at')->useCurrent();$table->timestamp('last_attempt_at')->nullable();
                $table->timestamp('processed_at')->nullable();$table->timestamp('alerted_at')->nullable();

                $table->index(
                    ['status', 'created_at'],
                    'idx_qwe_status_created'
                );
            });
        }

        /*
         * Unique provider transaction ID per transaction type.
         */
        $this->addUniqueIndexIfMissing(
            'quidax_transactions',
            ['type', 'quidax_transaction_id'],
            'uq_quidax_tx_type_provider_ids'
        );

        /*
         * One wallet per user and currency.
         */
        $this->addUniqueIndexIfMissing(
            'quidax_wallets',
            ['user_id', 'currency'],
            'uq_quidax_wallet_user_currency'
        );

        /*
         * One deposit address per user, currency and network.
         */
        $this->addUniqueIndexIfMissing(
            'quidax_payment_addresses',
            ['user_id', 'currency', 'network'],
            'uq_quidax_addr_user_cur_net'
        );

        /*
         * Transaction references must be unique.
         */
        $this->addUniqueIndexIfMissing(
            'transaction_logs',
            ['transaction_reference'],
            'uq_txlog_reference'
        );

        /*
         * Prevent negative wallet balances.
         * Supported by MySQL 8.0.16+ and PostgreSQL.
         */
        $this->addCheckConstraintIfMissing(
            'quidax_wallets',
            'chk_quidax_wallet_amount_nonneg',
            'amount >= 0'
        );

        $this->addCheckConstraintIfMissing(
            'quidax_wallets',
            'chk_quidax_wallet_locked_nonneg',
            'locked_amount >= 0'
        );
    }

    /**
     * Add a unique index only when its name is not already present.
     */
    private function addUniqueIndexIfMissing(
        string $tableName,
        array $columns,
        string $indexName
    ): void {
        if (!Schema::hasTable($tableName)) {
            throw new RuntimeException(
                "Required table '{$tableName}' does not exist."
            );
        }

        $indexes = DB::select(
            'SHOW INDEX FROM `' . str_replace('`', '``', $tableName) . '` WHERE Key_name = ?',
            [$indexName]
        );

        if (!empty($indexes)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($columns, $indexName) {$table->unique($columns,$indexName);
        });
    }

    /**
     * Add a CHECK constraint only when it is not already present.
     */
    private function addCheckConstraintIfMissing(
        string $tableName,
        string $constraintName,
        string $expression
    ): void {
        if (!Schema::hasTable($tableName)) {
            throw new RuntimeException(
                "Required table '{$tableName}' does not exist."
            );
        }

        $driver = DB::getDriverName();

        if ($driver === 'mysql') {$exists = DB::select(
            'SELECT CONSTRAINT_NAME
                 FROM information_schema.TABLE_CONSTRAINTS
                 WHERE CONSTRAINT_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND CONSTRAINT_NAME = ?
                   AND CONSTRAINT_TYPE = ?',
            [$tableName,$constraintName, 'CHECK']
        );

            if (!empty($exists)) {
                return;
            }

            // MySQL identifier escaping using backticks
            $table = str_replace('`', '``', $tableName);$constraint = str_replace('`', '``', $constraintName);

            DB::statement(
                'ALTER TABLE `' . $table . '` ADD CONSTRAINT `' .
                $constraint . '` CHECK (' . $expression . ')'
            );

        } elseif ($driver === 'pgsql') {
            $exists = DB::select(
                'SELECT constraint_name
                 FROM information_schema.table_constraints
                 WHERE table_schema = current_schema()
                   AND table_name = ?
                   AND constraint_name = ?
                   AND constraint_type = ?',
                [$tableName, $constraintName, 'CHECK']
            );

            if (!empty($exists)) {
                return;
            }

            // PostgreSQL identifier escaping using double quotes
            $table = str_replace('"', '""', $tableName);
            $constraint = str_replace('"', '""', $constraintName);

            DB::statement(
                'ALTER TABLE "' . $table . '" ADD CONSTRAINT "' .
                $constraint . '" CHECK (' . $expression . ')'
            );

        } else {
            throw new RuntimeException(
                "CHECK constraint existence checking is not configured for driver '{$driver}'."
            );
        }
    }

    public function down(): void
    {
        /*
         * Remove only the constraints owned by this migration.
         * Preserve the webhook table and its records.
         */
        $this->dropCheckConstraintIfExists(
            'quidax_wallets',
            'chk_quidax_wallet_locked_nonneg'
        );

        $this->dropCheckConstraintIfExists(
            'quidax_wallets',
            'chk_quidax_wallet_amount_nonneg'
        );

        $this->dropUniqueIndexIfExists(
            'transaction_logs',
            'uq_txlog_reference'
        );

        $this->dropUniqueIndexIfExists(
            'quidax_payment_addresses',
            'uq_quidax_addr_user_cur_net'
        );

        $this->dropUniqueIndexIfExists(
            'quidax_wallets',
            'uq_quidax_wallet_user_currency'
        );

        $this->dropUniqueIndexIfExists(
            'quidax_transactions',
            'uq_quidax_tx_type_provider_ids'
        );

        // Deliberately preserve quidax_webhook_events and its records.
    }

    private function dropUniqueIndexIfExists(
        string $tableName,
        string $indexName
    ): void {
        if (!Schema::hasTable($tableName)) {
            return;
        }

        $indexes = DB::select(
            'SHOW INDEX FROM `' . str_replace('`', '``', $tableName) . '` WHERE Key_name = ?',
            [$indexName]
        );

        if (empty($indexes)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($indexName) {
            $table->dropUnique($indexName);
        });
    }

    private function dropCheckConstraintIfExists(
        string $tableName,
        string $constraintName
    ): void {
        if (!Schema::hasTable($tableName)) {
            return;
        }

        if (DB::getDriverName() === 'mysql') {
            $exists = DB::select(
                'SELECT CONSTRAINT_NAME
                 FROM information_schema.TABLE_CONSTRAINTS
                 WHERE CONSTRAINT_SCHEMA = DATABASE()
                   AND TABLE_NAME = ?
                   AND CONSTRAINT_NAME = ?
                   AND CONSTRAINT_TYPE = ?',
                [$tableName, $constraintName, 'CHECK']
            );

            if (empty($exists)) {
                return;
            }

            DB::statement(
                'ALTER TABLE `' . str_replace('`', '``', $tableName) .
                '` DROP CHECK `' . str_replace('`', '``', $constraintName) . '`'
            );

            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            $exists = DB::select(
                'SELECT constraint_name
                 FROM information_schema.table_constraints
                 WHERE table_schema = current_schema()
                   AND table_name = ?
                   AND constraint_name = ?
                   AND constraint_type = ?',
                [$tableName,$constraintName, 'CHECK']
            );

            if (empty($exists)) {
                return;
            }

            DB::statement(
                'ALTER TABLE "' . str_replace('"', '""', $tableName) .
                '" DROP CONSTRAINT "' .
                str_replace('"', '""', $constraintName) . '"'
            );
        }
    }
};
