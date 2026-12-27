<?php

namespace App\Http\Controllers\v1\Auth;

use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalRequest;
use App\Models\UserDevice;
use App\Services\ActivityTracker;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class GoogleAuthController extends Controller
{

    private UserService $userService;
    public  $tracker;

    public function __construct(UserService $userService, ActivityTracker $activityTracker){

        $this->userService = $userService;
        $this->tracker = $activityTracker;


    }
    public function AuthWithGoogle(Request $request): JsonResponse
    {
        try {
            $validatedData = $request->all();

            $validatedData['account_type'] = 'google';



            $result = $this->userService->authWithGoogle($validatedData);

            if ($result instanceof JsonResponse) {
                return $result;
            }

            return Utility::outputData(
                $result['success'],
                $result['message'],
                $result['data'] ?? [],
                $result['status_code']
            );
        } catch (\Throwable $e) {
            Log::error("Error during Google auth: " . $e->getMessage());
            return Utility::outputData(false, $e->getMessage(), [Utility::getExceptionDetails($e)], 500);
        }
    }


    public function completeOnboarding(GlobalRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $user = $request->user();

            $result = $this->userService->completeOnboarding($user, $validated);

            return Utility::outputData(
                $result['success'],
                $result['message'],
                $result['data'] ?? [],
                $result['status_code']
            );
        } catch (\Throwable $e) {
            Log::error("Failed to complete onboarding: " . $e->getMessage());
            return Utility::outputData(false, 'An error occurred while updating profile.', [], 500);
        }
    }






}
