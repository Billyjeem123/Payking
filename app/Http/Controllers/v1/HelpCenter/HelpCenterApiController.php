<?php

namespace App\Http\Controllers\v1\HelpCenter;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubmitArticleFeedbackRequest;
use App\Http\Resources\HelpArticleDetailResource;
use App\Http\Resources\HelpArticleSummaryResource;
use App\Http\Resources\HelpCategoryResource;
use App\Services\HelpCenterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HelpCenterApiController extends Controller
{
    public function __construct(
        protected HelpCenterService $helpCenterService
    ) {}

    /**
     * Help Center Landing Overview:
     * Support Categories + Popular Articles + Suggested Searches
     */
    public function overview(): JsonResponse
    {
        $overview = $this->helpCenterService->getOverviewData();

        return response()->json([
            'status' => true,
            'data'   => [
                'support_categories' => HelpCategoryResource::collection($overview['categories']),
                'popular_articles'   => HelpArticleSummaryResource::collection($overview['popular_articles']),
                'suggested_searches' => $overview['suggested_searches'],
                'security_notice'    => $overview['security_notice'],
            ],
        ]);
    }

    /**
     * List all active Support Categories
     */
    public function categories(): JsonResponse
    {
        $categories = $this->helpCenterService->getActiveCategories();

        return response()->json([
            'status' => true,
            'data'   => HelpCategoryResource::collection($categories),
        ]);
    }

    /**
     * Paginated Articles inside a chosen Category
     */
    public function categoryArticles(Request $request, string $slug): JsonResponse
    {
        $category = $this->helpCenterService->findCategory($slug);

        if (!$category) {
            return response()->json([
                'status'  => false,
                'message' => 'Support category not found.',
                'data'    => null,
            ], 404);
        }

        $perPage  = min((int) $request->get('per_page', 15), 50);
        $articles = $this->helpCenterService->getPaginatedArticlesByCategory($category->id, $perPage);

        return response()->json([
            'status' => true,
            'data'   => [
                'category' => new HelpCategoryResource($category),
                'articles' => HelpArticleSummaryResource::collection($articles),
            ],
            'meta'   => [
                'current_page' => $articles->currentPage(),
                'last_page'    => $articles->lastPage(),
                'per_page'     => $articles->perPage(),
                'total'        => $articles->total(),
            ],
        ]);
    }

    /**
     * Search & Paginate Articles (?q=...&category=...&per_page=15)
     */
    public function articles(Request $request): JsonResponse
    {
        $perPage  = min((int) $request->get('per_page', 15), 50);
        $articles = $this->helpCenterService->searchArticles(
            $request->get('q'),
            $request->get('category'),
            $perPage
        );

        return response()->json([
            'status' => true,
            'data'   => HelpArticleSummaryResource::collection($articles),
            'meta'   => [
                'current_page' => $articles->currentPage(),
                'last_page'    => $articles->lastPage(),
                'per_page'     => $articles->perPage(),
                'total'        => $articles->total(),
            ],
        ]);
    }

    /**
     * Full Article Details + Related Articles
     */
    public function showArticle(string $slug): JsonResponse
    {
        $article = $this->helpCenterService->getArticleForViewing($slug);

        if (!$article) {
            return response()->json([
                'status'  => false,
                'message' => 'Help article not found.',
                'data'    => null,
            ], 404);
        }

        return response()->json([
            'status' => true,
            'data'   => new HelpArticleDetailResource($article),
        ]);
    }

    /**
     * Submit "Was this helpful? Yes / No" feedback
     */
    public function submitFeedback(SubmitArticleFeedbackRequest $request, string $slug): JsonResponse
    {
        $article = $this->helpCenterService->getArticleForViewing($slug);

        if (!$article) {
            return response()->json([
                'status'  => false,
                'message' => 'Help article not found.',
                'data'    => null,
            ], 404);
        }

        $updated = $this->helpCenterService->recordFeedback(
            $article,
            (bool) $request->validated('is_helpful')
        );

        return response()->json([
            'status'  => true,
            'message' => 'Thank you for your feedback.',
            'data'    => [
                'helpful_yes_count' => $updated->helpful_yes_count,
                'helpful_no_count'  => $updated->helpful_no_count,
            ],
        ]);
    }
}
