<?php

use App\Http\Controllers\v1\Auth\AccountDeletionController;
use App\Http\Controllers\v1\Auth\GoogleAuthController;
use App\Http\Controllers\v1\Auth\UserController;
use App\Http\Controllers\v1\Banner\BannerController;
use App\Http\Controllers\v1\Beneficiary\BeneficiaryController;
use App\Http\Controllers\v1\Bill\BillController;
use App\Http\Controllers\v1\Crypto\CryptoController;
use App\Http\Controllers\v1\Crypto\CryptoSettingController;
use App\Http\Controllers\v1\Crypto\CryptoToCashController;
use App\Http\Controllers\v1\Kyc\KycController;
use App\Http\Controllers\v1\Notification\NotificationController;
use App\Http\Controllers\v1\Payment\PaymentChargesController;
use App\Http\Controllers\v1\Payment\PaymentVendingController;
use App\Http\Controllers\v1\Payment\PreferredPaymentController;
use App\Http\Controllers\v1\Payment\SecureInAppTransferController;
use App\Http\Controllers\v1\Tier\TierController;
use App\Http\Controllers\v1\Transaction\TransactionController;
use App\Http\Controllers\v1\Upload\UploadController;
use App\Http\Controllers\v1\VirtualCard\GiftCardController;
use App\Http\Controllers\v1\Webhook\BreetWebhookController;
use App\Http\Controllers\v1\Webhook\DojahWebhookController;
use App\Http\Controllers\v1\Webhook\NombaWebhookController;
use App\Http\Controllers\v1\Webhook\SogoWebhookController;
use App\Http\Controllers\v1\Webhook\VTpassWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth:sanctum', 'verified.account'])->get('/user', function (Request $request) {
    $user = Auth::user()->load(['wallet', 'virtual_accounts']);
    return new \App\Http\Resources\UserResource($user);
});

Route::get('/user/search', [UserController::class, 'search'])->middleware(['auth:sanctum', 'verified.account']);

# Authentication
Route::prefix('auth')->group(function () {
    Route::post('register', [UserController::class, 'Register']);
    Route::post('login', [UserController::class, 'Login'])->name('login')->middleware('throttle:login');
    Route::post('google', [GoogleAuthController::class, 'AuthWithGoogle'])->name('auth.google')->middleware('throttle:login');
    Route::post('/resend-email-otp', [UserController::class, 'resendEmailOTP']);
    Route::post('/complete/onbording', [GoogleAuthController::class, 'completeOnboarding'])->middleware('auth:sanctum');
    Route::post('/credential-exists', [UserController::class, 'checkCredential']);
    Route::post('/verify-email', [UserController::class, 'confirmEmailOtp']);
    Route::post('/change-password', [UserController::class, 'updatePassword'])->middleware('auth:sanctum');
    Route::post('/forget-password', [UserController::class, 'forgetPassword']);
    Route::post('/save-token', [UserController::class, 'saveToken'])->middleware('auth:sanctum');
    Route::post('/change-pin', [UserController::class, 'updateTransactionPin'])->middleware('auth:sanctum');
    Route::post('/logout', [UserController::class, 'Logout'])->middleware('auth:sanctum');
    Route::post('/login-pin', [UserController::class, 'LoginWithPin'])->middleware('throttle:5,1');
    Route::post('/verify-workspace-pin', [UserController::class, 'verifyWorkspacePin'])
        ->middleware(['auth:sanctum', 'throttle:5,15,workspace-pin:']);
    Route::post('/reset-pin', [UserController::class, 'resetPin']);
    Route::post('/validate-reset-token', [UserController::class, 'validateToken']);
    Route::post('/reset-password-guest', [UserController::class, 'resetPasswordGuest']);
});

# Bill Payments (Airtime, Mobile Data, Electricity, Cable TV)
Route::prefix('bill')->middleware(['auth:sanctum', 'verified.account'])->group(function () {
    Route::get('/get-airtime-list', [BillController::class, 'get_airtime_list']);
    Route::get('/get-data-list', [BillController::class, 'get_data_list']);
    Route::get('/get-data-sub-option', [BillController::class, 'get_data_sub_option']);
    Route::post('/buy-airtime', [BillController::class, 'buyAirtime'])->middleware(['idempotency:true', 'throttle:5,1']);
    Route::post('/buy-data', [BillController::class, 'buyData'])->middleware(['idempotency:true', 'throttle:5,1']);

    # Cable TV
    Route::get('/get-cable-lists-option', [BillController::class, 'get_cable_lists_option']);
    Route::get('/get-cable-lists', [BillController::class, 'get_cable_lists']);
    Route::get('/verify-cable', [BillController::class, 'verify_cable']);
    Route::post('/buy-cable', [BillController::class, 'buy_cable'])->middleware(['idempotency:true', 'throttle:5,1']);
    Route::post('/requery', [BillController::class, 'test']);

    # Electricity
    Route::get('/get-electricity-lists-option', [BillController::class, 'get_electricity_lists_option']);
    Route::get('/get-electricity-lists', [BillController::class, 'get_electricity_lists']);
    Route::get('/verify-electricity', [BillController::class, 'verify_electricity']);
    Route::post('/buy-electricity', [BillController::class, 'buy_electricity'])->middleware(['idempotency:true', 'throttle:5,1']);
});

