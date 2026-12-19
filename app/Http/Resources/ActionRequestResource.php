<?php
namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use App\Models\PassportApplication;
use App\Models\VisaApplication;

class ActionRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // Resolve application reference dynamically
        $applicationReference = null;
        if ($this->requestable) {
            if ($this->requestable_type === PassportApplication::class) {
                $applicationReference = $this->requestable->reference ?? null;
            } elseif ($this->requestable_type === VisaApplication::class) {
                $applicationReference = $this->requestable->application_reference ?? null;
            }
        }

        return [
            'type' => 'Account Details',
            'id' => $this->id,
            'attributes' => [
            'module'                => $this->module_type, // "visa", "passport", "citizenship"
            'application_reference' => $applicationReference, // "RV-V0KIKV" or "PASS-10293"
            'title'                 => $this->title,
            'description'           => $this->description,
            'status'                => $this->status,
            'form_fields'           => collect($this->form_fields)->map(function ($field, $index) {
                return [
                    'id'       => $field['id'] ?? "field_{$index}",
                    'type'     => $field['type'],
                    'label'    => $field['label'],
                    'required' => (bool) ($field['required'] ?? true),
                    'options'  => $field['options'] ?? [],
                ];
            })->values(),
            'user_responses'        => $this->user_responses,
            'submitted_at'          => $this->submitted_at?->toIso8601String(),
            'created_at'            => $this->created_at->toIso8601String(),
                ]
        ];
    }
}
