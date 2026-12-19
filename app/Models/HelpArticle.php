<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class HelpArticle extends Model
{
    use HasFactory;

    protected $fillable = [
        'help_category_id',
        'title',
        'slug',
        'subtitle',
        'content',
        'read_time_minutes',
        'is_popular',
        'is_published',
        'views_count',
        'helpful_yes_count',
        'helpful_no_count',
    ];

    protected $casts = [
        'is_popular'        => 'boolean',
        'is_published'      => 'boolean',
        'read_time_minutes' => 'integer',
        'views_count'       => 'integer',
        'helpful_yes_count' => 'integer',
        'helpful_no_count'  => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (HelpArticle $article) {
            if (empty($article->slug)) {
                $article->slug = Str::slug($article->title) . '-' . Str::random(5);
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(HelpCategory::class, 'help_category_id');
    }

    /**
     * Fetch related articles from the same category excluding the current article.
     */
    public function relatedArticles(int $limit = 4)
    {
        return self::where('help_category_id', $this->help_category_id)
            ->where('id', '!=', $this->id)
            ->where('is_published', true)
            ->orderByDesc('is_popular')
            ->latest()
            ->limit($limit)
            ->get();
    }
}
