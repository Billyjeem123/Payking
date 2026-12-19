<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\PassportService;
use App\Models\PassportPricingTier;
use App\Models\PassportEligibilityQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PassportTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Safely disable foreign keys and truncate outside of any active transaction
        Schema::disableForeignKeyConstraints();
        PassportEligibilityQuestion::truncate();
        PassportPricingTier::truncate();
        PassportService::truncate();
        Schema::enableForeignKeyConstraints();

        // 2. Perform DB insertions inside the transaction
        DB::transaction(function () {

            // -----------------------------------------------------------------
            // 1. Apply For New Passport (Nigeria)
            // -----------------------------------------------------------------
            $newPassport = PassportService::create([
                'id'                  => 1,
                'country_name'        => 'Nigeria',
                'country_code'        => 'NG',
                'service_category'    => 'Apply For New Passport',
                'passport_type'       => 'Standard Passport',
                'page_options'        => ['32 Pages', '64 Pages'],
                'target_regions'      => [],
                'investment_brackets' => [],
                'required_documents'  => ['Passport Page', 'Applicant Photo', 'Bank Statement'],
                'is_active'           => true,
            ]);

            $newPassport->pricingTiers()->createMany([
                [
                    'tier_name'       => 'Standard (32 Page)',
                    'renewal_fee'     => 25000.00,
                    'processing_fee'  => 25000.00,
                    'total_amount'    => 50000.00,
                    'processing_time' => '10-15 Working Days',
                    'is_active'       => true,
                ],
                [
                    'tier_name'       => 'Expedited (64 Page)',
                    'renewal_fee'     => 45000.00,
                    'processing_fee'  => 35000.00,
                    'total_amount'    => 80000.00,
                    'processing_time' => '3-5 Working Days',
                    'is_active'       => true,
                ],
            ]);

            // -----------------------------------------------------------------
            // 2. Renew Passport (Nigeria)
            // -----------------------------------------------------------------
            $renewPassport = PassportService::create([
                'id'                  => 2,
                'country_name'        => 'Nigeria',
                'country_code'        => 'NG',
                'service_category'    => 'Renew Passport',
                'passport_type'       => 'Standard Passport',
                'page_options'        => ['32 Pages', '64 Pages'],
                'target_regions'      => [],
                'investment_brackets' => [],
                'required_documents'  => ['Current Passport Page', 'Applicant Photo', 'Bank Statement'],
                'is_active'           => true,
            ]);

            $renewPassport->pricingTiers()->createMany([
                [
                    'tier_name'       => 'Standard - 32 Pages',
                    'renewal_fee'     => 225000.00,
                    'processing_fee'  => 225000.00,
                    'total_amount'    => 450000.00,
                    'processing_time' => '7-10 Working Days',
                    'is_active'       => true,
                ],
                [
                    'tier_name'       => 'Expedited - 64 Pages',
                    'renewal_fee'     => 300000.00,
                    'processing_fee'  => 250000.00,
                    'total_amount'    => 550000.00,
                    'processing_time' => '2-4 Working Days',
                    'is_active'       => true,
                ],
            ]);

            // -----------------------------------------------------------------
            // 3. Second Citizenship / Passport (CBI)
            // -----------------------------------------------------------------
            $cbiPassport = PassportService::create([
                'id'                  => 3,
                'country_name'        => 'United States of America',
                'country_code'        => 'US',
                'service_category'    => 'Second Citizenship / Passport',
                'passport_type'       => 'CBI Investment Passport',
                'page_options'        => ['Standard Booklet'],
                'target_regions'      => [
                    'United States of America',
                    'Caribbean (St. Kitts, Grenada)',
                    'Europe (Malta, Cyprus)'
                ],
                'investment_brackets' => [
                    'Under $100,000',
                    '$100,000 - $250,000',
                    '$250,000 - $500,000',
                    '$500,000+'
                ],
                'required_documents'  => [
                    'Passport Page',
                    'Birth Certificate',
                    'Proof of Address',
                    'Police Clearance Certificate',
                    'Bank Statement'
                ],
                'is_active'           => true,
            ]);

            $cbiPassport->pricingTiers()->createMany([
                [
                    'tier_name'       => 'Investment Tier (<$100k)',
                    'renewal_fee'     => 350000.00,
                    'processing_fee'  => 100000.00,
                    'total_amount'    => 450000.00,
                    'processing_time' => '30-60 Days',
                    'is_active'       => true,
                ],
                [
                    'tier_name'       => 'Investment Tier ($100k-$250k)',
                    'renewal_fee'     => 600000.00,
                    'processing_fee'  => 250000.00,
                    'total_amount'    => 850000.00,
                    'processing_time' => '30-45 Days',
                    'is_active'       => true,
                ],
            ]);

            $cbiPassport->eligibilityQuestions()->createMany([
                [
                    'question_text' => 'Have you ever been convicted of a serious criminal offence?',
                    'reject_if'     => true,
                ],
                [
                    'question_text' => 'Are you currently subject to international sanctions?',
                    'reject_if'     => true,
                ],
                [
                    'question_text' => 'Do you currently hold a valid passport?',
                    'reject_if'     => false,
                ],
            ]);

        });
    }
}
