<?php

use App\Http\Controllers\v1\Admin\AccountDeletionAdminController;
use App\Http\Controllers\v1\Admin\AdminAuthController;
use App\Http\Controllers\v1\Admin\AdminController;
use App\Http\Controllers\v1\Admin\AdminGiftCardController;
use App\Http\Controllers\v1\Admin\AdminWalletTransactionController;
use App\Http\Controllers\v1\Admin\Crypto\CryptoTransactionController;
use App\Http\Controllers\v1\Admin\Crypto\CryptoUserWalletController;
use App\Http\Controllers\v1\Admin\CryptoController;
use App\Http\Controllers\v1\Admin\Eligibility\EligibilityAdminController;
use App\Http\Controllers\v1\Admin\EmailController;
use App\Http\Controllers\v1\Admin\HelpCenter\HelpCenterAdminController;
use App\Http\Controllers\v1\Admin\EpinRateController;
use App\Http\Controllers\v1\Admin\GiftCard\BuyGiftCardAdminController;
use App\Http\Controllers\v1\Admin\GiftCards\SogoGiftCardTransactionController;
use App\Http\Controllers\v1\Admin\GlobalAction\GlobalActionRequestController;
use App\Http\Controllers\v1\Admin\InvestmentController;
use App\Http\Controllers\v1\Admin\InvestmentPayoutController;
use App\Http\Controllers\v1\Admin\InvestmentPlanController;
use App\Http\Controllers\v1\Admin\KycManagementController;
use App\Http\Controllers\v1\Admin\MigrationRefundsController;
use App\Http\Controllers\v1\Admin\NairaCardController;
use App\Http\Controllers\v1\Admin\NetworkProviderController;
use App\Http\Controllers\v1\Admin\Passport\PassportApplicationController;
use App\Http\Controllers\v1\Admin\Passport\PassportTypeController;
use App\Http\Controllers\v1\Admin\PaymentWebhookAdminController;
use App\Http\Controllers\v1\Admin\PlatformRevenueController;
use App\Http\Controllers\v1\Admin\ProfileController;
use App\Http\Controllers\v1\Admin\PushNotificationController;
use App\Http\Controllers\v1\Admin\ReferralManagementController;
use App\Http\Controllers\v1\Admin\RewardsController;
use App\Http\Controllers\v1\Admin\SugoWebhookAdminController;
use App\Http\Controllers\v1\Admin\UserInvestmentPortfolioController;
use App\Http\Controllers\v1\Admin\VirtualCardSettingsController;
use App\Http\Controllers\v1\Admin\TransactionFeeController;
use App\Http\Controllers\v1\Admin\Visa\VisaApplicationController;
use App\Http\Controllers\v1\Admin\Visa\VisaTypeController;
use App\Http\Controllers\v1\Banner\BannerController;
use App\Http\Controllers\v1\VirtualCard\GiftCardController;
use App\Http\Controllers\v1\Admin\GiftCardCategoryController;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!!
|
*/


Route::view('/admin/login', 'login')->name('admin.login');
Route::view('/admin/otp/login', 'otp')->name('admin.otp');
Route::post('/admin/login', [\App\Http\Controllers\v1\Admin\AdminAuthController::class, 'loginAdmin'])->name('login.submit');
Route::post('/admin/verify-2fa', [AdminAuthController::class, 'verify2FA']);


