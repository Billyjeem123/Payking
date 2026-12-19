<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HelpArticleSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type'       => 'Help Articles',
            'id'         => $this->id,
            'attributes' => [
                'title'             => $this->title,
                'slug'              => $this->slug,
                'subtitle'          => $this->subtitle ?? $this->category?->name,
                'read_time_minutes' => $this->read_time_minutes,
                'read_time_label'   => "{$this->read_time_minutes} min read",
                'is_popular'        => (bool) $this->is_popular,
                'category'          => [
                    'id'   => $this->category?->id,
                    'name' => $this->category?->name,
                    'slug' => $this->category?->slug,
                ],
                'updated_at'        => $this->updated_at?->toIso8601String(),
                'updated_label'     => $this->updated_at ? 'Updated ' . $this->updated_at->format('d M Y') : null,
            ],
        ];
    }
}
