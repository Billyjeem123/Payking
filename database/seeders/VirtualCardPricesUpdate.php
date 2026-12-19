<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VirtualCardPricesUpdate extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $settings = [
            [
                'key' => 'referral_status',
                'value' => 'inactive',
                'created_at' => '2025-11-03 09:38:49',
                'updated_at' => '2026-05-23 11:10:35',
            ],
            [
                'key' => 'virtual_card_creation_fee',
                'value' => '{"fee_type":"fixed_plus_percentage","fixed_fee":3,"percentage_fee":10}',
                'created_at' => '2025-11-04 21:15:16',
                'updated_at' => '2026-05-20 13:10:39',
            ],
            [
                'key' => 'virtual_card_topup_fee',
                'value' => '{"fee_type":"fixed_plus_percentage","fixed_fee":3.5,"percentage_fee":2.5}',
                'created_at' => '2025-11-04 21:15:49',
                'updated_at' => '2025-11-29 01:32:49',
            ],
            [
                'key' => 'dollar_conversion_rate',
                'value' => '0',
                'created_at' => '2025-11-05 17:08:42',
                'updated_at' => '2026-05-23 11:15:58',
            ],
            [
                'key' => 'virtual_card_withdrawal_dollar_conversion_rate',
                'value' => '2',
                'created_at' => '2025-11-11 20:54:49',
                'updated_at' => '2026-05-10 08:20:32',
            ],
            [
                'key' => 'withdrawal_fee',
                'value' => '{"fee_type":"percentage_capped","fixed_fee":0,"percentage_fee":12,"max_fee":17}',
                'created_at' => '2025-11-13 13:02:53',
                'updated_at' => '2026-10-27 13:30:41',
            ],
            [
                'key' => 'buy_rate_markup',
                'value' => '1.5',
                'created_at' => '2026-05-13 15:31:28',
                'updated_at' => '2026-05-13 15:31:57',
            ],
            [
                'key' => 'sell_rate_markup',
                'value' => '1.2',
                'created_at' => '2026-05-13 15:32:19',
                'updated_at' => '2026-05-13 15:32:50',
            ],
            [
                'key' => 'should_sweep',
                'value' => '0',
                'created_at' => '2026-06-22 11:02:05',
                'updated_at' => '2026-08-19 05:22:35',
            ],
            [
                'key' => 'enable_nomba_account_generation',
                'value' => '0',
                'created_at' => '2026-06-26 05:52:01',
                'updated_at' => '2026-06-26 05:55:01',
            ],
            [
                'key' => 'nomba_account_trigger',
                'value' => 'tier_1',
                'created_at' => '2026-06-26 05:52:01',
                'updated_at' => '2026-06-26 05:55:01',
            ],
        ];

        // Upsert matches by unique 'key' and updates values without primary key id conflicts
        DB::table('settings')->upsert(
            $settings,
            ['key'],
            ['value', 'updated_at', 'created_at']
        );
    }
}
