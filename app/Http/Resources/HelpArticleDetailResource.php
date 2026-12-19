<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HelpArticleDetailResource extends JsonResource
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
                'content'           => $this->content,
                'read_time_minutes' => $this->read_time_minutes,
                'meta_subtitle'     => ($this->updated_at ? 'Updated ' . $this->updated_at->format('d M Y') : '') . " · {$this->read_time_minutes} min read",
                'is_popular'        => (bool) $this->is_popular,
                'views_count'       => (int) $this->views_count,
                'helpful_yes_count' => (int) $this->helpful_yes_count,
                'helpful_no_count'  => (int) $this->helpful_no_count,
                'category'          => [
                    'id'   => $this->category?->id,
                    'name' => $this->category?->name,
                    'slug' => $this->category?->slug,
                    'icon' => $this->category?->icon,
                ],
                'related_articles'  => HelpArticleSummaryResource::collection($this->relatedArticles(4)),
                'created_at'        => $this->created_at?->toIso8601String(),
                'updated_at'        => $this->updated_at?->toIso8601String(),
            ],
        ];
    }
}
