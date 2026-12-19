<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\InvestmentPlan;

class SubscribeInvestmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $planId = $this->route('planId') ?? $this->input('plan_id');
        $plan = InvestmentPlan::where('status', 'active')->find($planId);

        $minAmount = $plan ? $plan->min_amount : 0;
        $maxAmount = $plan ? $plan->max_amount : PHP_FLOAT_MAX;

        return [
            'plan_id' => 'required|exists:investment_plans,id',
            'amount'  => "required|numeric|min:{$minAmount}|max:{$maxAmount}",
        ];
    }

    public function messages(): array
    {
        return [
            'plan_id.required' => 'Please select a valid investment plan.',
            'amount.min'       => 'The investment amount is below the minimum allowed for this plan.',
            'amount.max'       => 'The investment amount exceeds the maximum allowed for this plan.',
        ];
    }
}
