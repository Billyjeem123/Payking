<?php

namespace App\Http\Controllers\v1\Banner;

use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalRequest;
use App\Models\Banner;
use App\Services\UploadService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BannerController extends Controller
{

    public function __construct(
        protected UploadService $uploadService
    ) {}

    /**
     * Get list of supported banks
     */

    public function index(){

        $banners = Banner::all();
        return view('dashboard.banner.index', compact('banners'));
    }





    /**
     * Handle banner upload
     */
    public function uploadBanner(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'banner_image' => 'required|image|mimes:jpg,jpeg,png,webp|max:12288', // 12MB max
        ], [
            'banner_image.required' => 'Please select a banner image to upload.',
            'banner_image.image' => 'The uploaded file must be a valid image.',
            'banner_image.mimes' => 'Only JPG, JPEG, PNG, and WEBP images are allowed.',
            'banner_image.max' => 'The banner image must not exceed 12MB.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', $validator->errors()->first('banner_image'));
        }

        try {
            $file = $request->file('banner_image');

            // Check for PHP upload errors
            if (!$file || !$file->isValid()) {
                $uploadError = $file ? $file->getErrorMessage() : 'No valid file was received.';

                return redirect()->back()
                    ->withInput()
                    ->with('error', 'Banner upload failed: ' . $uploadError);
            }

            // Capture file metadata before uploading
            $originalName = $file->getClientOriginalName();
            $fileSize = $file->getSize();
            $mimeType = $file->getMimeType();

            // Upload to Cloudinary via UploadService
            $uploaded = $this->uploadService->processSingleImageUpload([
                'image' => $file,
            ]);

            // Ensure Cloudinary returned a valid response
            if (empty($uploaded['url']) || empty($uploaded['path'])) {
                throw new \RuntimeException('The image upload service did not return a valid upload response.');
            }

            // Save banner details to database
            Banner::create([
                'filename'      => basename($uploaded['url']),
                'original_name' => $originalName,
                'image_url'     => $uploaded['url'],
                'file_path'     => $uploaded['path'],
                'file_size'     => $fileSize,
                'mime_type'     => $mimeType,
                'status'        => 'active',
            ]);

            return redirect()->back()
                ->with('success', 'Banner uploaded successfully!');

        } catch (\Throwable $e) {

            \Log::error('Banner upload failed', [
                'message' => $e->getMessage(),
                'file' => $request->file('banner_image')?->getClientOriginalName(),
                'size' => $request->file('banner_image')?->getSize(),
                'exception' => get_class($e),
            ]);

            return redirect()->back()
                ->withInput()
                ->with('error', 'Banner upload failed: ' . $e->getMessage());
        }
    }

    /**
     * Activate a banner
     */
    public function activate($id)
    {
        try {
            $banner = Banner::findOrFail($id);
            $banner->update(['status' => 'active']);

            return redirect()->back()->with('success', 'Banner activated successfully!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to activate banner.');
        }
    }

    /**
     * Deactivate a banner
     */
    public function deactivate($id)
    {
        try {
            $banner = Banner::findOrFail($id);
            $banner->update(['status' => 'inactive']);

            return redirect()->back()->with('success', 'Banner deactivated successfully!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to deactivate banner.');
        }
    }

    /**
     * Delete a banner
     */
    public function delete($id)
    {
        try {
            $banner = Banner::findOrFail($id);

            if (Storage::disk('public')->exists($banner->file_path)) {
                Storage::disk('public')->delete($banner->file_path);
            }

            // Delete from database
            $banner->delete();

            return redirect()->back()->with('success', 'Banner deleted successfully!');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to delete banner.');
        }
    }

    /**
     * Get active banners (API endpoint)
     */
    public function getActiveBanners()
    {
        $activeBanners = Banner::ActiveBanners();

        return response()->json([
            'success' => true,
            'data' => $activeBanners,
            'count' => $activeBanners->count()
        ]);
    }


}