# Transactions
Route::prefix('transaction')->middleware(['auth:sanctum', 'verified.account'])->group(function () {
    Route::get('/get/user/history/{id?}', [TransactionController::class, 'myNGNTransactionHistory']);
    Route::get('/get/crypto/history/{id?}', [TransactionController::class, 'myCryptoTransactionHistory']);
    Route::get('/recent-transfers', [TransactionController::class, 'recentTransfers']);
    Route::post('/send/transaction/history/pdf', [TransactionController::class, 'sendTransactionHistoryPdf']);
});

# Beneficiary
Route::prefix('beneficiary')->middleware(['auth:sanctum', 'verified.account'])->group(function () {
    Route::post('/create', [BeneficiaryController::class, 'createBeneficiary']);
    Route::post('/delete', [BeneficiaryController::class, 'deleteBeneficiary']);
    Route::get('/user/all/{id?}', [BeneficiaryController::class, 'getBeneficiary']);
});

# KYC & Identity Verification (Dojah)
Route::prefix('kyc')->middleware(['auth:sanctum', 'verified.account'])->group(function () {
    Route::post('/verify-bvn', [KycController::class, 'verifyBvn']);
    Route::post('/verify-nin', [KycController::class, 'verifyNin']);
    Route::post('/verify-dl', [KycController::class, 'verifyDriverLicense']);
    Route::get('/tiers-list', [TierController::class, 'getAllTiers']);
    Route::post('/subscribe', [KycController::class, 'subscribeToDojah']);
    Route::post('/safehaven/request/otp', [\App\Http\Controllers\v1\Payment\SafeHavenController::class, 'processAccountCreation']);
    Route::post('/safehaven/resolve/otp', [\App\Http\Controllers\v1\Payment\SafeHavenController::class, 'completeAccountCreation']);
    Route::post('/safehaven/create', [\App\Http\Controllers\v1\Payment\SafeHavenController::class, 'createIndividualSubAccount']);
});

# Webhooks (Approved Providers Only: Nomba, Safe Haven, VTpass, Dojah, Sugo, Breet)
Route::prefix('webhook')->group(function () {
    Route::get('/nomba', fn() => response('Webhook active', 200));
    Route::post('/nomba', [NombaWebhookController::class, 'nombaWebhook']);
    Route::get('/safehaven', fn() => response('Webhook active', 200));
    Route::post('/safehaven/{token?}', [\App\Http\Controllers\v1\Webhook\SafeHavenWebhookController::class, 'handleWebhook']);
    Route::post('/verify-vtu-bills', [VTpassWebhookController::class, 'processVtPassWebHook']);
    Route::post('/kyc', [DojahWebhookController::class, 'dojahWebhook']);
    Route::post('/sogo', [SogoWebhookController::class, 'handleSogoWebhook']);
    Route::post('/breet', [BreetWebhookController::class, 'handleBreetWebhook']);
});

# Wallet & Payments (Safe Haven, Nomba, In-App Transfers)
Route::middleware(['auth:sanctum', 'verified.account'])->prefix('payment')->group(function () {
    Route::get('/preferred-payment', [PreferredPaymentController::class, 'index']);
    Route::post('/in-app-transfer', [SecureInAppTransferController::class, 'InAppTransferNow'])->middleware(['auth:sanctum', 'idempotency:true']);
    Route::post('/calculate-charges', [PaymentChargesController::class, 'calculateFee']);
    Route::post('/get-service-charge', [PaymentChargesController::class, 'getServiceCharge']);

    # Bank Transfers
    Route::get('/list-of-bank', [PaymentVendingController::class, 'getBanks']);
    Route::post('/resolve-account', [PaymentVendingController::class, 'resolveAccount']);
    Route::post('/transfer', [PaymentVendingController::class, 'TransferBank'])->middleware(['idempotency:true', 'throttle:5,1']);

    # Safe Haven Direct Endpoints
    Route::prefix('safehaven')->group(function () {
        Route::get('/list-of-bank', [\App\Http\Controllers\v1\Payment\SafeHavenController::class, 'getBanks']);
        Route::post('/resolve-account', [\App\Http\Controllers\v1\Payment\SafeHavenController::class, 'resolveAccount']);
        Route::post('/transfer', [\App\Http\Controllers\v1\Payment\SafeHavenTransferController::class, 'transferToBank'])->middleware(['idempotency:true', 'throttle:5,1']);
        Route::post('/delete', [\App\Http\Controllers\v1\Payment\SafeHavenController::class, 'deleteAccount']);
        Route::post('/update/{id}', [\App\Http\Controllers\v1\Payment\SafeHavenController::class, 'updateSubAccount']);
    });
});

