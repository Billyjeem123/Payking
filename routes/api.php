<?php

use App\Http\Controllers\v1\Admin\NetworkProviderController;
use App\Http\Controllers\v1\Auth\AccountDeletionController;
use App\Http\Controllers\v1\Auth\UserController;
use App\Http\Controllers\v1\Banner\BannerController;
use App\Http\Controllers\v1\Beneficiary\BeneficiaryController;
use App\Http\Controllers\v1\Bill\BillController;
use App\Http\Controllers\v1\Crypto\CryptoController;
use App\Http\Controllers\v1\Crypto\CryptoSettingController;
use App\Http\Controllers\v1\Crypto\CryptoToCashController;
use App\Http\Controllers\v1\Crypto\QuidaxController;
use App\Http\Controllers\v1\Crypto\QuidaxTransferController;
use App\Http\Controllers\v1\Eligibility\EligibilityApiController;
use App\Http\Controllers\v1\Flight\FlightController;
use App\Http\Controllers\v1\GlobalAcion\GlobalActionRequestApiController;
use App\Http\Controllers\v1\HelpCenter\HelpCenterApiController;
use App\Http\Controllers\v1\HelpCenter\HelpCenterSupportController;
use App\Http\Controllers\v1\Investment\UserInvestmentController;
use App\Http\Controllers\v1\Kyc\KycController;
use App\Http\Controllers\v1\Notification\NotificationController;
use App\Http\Controllers\v1\Passport\PassportController;
use App\Http\Controllers\v1\Payment\PaymentChargesController;
use App\Http\Controllers\v1\Payment\PaymentVendingController;
use App\Http\Controllers\v1\Payment\SecureInAppTransferController;
use App\Http\Controllers\v1\Referrral\ReferralController;
use App\Http\Controllers\v1\Tier\TierController;
use App\Http\Controllers\v1\Transaction\TransactionController;
use App\Http\Controllers\v1\Upload\UploadController;
use App\Http\Controllers\v1\VirtualCard\CardController;
use App\Http\Controllers\v1\VirtualCard\GiftCardController;
use App\Http\Controllers\v1\VirtualCard\StrollWalletController;
use App\Http\Controllers\v1\VirtualCard\StroUsdtController;
use App\Http\Controllers\v1\VirtualCard\VirtualCardFeeController;
use App\Http\Controllers\v1\Visa\VisaController;
use App\Http\Controllers\v1\Webhook\BreetWebhookController;
use App\Http\Controllers\v1\Webhook\CardWebhookController;
use App\Http\Controllers\v1\Webhook\SogoWebhookController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

require __DIR__.'/bridge.php';

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware(['auth:sanctum', 'verified.account'])->get('/user', function (Request $request) {
    $user = Auth::user()->load(['wallet', 'virtual_accounts', 'virtual_cards', 'usdtWallet', 'quidaxWallet'])->loadCount('referrals');
       return new \App\Http\Resources\UserResource($user);
});

