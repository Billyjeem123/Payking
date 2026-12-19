<?php

namespace App\Http\Controllers\v1\Admin\Visa;

use App\Http\Controllers\Controller;
use App\Models\VisaType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Yajra\DataTables\Facades\DataTables;

class VisaTypeController extends Controller
{
    /**
     * Render Visa Types Management Dashboard View
     */
    public function index()
    {
        return view('dashboard.visa.types', [
            'page_title' => 'Visa Types & Pricing Settings',
        ]);
    }

    /**
     * DataTables AJAX Endpoint for Visa Configurations
     */
    public function getVisaTypesData(): JsonResponse
    {
        $query = VisaType::with('pricingTiers')->latest();

        return DataTables::of($query)
            ->addColumn('country', fn($row) => sprintf('<strong>%s</strong> (%s)', e($row->country_name), e($row->country_code)))
            ->editColumn('visa_name', fn($row) => e($row->visa_name))
            ->addColumn('validity_info', fn($row) => sprintf('%s / %s (%s)', e($row->validity), e($row->stay_per_entry), e($row->entry_type)))
            ->addColumn('tiers_count', fn($row) => $row->pricingTiers->count() . ' Pricing Tier(s)')
            ->editColumn('is_active', function ($row) {
                return $row->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Disabled</span>';
            })
            ->addColumn('actions', function ($row) {
                return sprintf(
                    '<button type="button" class="btn btn-sm btn-warning edit-visa-type" data-id="%s" data-payload=\'%s\'>
                        <i class="uil-edit"></i> Edit
                    </button>',
                    $row->id,
                    e(json_encode($row->load('pricingTiers')))
                );
            })
            ->rawColumns(['country', 'is_active', 'actions'])
            ->make(true);
    }

    /**
     * Store new or update existing Visa Type with Pricing Tiers
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'                 => 'nullable|exists:visa_types,id',
            'country_code'       => 'required|string|max:5',
            'country_name'       => 'required|string|max:100',
            'visa_name'          => 'required|string|max:150',
            'validity'           => 'required|string|max:50',
            'stay_per_entry'     => 'required|string|max:50',
            'entry_type'         => 'required|string|max:50',
            'required_documents' => 'required|array',
            'required_documents.*'=> 'string',
            'processing_summary' => 'nullable|string',
            'is_active'          => 'required|boolean',
            'pricing_tiers'      => 'required|array|min:1',
            'pricing_tiers.*.tier_name'       => 'required|string',
            'pricing_tiers.*.amount'          => 'required|numeric|min:0',
            'pricing_tiers.*.processing_time' => 'required|string',
        ]);

        $visaType = VisaType::updateOrCreate(
            ['id' => $validated['id'] ?? null],
            [
                'country_code'       => strtoupper($validated['country_code']),
                'country_name'       => $validated['country_name'],
                'visa_name'          => $validated['visa_name'],
                'validity'           => $validated['validity'],
                'stay_per_entry'     => $validated['stay_per_entry'],
                'entry_type'         => $validated['entry_type'],
                'required_documents' => $validated['required_documents'],
                'processing_summary' => $validated['processing_summary'] ?? null,
                'is_active'          => $validated['is_active'],
            ]
        );

        // Sync Pricing Tiers
        $visaType->pricingTiers()->delete();
        foreach ($validated['pricing_tiers'] as $tier) {
            $visaType->pricingTiers()->create([
                'tier_name'       => $tier['tier_name'],
                'amount'          => $tier['amount'],
                'processing_time' => $tier['processing_time'],
                'is_active'       => true,
            ]);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Visa Type and Pricing Tiers saved successfully.',
        ]);
    }
}
