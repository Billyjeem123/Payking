<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        DB::table('model_has_permissions')->truncate();
        DB::table('role_has_permissions')->truncate();
        DB::table('permissions')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');

        $permissions = [
            // 1. User Operations & Access Control
            'view all users',
            'view user activity logs',
            'manage account deletions',
            'view kyc',
            'manage kyc',
            'manage kyc settings',
            'manage user roles',
            'manage permissions',

            // 2. Core Financials & Wallets
            'view all transactions',
            'view pending transactions',
            'view wallet overview',
            'fund user wallet',
            'view revenues',

            // 3. Gift Cards (Catalog, Buy & Sell)
            'manage giftcards',
            'view giftcard purchases',
            'manage sell giftcards',

            // 4. Crypto Operations
            'manage crypto setup',
            'view crypto transactions',
            'manage crypto providers',

            // 5. Cards (Virtual & Naira)
            'manage virtual cards',
            'manage naira cards',

            // 6. Help Center & Knowledge Base
            'manage help center',
            'manage help categories',

            // 7. Travel, Visa, Passport & Eligibility
            'manage visa applications',
            'manage visa settings',
            'manage passport applications',
            'manage passport settings',
            'view passport profitability',
            'manage eligibility',
            'manage eligibility settings',

            // 8. Investments
            'view all investments',
            'view pending investments',
            'manage investment plans',
            'fund investment profit',

            // 9. Dynamic Action Requests
            'manage action requests',
            'build action requests',

            // 10. Marketing & Engagement
            'send announcements',
            'manage banners',
            'view notifications',
            'view rewards',

            // 11. System Controls, Webhooks & Security
            'manage service providers',
            'view fraudulent transaction reports',
            'view webhook events',
            'manage settings',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }

        $this->command->info('Permissions seeded successfully (' . count($permissions) . ' permissions).');
    }
}
