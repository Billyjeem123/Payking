<?php
namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use App\Models\PassportService;
use App\Models\PassportApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PassportApplicationSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Disable foreign key constraints during table cleanup
        Schema::disableForeignKeyConstraints();
        DB::table('passport_application_stages')->truncate();
        PassportApplication::truncate();
        Schema::enableForeignKeyConstraints();

        // Retrieve existing service IDs created by PassportTypeSeeder
        $newPassportService   = PassportService::where('service_category', 'Apply For New Passport')->first();
        $renewPassportService = PassportService::where('service_category', 'Renew Passport')->first();
        $cbiPassportService   = PassportService::where('service_category', 'Second Citizenship / Passport')->first();

        DB::transaction(function () use ($newPassportService, $renewPassportService, $cbiPassportService) {

            // =========================================================================
            // CATEGORY 1: APPLY FOR NEW PASSPORT (2 Records)
            // =========================================================================

            $user = User::first();
            // Record 1: John Victor - Standard New Passport
            $app1 = PassportApplication::create([
                'reference'               => 'PAS-2026-004121',
                'passport_service_id'     => $newPassportService?->id,
                'first_name'              => 'John',
                'middle_name'             => 'John',
                'last_name'               => 'Victor',
                'user_id'                 => $user?->id ?? 1,
                'user_email'              => 'johnvictor@gmail.com',
                'user_phone'              => '+234 902033222',
                'date_of_birth'           => '2002-04-12',
                'gender'                  => 'Male',
                'place_of_birth'          => 'Lagos, Nigeria',
                'nationality'             => 'Nigeria',
                'state_of_origin'         => 'Osun State',
                'lga'                     => 'Alimosho',
                'residential_address'     => '4, Allen Avenue, Ikeja, Lagos State',
                'nin_number'              => '12345678901',
                'service_category'       => 'Apply For New Passport',
                'passport_type'          => 'Standard Passport (32 Page)',
                'processing_type'         => 'Standard Speed',
                'government_fee'          => 25000.00,
                'processing_fee'          => 25000.00,
                'amount_paid'             => 50000.00,
                'status'                  => 'pending',
                'submitted_documents'     => ['Passport Page', 'Applicant Photo', 'Bank Statement'],
                'created_at'              => '2026-10-02 14:32:10',
            ]);

            $this->seedTrackingStages($app1, 'in_progress');

            // Record 2: Emeka Nwosu - Expedited New Passport
            $app2 = PassportApplication::create([
                'reference'               => 'PAS-2026-004124',
                'passport_service_id'     => $newPassportService?->id,
                'first_name'              => 'Emeka',
                'middle_name'             => 'Chidi',
                'last_name'               => 'Nwosu',
                'user_email'              => 'emeka.nwosu@gmail.com',
                'user_phone'              => '+234 7055667788',
                'date_of_birth'           => '1996-08-20',
                'gender'                  => 'Male',
                'place_of_birth'          => 'Enugu, Nigeria',
                'nationality'             => 'Nigeria',
                'state_of_origin'         => 'Enugu State',
                'lga'                     => 'Enugu North',
                'residential_address'     => '18, Independence Layout, Enugu',
                'nin_number'              => '98765432109',
                'service_category'       => 'Apply For New Passport',
                'passport_type'          => 'Standard Passport (64 Page)',
                'processing_type'         => 'Expedited Speed',
                'government_fee'          => 45000.00,
                'processing_fee'          => 35000.00,
                'amount_paid'             => 80000.00,
                'status'                  => 'pending',
                'submitted_documents'     => ['Passport Page', 'Applicant Photo', 'Bank Statement'],
                'created_at'              => '2026-10-03 16:05:12',
            ]);

            $this->seedTrackingStages($app2, 'pending');

            // =========================================================================
            // CATEGORY 2: RENEW PASSPORT (2 Records)
            // =========================================================================

            // Record 3: David Chukwu Okafor - Expedited Renewal (Action Required)
            $app3 = PassportApplication::create([
                'reference'               => 'REN-2026-008421',
                'passport_service_id'     => $renewPassportService?->id,
                'first_name'              => 'David',
                'middle_name'             => 'Chukwu',
                'last_name'               => 'Okafor',
                'user_email'              => 'david.okafor@gmail.com',
                'user_phone'              => '+234 8012345678',
                'date_of_birth'           => '1992-05-14',
                'gender'                  => 'Male',
                'nationality'             => 'Nigeria',
                'residential_address'     => '11, Allen Avenue Close, Ikeja, Lagos',
                'current_passport_number' => 'A12345678',
                'passport_issuing_date'   => '2016-04-12',
                'passport_expiring_date'  => '2026-04-12',
                'nin_number'              => '12345689012',
                'service_category'       => 'Renew Passport',
                'passport_type'          => 'Standard Passport (64 Page)',
                'processing_type'         => 'Expedited Speed',
                'government_fee'          => 225000.00,
                'processing_fee'          => 225000.00,
                'amount_paid'             => 450000.00,
                'status'                  => 'action_required',
                'submitted_documents'     => ['Current Passport Page', 'Applicant Photo', 'Bank Statement'],
                'admin_remarks'           => 'Your passport page upload is blurry. Please re-upload a clear scanned document.',
                'created_at'              => '2026-10-01 09:15:00',
            ]);

            $this->seedTrackingStages($app3, 'action_required');

            // Record 4: Amina Bello - Standard Renewal (Approved)
            $app4 = PassportApplication::create([
                'reference'               => 'REN-2026-008430',
                'passport_service_id'     => $renewPassportService?->id,
                'first_name'              => 'Amina',
                'middle_name'             => 'Fatima',
                'last_name'               => 'Bello',
                'user_email'              => 'amina.bello@gmail.com',
                'user_phone'              => '+234 8033445566',
                'date_of_birth'           => '1994-11-03',
                'gender'                  => 'Female',
                'nationality'             => 'Nigeria',
                'residential_address'     => '22, Maitama District, Abuja',
                'current_passport_number' => 'B98765432',
                'passport_issuing_date'   => '2016-10-01',
                'passport_expiring_date'  => '2026-10-01',
                'nin_number'              => '55443322110',
                'service_category'       => 'Renew Passport',
                'passport_type'          => 'Standard Passport (32 Page)',
                'processing_type'         => 'Standard Speed',
                'government_fee'          => 225000.00,
                'processing_fee'          => 225000.00,
                'amount_paid'             => 450000.00,
                'status'                  => 'approved',
                'submitted_documents'     => ['Current Passport Page', 'Applicant Photo', 'Bank Statement'],
                'created_at'              => '2026-09-25 11:10:00',
            ]);

            $this->seedTrackingStages($app4, 'completed');

            // =========================================================================
            // CATEGORY 3: SECOND CITIZENSHIP / CBI (2 Records)
            // =========================================================================

            // Record 5: John Victor - USA Second Citizenship (Approved)
            $app5 = PassportApplication::create([
                'reference'               => 'CBI-2026-009102',
                'passport_service_id'     => $cbiPassportService?->id,
                'first_name'              => 'John',
                'middle_name'             => 'John',
                'last_name'               => 'Victor',
                'user_email'              => 'johnvictor@gmail.com',
                'user_phone'              => '+234 902033222',
                'date_of_birth'           => '2002-04-12',
                'gender'                  => 'Male',
                'nationality'             => 'Nigeria',
                'current_passport_number' => 'A12345678',
                'passport_issuing_date'   => '2022-04-12',
                'passport_expiring_date'  => '2032-04-12',
                'service_category'       => 'Second Citizenship / Passport',
                'passport_type'          => 'CBI Investment Passport',
                'processing_type'         => 'Investment Tier (<$100k)',
                'government_fee'          => 350000.00,
                'processing_fee'          => 100000.00,
                'amount_paid'             => 450000.00,
                'status'                  => 'approved',
                'submitted_documents'     => [
                    'Passport Page',
                    'Birth Certificate',
                    'Proof of Address',
                    'Police Clearance Certificate',
                    'Bank Statement'
                ],
                'cbi_details'             => [
                    'target_region'          => 'United States of America',
                    'investment_budget'      => 'Under $100,000',
                    'dual_citizenship_held'  => 'No',
                    'screening_answers'      => [
                        'Have you ever been convicted of a serious criminal offence?' => 'No',
                        'Are you currently subject to international sanctions?' => 'No',
                        'Do you currently hold a valid passport?' => 'Yes',
                    ]
                ],
                'created_at'              => '2026-09-28 11:20:45',
            ]);

            $this->seedTrackingStages($app5, 'completed');

            // Record 6: Tariq Al-Hassan - Caribbean Second Citizenship (Pending)
            $app6 = PassportApplication::create([
                'reference'               => 'CBI-2026-009105',
                'passport_service_id'     => $cbiPassportService?->id,
                'first_name'              => 'Tariq',
                'middle_name'             => 'Ibrahim',
                'last_name'               => 'Al-Hassan',
                'user_email'              => 'tariq.alhassan@gmail.com',
                'user_phone'              => '+234 8129988776',
                'date_of_birth'           => '1988-03-15',
                'gender'                  => 'Male',
                'nationality'             => 'Nigeria',
                'current_passport_number' => 'C44332211',
                'passport_issuing_date'   => '2021-01-10',
                'passport_expiring_date'  => '2031-01-10',
                'service_category'       => 'Second Citizenship / Passport',
                'passport_type'          => 'CBI Investment Passport',
                'processing_type'         => 'Investment Tier ($100k-$250k)',
                'government_fee'          => 600000.00,
                'processing_fee'          => 250000.00,
                'amount_paid'             => 850000.00,
                'status'                  => 'pending',
                'submitted_documents'     => [
                    'Passport Page',
                    'Birth Certificate',
                    'Proof of Address',
                    'Police Clearance Certificate',
                    'Bank Statement'
                ],
                'cbi_details'             => [
                    'target_region'          => 'Caribbean (St. Kitts, Grenada)',
                    'investment_budget'      => '$100,000 - $250,000',
                    'dual_citizenship_held'  => 'No',
                    'screening_answers'      => [
                        'Have you ever been convicted of a serious criminal offence?' => 'No',
                        'Are you currently subject to international sanctions?' => 'No',
                        'Do you currently hold a valid passport?' => 'Yes',
                    ]
                ],
                'created_at'              => '2026-10-04 08:45:00',
            ]);

            $this->seedTrackingStages($app6, 'in_progress');

        });
    }

    /**
     * Helper to seed step-by-step application stage tracking history
     */
    private function seedTrackingStages(PassportApplication $application, string $progressState): void
    {
        $stages = [
            [
                'stage_title'       => 'Application Submitted & Fee Paid',
                'stage_description' => 'Your passport application and payment have been confirmed.',
                'sort_order'        => 1,
            ],
            [
                'stage_title'       => 'Document Verification',
                'stage_description' => 'Identity details and uploaded documents are undergoing verification.',
                'sort_order'        => 2,
            ],
            [
                'stage_title'       => 'Embassy / Immigration Processing',
                'stage_description' => 'Application file submitted to the government passport authorities.',
                'sort_order'        => 3,
            ],
            [
                'stage_title'       => 'Booklet Printing & Security Vetting',
                'stage_description' => 'Passport booklet printed and undergoing final quality checks.',
                'sort_order'        => 4,
            ],
            [
                'stage_title'       => 'Ready for Dispatch / Pickup',
                'stage_description' => 'Passport ready for collection or courier dispatch.',
                'sort_order'        => 5,
            ],
        ];

        foreach ($stages as $index => $stage) {
            $status = 'pending';
            $completedAt = null;

            if ($progressState === 'completed') {
                $status = 'completed';
                $completedAt = now()->subDays(5 - $index);
            } elseif ($progressState === 'in_progress') {
                if ($index == 0) {
                    $status = 'completed';
                    $completedAt = now()->subDays(2);
                } elseif ($index == 1) {
                    $status = 'in_progress';
                }
            } elseif ($progressState === 'action_required') {
                if ($index == 0) {
                    $status = 'completed';
                    $completedAt = now()->subDays(3);
                } elseif ($index == 1) {
                    $status = 'failed';
                }
            }

            $application->stages()->create([
                'stage_title'       => $stage['stage_title'],
                'stage_description' => $stage['stage_description'],
                'status'            => $status,
                'completed_at'      => $completedAt,
                'sort_order'        => $stage['sort_order'],
            ]);
        }
    }
}
