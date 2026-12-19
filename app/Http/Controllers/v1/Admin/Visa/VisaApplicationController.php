<?php

namespace App\Http\Controllers\v1\Admin\Visa;

use App\Http\Controllers\Controller;
use App\Models\VisaApplication;
use App\Notifications\VisaApplicationStatusUpdatedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Yajra\DataTables\Facades\DataTables;


class VisaApplicationController extends Controller
{
    public function index(Request $request)
    {
        $baseQuery = VisaApplication::query();

        $stats = [
            'total_applications'  => (clone $baseQuery)->count(),
            'total_revenue'       => (clone $baseQuery)->whereIn('status', ['submitted', 'in_review', 'government_review', 'approved'])->sum('total_amount'),
            'pending_review'      => (clone $baseQuery)->whereIn('status', ['submitted', 'in_review'])->count(),
            'action_required'     => (clone $baseQuery)->where('status', 'action_required')->count(),
            'current_status'      => $request->get('status', 'all'),
            'page_title'          => 'Visa Applications Management',
        ];

        return view('dashboard.visa.applications', $stats);
    }

    public function getApplicationsData(Request $request): JsonResponse
    {
        $query = VisaApplication::with(['user', 'visaType', 'travelers', 'documents'])
            ->select('visa_applications.*');

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        return DataTables::of($query)
            ->editColumn('application_reference', fn($row) => '<code>' . $row->application_reference . '</code>')
            ->addColumn('user', fn($row) => [
                'name'  => $row->user->name ?? 'N/A',
                'email' => $row->user->email ?? 'N/A',
            ])
            ->addColumn('visa_info', function ($row) {
                return [
                    'visa_name'    => $row->visaType->visa_name ?? 'N/A',
                    'country_name' => $row->visaType->country_name ?? 'N/A',
                    'travelers'    => $row->travelers->count(),
                ];
            })
            ->editColumn('total_amount', fn($row) => '₦' . number_format($row->total_amount, 2))
            ->editColumn('status', function ($row) {
                $badgeClass = match ($row->status) {
                    'approved'                                  => 'bg-success',
                    'submitted', 'in_review', 'government_review' => 'bg-info text-white',
                    'action_required', 'incomplete', 'payment_pending' => 'bg-warning text-dark',
                    'rejected'                                  => 'bg-danger',
                    default                                     => 'bg-secondary',
                };
                $statusLabel = str_replace('_', ' ', strtoupper($row->status));
                return sprintf('<span class="badge %s">%s</span>', $badgeClass, $statusLabel);
            })
            ->editColumn('created_at', fn($row) => $row->created_at->format('Y-m-d H:i:s'))
            ->addColumn('actions', function ($row) {
                return sprintf(
                    '<button type="button" class="btn btn-sm btn-info view-visa-application"
                        data-id="%s"
                        data-reference="%s"
                        data-user-name="%s"
                        data-user-email="%s"
                        data-visa-name="%s"
                        data-country="%s"
                        data-amount="%s"
                        data-status="%s"
                        data-passport-country="%s"
                        data-destination-country="%s"
                        data-travelers=\'%s\'
                        data-documents=\'%s\'
                        data-travel-info=\'%s\'
                        data-employment-info=\'%s\'
                        data-accommodation-info=\'%s\'
                        data-admin-note="%s"
                        data-created="%s">
                        <i class="uil-eye"></i> View Application
                    </button>',
                    $row->id,
                    e($row->application_reference),
                    e($row->user->name ?? 'N/A'),
                    e($row->user->email ?? 'N/A'),
                    e($row->visaType->visa_name ?? 'N/A'),
                    e($row->visaType->country_name ?? 'N/A'),
                    number_format($row->total_amount, 2),
                    e($row->status),
                    e($row->passport_country_destination ?? 'N/A'),
                    e($row->destination_country ?? 'N/A'),
                    e(json_encode($row->travelers)),
                    e(json_encode($row->documents)),
                    e(json_encode($row->travel_info)),
                    e(json_encode($row->employment_info)),
                    e(json_encode($row->accommodation_info)),
                    e($row->admin_action_note ?? ''),
                    $row->created_at->format('Y-m-d H:i:s')
                );
            })
            ->rawColumns(['application_reference', 'status', 'actions'])
            ->make(true);
    }

    public function updateStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'application_id'    => 'required|exists:visa_applications,id',
            'status'            => 'required|string|in:payment_pending,incomplete,submitted,in_review,action_required,government_review,approved,rejected',
            'admin_action_note' => 'nullable|string',
        ]);

        $application = VisaApplication::findOrFail($validated['application_id']);

        $application->update([
            'status'            => $validated['status'],
            'admin_action_note' => $validated['admin_action_note'],
        ]);

        // Create entry in application timeline
        $statusTitles = [
            'payment_pending'   => 'Payment Pending',
            'incomplete'        => 'Incomplete Application',
            'submitted'         => 'Submitted & Paid',
            'in_review'         => 'ReonVisa Review',
            'action_required'   => 'Action Required',
            'government_review' => 'Government Review',
            'approved'          => 'Application Approved',
            'rejected'          => 'Application Rejected',
        ];

        $application->timelines()->create([
            'title'        => $statusTitles[$validated['status']] ?? 'Status Updated',
            'status_state' => in_array($validated['status'], ['approved']) ? 'success' : (in_array($validated['status'], ['action_required', 'rejected']) ? 'danger' : 'info'),
            'description'  => $validated['admin_action_note'] ?? "Application status updated to " . str_replace('_', ' ', $validated['status']),
            'event_date'   => now(),
        ]);

        // Send Mail & Database Notification to the user
        if ($user = $application->user) {
            $user->notify(new VisaApplicationStatusUpdatedNotification(
                $user,
                $application,
                $validated['status'],
                $validated['admin_action_note'] ?? null
            ));
        }

        return response()->json([
            'status'  => true,
            'message' => 'Visa application status updated and logged successfully.',
        ]);
    }
}
