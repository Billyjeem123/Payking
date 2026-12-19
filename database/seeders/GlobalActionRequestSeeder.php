<?php
namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\GlobalActionRequest;
use App\Models\PassportApplication;
use App\Models\VisaApplication;
use App\Models\User;

class GlobalActionRequestSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Fetch an admin or default fallback user ID
        $admin = User::where('email', 'admin@reoncash.com')->first() ?? User::first();
        $adminId = $admin ? $admin->id : 1;

        // 2. Fetch sample application records
        $passportApp = PassportApplication::first();
        $visaApp     = VisaApplication::first();

        // -------------------------------------------------------------
        // SAMPLE 1: Visa Action Request (Pending User Response)
        // -------------------------------------------------------------
        if ($visaApp) {
            GlobalActionRequest::create([
                'module_type'      => 'visa',
                'requestable_type' => VisaApplication::class,
                'requestable_id'   => $visaApp->id,
                'user_id'          => $visaApp->user_id,
                'admin_id'         => $adminId,
                'title'            => 'Proof of Funds & Employment Clarification',
                'description'      => 'Our visa processing team requires updated financial statements and employment status confirmation to proceed with your consulate submission.',
                'form_fields'      => [
                    [
                        'id'       => 'field_0',
                        'type'     => 'file',
                        'label'    => 'Upload Stamped 6-Month Bank Statement',
                        'required' => true,
                        'options'  => [],
                    ],
                    [
                        'id'       => 'field_1',
                        'type'     => 'select',
                        'label'    => 'Current Primary Employment Status',
                        'required' => true,
                        'options'  => ['Full-Time Employed', 'Self-Employed / Business Owner', 'Contractor', 'Unemployed'],
                    ],
                    [
                        'id'       => 'field_2',
                        'type'     => 'boolean',
                        'label'    => 'Have you ever had a visa application rejected by a Schengen country?',
                        'required' => true,
                        'options'  => [],
                    ],
                    [
                        'id'       => 'field_3',
                        'type'     => 'textarea',
                        'label'    => 'Provide a brief explanation of the intended travel purpose and itinerary details.',
                        'required' => false,
                        'options'  => [],
                    ],
                ],
                'user_responses'   => null,
                'status'           => 'pending',
                'submitted_at'     => null,
            ]);

            // Sync application status to action_required
            $visaApp->update(['status' => 'action_required']);
        }

        // -------------------------------------------------------------
        // SAMPLE 2: Passport Action Request (Already Submitted by User)
        // -------------------------------------------------------------
        if ($passportApp) {
            GlobalActionRequest::create([
                'module_type'      => 'passport',
                'requestable_type' => PassportApplication::class,
                'requestable_id'   => $passportApp->id,
                'user_id'          => $passportApp->applied_user_id ?? $passportApp->user_id ?? 1,
                'admin_id'         => $adminId,
                'title'            => 'Updated Utility Bill & Identity Clearance',
                'description'      => 'Please resubmit a clearer proof of address and answer security screening questions to complete your vetting.',
                'form_fields'      => [
                    [
                        'id'       => 'field_0',
                        'type'     => 'file',
                        'label'    => 'Upload Recent Utility Bill (Electricity/Water)',
                        'required' => true,
                        'options'  => [],
                    ],
                    [
                        'id'       => 'field_1',
                        'type'     => 'boolean',
                        'label'    => 'Is your current residential address identical to your official NIN registration address?',
                        'required' => true,
                        'options'  => [],
                    ],
                    [
                        'id'       => 'field_2',
                        'type'     => 'text',
                        'label'    => 'Enter National Identification Number (NIN)',
                        'required' => true,
                        'options'  => [],
                    ],
                ],
                'user_responses'   => [
                    'field_0' => 'https://reoncash.com/storage/uploads/documents/utility_bill_jan2026.pdf',
                    'field_1' => 'Yes',
                    'field_2' => '55443322110',
                ],
                'status'           => 'submitted',
                'submitted_at'     => now()->subHours(2),
            ]);

            // Sync application status to ongoing
            $passportApp->update(['status' => 'ongoing']);
        }
    }
}
