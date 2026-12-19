<?php

namespace App\Http\Controllers\v1\Admin\HelpCenter;

use App\Http\Controllers\Controller;
use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Models\HelpCenterSupportAgent;
use App\Services\UploadService;
use HttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class HelpCenterAdminController extends Controller
{
    /**
     * Articles Dashboard View
     */
    public function articlesIndex(Request $request)
    {
        $activeTab = $request->get('filter', 'all');

        $stats = [
            'total'       => HelpArticle::count(),
            'popular'     => HelpArticle::where('is_popular', true)->count(),
            'published'   => HelpArticle::where('is_published', true)->count(),
            'unpublished' => HelpArticle::where('is_published', false)->count(),
        ];

        $categories = HelpCategory::orderBy('sort_order')->get();

        return view('dashboard.help_center.articles', [
            'page_title' => 'Help Center Articles',
            'active_tab' => $activeTab,
            'stats'      => $stats,
            'categories' => $categories,
        ]);
    }

    /**
     * DataTables JSON endpoint for Articles
     */
    public function articlesData(Request $request): JsonResponse
    {
        $filter = $request->get('filter', 'all');

        $query = HelpArticle::with('category')->latest();

        if ($filter === 'popular') {
            $query->where('is_popular', true);
        } elseif ($filter === 'published') {
            $query->where('is_published', true);
        } elseif ($filter === 'unpublished') {
            $query->where('is_published', false);
        }

        $articles = $query->get();

        $formatted = $articles->map(function (HelpArticle $item) {
            $statusBadge = $item->is_published
                ? '<span class="badge bg-success">Published</span>'
                : '<span class="badge bg-secondary">Draft</span>';

            $popularBadge = $item->is_popular
                ? '<span class="badge bg-warning text-dark ms-1"><i class="uil-star me-1"></i>Popular</span>'
                : '';

            $helpfulTotal = $item->helpful_yes_count + $item->helpful_no_count;
            $helpfulText  = $helpfulTotal > 0
                ? "{$item->helpful_yes_count} Yes / {$item->helpful_no_count} No"
                : '<span class="text-muted">No votes</span>';

            return [
                'id'           => $item->id,
                'title'        => '<strong>' . e($item->title) . '</strong><br><small class="text-muted">' . e($item->subtitle ?? $item->slug) . '</small>',
                'category'     => '<span class="badge bg-primary-lighten text-primary border border-primary">' . e($item->category->name ?? 'Uncategorized') . '</span>',
                'read_time'    => $item->read_time_minutes . ' min read',
                'status'       => $statusBadge . $popularBadge,
                'engagement'   => '<div><i class="uil-eye text-muted me-1"></i>' . number_format($item->views_count) . ' views</div><small>' . $helpfulText . '</small>',
                'updated_at'   => $item->updated_at ? $item->updated_at->format('M d, Y') : 'N/A',
                'raw_payload'  => [
                    'id'                => $item->id,
                    'help_category_id'  => $item->help_category_id,
                    'category_name'     => $item->category->name ?? 'N/A',
                    'title'             => $item->title,
                    'subtitle'          => $item->subtitle,
                    'content'           => $item->content,
                    'read_time_minutes' => $item->read_time_minutes,
                    'is_popular'        => $item->is_popular,
                    'is_published'      => $item->is_published,
                    'updated_at'        => $item->updated_at ? $item->updated_at->format('d M Y') : 'N/A',
                ],
            ];
        });

        return response()->json(['data' => $formatted]);
    }

    /**
     * Create or Update an Article
     */
    public function storeArticle(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'                => 'nullable|exists:help_articles,id',
            'help_category_id'  => 'required|exists:help_categories,id',
            'title'             => 'required|string|max:255',
            'subtitle'          => 'nullable|string|max:120',
            'content'           => 'required|string',
            'read_time_minutes' => 'required|integer|min:1|max:60',
            'is_popular'        => 'nullable|boolean',
            'is_published'      => 'nullable|boolean',
        ]);

        $data = [
            'help_category_id'  => $validated['help_category_id'],
            'title'             => trim($validated['title']),
            'subtitle'          => $validated['subtitle'] ?? null,
            'content'           => $validated['content'],
            'read_time_minutes' => (int) $validated['read_time_minutes'],
            'is_popular'        => (bool) ($validated['is_popular'] ?? false),
            'is_published'      => (bool) ($validated['is_published'] ?? false),
        ];

        if (!empty($validated['id'])) {
            $article = HelpArticle::findOrFail($validated['id']);
            $article->update($data);
            $message = 'Article updated successfully.';
        } else {
            $data['slug'] = Str::slug($validated['title']) . '-' . Str::random(5);
            HelpArticle::create($data);
            $message = 'Article created successfully.';
        }

        return response()->json([
            'status'  => true,
            'message' => $message,
        ]);
    }

    /**
     * Delete an Article
     */
    public function destroyArticle(HelpArticle $article): JsonResponse
    {
        $article->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Article deleted successfully.',
        ]);
    }

    /**
     * Support Categories View
     */
    public function categoriesIndex()
    {
        return view('dashboard.help_center.categories', [
            'page_title' => 'Support Categories',
        ]);
    }

    /**
     * DataTables JSON endpoint for Categories
     */
    public function categoriesData(): JsonResponse
    {
        $categories = HelpCategory::withCount('articles')
            ->orderBy('sort_order')
            ->get();

        $formatted = $categories->map(function (HelpCategory $cat) {
            return [
                'id'             => $cat->id,
                'sort_order'     => $cat->sort_order,
                'name'           => '<i class="' . e($cat->icon) . ' text-primary me-2 fs-18"></i><strong>' . e($cat->name) . '</strong>',
                'subtitle'       => e($cat->subtitle ?? '-'),
                'articles_count' => '<span class="badge bg-info text-dark">' . $cat->articles_count . ' Articles</span>',
                'status'         => $cat->is_active
                    ? '<span class="badge bg-success">Active</span>'
                    : '<span class="badge bg-secondary">Inactive</span>',
                'raw_payload'    => [
                    'id'         => $cat->id,
                    'name'       => $cat->name,
                    'subtitle'   => $cat->subtitle,
                    'icon'       => $cat->icon,
                    'sort_order' => $cat->sort_order,
                    'is_active'  => $cat->is_active,
                ],
            ];
        });

        return response()->json(['data' => $formatted]);
    }

    /**
     * Create or Update a Support Category
     */
    public function storeCategory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id'         => 'nullable|exists:help_categories,id',
            'name'       => 'required|string|max:150',
            'subtitle'   => 'nullable|string|max:150',
            'icon'       => 'nullable|string|max:80',
            'sort_order' => 'nullable|integer|min:0',
            'is_active'  => 'nullable|boolean',
        ]);

        $data = [
            'name'       => trim($validated['name']),
            'subtitle'   => $validated['subtitle'] ?? null,
            'icon'       => $validated['icon'] ?: 'uil-question-circle',
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active'  => (bool) ($validated['is_active'] ?? false),
        ];

        if (!empty($validated['id'])) {
            $category = HelpCategory::findOrFail($validated['id']);
            $category->update($data);
            $message = 'Category updated successfully.';
        } else {
            $data['slug'] = Str::slug($validated['name']);
            HelpCategory::create($data);
            $message = 'Category created successfully.';
        }

        return response()->json([
            'status'  => true,
            'message' => $message,
        ]);
    }

    /**
     * Delete a Support Category
     */
    public function destroyCategory(HelpCategory $category): JsonResponse
    {
        $category->delete();

        return response()->json([
            'status'  => true,
            'message' => 'Category and its associated articles deleted.',
        ]);
    }


    public function supportTeamIndex()
    {
        $agents = HelpCenterSupportAgent::query()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        $activeAgents = $agents->where('is_active', true)->values();
        $onlineAgents = $agents->where('is_active', true)->where('status', 'online')->values();

        $fallbackContact = [
            'phone_number' => $agents->whereNotNull('phone_number')->pluck('phone_number')->first(),
            'support_email' => $agents->whereNotNull('support_email')->pluck('support_email')->first(),
        ];

        return view('dashboard.help-center.support-team.index', compact(
            'agents',
            'activeAgents',
            'onlineAgents',
            'fallbackContact'
        ));
    }

    public function storeSupportAgent(Request $request, UploadService $uploadService)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'whatsapp_number' => ['required', 'string', 'max:30'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:7168'],
            'role' => ['required', 'string', 'max:100'],
            'status' => ['required', Rule::in(['online', 'offline'])],
            'availability_label' => ['nullable', 'string', 'max:100'],
            'default_message' => ['nullable', 'string', 'max:500'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'support_email' => ['nullable', 'email', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $avatarPath = null;
        if ($request->hasFile('avatar')) {
            try {
                $uploaded = $uploadService->processSingleImageUpload(
                    ['image' => $request->file('avatar')],
                    'help-center/support-agents'
                );
                $avatarPath = $uploaded['url'];
            } catch (HttpException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        $status = $validated['status'];
        $availability = $validated['availability_label'] ?? ($status === 'online' ? 'Available now' : 'Currently offline');

        HelpCenterSupportAgent::create([
            'name' => trim($validated['name']),
            'whatsapp_number' => trim($validated['whatsapp_number']),
            'role' => trim($validated['role']),
            'avatar_path' => $avatarPath,
            'status' => $status,
            'availability_label' => trim($availability),
            'default_message' => isset($validated['default_message']) ? trim($validated['default_message']) : null,
            'phone_number' => isset($validated['phone_number']) ? trim($validated['phone_number']) : null,
            'support_email' => isset($validated['support_email']) ? trim($validated['support_email']) : null,
            'is_active' => $request->boolean('is_active', true),
            'sort_order' => $validated['sort_order'] ?? 0,
        ]);

        return back()->with('success', 'Support agent added successfully.');
    }

    public function updateSupportAgent(Request $request, int $id, UploadService $uploadService)
    {
        $agent = HelpCenterSupportAgent::findOrFail($id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'whatsapp_number' => ['required', 'string', 'max:30'],
            'role' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:7168'],
            'status' => ['required', Rule::in(['online', 'offline'])],
            'availability_label' => ['nullable', 'string', 'max:100'],
            'default_message' => ['nullable', 'string', 'max:500'],
            'phone_number' => ['nullable', 'string', 'max:30'],
            'support_email' => ['nullable', 'email', 'max:150'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($request->hasFile('avatar')) {
            try {
                $uploaded = $uploadService->processSingleImageUpload(
                    ['image' => $request->file('avatar')],
                    'help-center/support-agents'
                );
            } catch (HttpException $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }

            if ($agent->avatar_path && ! Str::startsWith($agent->avatar_path, ['http://', 'https://'])) {
                Storage::disk('public')->delete($agent->avatar_path);
            }

            $agent->avatar_path = $uploaded['url'];
        }

        $agent->update([
            'name' => trim($validated['name']),
            'whatsapp_number' => trim($validated['whatsapp_number']),
            'role' => isset($validated['role']) ? trim($validated['role']) : null,
            'avatar_path' => $agent->avatar_path,
            'status' => $validated['status'],
            'availability_label' => trim($validated['availability_label'] ?? ($validated['status'] === 'online' ? 'Available now' : 'Currently offline')),
            'default_message' => isset($validated['default_message']) ? trim($validated['default_message']) : null,
            'phone_number' => isset($validated['phone_number']) ? trim($validated['phone_number']) : null,
            'support_email' => isset($validated['support_email']) ? trim($validated['support_email']) : null,
            'is_active' => $request->boolean('is_active', $agent->is_active),
            'sort_order' => $validated['sort_order'] ?? $agent->sort_order,
        ]);

        return back()->with('success', "Updated support agent {$agent->name}.");
    }

    public function toggleSupportAgentStatus(int $id)
    {
        $agent = HelpCenterSupportAgent::findOrFail($id);
        $nextStatus = $agent->status === 'online' ? 'offline' : 'online';

        $agent->update([
            'status' => $nextStatus,
            'availability_label' => $nextStatus === 'online' ? 'Available now' : 'Currently offline',
        ]);

        return back()->with('success', "{$agent->name} is now {$nextStatus}.");
    }

    public function toggleSupportAgentActive(int $id)
    {
        $agent = HelpCenterSupportAgent::findOrFail($id);
        $agent->update([
            'is_active' => !$agent->is_active,
        ]);

        $state = $agent->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "{$agent->name} has been {$state} for the support channel.");
    }


    public function destroySupportAgent(int $id)
    {
        $agent = HelpCenterSupportAgent::findOrFail($id);

        if ($agent->avatar_path && !Str::startsWith($agent->avatar_path, ['http://', 'https://'])) {
            Storage::disk('public')->delete($agent->avatar_path);
        }

        $agent->delete();

        return back()->with('success', 'Support agent removed.');
    }
}
