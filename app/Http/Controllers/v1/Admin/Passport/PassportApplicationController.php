<?php

namespace App\Http\Controllers\v1\Admin\Passport;

use App\Http\Controllers\Controller;
use App\Models\PassportApplication;
use App\Models\PassportApplicationStage;
use App\Notifications\PassportApplicationStatusUpdatedNotification;
use App\Notifications\PassportStageUpdatedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PassportApplicationController extends Controller
{
    /**
     * Render Passport Applications Management Dashboard
     */
    public function index(Request $request)
    {
        $currentRoute = $request->route()->getName();
        $activeTab = 'all';

        if ($currentRoute === 'admin.passport.pending') {
            $activeTab = 'pending';
        } elseif ($currentRoute === 'admin.passport.ongoing') {
            $activeTab = 'ongoing';
        } elseif ($currentRoute === 'admin.passport.action_required') {
            $activeTab = 'action_required';
        } elseif ($currentRoute === 'admin.passport.approved') {
            $activeTab = 'approved';
        }

        return view('dashboard.passport.applications', [
            'page_title' => 'Passport Applications Management',
            'active_tab' => $activeTab,
        ]);
    }

    /**
     * DataTables AJAX Endpoint querying database dynamically
     */
    public function getApplicationsData001(Request $request): JsonResponse
    {
        $statusFilter = $request->get('status', 'all');

        $query = PassportApplication::with(['stages', 'service']);

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        $applications = $query->latest()->get();

        return response()->json([
            'draw'            => intval($request->get('draw', 1)),
            'recordsTotal'    => $applications->count(),
            'recordsFiltered' => $applications->count(),
            'data'            => $applications->map(function ($row) {
                // Status Badge Construction
                $statusBadge = match($row->status) {
                    'pending'         => '<span class="badge bg-warning text-dark"><i class="uil-clock me-1"></i>Pending Review</span>',
                    'action_required' => '<span class="badge bg-danger"><i class="uil-exclamation-triangle me-1"></i>Action Required</span>',
                    'approved'        => '<span class="badge bg-success"><i class="uil-check-circle me-1"></i>Approved</span>',
                    default           => '<span class="badge bg-secondary">Unknown</span>',
                };

                // Prepare Payload for Detail View Modal
                $payload = [
                    'id'               => $row->id,
                    'reference'        => $row->reference,
                    'user_name'        => $row->full_name,
                    'user_email'       => $row->user_email,
                    'user_phone'       => $row->user_phone,
                    'service_category' => $row->service_category,
                    'passport_type'    => $row->passport_type,
                    'processing_type'  => $row->processing_type,
                    'government_fee'   => (float) $row->government_fee,
                    'processing_fee'   => (float) $row->processing_fee,
                    'amount_paid'      => (float) $row->amount_paid,
                    'status'           => $row->status,
                    'documents'        => $row->submitted_documents ?? [],
                    'cbi_details'      => $row->cbi_details,
                    'tracking_stages'  => $row->stages->map(fn($s) => [
                        'id'          => $s->id,
                        'title'       => $s->stage_title,
                        'description' => $s->stage_description,
                        'status'      => $s->status,
                        'completed_at'=> $s->completed_at ? $s->completed_at->format('M d, Y h:i A') : null,
                    ]),
                ];

                return [
                    'id'        => $row->id,
                    'reference' => sprintf('<span class="fw-bold text-dark">%s</span><br><small class="text-muted">%s</small>', e($row->reference), $row->created_at->format('Y-m-d H:i:s')),
                    'applicant' => sprintf('<strong>%s</strong><br><small>%s | %s</small>', e($row->full_name), e($row->user_email), e($row->user_phone)),
                    'service'   => sprintf('<span class="fw-bold text-primary">%s</span><br><small class="text-muted">%s (%s)</small>', e($row->service_category), e($row->passport_type), e($row->processing_type)),
                    'amount'    => sprintf('<strong>₦%s</strong><br><small class="text-muted">Govt: ₦%s + Process: ₦%s</small>',
                        number_format($row->amount_paid),
                        number_format($row->government_fee),
                        number_format($row->processing_fee)
                    ),
                    'status'    => $statusBadge,
                    'actions'   => sprintf(
                        '<button type="button" class="btn btn-sm btn-info view-application me-1" data-id="%s" data-payload=\'%s\'>
                            <i class="uil-eye"></i> View
                        </button>
                        <button type="button" class="btn btn-sm btn-primary update-status-btn" data-id="%s" data-status="%s">
                            <i class="uil-edit"></i> Status
                        </button>',
                        $row->id,
                        e(json_encode($payload)),
                        $row->id,
                        $row->status
                    ),
                ];
            })
        ]);
    }

    public function getApplicationsData(Request $request): JsonResponse
    {
        $statusFilter = $request->get('status', 'all');

        $query = PassportApplication::with(['stages', 'service', 'applicantUser']);

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        $applications = $query->latest()->get();

        return response()->json([
            'draw'            => intval($request->get('draw', 1)),
            'recordsTotal'    => $applications->count(),
            'recordsFiltered' => $applications->count(),
            'data'            => $applications->map(function ($row) {
                $statusBadge = match($row->status) {
                    'pending'         => '<span class="badge bg-warning text-dark"><i class="uil-clock me-1"></i>Pending Review</span>',
                    'ongoing'         => '<span class="badge bg-info text-white"><i class="uil-process me-1"></i>In Progress / Ongoing</span>',
                    'action_required' => '<span class="badge bg-danger"><i class="uil-exclamation-triangle me-1"></i>Action Required</span>',
                    'approved'        => '<span class="badge bg-success"><i class="uil-check-circle me-1"></i>Approved</span>',
                    default           => '<span class="badge bg-secondary">Unknown</span>',
                };

                $payload = [
                    'id'               => $row->id,
                    'reference'        => $row->reference,
                    'user_id'  => $row->user_id,
                    'user_name'        => $row->full_name,
                    'user_email'       => $row->user_email,
                    'user_phone'       => $row->user_phone,
                    'service_category' => $row->service_category,
                    'passport_type'    => $row->passport_type,
                    'processing_type'  => $row->processing_type,
                    'government_fee'   => (float) $row->government_fee,
                    'processing_fee'   => (float) $row->processing_fee,
                    'amount_paid'      => (float) $row->amount_paid,
                    'status'           => $row->status,
                    'documents'        => $row->submitted_documents ?? [],
                    'cbi_details'      => $row->cbi_details,
                    'tracking_stages'  => $row->stages->map(fn($s) => [
                        'id'          => $s->id,
                        'title'       => $s->stage_title,
                        'description' => $s->stage_description,
                        'status'      => $s->status,
                        'completed_at'=> $s->completed_at ? $s->completed_at->format('M d, Y h:i A') : null,
                    ]),
                ];

                return [
                    'id'        => $row->id,
                    'reference' => sprintf('<span class="fw-bold text-dark">%s</span><br><small class="text-muted">%s</small>', e($row->reference), $row->created_at->format('Y-m-d H:i:s')),
                    'applicant' => sprintf('<strong>%s</strong><br><small>%s | %s</small>', e($row->full_name), e($row->user_email), e($row->user_phone)),
                    'service'   => sprintf('<span class="fw-bold text-primary">%s</span><br><small class="text-muted">%s (%s)</small>', e($row->service_category), e($row->passport_type), e($row->processing_type)),
                    'amount'    => sprintf('<strong>₦%s</strong><br><small class="text-muted">Govt: ₦%s + Process: ₦%s</small>',
                        number_format($row->amount_paid),
                        number_format($row->government_fee),
                        number_format($row->processing_fee)
                    ),
                    'status'    => $statusBadge,
                    'actions'   => sprintf(
                        '<button type="button" class="btn btn-sm btn-info view-application me-1" data-id="%s" data-payload=\'%s\'>
                        <i class="uil-eye"></i> View
                    </button>
                    <button type="button" class="btn btn-sm btn-primary update-status-btn" data-id="%s" data-status="%s">
                        <i class="uil-edit"></i> Status
                    </button>',
                        $row->id,
                        e(json_encode($payload)),
                        $row->id,
                        $row->status
                    ),
                ];
            })
        ]);
    }

    /**
     * Update application status dynamically
     */
    public function updateStatus001(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'application_id' => 'required|exists:passport_applications,id',
            'status'         => 'required|in:pending,action_required,approved',
            'remarks'        => 'nullable|string',
        ]);

        $app = PassportApplication::findOrFail($validated['application_id']);
        $app->update([
            'status'        => $validated['status'],
            'admin_remarks' => $validated['remarks'] ?? $app->admin_remarks,
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Application status updated successfully.',
        ]);
    }


    public function updateStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'application_id' => 'required|exists:passport_applications,id',
            'status'         => 'required|in:pending,action_required,approved,ongoing',
            'remarks'        => 'nullable|string',
        ]);

        $app = PassportApplication::findOrFail($validated['application_id']);
        $app->update([
            'status'        => $validated['status'],
            'admin_remarks' => $validated['remarks'] ?? $app->admin_remarks,
        ]);

        // Auto-Sync Logic: If admin sets overall status to Approved, mark all pipeline stages completed
        if ($validated['status'] === 'approved') {
            $app->stages()->update([
                'status'       => 'completed',
                'completed_at' => now(),
            ]);
        }

        // Send Mail & Database Notification to the user
        if ($user = $app->user) {
            $user->notify(new PassportApplicationStatusUpdatedNotification(
                $user,
                $app,
                $validated['status'],
                $validated['remarks'] ?? null
            ));
        }

        return response()->json([
            'status'  => true,
            'message' => 'Application status updated successfully.',
        ]);
    }


    /**
     * Update dynamic tracking stage progress
     */
    public function updateStage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'stage_id' => 'required|exists:passport_application_stages,id',
            'status'   => 'required|in:pending,in_progress,completed,failed',
        ]);

        $stage = PassportApplicationStage::findOrFail($validated['stage_id']);
        $stage->update([
            'status'       => $validated['status'],
            'completed_at' => $validated['status'] === 'completed' ? now() : null,
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Processing stage updated successfully.',
        ]);
    }

    /**
     * Render Profitability Dashboard View
     */
    public function profitabilityIndex()
    {
        return view('dashboard.passport.profitability', [
            'page_title' => 'Passport Renewal Profitability Analytics',
        ]);
    }

    /**
     * Dynamic DataTables AJAX Endpoint returning profitability breakdown
     */
    public function getProfitabilityData(Request $request): JsonResponse
    {
        $applications = PassportApplication::latest()->get();

        return response()->json([
            'draw'            => intval($request->get('draw', 1)),
            'recordsTotal'    => $applications->count(),
            'recordsFiltered' => $applications->count(),
            'data'            => $applications->map(function ($row) {
                $totalCharged = (float) $row->amount_paid;
                $processingFee = (float) $row->processing_fee;
                $marginPercent = $totalCharged > 0 ? round(($processingFee / $totalCharged) * 100, 1) : 0;

                return [
                    'reference'      => sprintf('<span class="fw-bold text-dark">%s</span><br><small class="text-muted">%s</small>', e($row->reference), $row->created_at->format('Y-m-d H:i:s')),
                    'user_name'      => e($row->full_name),
                    'tier_name'      => sprintf('<span class="fw-bold text-primary">%s</span><br><small class="text-muted">%s</small>', e($row->service_category), e($row->passport_type)),
                    'government_fee' => '₦' . number_format($row->government_fee),
                    'processing_fee' => '<strong class="text-success">₦' . number_format($row->processing_fee) . '</strong>',
                    'total_charged'  => '<strong>₦' . number_format($row->amount_paid) . '</strong>',
                    'profit_margin'  => sprintf('<span class="badge bg-soft-success text-success fw-bold">%s%% Margin</span>', $marginPercent),
                ];
            })
        ]);
    }


    /**
     * Render Passport Stages Management View
     */
    public function stagesIndex()
    {
        $services = \App\Models\PassportService::where('is_active', true)->get();

        return view('dashboard.passport.stages', [
            'page_title' => 'Passport Processing Stages Pipeline',
            'services'   => $services,
        ]);
    }

    /**
     * DataTables AJAX Endpoint returning all configured default processing stages grouped by service
     */
    public function getStagesData(Request $request): JsonResponse
    {
        $serviceId = $request->get('passport_service_id');

        $query = \App\Models\PassportService::with(['pricingTiers']);

        if ($serviceId) {
            $query->where('id', $serviceId);
        }

        $services = $query->get();

        $rows = collect();

        foreach ($services as $service) {
            // Default stages definition mapped to service configurations
            $defaultPipeline = [
                1 => 'Application Submitted & Fee Paid',
                2 => 'Document Verification & Vetting',
                3 => 'Embassy / Immigration Processing',
                4 => 'Booklet Printing & Security Check',
                5 => 'Ready for Pickup / Dispatch',
            ];

            foreach ($defaultPipeline as $step => $title) {
                $rows->push([
                    'id'            => $service->id . '_' . $step,
                    'service_id'    => $service->id,
                    'service_name'  => $service->service_category . ' (' . $service->country_name . ')',
                    'passport_type' => $service->passport_type,
                    'step_number'   => 'Step ' . $step,
                    'stage_title'   => $title,
                    'description'   => 'Automatic processing checkpoint for ' . $service->service_category,
                    'sort_order'    => $step,
                    'actions'       => sprintf(
                        '<button type="button" class="btn btn-sm btn-warning edit-stage-btn me-1"
                            data-service-id="%s"
                            data-step="%s"
                            data-title="%s"
                            data-description="Automatic processing checkpoint for %s">
                            <i class="uil-edit"></i> Edit
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger delete-stage-btn" data-id="%s">
                            <i class="uil-trash-alt"></i>
                        </button>',
                        $service->id,
                        $step,
                        e($title),
                        e($service->service_category),
                        $service->id . '_' . $step
                    )
                ]);
            }
        }

        return response()->json([
            'draw'            => intval($request->get('draw', 1)),
            'recordsTotal'    => $rows->count(),
            'recordsFiltered' => $rows->count(),
            'data'            => $rows,
        ]);
    }

    /**
     * Store or Update a Processing Stage Configuration
     */
    public function storeStage(Request $request): JsonResponse
    {
        $request->validate([
            'passport_service_id' => 'required|exists:passport_services,id',
            'stage_title'         => 'required|string|max:255',
            'stage_description'   => 'nullable|string',
            'sort_order'          => 'required|integer|min:1',
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Processing stage pipeline configured successfully.',
        ]);
    }

    /**
     * Delete Stage Configuration
     */
    public function deleteStage($id): JsonResponse
    {
        return response()->jsoyesn([
            'status'  => true,
            'message' => 'Stage removed from pipeline.',
        ]);
    }

    /**
     * Update a single tracking stage status dynamically from the View Application Modal
     */
    public function updateSingleStage001(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'stage_id' => 'required|exists:passport_application_stages,id',
            'status'   => 'required|in:pending,in_progress,completed,failed',
        ]);

        $stage =  PassportApplicationStage::findOrFail($validated['stage_id']);

        $stage->update([
            'status'       => $validated['status'],
            'completed_at' => $validated['status'] === 'completed' ? now() : null,
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Application processing stage updated successfully.',
        ]);
    }


    public function updateSingleStage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'stage_id' => 'required|exists:passport_application_stages,id',
            'status'   => 'required|in:pending,in_progress,completed,failed',
        ]);

        $stage = PassportApplicationStage::findOrFail($validated['stage_id']);
        $stage->update([
            'status'       => $validated['status'],
            'completed_at' => $validated['status'] === 'completed' ? now() : null,
        ]);

        $application = $stage->application;

        // Auto-Sync Logic: If the final stage is marked completed, mark overall application as Approved
        $totalStages = $application->stages()->count();
        $completedStages = $application->stages()->where('status', 'completed')->count();

        if ($totalStages > 0 && $totalStages === $completedStages) {
            $application->update(['status' => 'approved']);
        } elseif ($validated['status'] === 'failed') {
            $application->update(['status' => 'action_required']);
        }

        // Send Mail & Database Notification to the user with stage details
        if ($user = $application->user) {
            $user->notify(new PassportStageUpdatedNotification($user, $stage));
        }

        return response()->json([
            'status'  => true,
            'message' => 'Processing stage updated and overall application status synced.',
        ]);
    }
}
