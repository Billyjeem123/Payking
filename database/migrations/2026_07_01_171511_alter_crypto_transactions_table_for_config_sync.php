<?php


use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Drop foreign key safely
        $foreignKeyExists = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', 'crypto_transactions')
            ->where('CONSTRAINT_NAME', 'crypto_transactions_provider_id_foreign')
            ->exists();

        if ($foreignKeyExists) {
            Schema::table('crypto_transactions', function (Blueprint $table) {
                $table->dropForeign(['provider_id']);
            });
        }


        // 2. Remove old columns safely
        Schema::table('crypto_transactions', function (Blueprint $table) {

            $columns = [];

            foreach ([
                         'provider_id',
                         'amount_usd',
                         'expected_naira'
                     ] as $column) {
                if (Schema::hasColumn('crypto_transactions', $column)) {
                    $columns[] = $column;
                }
            }

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });


        // 3. Add new scalable crypto transaction fields
        Schema::table('crypto_transactions', function (Blueprint $table) {

            if (!Schema::hasColumn('crypto_transactions', 'service_id')) {
                $table->string('service_id')
                    ->after('user_id')
                    ->index();
            }

            if (!Schema::hasColumn('crypto_transactions', 'crypto_amount')) {
                $table->decimal('crypto_amount', 20, 8)
                    ->after('service_id');
            }

            if (!Schema::hasColumn('crypto_transactions', 'total_naira')) {
                $table->decimal('total_naira', 20, 2)
                    ->after('rate_at_time');
            }

            if (!Schema::hasColumn('crypto_transactions', 'fee_charged')) {
                $table->decimal('fee_charged', 20, 2)
                    ->default(0)
                    ->after('total_naira');
            }

            if (!Schema::hasColumn('crypto_transactions', 'type')) {
                $table->string('type')
                    ->default('buy')
                    ->after('fee_charged');
            }
        });


        // 4. Make proof image optional
        if (Schema::hasColumn('crypto_transactions', 'proof_image')) {
            Schema::table('crypto_transactions', function (Blueprint $table) {
                $table->string('proof_image')
                    ->nullable()
                    ->change();
            });
        }
    }


    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Remove new columns safely
        Schema::table('crypto_transactions', function (Blueprint $table) {

            $columns = [];

            foreach ([
                         'service_id',
                         'crypto_amount',
                         'total_naira',
                         'fee_charged',
                         'type'
                     ] as $column) {
                if (Schema::hasColumn('crypto_transactions', $column)) {
                    $columns[] = $column;
                }
            }

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });


        // Restore old columns
        Schema::table('crypto_transactions', function (Blueprint $table) {

            if (!Schema::hasColumn('crypto_transactions', 'provider_id')) {
                $table->foreignId('provider_id')
                    ->nullable()
                    ->after('user_id');
            }

            if (!Schema::hasColumn('crypto_transactions', 'amount_usd')) {
                $table->decimal('amount_usd', 20, 8)
                    ->default(0)
                    ->after('provider_id');
            }

            if (!Schema::hasColumn('crypto_transactions', 'expected_naira')) {
                $table->decimal('expected_naira', 20, 2)
                    ->default(0)
                    ->after('rate_at_time');
            }
        });


        // Restore provider foreign key
        $foreignKeyExists = DB::table('information_schema.KEY_COLUMN_USAGE')
            ->where('TABLE_SCHEMA', DB::raw('DATABASE()'))
            ->where('TABLE_NAME', 'crypto_transactions')
            ->where('CONSTRAINT_NAME', 'crypto_transactions_provider_id_foreign')
            ->exists();

        if (!$foreignKeyExists && Schema::hasColumn('crypto_transactions', 'provider_id')) {
            Schema::table('crypto_transactions', function (Blueprint $table) {
                $table->foreign('provider_id')
                    ->references('id')
                    ->on('crypto_providers')
                    ->nullOnDelete();
            });
        }


        // Make proof image required again
        if (Schema::hasColumn('crypto_transactions', 'proof_image')) {
            Schema::table('crypto_transactions', function (Blueprint $table) {
                $table->string('proof_image')
                    ->nullable(false)
                    ->change();
            });
        }
    }
};
