<?php

namespace Database\Seeders;

use App\Models\VisaApplication;
use App\Models\VisaApplicationDocument;
use App\Models\VisaApplicationTimeline;
use App\Models\VisaApplicationTraveler;
use App\Models\VisaPricingTier;
use App\Models\VisaType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class VisaFeatureSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            // Target User ID
            $userId = 1;

            // -------------------------------------------------------------
            // 1. SEED VISA TYPES & PRICING TIERS (ADMIN CONFIGURATIONS)
            // -------------------------------------------------------------

            // A. US Visitor Visa
            $usVisa = VisaType::updateOrCreate(
                ['country_code' => 'US', 'visa_name' => 'US Standard Visitor Visa'],
                [
                    'country_name'       => 'United States',
                    'validity'           => '10 Years',
                    'stay_per_entry'     => '180 Days',
                    'entry_type'         => 'Multiple',
                    'required_documents' => [
                        'Passport Photograph',
                        'Valid International Passport',
                        '6-Month Bank Statement',
                        'Employment Letter / CAC Certificate',
                        'Hotel & Travel Itinerary'
                    ],
                    'processing_summary' => 'Processing time is a government estimate, not a guarantee. ReonVisa does not control embassy approval timelines.',
                    'is_active'          => true,
                ]
            );

            $usStandardTier = VisaPricingTier::create([
                'visa_type_id'    => $usVisa->id,
                'tier_name'       => 'Standard',
                'amount'          => 450000.00,
                'processing_time' => '15 - 20 Days',
                'is_active'       => true,
            ]);

            $usExpressTier = VisaPricingTier::create([
                'visa_type_id'    => $usVisa->id,
                'tier_name'       => 'Express Priority',
                'amount'          => 750000.00,
                'processing_time' => '5 - 7 Days',
                'is_active'       => true,
            ]);

            // B. UK Tourism Visa
            $ukVisa = VisaType::updateOrCreate(
                ['country_code' => 'GB', 'visa_name' => 'UK Standard Visitor Visa'],
                [
                    'country_name'       => 'United Kingdom',
                    'validity'           => '6 Months',
                    'stay_per_entry'     => '180 Days',
                    'entry_type'         => 'Multiple',
                    'required_documents' => [
                        'Passport Photograph',
                        'Valid International Passport',
                        'Proof of Funds',
                        'Accommodation Details'
                    ],
                    'processing_summary' => 'UKVI standard processing time takes 3 to 6 weeks from biometric appointment.',
                    'is_active'          => true,
                ]
            );

            $ukStandardTier = VisaPricingTier::create([
                'visa_type_id'    => $ukVisa->id,
                'tier_name'       => 'Standard',
                'amount'          => 350000.00,
                'processing_time' => '10 - 15 Days',
                'is_active'       => true,
            ]);

            // C. Ghana Visitor Visa
            $ghVisa = VisaType::updateOrCreate(
                ['country_code' => 'GH', 'visa_name' => 'Ghana Entry Permit'],
                [
                    'country_name'       => 'Ghana',
                    'validity'           => '3 Months',
                    'stay_per_entry'     => '90 Days',
                    'entry_type'         => 'Single',
                    'required_documents' => [
                        'International Passport',
                        'Yellow Card'
                    ],
                    'processing_summary' => 'Fast track regional entry visa.',
                    'is_active'          => true,
                ]
            );

            $ghStandardTier = VisaPricingTier::create([
                'visa_type_id'    => $ghVisa->id,
                'tier_name'       => 'Standard',
                'amount'          => 85000.00,
                'processing_time' => '2 - 3 Days',
                'is_active'       => true,
            ]);

            // -------------------------------------------------------------
            // 2. SEED VISA APPLICATIONS FOR USER_ID = 2
            // -------------------------------------------------------------

            // Application 1: US Visitor Visa (Action Required Status)
            $app1 = VisaApplication::create([
                'application_reference' => 'RV-004821',
                'user_id'               => $userId,
                'visa_type_id'          => $usVisa->id,
                'pricing_tier_id'       => $usExpressTier->id,
                'total_amount'          => 750000.00,
                'status'                => 'action_required',
                'travel_info'           => [
                    'purpose_of_travel'   => 'Tourism',
                    'intended_arrival'   => '2026-11-15',
                    'intended_departure' => '2026-12-15',
                    'first_trip_to_us'   => true,
                ],
                'employment_info'       => [
                    'current_status'  => 'Employed',
                    'job_title'       => 'Senior Product Designer',
                    'company_name'    => 'SmartHub Ltd',
                    'company_address' => '12 Victor Odun Street, Lagos, Nigeria',
                ],
                'accommodation_info'    => [
                    'stay_type'     => 'With Friends & Family',
                    'host_name'     => 'John Doe',
                    'relationship'  => 'Brother',
                    'host_address'  => 'London, United Kingdom',
                    'host_email'    => 'john.doe@gmail.com',
                ],
                'admin_action_note'     => 'The passport photograph uploaded is blurry and fails embassy contrast standards. Please re-upload a clear passport photo.',
            ]);

            // Add Traveler for Application 1
            $traveler1 = VisaApplicationTraveler::create([
                'visa_application_id'  => $app1->id,
                'first_name'           => 'Victor John',
                'last_name'            => 'Olamide',
                'date_of_birth'        => '1995-04-12',
                'gender'               => 'Male',
                'passport_number'      => 'A23456237',
                'passport_issue_date'  => '2021-04-12',
                'passport_expiry_date' => '2031-04-12',
                'nationality'          => 'Nigerian',
            ]);

            // Documents for Application 1
            VisaApplicationDocument::create([
                'visa_application_id' => $app1->id,
                'traveler_id'         => $traveler1->id,
                'document_type'       => 'passport_page',
                'file_path'           => 'uploads/visas/passports/rv004821_passport.pdf',
                'verification_status' => 'verified',
            ]);

            VisaApplicationDocument::create([
                'visa_application_id' => $app1->id,
                'traveler_id'         => $traveler1->id,
                'document_type'       => 'passport_photo',
                'file_path'           => 'uploads/visas/photos/rv004821_photo.jpg',
                'verification_status' => 'rejected',
                'rejection_reason'    => 'Image resolution too low and blurry.',
            ]);

            // Timelines for Application 1
            VisaApplicationTimeline::create([
                'visa_application_id' => $app1->id,
                'title'               => 'Submitted & Paid',
                'status_state'        => 'success',
                'description'         => 'Application payment of ₦750,000 confirmed.',
                'event_date'          => '2026-08-12 10:30:00',
            ]);

            VisaApplicationTimeline::create([
                'visa_application_id' => $app1->id,
                'title'               => 'ReonVisa Review',
                'status_state'        => 'danger',
                'description'         => 'Action required: Passport photograph rejected.',
                'event_date'          => '2026-08-14 14:15:00',
            ]);

            VisaApplicationTimeline::create([
                'visa_application_id' => $app1->id,
                'title'               => 'Government Review',
                'status_state'        => 'pending',
                'description'         => 'Awaiting document correction before submission.',
                'event_date'          => '2026-08-14 14:15:00',
            ]);


            // Application 2: UK Visitor Visa (In Review Status)
            $app2 = VisaApplication::create([
                'application_reference' => 'RV-005119',
                'user_id'               => $userId,
                'visa_type_id'          => $ukVisa->id,
                'pricing_tier_id'       => $ukStandardTier->id,
                'total_amount'          => 350000.00,
                'status'                => 'in_review',
                'travel_info'           => [
                    'purpose_of_travel'   => 'Business & Conference',
                    'intended_arrival'   => '2026-10-01',
                    'intended_departure' => '2026-10-10',
                ],
                'admin_action_note'     => null,
            ]);

            VisaApplicationTraveler::create([
                'visa_application_id'  => $app2->id,
                'first_name'           => 'Victor John',
                'last_name'            => 'Olamide',
                'date_of_birth'        => '1995-04-12',
                'gender'               => 'Male',
                'passport_number'      => 'A23456237',
                'nationality'          => 'Nigerian',
            ]);

            VisaApplicationTimeline::create([
                'visa_application_id' => $app2->id,
                'title'               => 'Submitted & Paid',
                'status_state'        => 'success',
                'description'         => 'Application submitted successfully.',
                'event_date'          => '2026-09-01 09:00:00',
            ]);

            VisaApplicationTimeline::create([
                'visa_application_id' => $app2->id,
                'title'               => 'ReonVisa Review',
                'status_state'        => 'info',
                'description'         => 'Application documents are currently being audited by our visa specialists.',
                'event_date'          => '2026-09-02 11:20:00',
            ]);
        });
    }
}
