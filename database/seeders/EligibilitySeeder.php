<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Country;
use App\Models\TravelPurpose;
use App\Models\EligibilitySetting;
use App\Models\EligibilityQuestion;
use App\Models\EligibilityAssessment;
use App\Models\User;

class EligibilitySeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Countries
        $countries = [
            ['name' => 'Nigeria', 'code' => 'NG', 'flag_icon_url' => 'https://flagsapi.com/NG/flat/64.png'],
            ['name' => 'United States', 'code' => 'US', 'flag_icon_url' => 'https://flagsapi.com/US/flat/64.png'],
            ['name' => 'United Kingdom', 'code' => 'GB', 'flag_icon_url' => 'https://flagsapi.com/GB/flat/64.png'],
            ['name' => 'Canada', 'code' => 'CA', 'flag_icon_url' => 'https://flagsapi.com/CA/flat/64.png'],
            ['name' => 'Schengen Area (Europe)', 'code' => 'EU', 'flag_icon_url' => 'https://flagsapi.com/EU/flat/64.png'],
        ];

        foreach ($countries as $c) {
            Country::updateOrCreate(['code' => $c['code']], $c);
        }

        // 2. Seed Travel Purposes
        $purposes = ['Tourism', 'Business', 'Study', 'Work', 'Visit Family/Friends', 'Transit', 'Other'];
        foreach ($purposes as $p) {
            TravelPurpose::updateOrCreate(['title' => $p], ['title' => $p]);
        }

        // 3. Seed Assessment Fee Setting (₦8,900)
        EligibilitySetting::updateOrCreate(['id' => 1], [
            'assessment_fee' => 8900.00,
            'currency'       => 'NGN',
            'description'    => 'Full Country Entry Requirement Audit & Document Preparation Checklist',
        ]);

        // 4. Seed Graded Eligibility Questionnaire (US Destination)
        $usCountry = Country::where('code', 'US')->first();
        if ($usCountry) {
            EligibilityQuestion::updateOrCreate(
                ['destination_country_id' => $usCountry->id],
                [
                    'title'                 => 'United States B1/B2 Tourist Visa Eligibility Checklist',
                    'description'           => 'Automated screening for financial stability, employment ties, and travel history.',
                    'pass_score_percentage' => 70,
                    'is_active'             => true,
                    'questions_schema'      => [
                        [
                            'id'             => 'q_0',
                            'question'       => 'Do you currently have a stable job or registered business in your country of residence?',
                            'correct_answer' => 'Yes',
                            'points'         => 30,
                            'is_critical'    => false,
                        ],
                        [
                            'id'             => 'q_1',
                            'question'       => 'Can you provide stamped bank statements showing sufficient funds for travel?',
                            'correct_answer' => 'Yes',
                            'points'         => 30,
                            'is_critical'    => false,
                        ],
                        [
                            'id'             => 'q_2',
                            'question'       => 'Have you ever been deported, removed, or overstayed a visa in any country?',
                            'correct_answer' => 'No',
                            'points'         => 40,
                            'is_critical'    => true, // Disqualifies instantly if wrong
                        ],
                    ],
                ]
            );
        }

        // 5. Seed Sample User Assessments
        $user = User::first() ?? User::factory()->create();
        $ngCountry = Country::where('code', 'NG')->first();

        if ($user && $usCountry && $ngCountry) {
            // Highly Eligible Assessment Sample (95% Score)
            EligibilityAssessment::updateOrCreate(
                ['reference' => 'ELIG-009821'],
                [
                    'user_id'                => $user->id,
                    'citizenship_country_id' => $ngCountry->id,
                    'destination_country_id' => $usCountry->id,
                    'travel_purpose'         => 'Tourism',
                    'travel_date'            => '2026-12-15',
                    'user_answers'           => [
                        'q_0' => 'Yes',
                        'q_1' => 'Yes',
                        'q_2' => 'No',
                    ],
                    'fee_paid'               => 8900.00,
                    'calculated_score'       => 95,
                    'passed_eligibility'     => true,
                    'status'                 => 'eligible',
                ]
            );

            // Ineligible Assessment Sample (Failed score)
            EligibilityAssessment::updateOrCreate(
                ['reference' => 'ELIG-003411'],
                [
                    'user_id'                => $user->id,
                    'citizenship_country_id' => $ngCountry->id,
                    'destination_country_id' => $usCountry->id,
                    'travel_purpose'         => 'Business',
                    'travel_date'            => '2026-11-01',
                    'user_answers'           => [
                        'q_0' => 'No',
                        'q_1' => 'No',
                        'q_2' => 'Yes',
                    ],
                    'fee_paid'               => 8900.00,
                    'calculated_score'       => 0,
                    'passed_eligibility'     => false,
                    'status'                 => 'ineligible',
                ]
            );
        }
    }
}