Route::middleware('admin.auth')->prefix('admin')->group(function () {
    Route::post('/settings/2fa', [AdminAuthController::class, 'update2FA'])->name('admin.settings.2fa');
    Route::get('/bridge/settings', [\App\Http\Controllers\v1\Admin\BridgeSettingsController::class, 'index'])->name('admin.bridge.settings');
    Route::post('/bridge/settings', [\App\Http\Controllers\v1\Admin\BridgeSettingsController::class, 'update'])->name('admin.bridge.settings.update');
    Route::get('/bridge/fx-rates', [\App\Http\Controllers\v1\Admin\FxRateController::class, 'index'])->name('admin.fx.rates');
    Route::post('/bridge/fx-rates', [\App\Http\Controllers\v1\Admin\FxRateController::class, 'update'])->name('admin.fx.rates.update');
    Route::post('/bridge/fx-rates/bulk', [\App\Http\Controllers\v1\Admin\FxRateController::class, 'bulkUpdate'])->name('admin.fx.rates.bulk');

    /**
     * Dashboard & Home
     */
    Route::get('/', [AdminController::class, 'index'])->name('admin.home');
    Route::get('/admin/wakanow-balance', [AdminController::class, 'checkWakanowBalance'])->name('admin.wakanow.balance');
    Route::get('/logout', [AdminController::class, 'logout'])->name('admin.logout');

    /**
     * User Management
     */
    Route::get('/user-management', [AdminController::class, 'userManagement'])->name('admin.management');

    Route::get('/user-management/{id}', [AdminController::class, 'UserFullInformation'])->name('user.info');
    Route::get('/active-users', [AdminController::class, 'activeUsers'])->name('active.users');
    Route::get('/suspended-users', [AdminController::class, 'suspendedUsers'])->name('suspended.users');
    Route::get('/deleted-users', [AdminController::class, 'deletedUsers'])->name('deleted.users');
    Route::get('/deleted-users/data', [AdminController::class, 'getDeletedUsersData'])->name('deleted.users.data');
    Route::get('/pending-verification-users', [AdminController::class, 'pendingVerificationUsers'])->name('pending.verification.users');
    Route::get('/user/kyc', [AdminController::class, 'userKyc'])->name('users.kyc');
    Route::get('/user/roles', [AdminController::class, 'userRoles'])->name('users.role');
    Route::post('/roles', [AdminController::class, 'saverole'])->name('roles.store');
    Route::get('/user/permission/assign', [AdminController::class, 'userPermission'])->name('users.permission');
    Route::get('/{id}/permissions', [AdminController::class, 'permissions'])->name('admins.permissions');


    // Tier 1
    Route::get('/tier-1', [KycManagementController::class, 'usersInTier1'])->name('admin.kyc.tier1');
    Route::get('/tier-1/data', [KycManagementController::class, 'usersInTier1Data'])->name('admin.kyc.tier1.data');

    // Tier 2
    Route::get('/tier-2', [KycManagementController::class, 'usersInTier2'])->name('admin.kyc.tier2');
    Route::get('/tier-2/data', [KycManagementController::class, 'usersInTier2Data'])->name('admin.kyc.tier2.data');

    // Tier 3
    Route::get('/tier-3', [KycManagementController::class, 'usersInTier3'])->name('admin.kyc.tier3');
    Route::get('/tier-3/data', [KycManagementController::class, 'usersInTier3Data'])->name('admin.kyc.tier3.data');

    // Unified Modal Fetcher
    Route::get('/user/{id}/details', [KycManagementController::class, 'getKycDetails'])->name('admin.kyc.user.details');

    /**
     * Admin Users & Permissions
     */
    Route::post('/admin/users', [AdminController::class, 'saveAdminUser'])->name('admin.users.store');
    Route::post('/admin/users/permissions', [AdminController::class, 'updatePermissions'])->name('admin.users.permissions.update');
    Route::post('/delete-users/{id}', [AdminController::class, 'destroy'])->name('admin.users.destroy');
    Route::post('/admin/users/{user}/toggle-restrict', [AdminController::class, 'toggleRestrict'])->name('admin.users.toggle-restrict');
    Route::post('/admin/users/{user}/toggle-ban', [AdminController::class, 'toggleBan'])->name('admin.users.toggle-ban');
    Route::delete('/admin/users/{id}/soft-delete', [AdminController::class, 'softDeleteUser'])->name('admin.users.soft-delete');
    Route::post('/admin/users/{id}/restore', [AdminController::class, 'restoreUser'])->name('admin.users.restore');
    Route::patch('/admin/users/{user}/tier', [AdminController::class, 'updateUserTier'])->name('admin.user.update-tier');
    Route::put('/admin/users/{user}', [AdminController::class, 'updateUser'])->name('admin.users.update');
    /**
     *
     * Activity Logs
     */
    Route::get('/activity/logs', [AdminController::class, 'ActivityLogs'])->name('users.activity');
    Route::get('/admin/activity/logs/{id}', [AdminController::class, 'adminActivityLogs'])->name('admins.activity.logs');
    Route::get('/user/activity/info/{id}', [AdminController::class, 'ActivityLogsDetails'])->name('users.log-details');
    Route::delete('/admin/delete-users/{id}', [AdminController::class, 'deleteUser'])
        ->name('admins.delete')->middleware('auth:admin');

    /**
     * Transaction Management
     */
    Route::get('/transaction-fee', [AdminController::class, 'getTransactionFees'])->name('transaction.fee');
    Route::get('/deliveries-fee', [AdminController::class, 'getDeliveryFees'])->name('delivery.fee');
    Route::get('/configure-payment-gateway', [TransactionFeeController::class, 'PaymentConfiguration'])->name('configure-payment');
    Route::post('/transaction-fee/update', [TransactionFeeController::class, 'updateTransactionFee'])->name('transaction-fee.update');
    Route::put('/deliveries-fee/update', [TransactionFeeController::class, 'updateDeliveryFee'])->name('delivery-fee.update');
    Route::delete('/transaction-fee/{id}', [TransactionFeeController::class, 'deleteFee'])->name('transaction-fee.destroy');
    Route::delete('/deliveries-fee/{id}', [TransactionFeeController::class, 'deleteDeliveryFee'])->name('delivery-fee.destroy');
    Route::get('/tier-settings', [AdminController::class, 'tierSettings'])->name('tier_settings');
    Route::get('/set-dollar-rate', [AdminController::class, 'setDollarRate'])->name('dollar_rate');
    Route::get('/set-preferred-provider', [AdminController::class, 'setProvider'])->name('set_preferred_provider');
    Route::post('/save-dollar-rate', [AdminController::class, 'saveDollarRate'])->name('save_dollar_rate');
    Route::post('/tiers', [AdminController::class, 'updateTier'])->name('tiers.update');
    Route::post('/save-transfer-fee', [TransactionFeeController::class, 'saveTransferFee'])->name('save.transfer.fee');
    Route::post('/settings/kora-config', [AdminController::class, 'saveKoraPayAccountSettings'])->name('save.korapay.config');
    Route::post('/save-deposit-fee', [TransactionFeeController::class, 'saveTransferFeeDeposit'])->name('save.deposit.fee');
    Route::post('/save-transaction-fee', [TransactionFeeController::class, 'saveTransactionFee'])->name('transaction-fee.store');
    Route::post('/save-deliveries-fee', [TransactionFeeController::class, 'saveDeliveryFee'])->name('delivery-fee.store');
    Route::get('/all-transaction', [AdminController::class, 'allTransactions'])->name('all.transactions');
    Route::get('/transactions/{id}/raw-details', [AdminController::class, 'getTransactionRawDetails'])->name('admin.transactions.raw-details');
    Route::get('/transactions/data', [AdminController::class, 'getTransactionsData'])->name('transactions.data');
    Route::get('/transactions/search', [AdminController::class, 'searchTransactions'])->name('transactions.search');
//    Route::get('/transactions/all', [AdminController::class, 'allTransactions'])->name('your.route.name');
    Route::get('/pending-transaction', [AdminController::class, 'pendingTransactions'])->name('pending.transactions');
    Route::get('/failed-transaction', [AdminController::class, 'failedTransactions'])->name('failed.transactions');
    Route::get('/successful-transaction', [AdminController::class, 'successfulTransactions'])->name('successful.transactions');
    Route::get('/report-transaction', [AdminController::class, 'reportTransactions'])->name('transactions.report');
    Route::get('/transactions-bank-transfers', [AdminController::class, 'TransactionHistory'])->name('bank.transfers');
    Route::post('/user/save-provider', [AdminController::class, 'savePreferredProvider'])->name('user.save-provider');
    /**
     * Wallet Management
     */
    Route::get('/wallet-overview', [AdminController::class, 'walletOverview'])->name('wallet-report');
    Route::get('/wallet-funding', [AdminController::class, 'walletFund'])->name('wallet-funding');
    Route::post('/admin/fund-wallet', [AdminWalletTransactionController::class, 'fund'])->name('admin.wallet.fund');
    Route::get('/wallet-transactions/{id}', [AdminController::class, 'walletTransactions'])->name('wallet-transactions');


    /**
     * Fraud & Analysis
     */
    Route::get('/user-transaction-fraud-checks', [AdminController::class, 'walletTransactionFraudChecks'])->name('wallet-transactions.fraud.checks');
    Route::get('/fraud-checks-history', [AdminController::class, 'walletTransactionFraudChecksHistory'])->name('fraud.transaction.history');
    Route::get('/transaction-report-analysis', [AdminController::class, 'TransactionReportAnalysis'])->name('transaction-report-analysis');

    /**
     * Broadcast Notifications
     */
    Route::get('/broadcast-message', [AdminController::class, 'broadcastMessage'])->name('broadcast-message');
    Route::get('/all-broadcast-message', [AdminController::class, 'BroadcasterMessage'])->name('all-broadcast-message');
    Route::get('/dashboard/broadcast-message', [BroadcastController::class, 'broadcastMessage'])->name('dashboard.broadcast.message');
    Route::post('/dashboard/broadcast/send', [PushNotificationController::class, 'sendBroadcast'])->name('dashboard.broadcast.send');
    Route::get('/push-notification/settings', [PushNotificationController::class, 'settings'])->name('admin.push.settings');
    Route::post('/push-notification/settings', [PushNotificationController::class, 'saveSettings'])->name('admin.push.settings.save');
    Route::post('/push-notification/settings/test', [PushNotificationController::class, 'sendTestPush'])->name('admin.push.settings.test');
    Route::delete('/push-notification/settings', [PushNotificationController::class, 'deleteSettings'])->name('admin.push.settings.delete');


    /**
     * Announcement Notifications
     */
    Route::get('/announcement-message', [AdminController::class, 'allAnnoucement'])->name('announcement');
    Route::post('/send', [AdminController::class, 'sendAnnouncement'])->name('send_announcement');
    Route::get('/delete/announcement/{id}', [AdminController::class, 'delete'])->name('delete_announcement');

    /**
     * AJAX API Endpoints
     */
    Route::get('/api/users/dropdown', [PushNotificationController::class, 'getUsersForDropdown'])->name('api.users.dropdown');
    Route::get('/api/users', [PushNotificationController::class, 'getUsers'])->name('api.users');

    /**
     * Admin Profile
     */
    Route::get('/profile', [ProfileController::class, 'index'])->name('user.settings');
    Route::post('/profile/update', [ProfileController::class, 'updateProfile'])->name('admin.profile.update');
    Route::post('/profile/change-password', [ProfileController::class, 'changePassword'])->name('admin.profile.change-password');

    /**
     * Admin Notifications
     */
    Route::get('/notification', [AdminController::class, 'notification'])->name('user.notification');


    Route::get('/airtime-to-cash', [NetworkProviderController::class, 'index'])->name('airtime_to_cash');
    Route::get('/airtime-to-cash-records', [NetworkProviderController::class, 'allRecords'])->name('airtime_to_cash_records');
    Route::post('/network-provider', [NetworkProviderController::class, 'store'])->name('admin.network-provider.store');
    Route::put('/network-provider/{id}', [NetworkProviderController::class, 'update'])->name('admin.network-provider.update');
    Route::patch('/network-provider/{id}/toggle', [NetworkProviderController::class, 'toggle'])->name('admin.network-provider.toggle');
    Route::delete('/network-provider/{id}', [NetworkProviderController::class, 'destroy'])->name('admin.network-provider.destroy');

    // Additional utility routes
    Route::get('/network-providers/active', [NetworkProviderController::class, 'getActiveProviders'])->name('admin.network-provider.active');
    Route::post('/network-provider/calculate-amount', [NetworkProviderController::class, 'calculateAmount'])->name('admin.network-provider.calculate');
    Route::patch('/network-provider/approve-transfer/{id}', [NetworkProviderController::class, 'approveTransfer'])->name('network-provider.approve-transfer');
    Route::patch('/network-provider/reject-transfer/{id}', [NetworkProviderController::class, 'rejectTransfer'])->name('network-provider.reject-transfer');
    Route::delete('/network-provider/delete-transfer/{id}', [NetworkProviderController::class, 'deleteTransfer'])->name('network-provider.delete-transfer');
    #banner page

    Route::get('/banners', [BannerController::class, 'index'])->name('banners.index');
    Route::post('/banners/upload', [BannerController::class, 'uploadBanner'])->name('banners.upload');
    Route::patch('/banners/{id}/activate', [BannerController::class, 'activate'])->name('banners.activate');
    Route::patch('/banners/{id}/deactivate', [BannerController::class, 'deactivate'])->name('banners.deactivate');
    Route::delete('/banners/{id}', [BannerController::class, 'delete'])->name('banners.delete');


    # Referrals
    Route::get('/email/', [EmailController::class, 'index'])->name('emails.index');
    Route::post('/mass-email', [EmailController::class, 'send'])->name('admin.send_mass_email');


    Route::get('/admin/referral', [ReferralManagementController::class, 'index'])->name('rewards.index');
    Route::get('/admin/details/{id}', [ReferralManagementController::class, 'details'])->name('rewards.details');
    Route::post('/referral/save-fee', [ReferralManagementController::class, 'saveReferralFee'])->name('referral.saveFee');

    Route::get('/set-payment-services', [AdminController::class, 'getPaymentServices'])->name('set_payment_services');
    Route::delete('/admin/services/rates/{id}', [AdminController::class, 'deleteServiceCharge'])->name('delete.service.charge');
    Route::post('/services/rates/store', [AdminController::class, 'saveServiceCharges'])->name('store.service.rates');


    // =========================================================================
// Gift Cards Management Routes
// =========================================================================

// 1. Automated Sogo Provider Routes (DataTables Feed)
    Route::prefix('giftcards')->name('admin.giftcards.')->group(function () {
        Route::get('/', [SogoGiftCardTransactionController::class, 'getGiftCards'])->name('index');
        Route::get('/data', [SogoGiftCardTransactionController::class, 'getGiftCardsData'])->name('data');
    });


    Route::prefix('buy-gift-cards')->name('admin.buy-gift-cards.')->group(function () {
        Route::get('/transactions', [BuyGiftCardAdminController::class, 'viewTransactions'])->name('index');
        Route::get('/data', [BuyGiftCardAdminController::class, 'allTransactionsData'])->name('data');
        Route::post('/buy-gift-cards/update-markup', [BuyGiftCardAdminController::class, 'saveBuyGiftCardMarkupPrice'])
            ->name('update-markup');
    });

    //GiftCards
    Route::get('/gift-cards', [AdminController::class, 'getGiftCards'])->name('gift-cards');
    Route::get('/gift-card/listing', [AdminController::class, 'getGiftCardListing'])->name('gift-cards.listing');
    Route::post('/gift-card/listing', [AdminGiftCardController::class, 'store'])->name('gift-cards.listing.store');
    Route::put('/gift-card/listing/{giftCardList}', [AdminGiftCardController::class, 'update'])->name('gift-cards.listing.update');
    Route::delete('/gift-card/listing/{giftCardList}', [AdminGiftCardController::class, 'destroy'])->name('gift-cards.listing.destroy');

    Route::get('/gift-card/categories', [GiftCardCategoryController::class, 'index'])->name('gift-cards.categories');
    Route::post('/gift-card/categories', [GiftCardCategoryController::class, 'store'])->name('gift-cards.categories.store');
    Route::put('/gift-card/categories/{category}', [GiftCardCategoryController::class, 'update'])->name('gift-cards.categories.update');
    Route::delete('/gift-card/categories/{category}', [GiftCardCategoryController::class, 'destroy'])->name('gift-cards.categories.destroy');
    Route::get('/gift-cards/{id}', [AdminController::class, 'show'])->name('gift-cards.show');
    Route::post('/gift-cards/approve', [AdminGiftCardController::class, 'confirm'])->name('gift-cards.approve');
    Route::post('/gift-cards/reject', [AdminGiftCardController::class, 'reject'])->name('gift-cards.reject');


    Route::get('/virtual-card-settings', [VirtualCardSettingsController::class, 'index'])->name('settings.index');
        Route::get('/virtual-card-tranx/{user_id}', [VirtualCardSettingsController::class, 'virtualCardsTransactions'])->name('card.trnx');
        Route::get('virtual-card/users', [VirtualCardSettingsController::class, 'virtualCards'])->name('all.virtual.users');
        Route::get('virtual-card/deletion/requests', [VirtualCardSettingsController::class, 'virtualCardDeletionRequest'])->name('virtual.deletion.request');
    Route::delete('delete/virtual_card/{id}', [VirtualCardSettingsController::class, 'deleteVirtualCardRequest'])
        ->name('process.virtual.card');

    Route::post('/save-virtual-card-settings', [VirtualCardSettingsController::class, 'store'])->name('settings.store');

        Route::get('/settings/api/all', [VirtualCardSettingsController::class, 'getAllSettings'])->name('settings.api.all');

        Route::get('/settings/api/{settingType}', [VirtualCardSettingsController::class, 'getSetting'])->name('settings.api.get');

        Route::get('admin/virtual-card-settings', [VirtualCardSettingsController::class, 'index'])
        ->name('admin.virtual-card.settings.index');

        Route::post('admin/virtual-card-settings', [VirtualCardSettingsController::class, 'store'])
        ->name('admin.virtual-card.settings.store');



        // Naira Cards Management
        Route::prefix('naira-cards')->name('naira-cards.')->group(function () {
            Route::get('/', [NairaCardController::class, 'index'])->name('index');
            Route::get('/settings', [NairaCardController::class, 'settings'])->name('settings');
            Route::post('/settings', [NairaCardController::class, 'updateSettings'])->name('settings.update');
            Route::post('/delivery-fees', [NairaCardController::class, 'saveDeliveryFee'])->name('delivery-fees.store');
            Route::delete('/delivery-fees/{id}', [NairaCardController::class, 'deleteDeliveryFee'])->name('delivery-fees.destroy');
            Route::get('/transactions/all', [NairaCardController::class, 'transactions'])->name('transactions');
            Route::get('/transactions/fee', [NairaCardController::class, 'getTransactionFees'])->name('transactions.fees');
            Route::get('/{id}', [NairaCardController::class, 'show'])->name('show');
            Route::post('/{id}/delivery/update-status', [NairaCardController::class, 'updateStatus'])->name('delivery.update-status');
            Route::post('/{id}/card/update-status', [NairaCardController::class, 'deactivateCard'])->name('card.update-status');
            Route::get('/{id}/view-card', [NairaCardController::class, 'viewCard'])->name('view-card');
        });

    Route::get('/bill-payment-revenues', [PlatformRevenueController::class, 'index'])->name('bill.payment.revenue');
    Route::get('/transaction-revenues', [PlatformRevenueController::class, 'transactionRevenue'])->name('payment.revenue');
    Route::get('/virtual-cards', [PlatformRevenueController::class, 'virtualCardRevenue'])->name('virtual.revenue');
    Route::get('/account-deletion', [AccountDeletionAdminController::class, 'index'])->name('admin.account-deletion.index');
    Route::get('/crpto/revenue', [\App\Http\Controllers\v1\Admin\CrytoExchangeRevenueController::class, 'cryptoExchangeDashboard'])->name('crypto.revenue');
    Route::get('/crypto-to-cash/revenue', [\App\Http\Controllers\v1\Admin\CrytoExchangeRevenueController::class, 'cryptoToCashRevenue'])->name('crypto.cash.revenue');
    Route::get('/crpto/transactions', [\App\Http\Controllers\v1\Admin\CryptoInflowOutflowController::class, 'cryptoTransactionDashboard'])->name('crypto.payout.transaction');
    Route::get('/crpto/swap/transactions', [\App\Http\Controllers\v1\Admin\CryptoSwapAnalyticsController::class, 'swapDashboard'])->name('crypto.swap.dasboard');
    Route::get('/account-deletion/{id}', [AccountDeletionAdminController::class, 'show'])->name('admin.account-deletion.show');
    Route::post('/account-deletion/{id}/approve', [AccountDeletionAdminController::class, 'approve'])->name('admin.account-deletion.approve');
    Route::post('/account-deletion/{id}/reject', [AccountDeletionAdminController::class, 'reject'])->name('admin.account-deletion.reject');
    Route::delete('/account-deletion/{id}/permanent-delete', [AccountDeletionAdminController::class, 'permanentDelete'])->name('admin.account-deletion.permanent-delete');

    Route::get('/rewards/transactions', [RewardsController::class, 'transactions'])->name('rewards.transactions');



    # Crypto Management Routes
        Route::prefix('crypto')->group(function () {
        Route::get('/providers/add', [CryptoController::class, 'createProvider'])->name('crypto.providers.add');
            Route::post('/providers/update', [CryptoController::class, 'updateSettings'])->name('crypto.providers.update_settings');
        Route::post('/providers/store', [CryptoController::class, 'storeProvider'])->name('crypto.providers.store');
        Route::get('/transactions', [CryptoController::class, 'viewTransactions'])->name('crypto.transactions.view');
        Route::get('/transactions/{id}', [CryptoController::class, 'showTransaction'])->name('crypto.transactions.show');
        Route::delete('/providers/{id}', [CryptoController::class, 'destroyProvider'])->name('crypto.providers.destroy');
            Route::post('/approve/{id}', [CryptoController::class, 'approveTransaction'])->name('crypto.transactions.approve');
            Route::post('/reject/{id}', [CryptoController::class, 'rejectTransaction'])->name('crypto.transactions.reject');
            Route::put('/providers/{id}', [CryptoController::class, 'update'])->name('crypto.providers.update');

    });

});

