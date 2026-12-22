<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Proposed database cleanup migration for PayKing feature consolidation.
 *
 * IMPORTANT: Review and approve before executing against any duplicated
 * ReonCash database. All tables listed below belong exclusively to removed
 * features and integrations. Shared wallet, transaction, customer, KYC,
 * reconciliation, notification, and audit tables are preserved.
 */
return new class extends Migration
{
    /**
     * Tables exclusively associated with removed features.
     * Ordered with child/dependent tables first to respect foreign keys.
     */
    private array $tablesToDrop = [
        // Bridge & Multi-Currency FX Ledger
        'bridge_webhook_events',
        'bridge_operations',
        'bridge_payouts',
        'bridge_deposits',
        'bridge_quotes',
        'bridge_accounts',
        'bridge_customers',
        'fx_rate_changes',
        'fx_conversions',
        'fx_quotes',
        'fx_rates',
        'ledger_entries',
        'currency_balances',

        // Visa & Passport
        'visa_application_timelines',
        'visa_application_documents',
        'visa_application_travelers',
        'visa_applications',
        'visa_pricing_tiers',
        'visa_types',
        'passport_transactions',
        'passport_application_stages',
        'passport_applications',
        'passport_eligibility_questions',
        'passport_pricing_tiers',
        'passport_services',
        'global_action_requests',

        // Eligibility & Travel
        'eligibility_assessments',
        'eligibility_questions',
        'eligibility_settings',
        'travel_purposes',
        'countries',

        // Flights (Wakanow)
        'flight_bookings',
        'flight_transactions',
        'airports',

        // Investments
        'investment_transactions',
        'investment_wallets',
        'user_investments',
        'investment_plans',

        // Quidax (Crypto Exchange / Swap / Wallets)
        'quidax_webhook_events',
        'quidax_transactions',
        'quidax_payment_addresses',
        'quidax_wallets',
        'quidax_master_wallets',
        'quidax_accounts',

        // Virtual Cards, Naira Cards, USDT Wallets, E-Pins (StrollWallet / ZiiroPay)
        'virtual_card_deletion_requests',
        'user_virtual_cards',
        'virtual_cards',
        'card_transactions',
        'naira_cards',
        'delivery_fees',
        'usdt_transactions',
        'usdt_wallets',
        'epin_permits',
        'epin_rates',
        'epin_providers',

        // Removed Payment Providers (Paystack, KoraPay, 9PSB)
        'paystack_transactions',
        'paystack_customers',
        'kora_pay_transactions',
        'nine_psb_transactions',

        // Referrals, Airtime-to-Cash, Buy Gift Cards, eSIM, Help Center
        'referral_rewards',
        'referrals',
        'airtime_to_cashes',
        'network_providers',
        'buy_gift_card_profits',
        'esims',
        'help_articles',
        'help_categories',
        'help_center_support_agents',
    ];

    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            foreach ($this->tablesToDrop as $table) {
                if (Schema::hasTable($table)) {
                    Schema::dropIfExists($table);
                }
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    public function down(): void
    {
        // Destructive cleanup migration — restore from pre-cleanup database backup if rollback is needed.
    }
};
