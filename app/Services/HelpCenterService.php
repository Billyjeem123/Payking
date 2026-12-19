<?php

namespace App\Services;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class HelpCenterService
{
    /**
     * Fetch data for the main Help Center landing screen.
     */
    public function getOverviewData(): array
    {
        $categories = HelpCategory::where('is_active', true)
            ->withCount('publishedArticles')
            ->orderBy('sort_order')
            ->get();

        $popularArticles = HelpArticle::with('category')
            ->where('is_published', true)
            ->where('is_popular', true)
            ->orderByDesc('views_count')
            ->latest()
            ->limit(6)
            ->get();

        // Suggested search tags/categories shown when user taps the search bar
        $suggestedSearches = $categories->take(4)->map(fn (HelpCategory $cat) => [
            'id'             => $cat->id,
            'name'           => $cat->name,
            'slug'           => $cat->slug,
            'articles_count' => $cat->published_articles_count,
        ]);

        return [
            'categories'         => $categories,
            'popular_articles'   => $popularArticles,
            'suggested_searches' => $suggestedSearches,
            'security_notice'    => 'Never share your PIN, password or one-time codes with anyone, including support.',
        ];
    }

    /**
     * Get all active categories ordered by sort_order.
     */
    public function getActiveCategories(): Collection
    {
        return HelpCategory::where('is_active', true)
            ->withCount('publishedArticles')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Find an active category by slug or numeric ID.
     */
    public function findCategory(string $slugOrId): ?HelpCategory
    {
        return HelpCategory::where('is_active', true)
            ->where(function ($query) use ($slugOrId) {
                $query->where('slug', $slugOrId);
                if (is_numeric($slugOrId)) {
                    $query->orWhere('id', (int) $slugOrId);
                }
            })
            ->withCount('publishedArticles')
            ->first();
    }

    /**
     * Paginated published articles within a given category.
     */
    public function getPaginatedArticlesByCategory(int $categoryId, int $perPage = 15): LengthAwarePaginator
    {
        return HelpArticle::with('category')
            ->where('help_category_id', $categoryId)
            ->where('is_published', true)
            ->orderByDesc('is_popular')
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Search & paginate published articles across categories.
     */
    public function searchArticles(?string $searchTerm, ?string $categorySlug, int $perPage = 15): LengthAwarePaginator
    {
        $query = HelpArticle::with('category')
            ->where('is_published', true);

        if (!empty($categorySlug)) {
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug)->where('is_active', true);
            });
        }

        if (!empty($searchTerm)) {
            $term = trim($searchTerm);
            $query->where(function ($q) use ($term) {
                $q->where('title', 'LIKE', "%{$term}%")
                    ->orWhere('subtitle', 'LIKE', "%{$term}%")
                    ->orWhere('content', 'LIKE', "%{$term}%");
            });
        }

        return $query->orderByDesc('is_popular')
            ->orderByDesc('views_count')
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Retrieve single published article by slug or ID and atomically increment view counter.
     */
    public function getArticleForViewing(string $slugOrId): ?HelpArticle
    {
        $article = HelpArticle::with('category')
            ->where('is_published', true)
            ->where(function ($query) use ($slugOrId) {
                $query->where('slug', $slugOrId);
                if (is_numeric($slugOrId)) {
                    $query->orWhere('id', (int) $slugOrId);
                }
            })
            ->first();

        if ($article) {
            $article->increment('views_count');
        }

        return $article;
    }

    /**
     * Atomically record "Was this helpful?" Yes/No vote.
     */
    public function recordFeedback(HelpArticle $article, bool $isHelpful): HelpArticle
    {
        if ($isHelpful) {
            $article->increment('helpful_yes_count');
        } else {
            $article->increment('helpful_no_count');
        }

        return $article->fresh();
    }
}