//AJAX routes
Route::middleware(['admin.auth'])->group(function () {
    Route::get('/users/data', [AdminController::class, 'getUsersData'])->name('users.data');
    Route::get('/active/users/data', [AdminController::class, 'getAllActiveUsers'])->name('active.users.data');
    Route::get('/inactive/users/data', [AdminController::class, 'getAllInActiveUsers'])->name('inactive.users.data');
    Route::get('/activity/logs', [AdminController::class, 'getUsersActivityLogs'])->name('activity.users.logs');
    Route::get('/wallets/data', [AdminController::class, 'getWalletsData'])->name('wallets.data');
    Route::get('/all-transaction/data', [AdminController::class, 'allTransactionsData'])->name('all.transactions.data');
    Route::get('/all-pending-transaction/data', [AdminController::class, 'allPendingTransactions'])->name('pending.transactions.data');
    Route::get('/all-failed-transaction/data', [AdminController::class, 'allFailedTransactions'])->name('failed.transactions.data');
    Route::get('/all-successful-transaction/data', [AdminController::class, 'allSuccessfulTransactions'])->name('successful.transactions.data');
    Route::get('/all-successful-user-transaction/{user_id}', [AdminController::class, 'allUsersTransactions'])->name('users.transactions.data');
    Route::get('/crypto-transaction/data', [CryptoController::class, 'allTransactionsData'])->name('all.crypto.data');
    Route::get('/revenue/data', [PlatformRevenueController::class, 'getRevenueData'])->name('revenue.data');
    Route::get('/transaction-logs/data', [PlatformRevenueController::class, 'TransactionRevenueData'])->name('transaction-logs.data');
    Route::get('/virtual-cards/data', [PlatformRevenueController::class, 'virtualCardData'])->name('virtual-cards.data');
    Route::get('/cryto/revenue', [\App\Http\Controllers\v1\Admin\CrytoExchangeRevenueController::class, 'cryptoExchangeData'])->name('crypto-exchange.data');
    Route::get('/cryto/transactions', [\App\Http\Controllers\v1\Admin\CryptoInflowOutflowController::class, 'cryptoTransactionData'])->name('crypto-transaction.data');
    Route::get('/cryto/swap/logs', [\App\Http\Controllers\v1\Admin\CryptoSwapAnalyticsController::class, 'swapDataLogs'])->name('crypto-swap.data');
});