Route::get('/user/search', [UserController::class, 'search'])->middleware(['auth:sanctum', 'verified.account']);
Route::post('quidax/generate', [UserController::class, 'registerQuidaxAccount']);
# Authentication
Route::prefix('auth')->group(function () {
    Route::post('register', [UserController::class, 'Register']);
    Route::post('login', [UserController::class, 'Login'])->name('login')->middleware('throttle:login');
    Route::post('google', [\App\Http\Controllers\v1\Auth\GoogleAuthController::class, 'AuthWithGoogle'])->name('auth.google')->middleware('throttle:login');
    Route::post('/resend-email-otp', [UserController::class, 'resendEmailOTP']);
    Route::post('/complete/onbording', [\App\Http\Controllers\v1\Auth\GoogleAuthController::class, 'completeOnboarding'])->middleware('auth:sanctum');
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


# Bill Payment
Route::prefix('bill')->middleware(['auth:sanctum', 'verified.account'])->group(function () {
    Route::get('/get-airtime-list', [BillController::class, 'get_airtime_list']);
    Route::get('/get-data-list', [BillController::class, 'get_data_list']);
    Route::get('/get-data-sub-option', [BillController::class, 'get_data_sub_option']);
    Route::post('/buy-airtime', [BillController::class, 'buyAirtime'])->middleware(['idempotency:true','throttle:5,1']);
    Route::post('/buy-data', [BillController::class, 'buyData'])->middleware(['idempotency:true','throttle:5,1']);
    Route::get('/get-cable-lists-option', [BillController::class, 'get_cable_lists_option']);
    Route::get('/get-cable-lists', [BillController::class, 'get_cable_lists']);
    Route::get('/verify-cable', [BillController::class, 'verify_cable']);
    Route::post('/buy-cable', [BillController::class, 'buy_cable'])->middleware(['idempotency:true','throttle:5,1']);
    Route::post('/requery', [BillController::class, 'test']);
    Route::get('/supported/countries', [BillController::class, 'supportedCountries']);
    Route::post('/operator/phone', [BillController::class, 'getOperatorByPhone']);
    Route::post('/operator/data/bundle', [BillController::class, 'getOperatorDataBundles']);
    Route::post('/international/airtime-data', [BillController::class, 'purchaseInternationAirtimeData'])->middleware(['idempotency:true','throttle:5,1']);
    # Electricity
    Route::get('/get-electricity-lists-option', [BillController::class, 'get_electricity_lists_option']);
    Route::get('/get-electricity-lists', [BillController::class, 'get_electricity_lists']);
    Route::get('/verify-electricity', [BillController::class, 'verify_electricity']);
    Route::post('/buy-electricity', [BillController::class, 'buy_electricity'])->middleware(['idempotency:true','throttle:5,1']);

    Route::get('/get-jamb-lists-option', [BillController::class, 'get_jamb_lists_option']);
    Route::get('/get-jamb-lists', [BillController::class, 'get_jamb_list']);
    Route::post('/buy-jamb', [BillController::class, 'buy_jamb'])->middleware(['idempotency:true','throttle:5,1']);
    Route::get('/verify-jamb', [BillController::class, 'verify_jamb']);

    Route::get('/get-waec-lists-option', [BillController::class, 'get_waec_lists_option']);
    Route::get('/get-waec-lists', [BillController::class, 'get_waec_list']);
    Route::post('/buy-waec', [BillController::class, 'buy_waec_direct']);


    Route::get('/get-broadband-lists-option', [BillController::class, 'get_broadband_lists_option']);
    Route::get('/get-broadband-lists', [BillController::class, 'get_broadband_list']);
    Route::post('/buy-broadband-spectranent', [BillController::class, 'buy_broadband_spectranent'])->middleware(['idempotency:true','throttle:5,1']);
    Route::post('/buy-broadband-smile', [BillController::class, 'buy_broadband_smile'])->middleware(['idempotency:true','throttle:5,1']);
    Route::post('/verify-broadband-smile', [BillController::class, 'verify_broadband_smile']);


    Route::get('/get-international-countries', [BillController::class, 'get_international_countries']);
    Route::get('/get-international-airtime-product-types', [BillController::class, 'get_international_airtime_product_types']);
    Route::get('/get-international-airtime-operators', [BillController::class, 'get_international_airtime_operators']);
    Route::get('/get-international-airtime-variation', [BillController::class, 'get_international_airtime_variation']);
    Route::post('/buy-international-airtime', [BillController::class, 'buy_international_airtime'])->middleware(['idempotency:true','throttle:5,1']);

    Route::get('/get-giftcard-lists', [BillController::class, 'get_giftcard_list']);
    Route::post('/buy-giftcard', [BillController::class, 'buy_giftcard'])->middleware(['idempotency:true','throttle:5,1']);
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

Route::prefix('kyc')->middleware(['auth:sanctum', 'verified.account'])->group(function () {
    Route::post('/verify-bvn', [KycController::class, 'verifyBvn']);
    Route::post('/verify-nin', [KycController::class, 'verifyNin']);
    Route::post('/verify-dl', [KycController::class, 'verifyDriverLicense']);
    Route::get('/tiers-list', [TierController::class, 'getAllTiers']);
    Route::post('/subscribe', [KycController::class, 'subscribeToDojah']);
});

Route::prefix('webhook')->group(function () {
    Route::get('/nomba', fn() => response('Webhook active', 200));
    Route::post('/nomba', [\App\Http\Controllers\v1\Webhook\NombaWebhookController::class, 'nombaWebhook']);
    Route::get('/safehaven', fn() => response('Webhook active', 200));
    Route::post('/korapay', [\App\Http\Controllers\v1\Webhook\KoraPayWebhookController::class, 'KoraPayWebhook']);
    Route::post('/verify-vtu-bills', [\App\Http\Controllers\v1\Webhook\VTpassWebhookController::class, 'processVtPassWebHook']);
    Route::post('/paystack', [\App\Http\Controllers\v1\Webhook\PaystackWebhookController::class, 'paystackWebhook']);
    Route::post('/kyc', [\App\Http\Controllers\v1\Webhook\DojahWebhookController::class, 'dojahWebhook']);
    Route::get('/kyc/smileid', fn() => response('Webhook active', 200));
    Route::post('/kyc/smileid', [\App\Http\Controllers\v1\Webhook\SmileIdWebhookController::class, 'smileidWebhook']);
    Route::post('/virtual-card', [\App\Http\Controllers\v1\Webhook\StrollWalletWebhookController::class, 'handle']);
//    Route::get('/quidax', fn() => response('Webhook active', 200));
    Route::post('/quidax', [\App\Http\Controllers\v1\Webhook\QuidaxWebhookController::class, 'processQuidax'])->middleware('verify.quidax');
    Route::post('/sogo', [SogoWebhookController::class, 'handleSogoWebhook']);
    Route::post('/breet', [BreetWebhookController::class, 'handleBreetWebhook']);

});

Route::middleware(['auth:sanctum', 'verified.account'])->prefix('payment')->group(function () {

    /*
    |--------------------------------------------------------------------------
    | Paystack Routes
    |--------------------------------------------------------------------------
    */
    Route::get('/preferred-payment', [\App\Http\Controllers\v1\Payment\PreferredPaymentController::class, 'index']);



    /*
    |--------------------------------------------------------------------------
    | In-App Transfer
    |--------------------------------------------------------------------------
    */
    Route::post('/in-app-transfer', [SecureInAppTransferController::class, 'InAppTransferNow'])->middleware(['auth:sanctum', 'idempotency:true']);
    Route::post('/calculate-charges', [PaymentChargesController::class, 'calculateFee']);
    Route::post('/get-service-charge', [PaymentChargesController::class, 'getServiceCharge']);
    Route::post('pay/epin/permit', [PaymentChargesController::class, 'payPermit'])->middleware('idempotency:true');


    /*
    |--------------------------------------------------------------------------
    | Transfers (Bank & Nomba)
    |--------------------------------------------------------------------------
    */

        # Bank  Transfer

            Route::get('/list-of-bank', [PaymentVendingController::class, 'getBanks']);
            Route::post('/resolve-account', [PaymentVendingController::class, 'resolveAccount']);
            Route::post('/transfer', [PaymentVendingController::class, 'TransferBank'])->middleware(['idempotency:true','throttle:5,1']);

});


Route::middleware('auth:sanctum')->group(function () {
    Route::get('/referral/link', [ReferralController::class, 'getReferralLink']);
    Route::get('/referral/history', [ReferralController::class, 'getReferralHistory']);
    Route::get('/referral/stats', [ReferralController::class, 'getReferralStats']);
});


Route::middleware(['auth:sanctum','tier:tier_3', 'verified.account'])->prefix('strollwallet')->group(function () {
    Route::post('/create/account', [StrollWalletController::class, 'createAccount']);
    Route::get('/get-customer', [StrollWalletController::class, 'getCustomerData']);
    Route::post('/create/card', [StrollWalletController::class, 'createCard'])->middleware(['idempotency:true','throttle:5,1']);
    Route::post('/update/customer', [StrollWalletController::class, 'updateCustomer']);
    Route::get('/card-info/{card_id}', [StrollWalletController::class, 'getCardDetails']);
    Route::post('/fund/account', [StrollWalletController::class, 'FundWallet']);
    Route::post('/card-transactions/{card_id}', [StrollWalletController::class, 'getCardTransactions']);
    Route::post('/withdrawal', [StrollWalletController::class, 'WithdrawFromCard']);
    Route::post('/withdrawal/status', [StrollWalletController::class, 'withdrawalStatus']);
    Route::get('/transaction-settings', [VirtualCardFeeController::class, 'index']);
    Route::get('/{type}', [VirtualCardFeeController::class, 'show']);
    Route::get('/display/{type}', [VirtualCardFeeController::class, 'display']);
    Route::post('/calculate', [VirtualCardFeeController::class, 'calculate']);
    Route::post('/calculate-bulk', [VirtualCardFeeController::class, 'calculateBulk']);
    Route::post('/freeze-unfreeze', [StrollWalletController::class, 'freezeUnFreezeCard']);
    Route::post('/create/usdt', [StroUsdtController::class, 'generateUsdtAddress']);
    Route::post('/request/deletion', [StrollWalletController::class, 'requestDeletion']);
    Route::get('/usdt-history', [StroUsdtController::class, 'getUsdtHistory']);
    Route::post('/send-usdt', [StroUsdtController::class, 'sendUsdt']);
    Route::get('/usdt/exchange-rate', [StroUsdtController::class, 'getExchangeRate']);
    Route::post('/usdt/convert', [StroUsdtController::class, 'convert'])->middleware(['idempotency:true','throttle:5,1']);
    Route::post('/virtual-card/fund-usdt', [StroUsdtController::class, 'fundFromUsdt'])->middleware(['idempotency:true','throttle:5,1']);
    Route::get('/epin/provider', [StroUsdtController::class, 'getProviders']);
    Route::post('/epin/buy', [StroUsdtController::class, 'buy'])->middleware(['idempotency:true','throttle:5,1']);
    Route::get('/epin/files', [StroUsdtController::class, 'getMyPdfs']);
    Route::get('/epin/download/{filename}', [StroUsdtController::class, 'downloadByFilename']);

});

Route::middleware(['auth:sanctum', 'tier:tier_3'])->prefix('cards')->group(function () {
    Route::post('/create/naira-card', [CardController::class, 'createNairaCard'])->middleware(['idempotency:true', 'throttle:5,1']);
    Route::post('/change-pin', [CardController::class, 'changePin']);
    Route::get('/get/naira-card', [CardController::class, 'viewPhysicalCard']);
    Route::get('/history', [CardController::class, 'viewCardHistory']);
    Route::post('/enable-2fa', [CardController::class, 'enable2fa']);
    Route::post('/reset-pin', [CardController::class, 'resetPin']);
    Route::post('/create-dispute', [CardController::class, 'createDispute']);
    Route::post('/update-status', [CardController::class, 'updateCardStatus']);
    Route::post('/delivery', [CardController::class, 'updateAddress']);
    Route::get('/fees', [CardController::class, 'getFees']);
});

Route::prefix('betting')->group(function () {
    Route::get('/betsites', [\App\Http\Controllers\v1\Betting\BettingVendingController::class, 'getBettingSites'])->middleware('auth:sanctum');
    Route::get('/verify-account', [\App\Http\Controllers\v1\Betting\BettingVendingController::class, 'verifyBettingAccount'])->middleware('auth:sanctum');
    Route::post('/redbiller-fund', [\App\Http\Controllers\v1\Betting\BettingVendingController::class, 'fundBettingAccount'])->middleware(['auth:sanctum', 'throttle:5,1', 'api', 'idempotency:true']);
    Route::match(['get', 'post'], '/verify-transaction/{reference}', [\App\Http\Controllers\v1\Betting\BettingVerificationController::class, 'verifyTransaction'])->name('betting.callback');

});


Route::prefix('airtime-to-cash')->middleware('auth:sanctum')->group(function () {
    Route::get('/provider', [NetworkProviderController::class, 'getActiveProviders']);
    Route::post('/submit', [NetworkProviderController::class, 'submitRequest'])->middleware(['idempotency:true','throttle:5,1']);
    Route::get('/user-requests', [NetworkProviderController::class, 'userRequests']);
    Route::post('/network-provider/calculate-amount', [NetworkProviderController::class, 'calculateAmount'])->name('api.network-provider.calculate');

});


Route::prefix('notification')->middleware('auth:sanctum')->group(function () {
    Route::get('/all', [NotificationController::class, 'getAllNotifications']);
    Route::get('/unread-count', [NotificationController::class, 'getUnreadCount']);
    Route::get('/all-count', [NotificationController::class, 'getAllCount']);
    Route::post('/mark-all-read', [NotificationController::class, 'markAllAsRead']);
    Route::get('/read/{id}', [NotificationController::class, 'markAsRead']);
});


Route::prefix('banner')->middleware('auth:sanctum')->group(function () {
    Route::get('/all', [BannerController::class, 'getActiveBanners']);

});

Route::middleware(['auth:sanctum'])->prefix('wakanow')->group(function () {
    Route::post('flight/search', [FlightController::class, 'searchFlights']);
    Route::post('flight/select', [FlightController::class, 'selectFlight']);
    Route::post('flight/book', [FlightController::class, 'bookFlight']);
    Route::post('flight/ticket', [FlightController::class, 'ticketFlight']);
    Route::get('flight/airports', [FlightController::class, 'airports']);
    Route::get('flight/airports-raw', [FlightController::class, 'airportsRaw']);
});




Route::prefix('sell/giftcards')->middleware('auth:sanctum')->group(function () {
    Route::get('/', [GiftCardController::class, 'index']);
    Route::get('/{category_id}/subcategories', [GiftCardController::class, 'subCategories']);
    Route::get('/my-list', [GiftCardController::class, 'myList']);
    Route::post('/', [GiftCardController::class, 'sell'])->middleware(['idempotency:true']);
});


Route::prefix('buy/giftcards')->middleware('auth:sanctum')->group(function () {
    Route::get('/countries', [GiftCardController::class, 'countries']);
    Route::get('/product/countries/', [GiftCardController::class, 'getProductByCountry']);
    Route::post('/calculate-price', [GiftCardController::class, 'calculatePrice']);
    Route::post('/purchase', [GiftCardController::class, 'purchase'])->middleware(['auth:sanctum', 'idempotency:true']);
});


Route::post('/document/upload', [\App\Http\Controllers\v1\Upload\UploadController::class, 'documentUploads'])->middleware('auth:sanctum');

Route::get('/all', [UserController::class, 'allUsers']);
Route::get('/all-announcement', [UserController::class, 'allAnnouncement']);
Route::post('/update-profile-image', [UploadController::class, 'updateProfileImage'])->middleware('auth:sanctum');
Route::get('/transaction/charges', [TransactionController::class, 'getTransactionFee']);


Route::middleware(['auth:sanctum'])->prefix('account/deletion')->name('api.account.deletion.')->group(function () {
    Route::post('/request', [AccountDeletionController::class, 'requestDeletion'])->name('request');
    Route::get('/status', [AccountDeletionController::class, 'checkStatus'])->name('status');
    Route::delete('/cancel', [AccountDeletionController::class, 'cancelRequest'])->name('cancel');
});

Route::middleware(['auth:sanctum'])->prefix('crypto')->name('crypto.')->group(function () {
    Route::get('/providers/{id?}', [CryptoController::class, 'allProviders'])->name('providers');
    Route::post('/sell', [CryptoController::class, 'sellCrypto'])->name('sell');
    Route::get('/dashboard', [CryptoController::class, 'getCryptoDashboard']);
    Route::get('/transactions', [CryptoController::class, 'myCryptoTransactionHistory']);
    Route::post('/upload', [\App\Http\Controllers\v1\Upload\UploadController::class, 'multipleUploads'])->middleware('auth:sanctum');



    #Quidax crypto methods
    Route::get('/available/wallets', [QuidaxController::class, 'Wallets'])->name('wallets');
    Route::post('/live/balance', [\App\Http\Controllers\v1\Crypto\QuidaxController::class, 'checkLiveBalance'])->name('live.balance');
    Route::get('/wallet/generate/{serviceID}', [QuidaxController::class, 'getOrGenerateWallet'])->name('generate.wallet');

    Route::get('/user/wallet', [QuidaxController::class, 'getWalletAddress'])->name('users.wallet');
    Route::get('/withdrawal/fee', [QuidaxController::class, 'getWithdrawalFee']);
    Route::post('/transfer', [QuidaxTransferController::class, 'processTransfer'])->name('transfer');
    Route::post('/swap/quote', [\App\Http\Controllers\v1\Crypto\QuidaxSwapController::class, 'InitiateSwapTransaction'])->name('swap');
    Route::post('/swap/requote', [\App\Http\Controllers\v1\Crypto\QuidaxSwapController::class, 'requoteSwapTransaction'])->name('swap.requote');
    Route::post('/swap/execute', [\App\Http\Controllers\v1\Crypto\QuidaxSwapController::class, 'executeSwap'])->name('execute');


    #Platform crypto methods
    Route::post('/conversion/prices', [CryptoController::class, 'getLivePreview'])->name('live.preview');
    Route::post('/buy/platform', [\App\Http\Controllers\v1\Crypto\PlatformCryptoBuyController::class, 'processTransfer'])->middleware(['idempotency:true','throttle:5,1']);
    Route::post('/sale/platform', [\App\Http\Controllers\v1\Crypto\PlatformCryptoSaleController::class, 'processSale'])->middleware(['idempotency:true','throttle:5,1']);


    #Crypto to cash

    Route::get('/available/networks', [CryptoToCashController::class, 'getAssets']);
    Route::get('/assets/{asset}/rate', [CryptoToCashController::class, 'getRate']);
    Route::post('/generate/address', [CryptoToCashController::class, 'generateDepositAddress']);
    Route::post('/test-deposit', [CryptoToCashController::class, 'simulateTestDeposit']);
    Route::get('/platform/rate', [CryptoToCashController::class, 'PlatformRate']);
    Route::get('/active-provider', [CryptoToCashController::class, 'getActiveProvider']);


    Route::get('/show/account', [CryptoSettingController::class, 'show']);
    Route::put('/update/account', [CryptoSettingController::class, 'update']);
    Route::post('/deposit-intent', [CryptoToCashController::class, 'createDepositIntent']);
    Route::post('/sell/deposit', [CryptoToCashController::class, 'prepareSaleDeposit'])->middleware('throttle:5,1');


});

Route::middleware(['auth:sanctum'])->prefix('investment')->group(function () {
    Route::get('/overview', [UserInvestmentController::class, 'overview']);
    Route::get('/plans', [UserInvestmentController::class, 'plans']);
    Route::get('/plans/{planId}', [UserInvestmentController::class, 'planDetails']);
    Route::post('/subscribe', [UserInvestmentController::class, 'subscribe'])->middleware(['idempotency:true','throttle:5,1']);
    Route::get('/history', [UserInvestmentController::class, 'history']);
    Route::get('/history/{id}', [UserInvestmentController::class, 'show']);
    Route::post('/wallet/withdraw', [UserInvestmentController::class, 'withdrawToMainWallet'])->middleware(['idempotency:true','throttle:5,1']);
});



Route::middleware(['auth:sanctum'])->prefix('visa')->group(function () {
    Route::get('/all', [VisaController::class, 'indexTypes']);
    Route::get('/applications', [VisaController::class, 'userApplications']);
    Route::get('/applications/{reference}', [VisaController::class, 'showApplication']);
    Route::post('/applications', [VisaController::class, 'store'])->middleware(['idempotency:true','throttle:5,1']);
});


    Route::middleware('auth:sanctum')->prefix('passport')->group(function () {
        Route::get('/categories', [PassportController::class, 'Services']);
        Route::get('/categories/{id}', [PassportController::class, 'getService']);
        Route::post('/apply', [PassportController::class, 'apply'])->middleware(['idempotency:true','throttle:5,1']);
        Route::get('/applications', [PassportController::class, 'userApplications']);
        Route::get('/applications/{reference}', [PassportController::class, 'showApplication']);
    });



    Route::middleware('auth:sanctum')->prefix('action-requests')->group(function () {
        Route::get('/', [GlobalActionRequestApiController::class, 'getUserPendingRequests']);
        Route::get('/{requestId}', [GlobalActionRequestApiController::class, 'showRequest']);
        Route::post('/{requestId}/respond', [GlobalActionRequestApiController::class, 'respondToRequest']);
});

Route::middleware('auth:sanctum')->prefix('eligibility')->group(function () {
    Route::get('/countries', [EligibilityApiController::class, 'countries']);
    Route::get('/config', [EligibilityApiController::class, 'getMobileConfig']);
    Route::get('/questions', [EligibilityApiController::class, 'getQuestionsByDestination']);
    Route::post('/run-assessment', [EligibilityApiController::class, 'runAssessment'])
        ->middleware(['idempotency:true', 'throttle:5,1']);
    Route::get('/assessments', [EligibilityApiController::class, 'userAssessments']);
    Route::get('/assessments/{reference}', [EligibilityApiController::class, 'showAssessment']);
});



Route::middleware('auth:sanctum')->prefix('help-center')->group(function () {
    Route::get('/overview', [HelpCenterApiController::class, 'overview']);
    Route::get('/categories', [HelpCenterApiController::class, 'categories']);
    Route::get('/categories/{slug}/articles', [HelpCenterApiController::class, 'categoryArticles']);
    Route::get('/articles', [HelpCenterApiController::class, 'articles']);
    Route::get('/articles/{slug}', [HelpCenterApiController::class, 'showArticle']);
    Route::post('/articles/{slug}/feedback', [HelpCenterApiController::class, 'submitFeedback'])
        ->middleware(['throttle:10,1']);
});

Route::prefix('help-center')->group(function () {
    Route::get('/support-team', [HelpCenterSupportController::class, 'index']);
});

Route::get('/kyc/provider', [UserController::class, 'kycProvider']);
Route::post('/pushnotification', [UserController::class, 'queuePush'])->middleware(['auth:sanctum','throttle:5,1']);


Route::get('/visa/types', [\App\Http\Controllers\v1\Visa\VisaController::class, 'getActiveVisaTypes']);
Route::get('/test', [UserController::class, 'generateReferralCodesForAllUsers']);
Route::post('/update/profile', [UserController::class, 'updateProfile'])->middleware('auth:sanctum');
