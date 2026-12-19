<?php

namespace App\Http\Controllers\v1\Auth;

use App\Events\PushNotificationEvent;
use App\Helpers\PaymentLogger;
use App\Http\Requests\UpdateProfileRequest;
use App\Http\Requests\UpdateUserProfile;
use App\Models\Settings;
use App\Notifications\PushNotification;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use App\Helpers\UsdtLogger;
use App\Helpers\Utility;
use App\Http\Controllers\Controller;
use App\Http\Requests\GlobalRequest;
use App\Http\Resources\UserResource;
use App\Models\Announcement;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\ActivityTracker;
use App\Services\StroUsdtService;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class UserController extends Controller
{

    private UserService $userService;
    public  $tracker;

    public function __construct(UserService $userService, ActivityTracker $activityTracker){

         $this->userService = $userService;
         $this->tracker = $activityTracker;


    }
    public function Register(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $validatedData['has_completed_onboarding'] = true;
            $validatedData['account_type'] = 'local';

//            if (!empty($validatedData['device_id']) && $this->isDeviceInUse($validatedData['device_id'])) {
//                return Utility::outputData(true, 'This device is already registered to another account', [], 200);
//            }

            $user = $this->userService->processOnboarding($validatedData);

            return Utility::outputData(true, 'User registered successfully', $user, 201);
        } catch (\Exception $e) {
            Log::error("Error during user registration: " . $e->getMessage());

            return Utility::outputData(false, $e->getMessage(), [Utility::getExceptionDetails($e)], 500);
        } catch (Throwable $e) {
        }
    }


    public function Login(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $user = $this->userService->authenticateUser($validatedData);

            if ($user instanceof JsonResponse) {
                return $user;
            }

            $userId = $user['user']['id'] ?? null;

            $this->tracker->track('login', null, [
                'user_id' => $userId,
                'logged in' => true,
            ]);
            try {
                $walletResponse = app(StroUsdtService::class)->createUsdtAddress($userId);
                $user['usdt_wallet'] = $walletResponse['data'] ?? null;
            } catch (\Throwable $ex) {
                UsdtLogger::log("USDT Wallet creation failed for user {$userId}: " . $ex->getMessage());
                $user['usdt_wallet'] = null;
            }

            return Utility::outputData(true, 'Login successful', $user, 200);

        } catch (\Throwable $e) {
            Log::error("Error during login: " . $e->getMessage());
            return Utility::outputData(
                false,
                "Unable to login. Please check your credentials",
                [Utility::getExceptionDetails($e)],
                401
            );
        }
    }



    public function checkCredential(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $response = $this->userService->verifyCredential($validatedData);

            if ($response instanceof JsonResponse) {
                return $response;
            }

            return Utility::outputData(true, 'Credential check complete', $response, 200);
        } catch (\Throwable $e) {
            Log::error('Credential check failed: ' . $e->getMessage());
            return Utility::outputData(false, 'Unable to check credential', [], 500);
        }
    }


    public function allUsers(GlobalRequest $request)
    {
        try {
            $search = $request->input('search');
            $users = $this->userService->fetchAllUsers($search);

            return Utility::outputData(true, 'Users fetched successfully', $users, 200);

        } catch (\Throwable $e) {
            Log::error('Fetching users failed: ' . $e->getMessage());
            return Utility::outputData(false, 'Unable to fetch users', [Utility::getExceptionDetails($e)], 500);
        }
    }


    public function resendEmailOtp(GlobalRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $response = $this->userService->resendEmailOtp($validated);

            if ($response instanceof JsonResponse) {
                return $response;
            }

            return Utility::outputData(true, 'OTP sent to your email address.', [], 200);

        } catch (\Throwable $e) {
            Log::error("Resend OTP error: " . $e->getMessage());
            return Utility::outputData(false, 'Something went wrong while sending OTP.', [], 500);
        }
    }



    public function confirmEmailOtp(GlobalRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            $response = $this->userService->verifyEmailOtp($validated);

            if ($response instanceof JsonResponse) {
                return $response;
            }

            return Utility::outputData(true, 'You have successfully verified your account.', $response, 200);
        } catch (\Throwable $e) {
            Log::error("Email OTP verification failed: " . $e->getMessage());
            return Utility::outputData(false, 'An error occurred. Please try again.', [], 500);
        }
    }


    public function isDeviceInUse($deviceId): bool
    {

        return UserDevice::where('device_id', $deviceId)
            ->where('is_active', true)
            ->exists();
    }




    public function updatePassword(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $data =  $this->userService->processPasswordUpdate($validatedData);
            $this->tracker->track('change_password',  null, [
                'effective' => true,
            ]);
            return  Utility::outputData(true, "Password updated successfully", $data, 200);
        } catch (Throwable $e) {
            return Utility::outputData(false, "Unable to process request, Please try again later", Utility::getExceptionDetails($e), 500);
        }
    }

    public function forgetPassword(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $result = $this->userService->forgetPassword($validatedData);
            return Utility::outputData($result['success'], $result['message'], ($result['data']), 200);
        } catch (\Exception $e) {
            Log::error('Unable to process', (array)$e->getMessage());
            return Utility::outputData(false, 'Unable to process request, Please try again later.', [], 422);
        }
    }


    public function validateToken(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $result = $this->userService->validateResetToken($validatedData);

            return Utility::outputData($result['success'], $result['message'], $result['data'], $result['status']);
        } catch (\Exception $e) {
            Log::error('Token Validation Error: ' . $e->getMessage());
            return Utility::outputData(false, 'Unable to validate code, please try again later.', [], 422);
        }
    }


    public function resetPasswordGuest(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();

            $result = $this->userService->processGuestPasswordReset($validatedData);

            return Utility::outputData(
                $result['success'],
                $result['message'],
                $result['data'],
                $result['status']
            );
        } catch (Throwable $e) {
            Log::error('Guest Password Reset Error: ' . $e->getMessage());
            return Utility::outputData(false, "Unable to process request", [], 500);
        }
    }

    public function resetPin(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $result = $this->userService->resetPin($validatedData);
            return Utility::outputData($result['success'], $result['message'], ($result['data']), 200);
        } catch (\Exception $e) {
            return Utility::outputData(false, 'Unable to process request, Please try again later.', [], 422);
        }
    }

    public function updateTransactionPin(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();

            $data = $this->userService->processTransactionPinUpdate($validatedData);
            if($data instanceof JsonResponse){
                return $data;
            }

            $this->tracker->track('change_translation_pin',  null, [
                'effective' => true,
            ]);
            return Utility::outputData(true, "Transaction PIN updated successfully", $data, 200);
        } catch (Throwable $e) {
            return Utility::outputData(false, "Unable to process request. Please try again later", Utility::getExceptionDetails($e), 500);
        }
    }

    public function saveToken(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $result = $this->userService->processSavingToken($validatedData);
            return Utility::outputData($result['success'], $result['message'], $result['data'], $result['status']);
        } catch (\Exception $e) {
            return Utility::outputData(false, 'Unable to process request, please try again later.', [], 500);
        }
    }


    public function Logout(GlobalRequest $request): JsonResponse
    {
        try {
            $user = Auth::user();
            $result = $this->userService->processLogout($user);
            $this->tracker->track('logout',  null, [
                "effective" => true,
            ]);

            return Utility::outputData($result['success'], $result['message'], $result['data'], $result['status']);
        } catch (\Exception $e) {
            return Utility::outputData(false, 'Unable to logout. Please try again later.', [], 500);
        }
    }


    public function verifyWorkspacePin(Request $request): JsonResponse|Response
    {
        $data = $request->validate(['pin' => ['required', 'string', 'regex:/\A[0-9]{4}\z/']]);
        $hash = $request->user()->pin;
        if (!$hash || !Hash::check($data['pin'], $hash)) {
            return response()->json(['message' => 'Incorrect transaction PIN.'], 422)
                ->header('Cache-Control', 'no-store');
        }

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function LoginWithPin(GlobalRequest $request): JsonResponse
    {
        try {
            $validatedData = $request->validated();
            $result = $this->userService->processPinLoginToken($validatedData);
            return Utility::outputData($result['success'], $result['message'], $result['data'], $result['status']);
        } catch (\Exception $e) {
            Log::error('Pin login failed: ' . $e->getMessage());
            return Utility::outputData(false, 'Unable to process request, please try again later.', [], 500);
        }
    }


    public function allAnnouncement(GlobalRequest $request): JsonResponse
    {
        try {
            $announcements = Announcement::all()->select('message', 'title');
            return Utility::outputData(true, 'Announcements fetched successfully.', $announcements, 200);

        } catch (\Throwable $e) {
            Log::error('Failed to fetch announcements: ' . $e->getMessage());

            return Utility::outputData(false, 'Unable to fetch announcements.', [Utility::getExceptionDetails($e)], 500);
        }
    }


    public static function generateReferralCodesForAllUsers(): void
    {
        // Fetch all users without a referral code
        $users = User::get();

        foreach ($users as $user) {
            $prefix = strtoupper($user->first_name);

            // Generate unique code
            do {
                $code = $prefix . rand(1000, 9999);
            } while (User::where('referral_code', $code)->exists());

            // Save generated code
            $user->referral_code = $code;
            $user->save();
        }
    }

    public function search(Request $request): JsonResponse
    {
        $query = User::query()->select('id', 'first_name', 'last_name', 'email', 'image', 'phone', 'username');

        if ($request->filled('email')) {
            $query->where('email', 'LIKE', '%' . $request->email . '%');
        }

        if ($request->filled('phone_number')) {
            $query->where('phone', 'LIKE', '%' . $request->phone_number . '%');
        }


        $user = $query->first();

        if (!$user) {
            return response()->json([
                'message' => 'User not found'
            ], 404);
        }

        return response()->json([
            'data' => [
                'type' => 'User',
                'id' => $user->id,
                'attributes' => [
                    'first_name' => $user->first_name,
                    'maiden_name' => $user->maiden_name,
                    'last_name' => $user->last_name,
                    'phone_number' => $user->phone,
                    'username' =>$user->username,
                    'image' => $user->image,
                    'email' => $user->email,
                ]
            ]
        ]);
    }


    public function registerQuidaxAccount(Request $request)
    {
        try {
            $validatedData = $request->all();

            $response = $this->userService->registerExistingUsersWithoutQuidax(
                $validatedData
            );

            return Utility::outputData(
                true,
                'Quidax account registered successfully',
                $response,
                200
            );
        } catch (\Throwable $e) {
            Log::error('Quidax account registration failed', [
                'message' => $e->getMessage(),
            ]);

            return Utility::outputData(
                false,
                'Unable to register Quidax account',
                [],
                500
            );
        }
    }





    public function updateProfile(UpdateUserProfile $request)
    {
        $user = $request->user();

        // Retrieve only validated inputs that were actually passed in the request
        $validated = $request->validated();

        // Map 'nationality' request input to 'country' DB column if provided
        $updateData = array_filter([
            'phone'    => $validated['phone'] ?? null,
            'dob'      => $validated['dob'] ?? null,
            'country'  => $validated['nationality'] ?? null,
            'username' => $validated['username'] ?? null,
        ], fn($value) => !is_null($value));

        if (empty($updateData)) {
            return Utility::outputData(
                true,
                'No changes made',
                $user,
                200
            );
        }

        try {
            $user->update($updateData);

            return Utility::outputData(
                true,
                'Profile updated successfully',
                $user->fresh(),
                200
            );
        } catch (QueryException $e) {
            // Double-guard: Catch SQLSTATE[23000] race conditions at the DB level
            if ($e->getCode() === '23000') {
                return Utility::outputData(
                    false,
                    'Username or phone number is already taken by another user.',
                    [],
                    409
                );
            }


            return Utility::outputData(
                false,
                'A database error occurred while updating your profile.',
                [],
                500
            );
        } catch (\Throwable $e) {
            Log::error('Unexpected profile update error: ' . $e->getMessage());

            return Utility::outputData(
                false,
                'An unexpected error occurred.',
                [],
                500
            );
        }
    }

    public function kycProvider()
    {

        return  Settings::get('kyc_provider', 'dojah');

    }


    public function queuePush(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $user = $request->user();

            Log::info('Authenticated push notification request', [
                'user_id' => $user?->id,
            ]);

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'error' => 'Unauthenticated',
                ], 401);
            }

            event(new PushNotificationEvent(
                $user,
                'Test Notification',
                'This is a test push notification.',
                ['category' => 'transaction']
            ));

            return response()->json([
                'success' => true,
                'message' => 'Push notification event dispatched successfully.',
            ]);

        } catch (\Throwable $e) {
            Log::error('Push notification dispatch failed', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'exception' => get_class($e),
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTrace(),
            ], 500);
        }
    }

}