Route::middleware(['admin.auth'])->prefix('investments')->group(function () {
    // Dashboard & Reports
    Route::get('/dashboard', [InvestmentController::class, 'dashboard'])->name('admin.investments.dashboard');

    // Plans Management
    Route::resource('plans', InvestmentPlanController::class)->names('admin.investment-plans');

    // User Investments Lifecycle
    Route::get('/', [InvestmentController::class, 'index'])->name('all.investments');
    Route::get('/active', [InvestmentController::class, 'active'])->name('active.investments');
    Route::get('/pending', [InvestmentController::class, 'pending'])->name('pending.investments');
    Route::get('/matured', [InvestmentController::class, 'matured'])->name('matured.investments');
    Route::get('/cancelled', [InvestmentController::class, 'cancelled'])->name('cancelled.investments');
    Route::get('/show/{id}', [InvestmentController::class, 'show'])->name('admin.investments.show');

    // Manual Admin Operations
    Route::post('/approve/{id}', [InvestmentController::class, 'approve'])->name('admin.investments.approve');
    Route::post('/reject/{id}', [InvestmentController::class, 'reject'])->name('admin.investments.reject');
    Route::post('/payout/{id}', [InvestmentController::class, 'processPayout'])->name('admin.investments.payout');

    // Portfolios List & DataTables Source
    Route::get('/portfolios', [UserInvestmentPortfolioController::class, 'index'])->name('admin.users.portfolios.index');
    Route::get('/portfolios/data', [UserInvestmentPortfolioController::class, 'data'])->name('admin.users.portfolios.data');

    // User Portfolio Deep-Dive Detail
    Route::get('/portfolios/user/{id}', [UserInvestmentPortfolioController::class, 'show'])->name('admin.users.portfolios.show');


    Route::get('/fund-profit', [InvestmentPayoutController::class, 'payoutPage'])->name('admin.investments.fund-profit-form');
    Route::post('/fund-profit', [InvestmentPayoutController::class, 'processPayout'])->name('admin.investments.process-payout');


    Route::prefix('crypto')->name('crypto.')->group(function () {
        Route::get('/transactions', [CryptoTransactionController::class, 'allTransactions'])->name('transactions.all');
        Route::get('/setup', [CryptoTransactionController::class, 'cryptoSetup'])->name('cash.setup');
        Route::get('/transactions/pending', [CryptoTransactionController::class, 'pendingTransactions'])->name('transactions.pending');
        Route::get('/transactions/flagged', [CryptoTransactionController::class, 'flaggedTransactions'])->name('transactions.flagged');
        Route::post('/transactions/{id}/resolve-flagged', [CryptoTransactionController::class, 'resolveFlaggedDeposit'])->name('transactions.resolve-flagged');
        Route::get('/transactions/successful', [CryptoTransactionController::class, 'successfulTransactions'])->name('transactions.successful');
        Route::get('/transactions/failed', [CryptoTransactionController::class, 'failedTransactions'])->name('transactions.failed');
        Route::get('/deposit-addresses', [CryptoTransactionController::class, 'depositAddresses'])->name('deposit.addresses');
        Route::delete('/deposit-addresses/{id}', [CryptoTransactionController::class, 'deleteDepositAddress'])->name('deposit.addresses.delete');

        Route::get('/unallocated-deposits', [CryptoTransactionController::class, 'unallocatedDeposits'])->name('unallocated.index');
        Route::get('/unallocated-deposits/data', [CryptoTransactionController::class, 'getUnallocatedDepositsData'])->name('unallocated.data');


        // DataTables AJAX Routes
        Route::get('/transactions/data', [CryptoTransactionController::class, 'getCryptoTransactionsData'])->name('transactions.data');
        Route::get('/deposit-addresses/data', [CryptoTransactionController::class, 'getDepositAddressesData'])->name('deposit.addresses.data');

        // Crypto Users & Wallets Inspection + Safe Quidax Balance Sync
        Route::get('/users-wallets', [CryptoUserWalletController::class, 'index'])->name('users.wallets');
        Route::get('/users-wallets/data', [CryptoUserWalletController::class, 'data'])->name('users.wallets.data');
        Route::get('/users-wallets/{id}', [CryptoUserWalletController::class, 'show'])->name('users.wallets.show');
        Route::post('/users-wallets/{id}/sync', [CryptoUserWalletController::class, 'syncLiveBalances'])->name('users.wallets.sync');
        Route::post('/users-wallets/{id}/reconcile', [CryptoUserWalletController::class, 'reconcileWallet'])->name('users.wallets.reconcile');
        Route::post('/users-wallets/{id}/sweep-fee', [CryptoUserWalletController::class, 'sweepFee'])->name('users.wallets.sweep_fee');
    });

    // DataTable AJAX Data
    Route::get('/datatable/data', [InvestmentController::class, 'data'])->name('admin.investments.data');
    Route::get('/due', [InvestmentController::class, 'due'])->name('due.investments');
});