# Push Notifications
Route::prefix('notification')->middleware('auth:sanctum')->group(function () {
    Route::get('/all', [NotificationController::class, 'getAllNotifications']);
    Route::get('/unread-count', [NotificationController::class, 'getUnreadCount']);
    Route::get('/all-count', [NotificationController::class, 'getAllCount']);
    Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
    Route::get('/read/{id}', [NotificationController::class, 'markAsRead']);
});

# Banners
Route::prefix('banner')->middleware('auth:sanctum')->group(function () {
    Route::get('/all', [BannerController::class, 'getActiveBanners']);
});

# Gift Card Sales (Breet)
Route::prefix('sell/giftcards')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [GiftCardController::class, 'index']);
    Route::get('/{category_id}/subcategories', [GiftCardController::class, 'subCategories']);
    Route::get('/my-list', [GiftCardController::class, 'myList']);
    Route::post('/', [GiftCardController::class, 'sell'])->middleware(['idempotency:true']);
});

# General Account & Uploads
Route::post('/document/upload', [UploadController::class, 'documentUploads'])->middleware('auth:sanctum');
Route::get('/all-announcement', [UserController::class, 'allAnnouncement']);
Route::post('/update-profile-image', [UploadController::class, 'updateProfileImage'])->middleware('auth:sanctum');
Route::get('/transaction/charges', [TransactionController::class, 'getTransactionFee']);

Route::middleware(['auth:sanctum'])->prefix('account/deletion')->name('api.account.deletion.')->group(function () {
    Route::post('/request', [AccountDeletionController::class, 'requestDeletion'])->name('request');
    Route::get('/status', [AccountDeletionController::class, 'checkStatus'])->name('status');
    Route::delete('/cancel', [AccountDeletionController::class, 'cancelRequest'])->name('cancel');
});

# Crypto to Cash
Route::middleware(['auth:sanctum'])->prefix('crypto')->name('crypto.')->group(function () {
    Route::get('/providers/{id?}', [CryptoController::class, 'allProviders'])->name('providers');
    Route::post('/sell', [CryptoController::class, 'sellCrypto'])->name('sell')->middleware(['idempotency:true', 'throttle:5,1']);
    Route::get('/dashboard', [CryptoController::class, 'getCryptoDashboard']);
    Route::get('/transactions', [CryptoController::class, 'myCryptoTransactionHistory']);
    Route::post('/upload', [UploadController::class, 'multipleUploads'])->middleware('auth:sanctum');

    Route::get('/available/networks', [CryptoToCashController::class, 'getAssets']);
    Route::get('/assets/{asset}/rate', [CryptoToCashController::class, 'getRate']);
    Route::post('/generate/address', [CryptoToCashController::class, 'generateDepositAddress']);
    if (app()->environment(['local', 'testing'])) {
        Route::post('/test-deposit', [CryptoToCashController::class, 'simulateTestDeposit']);
    }
    Route::get('/platform/rate', [CryptoToCashController::class, 'PlatformRate']);
    Route::get('/active-provider', [CryptoToCashController::class, 'getActiveProvider']);

    Route::get('/show/account', [CryptoSettingController::class, 'show']);
    Route::put('/update/account', [CryptoSettingController::class, 'update']);
    Route::post('/deposit-intent', [CryptoToCashController::class, 'createDepositIntent']);
    Route::post('/sell/deposit', [CryptoToCashController::class, 'prepareSaleDeposit'])->middleware('throttle:5,1');
});

Route::get('/kyc/provider', [UserController::class, 'kycProvider']);
Route::post('/pushnotification', [UserController::class, 'queuePush'])->middleware(['auth:sanctum', 'throttle:5,1']);
Route::post('/update/profile', [UserController::class, 'updateProfile'])->middleware('auth:sanctum');
