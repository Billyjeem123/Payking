<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitArticleFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'is_helpful' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'is_helpful.required' => 'Please indicate whether this article was helpful (true or false).',
            'is_helpful.boolean'  => 'The is_helpful field must be true or false.',
        ];
    }
}