Route::middleware(['admin.auth'])->prefix('visa')->name('admin.visa.')->group(function () {
    Route::get('/types', [VisaTypeController::class, 'index'])->name('types');
    Route::get('/types/data', [VisaTypeController::class, 'getVisaTypesData'])->name('types.data');
    Route::post('/types/store', [VisaTypeController::class, 'store'])->name('types.store');

    // 2. User Application Management
    Route::get('/applications', [VisaApplicationController::class, 'index'])->name('all');
    Route::get('/applications/pending', [VisaApplicationController::class, 'index'])->name('pending');
    Route::get('/applications/action-required', [VisaApplicationController::class, 'index'])->name('action_required');
    Route::get('/applications/approved', [VisaApplicationController::class, 'index'])->name('approved');

    // DataTables Endpoint for Applications
    Route::get('/applications/data', [VisaApplicationController::class, 'getApplicationsData'])->name('data');
    Route::post('/applications/update-status', [VisaApplicationController::class, 'updateStatus'])->name('update-status');

});


Route::middleware(['admin.auth'])->prefix('global-requests')->name('admin.global-requests.')->group(function () {
    // Builder Form Page
    Route::get('/builder', [GlobalActionRequestController::class, 'index'])->name('builder');
    Route::get('/applications', [GlobalActionRequestController::class, 'getApplicationsByModule'])->name('applications');
    Route::post('/store', [GlobalActionRequestController::class, 'store'])->name('store');

    // Management DataTables Page & Actions
    Route::get('/manage', [GlobalActionRequestController::class, 'manageIndex'])->name('index');
    Route::get('/data', [GlobalActionRequestController::class, 'data'])->name('data');
    Route::post('/{id}/resolve', [GlobalActionRequestController::class, 'markResolved'])->name('resolve');
});

