<?php

namespace App\Services;

use App\Events\QuidaxAddressRequested;
use App\Exceptions\StroUsdtException;
use App\Helpers\Utility;
use App\Helpers\Web3Logger;
use App\Http\Resources\UserResource;
use App\Jobs\ProvisionExternalQuidaxAccount;
use App\Jobs\SendPushNotificationJob;
use App\Mail\NewDeviceVerificationMail;
use App\Mail\SendOtpMail;
use App\Models\QuidaxPaymentAddress;
use App\Models\Settings;
use App\Models\User;
use App\Models\UserDevice;
use App\Notifications\ForgetPasswordNotification;
use App\Notifications\ForgetPinNotification;
use Google_Client;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class UserService
{

    protected QuidaxService $quidaxService;
    protected $services;
    protected NombaService
        $nombaService;
    protected KoraPayService $korapay;

    public function __construct(QuidaxService $quidaxService, NombaService $nombaService, KoraPayService $korapay)
    {
        $this->quidaxService = $quidaxService;
        $this->services = ['SOL']; //'BTC', 'ETH',
        $this->nombaService = $nombaService;
        $this->korapay = $korapay;
    }

    /**
     * @throws \Throwable
     */


    public function processOnboarding(array $validatedData): array
    {
        // 1. Execute local DB provisioning atomically
        $user = DB::transaction(function () use ($validatedData) {
            $user = $this->createUser($validatedData);

            $this->assignUserRole($user);
            $this->createUserWallet($user);
            $this->registerUserDevice($user, $validatedData);

            return $user;
        });
        ProvisionExternalQuidaxAccount::dispatch($user, $validatedData)->afterCommit();

        return $this->generateOnboardingResponse($user);
    }





    public function validateResetToken(array $data): array
    {
        $record = DB::table('password_resets')
            ->where('email', $data['email'])
            ->where('token', $data['token'])
            ->first();

        if (!$record) {
            return [
                'success' => false,
                'message' => 'The code provided is invalid.',
                'data' => [],
                'status' => 400
            ];
        }

      #   Check if token is expired (e.g., older than 60 mins)
        if (Carbon::parse($record->created_at)->addMinutes(5)->isPast()) {
            return [
                'success' => false,
                'message' => 'This code has expired. Please request a new one.',
                'data' => [],
                'status' => 400
            ];
        }

        return [
            'success' => true,
            'message' => 'Code verified successfully.',
            'data' => [
                'email' => $data['email'],
                'token' => $data['token']
            ],
            'status' => 200
        ];
    }


    private function registerUserDevice(User $user, array $validatedData): void
    {
        if (!isset($validatedData['device_id'])) {
            return;
        }

        $deviceInfo = [
            'device_fingerprint' => $validatedData['device_fingerprint'] ?? null,
            'device_name' => $validatedData['device_name'] ?? null,
            'device_type' => $validatedData['device_type'] ?? null,
            'device_token' => $validatedData['device_token'] ?? null,
            'platform' => $validatedData['platform'] ?? null,
            'app_version' => $validatedData['app_version'] ?? null,
        ];

        $user->registerDevice($validatedData['device_id'], $deviceInfo);
    }

    private function createUser(array $validatedData): User
    {
        $referralCode = $this->generateUserReferralCode($validatedData);
        $userData = $this->prepareUserData($validatedData, $referralCode);

        return User::create($userData);
    }

    private function generateUserReferralCode(array $validatedData): string
    {
        return User::generateUniqueReferralCode(
            $validatedData['first_name'],
            $validatedData['last_name']
        );
    }

    private function prepareUserData(array $validatedData, string $referralCode): array
    {
        return [
            'first_name' => $validatedData['first_name'],
            'last_name' => $validatedData['last_name'],
            'email' => $validatedData['email'],
            'password' => Hash::make($validatedData['password']),
            'phone' => $validatedData['phone_number'] ?? null,
            'role' => 'user',
            'username' => $validatedData['username'] ?? null,
            'pin' => Hash::make($validatedData['transaction_pin']),
            'device_token' => $validatedData['device_token'] ?? null,
            'device_type' => $validatedData['device_type'] ?? null,
            'referral_code' => $referralCode,
            'account_level' =>  'tier_1',
            'country' => $validatedData['country'] ?? null,
            'dob' => $validatedData['dob'] ?? null,
            'gender' => $validatedData['gender'] ?? null,
            'account_type' => $validatedData['account_type'],
            'has_completed_onboarding' => $validatedData['has_completed_onboarding']
        ];

    }



    private function assignUserRole(User $user): void
    {
        $user->assignRole('user');
    }

    private function createUserWallet(User $user): void
    {
        $user->wallet()->create([
            'user_id' => $user->id,
            'amount' => 0,
        ]);
    }

    private function getReferralService(): \App\Services\ReferralService
    {
        return new \App\Services\ReferralService();
    }

    private function extractDeviceInfo(array $validatedData): array
    {
        return [
            'device_type' => $validatedData['device_type'] ?? null,
            'device_token' => $validatedData['device_token'] ?? null,
        ];
    }




    private function generateOnboardingResponse(User $user): array
    {
        return [
            'user' => new UserResource($user),
            'token' => $this->generateAuthToken($user),
        ];
    }

    private function generateAuthToken(User $user): string
    {
        return $user->createToken('authToken')->plainTextToken;
    }




    public function authenticateUser(array $credentials): \Illuminate\Http\JsonResponse|array
    {
        $loginField = filter_var($credentials['email_or_username'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';

        $user = User::withTrashed()->where($loginField, $credentials['email_or_username'])->first();

        if (!$user || !Hash::check($credentials['password'], $user->password)) {
            return Utility::outputData(false, 'Invalid credentials', [], 401);
        }

        if ($blockReason = $user->getAccountBlockReason()) {
            $user->tokens()->delete();

            return Utility::outputData(false, $blockReason, [], 403);
        }

      #   Check device restrictions if device_id is provided
            if (isset($credentials['device_id'])) {

                $deviceCheckResult = $this->checkDeviceAuthorization($user, $credentials);

              #   If device check failed, return the error response
                if ($deviceCheckResult !== true) {
                    return $deviceCheckResult;
                }
            }




        return [
            'user' => new UserResource($user),
            'token' => $this->generateAuthToken($user),
        ];
    }


    public function processPinLoginToken(array $data): array
    {
        $user = User::withTrashed()->where("email", $data['email'])->first();

        if (!$user || !Hash::check($data['pin'], $user->pin)) {
            return [
                'success' => false,
                'message' => 'Incorrect PIN.',
                'data' => [],
                'status' => 401,
            ];
        }

        if ($blockReason = $user->getAccountBlockReason()) {
            $user->tokens()->delete();

            return [
                'success' => false,
                'message' => $blockReason,
                'data' => [],
                'status' => 403,
            ];
        }

        $user->device_token = $data['device_token'];
        $token = $this->generateToken($user);
        $user->save();

        return [
            'success' => true,
            'message' => 'User logged in successfully.',
            'data' => [
                'user' => new UserResource($user),
                'token' => $token,
            ],
            'status' => 200,
        ];
    }
    public function generateToken(User $user)
    {
        return $user->createToken('user_token')->plainTextToken;
    }


    /**
     * Check device authorization and register device if valid
     * Returns true if successful, or error response array if failed
     */
    private function checkDeviceAuthorization(User $user, array $credentials): bool|\Illuminate\Http\JsonResponse
    {
        $deviceId = $credentials['device_id'];
        $policyEnabled = filter_var(Settings::get('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN);

        # Only enforce new-device verification & 24-hour restriction when policy is enabled by admin
        if ($policyEnabled && !$user->canLoginFromDevice($deviceId)) {
            $user->email_verified_at = null;
            $user->save();
            $this->sendNewDeviceVerificationEmail($user, $credentials);
        }

        # Register/update device for user
        $deviceInfo = [
            'device_fingerprint' => $credentials['device_fingerprint'] ?? null,
            'device_name' => $credentials['device_name'] ?? null,
            'device_type' => $credentials['device_type'] ?? null,
            'device_token' => $credentials['device_token'] ?? null,
            'platform' => $credentials['platform'] ?? null,
            'app_version' => $credentials['app_version'] ?? null,
        ];

        $user->registerDevice($deviceId, $deviceInfo);

        return true; // Success
    }

    public function processGuestPasswordReset(array $data): array
    {
        $resetRecord = DB::table('password_resets')
            ->where('email', $data['email'])
            ->where('token', $data['token'])
            ->first();

        if (!$resetRecord) {
            return [
                'success' => false,
                'message' => 'Invalid token or email. Please request a new code.',
                'data' => [],
                'status' => 400
            ];
        }

        $user = User::where('email', $data['email'])->first();

        if (!$user) {
            return [
                'success' => false,
                'message' => 'User not found.',
                'data' => [],
                'status' => 404
            ];
        }

        $user->password = Hash::make($data['new_password']);
        $user->save();

        DB::table('password_resets')->where('email', $data['email'])->delete();

        return [
            'success' => true,
            'message' => 'Password updated successfully',
            'data' => new UserResource($user),
            'status' => 200
        ];
    }



    public function registerExistingUsersWithoutQuidax(): array
    {
        $results = [
            'registered' => 0,
            'failed' => 0,
        ];

        User::query()
            ->whereDoesntHave('quidaxAccount')
            ->whereNull('deleted_at')
            ->chunkById(100, function ($users) use (&$results) {
                foreach ($users as $user) {
                    try {
                        $quidaxResult =
                            $this->quidaxService->createQuidaxSubAccount($user);

                        if (empty($quidaxResult['success'])) {
                            $results['failed']++;

                            continue;
                        }

                        $this->quidaxService->saveQuidaxData(
                            $quidaxResult,
                            $user
                        );

                        $results['registered']++;
                    } catch (\Throwable $e) {
                        $results['failed']++;

                        \Illuminate\Support\Facades\Log::error(
                            'Existing user Quidax registration failed',
                            [
                                'user_id' => $user->id,
                                'error' => $e->getMessage(),
                            ]
                        );
                    }
                }
            });

        return $results;
    }
    public function authWithGoogle(array $requestData): bool|array
    {
        $payload = $this->verifyGoogleToken($requestData['id_token']);


        if (!$payload) {
            return [
                'success'     => false,
                'message'     => 'Invalid or expired Google token',
                'status_code' => 401,
            ];
        }

        $email    = $payload['email'];
        $googleId = $payload['sub'];
        $avatar   = $payload['picture'] ?? null;
        $name     = $payload['name'] ?? null;

        $existingUser = User::withTrashed()->where('email', $email)->first();

        if ($existingUser) {
            if ($blockReason = $existingUser->getAccountBlockReason()) {
                $existingUser->tokens()->delete();

                return [
                    'success'     => false,
                    'message'     => $blockReason,
                    'status_code' => 403,
                ];
            }
            if ($existingUser->account_type === 'local') {
                return [
                    'success'     => false,
                    'message'     => 'An account with this email already exists using email and password. Please log in with your credentials.',
                    'status_code' => 409,
                ];
            }

            if ($existingUser->account_type === 'google') {
                if (!empty($requestData['device_id'])) {
                    $deviceCheckResult = $this->checkDeviceAuthorization($existingUser, $requestData);
                    if ($deviceCheckResult !== true) {
                        return $deviceCheckResult;
                    }
                }

                $existingUser->update([
                    'google_id' => $googleId,
                    'image'    => $avatar ?? $existingUser->avatar,
                ]);

                return [
                    'success'     => true,
                    'message'     => 'User logged in successfully.',
                    'data'        => [
                        'user'  => new UserResource($existingUser),
                        'token' => $this->generateAuthToken($existingUser),
                    ],
                    'status_code' => 200,
                ];
            }
        }


        if (!empty($requestData['device_id']) && $this->isDeviceInUse($requestData['device_id'])) {
            return [
                'success' => false,
                'message' => 'This device is already registered to another account.',
                'status_code' => 400,
            ];
        }

      #   Wrap onboarding in a transaction for safety
        return DB::transaction(function () use ($email, $googleId, $avatar, $name, $requestData, $payload) {

            $givenName  = $payload['given_name'] ?? null;
            $familyName = $payload['family_name'] ?? null;
            $fullName   = $payload['name'] ?? '';

            if (!$givenName || !$familyName) {
                $parts      = explode(' ', trim($fullName), 2);
                $givenName  = $parts[0] ?? 'Google';
                $familyName = $parts[1] ?? 'User';
            }

            $userData = [
                'first_name'      => $givenName,
                'last_name'       => $familyName,
                'email'           => $payload['email'],
                'google_id'       => $payload['sub'],
                'avatar'          => $payload['picture'] ?? null,
                'password'        =>  "0000",
                'transaction_pin' => '0000',
                'phone_number'    => "00000",
                'username'        => 'user-' . Utility::token(),
                'device_token'    => $requestData['device_token'] ?? null,
                'device_type'     => $requestData['device_type'] ?? null,
                'device_id'       => $requestData['device_id'] ?? null,
                'referral_code'   => $requestData['referral_code'] ?? null,
                'account_type'    => 'google',
                'has_completed_onboarding' => false,
            ];


            $onboardingResult = $this->processOnboarding($userData);

            return [
                'success'     => true,
                'message'     => 'User registered successfully',
                'data'        => $onboardingResult,
                'status_code' => 201,
            ];
        });
    }

    /**
     * Verifies the Google ID token with client ID matching.
     */
    private function verifyGoogleToken(string $idToken): ?array
    {
        $client = new Google_Client(['client_id' => config('services.google.client_id')]);

        $payload = $client->verifyIdToken($idToken);

        return $payload ?: null;
    }

    /**
     * Generate and store OTP for email verification
     */
    private function generateAndStoreOTP(User $user): string
    {
        $otp = Utility::token();

        # Store OTP in cache for 15 minutes
        Cache::put('verify_email_' . $user->email, $otp, now()->addMinutes(10));
        return $otp;
    }

    /**
     * Send verification email for new device login
     */
    private function sendNewDeviceVerificationEmail(User $user, array $credentials): void
    {
        try {
            $deviceInfo = [
                'platform'       => $credentials['platform'] ?? 'Unknown',
                'login_time'     => now()->format('Y-m-d H:i:s'),
                'ip_address'     => request()->ip(),
                'amount'         => (float) Settings::get('new_device_limit', 10000),
                'policy_enabled' => filter_var(Settings::get('new_device_policy_enabled', false), FILTER_VALIDATE_BOOLEAN),
            ];

            # Send email (create this mailable)
            Mail::to($user->email)->send(new NewDeviceVerificationMail($user, $deviceInfo));

        } catch (\Exception $e) {
            Log::error("Failed to send new device verification email: " . $e->getMessage());
        }
    }
    public function verifyCredential(array $data): \Illuminate\Http\JsonResponse|array
    {
        $fields = array_filter([
            'email' => $data['email'] ?? null,
            'username' => $data['username'] ?? null,
            'phone' => $data['phone_number'] ?? null,
        ]);

        if (count($fields) !== 1) {
            return Utility::outputData(false, 'Provide exactly one of: email, username, or phone_number.', [], 400);
        }

        $key = array_key_first($fields);
        $value = $fields[$key];
        $exists = User::where($key, $value)->exists();

        return [
            'field' => $key,
            'value' => $value,
            'it_exists' => $exists
        ];
    }

    public function verifyEmailOtp(array $data): \Illuminate\Http\JsonResponse|array
    {
        $email = $data['email'];
        $otp = $data['otp'];

        $storedOtp = Cache::get('verify_email_' . $email);

        if (!$storedOtp) {
            return Utility::outputData(false, 'OTP has expired or is invalid.', [], 400);
        }

        if ($storedOtp != $otp) {
            return Utility::outputData(false, 'Invalid OTP.', [], 400);
        }

        Cache::forget('verify_email_' . $email);

        $user = User::where('email', $email)->first();
        $user->email_verified_at = now();
        $user->save();

        return [
            'email' => $email
        ];
    }

    public function resendEmailOtp(array $data): bool|\Illuminate\Http\JsonResponse
    {
        $email = $data['email'];

        $user = User::where('email', $email)->first();
        if (!$user) {
            return Utility::outputData(false, 'Email not found. Please check and try again.', [], 404);
        }

        $otp = rand(100000, 999999);
        Cache::put('verify_email_' . $email, $otp, now()->addMinutes(10));

        try {
            Mail::to($email)->send(new SendOtpMail($otp));
        } catch (\Exception $e) {
            Log::error("Mail sending failed: " . $e->getMessage());
            return Utility::outputData(false, 'Failed to send OTP. Try again later.', [], 500);
        }

        return true;
    }


    public function processPasswordUpdate(array $validatedData): UserResource
    {
        $user = Auth::user();
        $user->password = \Hash::make($validatedData['new_password']);
        $user->save();

        return new UserResource($user);
    }

    public function forgetPassword(array $data): array
    {
        $user = User::where('email', $data['email'])->first();

        if (!$user) {
            return [
                'success' => true,
                'data' => [],
                'message' => "If an account exists for {$data['email']}, you will receive password reset instructions",
                'status' => 200
            ];
        }
        $token = Utility::token();
        DB::table('password_resets')->updateOrInsert(
            ['email' => $user->email],
            [
                'token' => $token,
                'created_at' => now()
            ]
        );

        $user->notify(new ForgetPasswordNotification($user, $token));

        return [
            'success' => true,
            'message' => 'Password reset link sent to your email',
            'data' => [],
            'status' => 200
        ];
    }



    public function resetPin(array $data): array
    {

        $user = User::where('email', $data['email'])->first();
        if (!$user) {
            return ['success' => true,  'data' => [], 'message' => "If an account exists for {$data['email']} , you will receive password reset instructions", 'status' => 200];
        }
        $token =  Utility::pin();
        $hashedPassword = Hash::make($token);
        $user->pin = $hashedPassword;
        $user->save();

        $user->notify(new ForgetPinNotification($user, $token));

        return ['success' => true, 'message' => 'Pin sent',  'data' => [], 'status' => 200];

    }

    public function processTransactionPinUpdate(array $validatedData)
    {
        $user = Auth::user();

        #  Verify current transaction pin
        if (!\Hash::check($validatedData['current_pin'], $user->pin)) {
            return Utility::outputData(false, 'Current transaction PIN is incorrect', [], 400);
        }

        #  Save new transaction pin securely
        $user->pin = \Hash::make($validatedData['new_pin']);
        $user->save();

        return new UserResource($user);
    }


    public function processSavingToken(array $data): array
    {
        $user = Auth::user();
        $user->update(['device_token' => $data['device_token']]);

        return [
            'success' => true,
            'message' => 'Token save successfully.',
            'data' => [$data['device_token']],
            'status' => 200
        ];
    }

    public function processLogout($user): array
    {
        if ($user && $user->currentAccessToken()) {
            $user->tokens()->delete();

            return [
                'success' => true,
                'message' => 'Logout successful. Token revoked.',
                'data' => [],
                'status' => 200
            ];
        }

        return [
            'success' => false,
            'message' => 'No active session found.',
            'data' => [],
            'status' => 400
        ];
    }





    public function fetchAllUsers(?string $search = null): array
    {
        $users = User::with('virtual_accounts:id,user_id,account_number')
            ->select('id', 'first_name', 'last_name', 'username', 'email', 'image')
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", ["%{$search}%"])
                        ->orWhereHas('virtual_accounts', function ($q2) use ($search) {
                            $q2->where('account_number', 'like', "%{$search}%");
                        });
                });
            })
            ->get();

        return $users->map(function ($user) {
            return [
                'user_id' => $user->id,
                'first_name' => $user->first_name,
                'username' => $user->username,
                'email' => $user->email,
                'image' => $user->image,
                'last_name' => $user->last_name,
                'account_number' => optional($user->virtual_accounts->first())->account_number,

            ];
        })->toArray();
    }

    /**
     * Revoke all tokens for a user on a specific device
     */
    private function revokeDeviceTokens(User $user, string $deviceId): void
    {
        try {
          #   If using Laravel Sanctum
            $user->tokens()
                ->where('name', 'like', "%{$deviceId}%")
                ->delete();
        } catch (\Exception $e) {
            Log::error("Failed to revoke device tokens: " . $e->getMessage());
        }
    }



    public function completeOnboarding(User $user, array $data): array
    {
        $user->update([
            'pin'                      => Hash::make($data['transaction_pin']),
            'phone'                    => $data['phone_number'],
            'dob'                      => $data['dob'],
            'country'                  => $data['country'],
            'device_token'             => $data['device_token'],
            'device_type'              => $data['device_type'],
            'has_completed_onboarding' => true,
        ]);

        return [
            'success'     => true,
            'message'     => 'Profile onboarding completed successfully.',
            'status_code' => 200,
        ];
    }

    public function isDeviceInUse($deviceId): bool
    {

        return UserDevice::where('device_id', $deviceId)
            ->where('is_active', true)
            ->exists();
    }


}
