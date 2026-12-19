<?php

namespace App\Http\Controllers\v1\Admin\GlobalAction;

use App\Http\Controllers\Controller;
use App\Models\GlobalActionRequest;
use App\Models\PassportApplication;
use App\Models\VisaApplication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalActionRequestController extends Controller
{
    /**
     * Render the Global Action Request Builder Page (Creation Form)
     */
    public function index()
    {
        $modules = [
            'passport'    => 'Passport Services',
            'visa'        => 'Reon Visa Services',
            'citizenship' => 'Second Citizenship / CBI',
            'eligibility' => 'Eligibility Assessments',
        ];

        return view('dashboard.admin_requests.builder', [
            'page_title' => 'Global Action Request Builder',
            'modules'    => $modules,
        ]);
    }

    /**
     * NEW: Dedicated Action Requests Management Index Page
     */
    public function manageIndex(Request $request)
    {
        $activeTab = $request->get('status', 'all');

        return view('dashboard.admin_requests.manage', [
            'page_title' => 'Action Requests & User Submissions Management',
            'active_tab' => $activeTab,
        ]);
    }

    /**
     * NEW: DataTables Server-Side / AJAX Data Endpoint
     */
    public function data(Request $request): JsonResponse
    {
        $status = $request->get('status', 'all');

        $query = GlobalActionRequest::with(['user', 'requestable']);

        if ($status !== 'all' && in_array($status, ['pending', 'submitted', 'resolved'])) {
            $query->where('status', $status);
        }

        $requests = $query->latest()->get();

        $formattedData = $requests->map(function ($req) {
            // Determine Target Reference & Name
            $targetRef = 'N/A';
            $applicantName = $req->user ? "{$req->user->name} ({$req->user->email})" : 'N/A';

            if ($req->requestable) {
                if ($req->requestable_type === PassportApplication::class) {
                    $targetRef = "PASSPORT: " . ($req->requestable->reference ?? 'N/A');
                } elseif ($req->requestable_type === VisaApplication::class) {
                    $targetRef = "VISA: " . ($req->requestable->application_reference ?? 'N/A');
                }
            }

            // Status Badge
            $badgeClass = match ($req->status) {
                'submitted' => 'bg-success',
                'resolved'  => 'bg-info text-white',
                default     => 'bg-warning text-dark',
            };
            $statusBadge = '<span class="badge ' . $badgeClass . '">' . strtoupper($req->status) . '</span>';

            return [
                'id'              => $req->id,
                'module_type'     => strtoupper($req->module_type),
                'target_ref'      => $targetRef,
                'applicant'       => $applicantName,
                'title'           => $req->title,
                'status'          => $statusBadge,
                'submitted_at'    => $req->submitted_at ? $req->submitted_at->format('Y-m-d H:i:s') : 'Pending Submission',
                'created_at'      => $req->created_at->format('Y-m-d H:i:s'),
                'payload'         => $req,
                'actions'         => '
                    <button type="button" class="btn btn-sm btn-outline-primary view-responses-btn" data-payload=\'' . json_encode($req) . '\'>
                        <i class="uil-eye me-1"></i> Inspect Responses
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success mark-resolved-btn" data-id="' . $req->id . '">
                        <i class="uil-check-circle me-1"></i> Resolve
                    </button>
                ',
            ];
        });

        return response()->json([
            'data' => $formattedData,
        ]);
    }

    /**
     * Mark an Action Request as Resolved
     */
    public function markResolved(Request $request, int $id): JsonResponse
    {
        $actionRequest = GlobalActionRequest::findOrFail($id);
        $actionRequest->update([
            'status' => 'resolved',
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Action request marked as resolved.',
        ]);
    }

    /**
     * Dynamically fetch applications for Passports & Visas
     */
    public function getApplicationsByModule(Request $request): JsonResponse
    {
        $module = $request->get('module');
        $applications = [];

        switch ($module) {
            case 'passport':
            case 'citizenship':
                $applications = PassportApplication::latest()
                    ->get(['id', 'reference', 'first_name', 'last_name', 'service_category', 'user_id'])
                    ->map(fn($app) => [
                        'id'           => $app->id,
                        'user_id'      => $app->user_id,
                        'model_type'   => PassportApplication::class,
                        'display_text' => "{$app->reference} — {$app->first_name} {$app->last_name} ({$app->service_category})",
                    ]);
                break;

            case 'visa':
                $applications = VisaApplication::with('travelers')
                    ->latest()
                    ->get()
                    ->map(function($visa) {
                        $traveler = $visa->travelers->first();
                        $name = $traveler ? "{$traveler->first_name} {$traveler->last_name}" : "User #{$visa->user_id}";

                        return [
                            'id'           => $visa->id,
                            'user_id'      => $visa->user_id,
                            'model_type'   => VisaApplication::class,
                            'display_text' => "{$visa->application_reference} — {$name} [Status: " . strtoupper($visa->status) . "]",
                        ];
                    });
                break;
        }

        return response()->json([
            'status' => true,
            'data'   => $applications,
        ]);
    }

    /**
     * Dispatch Dynamic Action Request
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'module_type'          => 'required|string',
            'requestable_type'     => 'required|string',
            'requestable_id'       => 'required|integer',
            'user_id'              => 'required|integer',
            'title'                => 'required|string|max:255',
            'description'          => 'nullable|string',
            'fields'               => 'required|array|min:1',
            'fields.*.type'        => 'required|in:text,textarea,file,boolean,select',
            'fields.*.label'       => 'required|string',
            'fields.*.required'    => 'required|boolean',
            'fields.*.options_str' => 'nullable|string',
        ]);

        $formattedFields = array_map(function($field) {
            if ($field['type'] === 'select' && !empty($field['options_str'])) {
                $field['options'] = array_map('trim', explode(',', $field['options_str']));
            } else {
                $field['options'] = [];
            }
            unset($field['options_str']);
            return $field;
        }, $validated['fields']);

        $modelClass = $validated['requestable_type'];
        $app = $modelClass::findOrFail($validated['requestable_id']);

        $actionRequest = GlobalActionRequest::create([
            'module_type'      => $validated['module_type'],
            'requestable_type' => $validated['requestable_type'],
            'requestable_id'   => $validated['requestable_id'],
            'user_id'          => $validated['user_id'],
            'admin_id'         => auth()->id(),
            'title'            => $validated['title'],
            'description'      => $validated['description'] ?? null,
            'form_fields'      => array_values($formattedFields),
            'status'           => 'pending',
        ]);

        $app->update([
            'status' => 'action_required',
        ]);

        return response()->json([
            'status'  => true,
            'message' => 'Action request successfully created and dispatched.',
            'data'    => $actionRequest,
        ]);
    }
}