Route::middleware(['admin.auth'])->prefix('passport')->name('admin.passport.')->group(function () {
    // 1. Passport Configurations
    Route::get('/types', [PassportTypeController::class, 'index'])->name('types');
    Route::get('/types/data', [PassportTypeController::class, 'getPassportTypesData'])->name('types.data');
    Route::post('/types/store', [PassportTypeController::class, 'store'])->name('types.store');

    // 2. User Passport Applications
    Route::get('/applications', [PassportApplicationController::class, 'index'])->name('all');
    Route::get('/applications/pending', [PassportApplicationController::class, 'index'])->name('pending');
    Route::get('/applications/action-required', [PassportApplicationController::class, 'index'])->name('action_required');
    Route::get('/applications/approved', [PassportApplicationController::class, 'index'])->name('approved');

    // DataTables Endpoint for Applications
    Route::get('/applications/data', [PassportApplicationController::class, 'getApplicationsData'])->name('data');
    Route::post('/applications/update-status', [PassportApplicationController::class, 'updateStatus'])->name('update-status');
    Route::get('/applications/ongoing', [PassportApplicationController::class, 'index'])->name('ongoing');


    Route::get('/profitability', [PassportApplicationController::class, 'profitabilityIndex'])->name('profitability');
    Route::get('/profitability/data', [PassportApplicationController::class, 'getProfitabilityData'])->name('profitability.data');

    Route::get('/stages', [PassportApplicationController::class, 'stagesIndex'])->name('stages.index');
    Route::get('/stages/data', [PassportApplicationController::class, 'getStagesData'])->name('stages.data');
    Route::post('/stages/store', [PassportApplicationController::class, 'storeStage'])->name('stages.store');
    Route::delete('/stages/{id}', [PassportApplicationController::class, 'deleteStage'])->name('stages.delete');

    Route::post('/stages/update-single', [PassportApplicationController::class, 'updateSingleStage'])->name('stages.update-single');
});


