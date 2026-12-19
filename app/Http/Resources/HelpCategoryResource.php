<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HelpCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'type'       => 'Help Categories',
            'id'         => $this->id,
            'attributes' => [
                'name'           => $this->name,
                'slug'           => $this->slug,
                'subtitle'       => $this->subtitle,
                'icon'           => $this->icon,
                'articles_count' => $this->whenCounted('publishedArticles', $this->published_articles_count ?? 0),
                'sort_order'     => $this->sort_order,
            ],
        ];
    }
}
