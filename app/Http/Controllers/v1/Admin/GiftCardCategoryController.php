<?php

declare(strict_types=1);

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use App\Models\GiftCardCategory;
use App\Services\UploadService;
use Illuminate\Http\Request;

class GiftCardCategoryController extends Controller
{
    protected UploadService $uploadService;

    public function __construct(UploadService $uploadService)
    {
        $this->uploadService = $uploadService;
    }

    public function index()
    {
        $categories = GiftCardCategory::all();
        return view('dashboard.giftCard.category-index', compact('categories'));
    }


    /**
     * Store a new gift card category.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'name'   => 'required|string|max:255|unique:gift_card_categories,name',
            'logo'   => 'nullable|image|mimes:jpg,jpeg,png,webp|max:12288',
            'status' => 'nullable|in:active,inactive',
        ]);

        try {
            if ($request->hasFile('logo')) {
                $file = $request->file('logo');

                if (!$file || !$file->isValid()) {
                    $uploadError = $file ? $file->getErrorMessage() : 'No valid logo file was received.';

                    return redirect()->back()
                        ->withInput()
                        ->withErrors(['logo' => $uploadError])
                        ->with('error', 'Logo upload failed: ' . $uploadError);
                }

                $uploaded = $this->uploadService->processSingleImageUpload([
                    'image' => $file,
                ]);

                if (empty($uploaded['url']) || empty($uploaded['path'])) {
                    throw new \RuntimeException('The image upload service did not return a valid upload response.');
                }

                $data['logo_path'] = $uploaded['url'];
            }

            GiftCardCategory::create([
                'name'      => $data['name'],
                'logo_path' => $data['logo_path'] ?? null,
                'status'    => $data['status'] ?? 'active',
            ]);

            return redirect()->back()->with('success', 'Gift card category created successfully.');
        } catch (\Throwable $e) {
            \Log::error('Failed to create gift card category', [
                'message'   => $e->getMessage(),
                'exception' => get_class($e),
                'has_file'  => $request->hasFile('logo'),
                'file_name' => $request->file('logo')?->getClientOriginalName(),
            ]);

            return redirect()->back()
                ->withInput()
                ->withErrors(['logo' => $e->getMessage()])
                ->with('error', 'Failed to create gift card category: ' . $e->getMessage());
        }
    }

    /**
     * Update an existing gift card category.
     */
    public function update(Request $request, GiftCardCategory $category)
    {
        $data = $request->validate([
            'name'   => 'sometimes|string|max:255|unique:gift_card_categories,name,' . $category->id,
            'logo'   => 'nullable|image|mimes:jpg,jpeg,png,webp|max:12288',
            'status' => 'nullable|in:active,inactive',
        ]);

        try {
            if ($request->hasFile('logo')) {
                $file = $request->file('logo');

                if (!$file || !$file->isValid()) {
                    $uploadError = $file ? $file->getErrorMessage() : 'No valid logo file was received.';

                    return redirect()->back()
                        ->withInput()
                        ->withErrors(['logo' => $uploadError])
                        ->with('error', 'Logo upload failed: ' . $uploadError);
                }

                $uploaded = $this->uploadService->processSingleImageUpload([
                    'image' => $file,
                ]);

                if (empty($uploaded['url']) || empty($uploaded['path'])) {
                    throw new \RuntimeException('The image upload service did not return a valid upload response.');
                }

                $data['logo_path'] = $uploaded['url'];
            }

            $category->update([
                'name'      => $data['name'] ?? $category->name,
                'logo_path' => $data['logo_path'] ?? $category->logo_path,
                'status'    => $data['status'] ?? $category->status,
            ]);

            return redirect()->back()->with('success', 'Gift card category updated successfully.');
        } catch (\Throwable $e) {
            \Log::error('Failed to update gift card category', [
                'id'        => $category->id,
                'message'   => $e->getMessage(),
                'exception' => get_class($e),
                'has_file'  => $request->hasFile('logo'),
                'file_name' => $request->file('logo')?->getClientOriginalName(),
            ]);

            return redirect()->back()
                ->withInput()
                ->withErrors(['logo' => $e->getMessage()])
                ->with('error', 'Failed to update gift card category: ' . $e->getMessage());
        }
    }

    public function destroy(GiftCardCategory $category)
    {
        $category->delete();
        return redirect()->back()->with('success', 'Gift card category deleted successfully.');
    }
}