Route::middleware(['admin.auth'])->prefix('eligibility')->name('admin.eligibility.')->group(function () {
    // Manage Eligibility Records / Dashboard
    Route::get('/', [EligibilityAdminController::class, 'index'])->name('index');
    Route::get('/countries', [EligibilityAdminController::class, 'countries'])->name('countries');
    Route::post('/countries', [EligibilityAdminController::class, 'storeCountry'])->name('countries.store');
    Route::put('/countries/{country}', [
        EligibilityAdminController::class, 'updateCountry'
    ])->name('countries.update');

    Route::delete('/countries/{country}', [
        EligibilityAdminController::class, 'deleteCountry'
    ])->name('countries.delete');

    // Settings & Questionnaires
    Route::get('/settings', [EligibilityAdminController::class, 'settings'])->name('settings');
    Route::post('/settings/update', [EligibilityAdminController::class, 'updateSetting'])->name('settings.update');
    Route::post('/questions/store', [EligibilityAdminController::class, 'storeQuestionnaire'])->name('questions.store');
    Route::get('/questions/fetch', [EligibilityAdminController::class, 'fetchQuestionnaire'])->name('questions.fetch');

    // DataTables / Assessment Records
    Route::get('/assessments/data', [EligibilityAdminController::class, 'assessmentsData'])->name('assessments.data');
});




