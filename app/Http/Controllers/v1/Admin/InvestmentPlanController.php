<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvestmentPlan;
use Illuminate\Http\Request;

class InvestmentPlanController extends Controller
{
    public function index()
    {
        $plans = InvestmentPlan::latest()->get();
        return view('dashboard.investments.plans.index', compact('plans'));
    }

    public function create()
    {
        return view('dashboard.investments.plans.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'min_amount' => 'required|numeric|min:0',
            'max_amount' => 'required|numeric|gte:min_amount',
            'roi_percentage' => 'required|numeric|min:0',
            'min_duration_days' => 'required|integer|min:1',
            'max_duration_days' => 'required|integer|gte:min_duration_days',
            'status' => 'required|in:active,inactive',
        ]);

        InvestmentPlan::create($validated);

        return redirect()->route('admin.investment-plans.index')->with('success', 'Investment plan created successfully.');
    }

    public function edit($id)
    {
        $plan = InvestmentPlan::findOrFail($id);
        return view('dashboard.investments.plans.edit', compact('plan'));
    }

    public function update(Request $request, $id)
    {
        $plan = InvestmentPlan::findOrFail($id);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'min_amount' => 'required|numeric|min:0',
            'max_amount' => 'required|numeric|gte:min_amount',
            'roi_percentage' => 'required|numeric|min:0',
            'min_duration_days' => 'required|integer|min:1',
            'max_duration_days' => 'required|integer|gte:min_duration_days',
            'status' => 'required|in:active,inactive',
        ]);

        $plan->update($validated);

        return redirect()->route('admin.investment-plans.index')->with('success', 'Investment plan updated successfully.');
    }
}