Route::middleware(['admin.auth'])->prefix('help-center')->name('admin.help-center.')->group(function () {
    // Articles Management
    Route::get('/articles', [HelpCenterAdminController::class, 'articlesIndex'])->name('articles.index');
    Route::get('/articles/data', [HelpCenterAdminController::class, 'articlesData'])->name('articles.data');
    Route::post('/articles/store', [HelpCenterAdminController::class, 'storeArticle'])->name('articles.store');
    Route::delete('/articles/{article}', [HelpCenterAdminController::class, 'destroyArticle'])->name('articles.destroy');

    // Categories Management
    Route::get('/categories', [HelpCenterAdminController::class, 'categoriesIndex'])->name('categories.index');
    Route::get('/categories/data', [HelpCenterAdminController::class, 'categoriesData'])->name('categories.data');
    Route::post('/categories/store', [HelpCenterAdminController::class, 'storeCategory'])->name('categories.store');
    Route::delete('/categories/{category}', [HelpCenterAdminController::class, 'destroyCategory'])->name('categories.destroy');
});


Route::middleware(['admin.auth'])->prefix('help-center')->name('admin.help-center.')->group(function () {
    // Support Team Management
    Route::get('/support-team', [HelpCenterAdminController::class, 'supportTeamIndex'])->name('support-team.index');
    Route::post('/support-team', [HelpCenterAdminController::class, 'storeSupportAgent'])->name('support-team.store');
    Route::put('/support-team/{id}', [HelpCenterAdminController::class, 'updateSupportAgent'])->name('support-team.update');
    Route::patch('/support-team/{id}/toggle-status', [HelpCenterAdminController::class, 'toggleSupportAgentStatus'])->name('support-team.toggle-status');
    Route::patch('/support-team/{id}/toggle-active', [HelpCenterAdminController::class, 'toggleSupportAgentActive'])->name('support-team.toggle-active');
    Route::delete('/support-team/{id}', [HelpCenterAdminController::class, 'destroySupportAgent'])->name('support-team.destroy');
});



Route::middleware('admin.auth')->group(function () {
    // Payment Webhooks (Nomba, etc.)
    Route::get('/payment', [PaymentWebhookAdminController::class, 'index'])->name('payment.index');
    Route::get('/payment/data', [PaymentWebhookAdminController::class, 'eventsData'])->name('payment.data');
    Route::post('/payment/replay/{id}', [PaymentWebhookAdminController::class, 'replay'])->name('payment.replay');

    // SUGO Webhooks (Crypto, Bills, Airtime, Gift Cards)
    Route::get('/sugo', [SugoWebhookAdminController::class, 'index'])->name('sugo.index');
    Route::get('/sugo/data', [SugoWebhookAdminController::class, 'eventsData'])->name('sugo.data');
    Route::post('/sugo/replay/{id}', [SugoWebhookAdminController::class, 'replay'])->name('sugo.replay');

    Route::post('/settings/alert-email', [AdminController::class, 'updateAlertEmail'])->name('admin.settings.alert-email');
    Route::post('/settings/new-device-policy', [AdminController::class, 'updateNewDevicePolicy'])->name('admin.settings.new-device-policy');
    Route::post('/settings/treshold', [AdminController::class, 'updateVirtualCardThresholdBalance'])->name('admin.settings.update_treshold');

    Route::get('/kyc/configuaration', [AdminController::class, 'KYCConfiguration'])->name('kyc.configure');
    Route::post('/save/tier/configuaration', [AdminController::class, 'saveTierThreeVerificationMode'])->name('kyc_configuaration_settings');
    Route::post('/crypto/settings/percentage', [AdminController::class, 'saveCryptoToCashPercentage'])
        ->name('crypto.settings.percentage.save');
    Route::post('/crypto/settings/provider', [AdminController::class, 'saveCryptoToCashProvider'])
        ->name('crypto.settings.provider.save');
    Route::get('/providers', [\App\Http\Controllers\v1\Admin\ManageProviderController::class, 'index'])->name('providers.index');
});
