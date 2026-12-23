<?php

use App\Http\Controllers\v1\Admin\AccountDeletionAdminController;
use App\Http\Controllers\v1\Admin\AdminAuthController;
use App\Http\Controllers\v1\Admin\AdminController;
use App\Http\Controllers\v1\Admin\AdminGiftCardController;
use App\Http\Controllers\v1\Admin\AdminWalletTransactionController;
use App\Http\Controllers\v1\Admin\Crypto\CryptoTransactionController;
use App\Http\Controllers\v1\Admin\CryptoController;
use App\Http\Controllers\v1\Admin\CryptoInflowOutflowController;
use App\Http\Controllers\v1\Admin\CrytoExchangeRevenueController;
use App\Http\Controllers\v1\Admin\EmailController;
use App\Http\Controllers\v1\Admin\GiftCardCategoryController;
use App\Http\Controllers\v1\Admin\KycManagementController;
use App\Http\Controllers\v1\Admin\ManageProviderController;
use App\Http\Controllers\v1\Admin\PaymentWebhookAdminController;
use App\Http\Controllers\v1\Admin\PlatformRevenueController;
use App\Http\Controllers\v1\Admin\ProfileController;
use App\Http\Controllers\v1\Admin\PushNotificationController;
use App\Http\Controllers\v1\Admin\SugoWebhookAdminController;
use App\Http\Controllers\v1\Admin\TransactionFeeController;
use App\Http\Controllers\v1\Banner\BannerController;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Admin Routes
|--------------------------------------------------------------------------
*/

Route::view('/admin/login', 'login')->name('admin.login');
Route::view('/admin/otp/login', 'otp')->name('admin.otp');
Route::post('/admin/login', [AdminAuthController::class, 'loginAdmin'])->name('login.submit');
Route::post('/admin/verify-2fa', [AdminAuthController::class, 'verify2FA']);

Route::middleware('admin.auth')->prefix('admin')->group(function () {
    Route::post('/settings/2fa', [AdminAuthController::class, 'update2FA'])->name('admin.settings.2fa');

    /**
     * Dashboard & Home
     */
    Route::get('/', [AdminController::class, 'index'])->name('admin.home');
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

    // KYC Tiers
    Route::get('/tier-1', [KycManagementController::class, 'usersInTier1'])->name('admin.kyc.tier1');
    Route::get('/tier-1/data', [KycManagementController::class, 'usersInTier1Data'])->name('admin.kyc.tier1.data');
    Route::get('/tier-2', [KycManagementController::class, 'usersInTier2'])->name('admin.kyc.tier2');
    Route::get('/tier-2/data', [KycManagementController::class, 'usersInTier2Data'])->name('admin.kyc.tier2.data');
    Route::get('/tier-3', [KycManagementController::class, 'usersInTier3'])->name('admin.kyc.tier3');
    Route::get('/tier-3/data', [KycManagementController::class, 'usersInTier3Data'])->name('admin.kyc.tier3.data');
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
    Route::get('/configure-payment-gateway', [TransactionFeeController::class, 'PaymentConfiguration'])->name('configure-payment');
    Route::post('/transaction-fee/update', [TransactionFeeController::class, 'updateTransactionFee'])->name('transaction-fee.update');
    Route::delete('/transaction-fee/{id}', [TransactionFeeController::class, 'deleteFee'])->name('transaction-fee.destroy');
    Route::get('/tier-settings', [AdminController::class, 'tierSettings'])->name('tier_settings');
    Route::get('/set-dollar-rate', [AdminController::class, 'setDollarRate'])->name('dollar_rate');
    Route::get('/set-preferred-provider', [AdminController::class, 'setProvider'])->name('set_preferred_provider');
    Route::post('/save-dollar-rate', [AdminController::class, 'saveDollarRate'])->name('save_dollar_rate');
    Route::post('/tiers', [AdminController::class, 'updateTier'])->name('tiers.update');
    Route::post('/save-transfer-fee', [TransactionFeeController::class, 'saveTransferFee'])->name('save.transfer.fee');
    Route::post('/save-deposit-fee', [TransactionFeeController::class, 'saveTransferFeeDeposit'])->name('save.deposit.fee');
    Route::post('/save-transaction-fee', [TransactionFeeController::class, 'saveTransactionFee'])->name('transaction-fee.store');
    Route::get('/all-transaction', [AdminController::class, 'allTransactions'])->name('all.transactions');
    Route::get('/transactions/{id}/raw-details', [AdminController::class, 'getTransactionRawDetails'])->name('admin.transactions.raw-details');
    Route::get('/transactions/data', [AdminController::class, 'getTransactionsData'])->name('transactions.data');
    Route::get('/transactions/search', [AdminController::class, 'searchTransactions'])->name('transactions.search');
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
     * Push & Broadcast Notifications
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
     * Announcements
     */
    Route::get('/announcement-message', [AdminController::class, 'allAnnoucement'])->name('announcement');
    Route::post('/send', [AdminController::class, 'sendAnnouncement'])->name('send_announcement');
    Route::get('/delete/announcement/{id}', [AdminController::class, 'delete'])->name('delete_announcement');

    /**
     * AJAX User Endpoints
     */
    Route::get('/api/users/dropdown', [PushNotificationController::class, 'getUsersForDropdown'])->name('api.users.dropdown');
    Route::get('/api/users', [PushNotificationController::class, 'getUsers'])->name('api.users');

    /**
     * Admin Profile & Notifications
     */
    Route::get('/profile', [ProfileController::class, 'index'])->name('user.settings');
    Route::post('/profile/update', [ProfileController::class, 'updateProfile'])->name('admin.profile.update');
    Route::post('/profile/change-password', [ProfileController::class, 'changePassword'])->name('admin.profile.change-password');
    Route::get('/notification', [AdminController::class, 'notification'])->name('user.notification');

    /**
     * Banners
     */
    Route::get('/banners', [BannerController::class, 'index'])->name('banners.index');
    Route::post('/banners/upload', [BannerController::class, 'uploadBanner'])->name('banners.upload');
    Route::patch('/banners/{id}/activate', [BannerController::class, 'activate'])->name('banners.activate');
    Route::patch('/banners/{id}/deactivate', [BannerController::class, 'deactivate'])->name('banners.deactivate');
    Route::delete('/banners/{id}', [BannerController::class, 'delete'])->name('banners.delete');

    /**
     * Mass Email
     */
    Route::get('/email/', [EmailController::class, 'index'])->name('emails.index');
    Route::post('/mass-email', [EmailController::class, 'send'])->name('admin.send_mass_email');

    Route::get('/set-payment-services', [AdminController::class, 'getPaymentServices'])->name('set_payment_services');
    Route::delete('/admin/services/rates/{id}', [AdminController::class, 'deleteServiceCharge'])->name('delete.service.charge');
    Route::post('/services/rates/store', [AdminController::class, 'saveServiceCharges'])->name('store.service.rates');

    /**
     * Gift Cards Sales Management
     */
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

    /**
     * Revenues & Account Deletion
     */
    Route::get('/bill-payment-revenues', [PlatformRevenueController::class, 'index'])->name('bill.payment.revenue');
    Route::get('/transaction-revenues', [PlatformRevenueController::class, 'transactionRevenue'])->name('payment.revenue');
    Route::get('/account-deletion', [AccountDeletionAdminController::class, 'index'])->name('admin.account-deletion.index');
    Route::get('/crpto/revenue', [CrytoExchangeRevenueController::class, 'cryptoExchangeDashboard'])->name('crypto.revenue');
    Route::get('/crypto-to-cash/revenue', [CrytoExchangeRevenueController::class, 'cryptoToCashRevenue'])->name('crypto.cash.revenue');
    Route::get('/crpto/transactions', [CryptoInflowOutflowController::class, 'cryptoTransactionDashboard'])->name('crypto.payout.transaction');
    Route::get('/account-deletion/{id}', [AccountDeletionAdminController::class, 'show'])->name('admin.account-deletion.show');
    Route::post('/account-deletion/{id}/approve', [AccountDeletionAdminController::class, 'approve'])->name('admin.account-deletion.approve');
    Route::post('/account-deletion/{id}/reject', [AccountDeletionAdminController::class, 'reject'])->name('admin.account-deletion.reject');
    Route::delete('/account-deletion/{id}/permanent-delete', [AccountDeletionAdminController::class, 'permanentDelete'])->name('admin.account-deletion.permanent-delete');

    /**
     * Crypto to Cash Management
     */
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

// AJAX DataTables Routes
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
    Route::get('/cryto/revenue', [CrytoExchangeRevenueController::class, 'cryptoExchangeData'])->name('crypto-exchange.data');
    Route::get('/cryto/transactions', [CryptoInflowOutflowController::class, 'cryptoTransactionData'])->name('crypto-transaction.data');
});

// Crypto-to-Cash Admin Transactions & Deposit Addresses
Route::middleware(['admin.auth'])->prefix('crypto')->name('crypto.')->group(function () {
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
    Route::get('/transactions/data', [CryptoTransactionController::class, 'getCryptoTransactionsData'])->name('transactions.data');
    Route::get('/deposit-addresses/data', [CryptoTransactionController::class, 'getDepositAddressesData'])->name('deposit.addresses.data');
});

// Webhooks & Platform Settings
Route::middleware('admin.auth')->group(function () {
    Route::get('/payment', [PaymentWebhookAdminController::class, 'index'])->name('payment.index');
    Route::get('/payment/data', [PaymentWebhookAdminController::class, 'eventsData'])->name('payment.data');
    Route::post('/payment/replay/{id}', [PaymentWebhookAdminController::class, 'replay'])->name('payment.replay');

    Route::get('/sugo', [SugoWebhookAdminController::class, 'index'])->name('sugo.index');
    Route::get('/sugo/data', [SugoWebhookAdminController::class, 'eventsData'])->name('sugo.data');
    Route::post('/sugo/replay/{id}', [SugoWebhookAdminController::class, 'replay'])->name('sugo.replay');

    Route::post('/settings/alert-email', [AdminController::class, 'updateAlertEmail'])->name('admin.settings.alert-email');
    Route::post('/settings/new-device-policy', [AdminController::class, 'updateNewDevicePolicy'])->name('admin.settings.new-device-policy');
    Route::post('/settings/safehaven-sweep', [AdminController::class, 'saveSafeHavenSweepSettings'])->name('save.safehaven.sweep');

    Route::get('/kyc/configuaration', [AdminController::class, 'KYCConfiguration'])->name('kyc.configure');
    Route::post('/save/tier/configuaration', [AdminController::class, 'saveTierThreeVerificationMode'])->name('kyc_configuaration_settings');
    Route::post('/crypto/settings/percentage', [AdminController::class, 'saveCryptoToCashPercentage'])
        ->name('crypto.settings.percentage.save');
    Route::post('/crypto/settings/provider', [AdminController::class, 'saveCryptoToCashProvider'])
        ->name('crypto.settings.provider.save');
    Route::get('/providers', [ManageProviderController::class, 'index'])->name('providers.index');

    // Safe Haven Revenue Sweeps & Financial Discrepancies
    Route::prefix('revenue-sweeps')->name('revenue.sweeps.')->group(function () {
        Route::get('/', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'sweepsData'])->name('data');
        Route::get('/discrepancies/data', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'discrepanciesData'])->name('discrepancies.data');
        Route::post('/{id}/reconcile', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'reconcileSweep'])->name('reconcile');
        Route::post('/{id}/retry', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'retrySweep'])->name('retry');
        Route::post('/reconcile-bulk', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'reconcileBulk'])->name('reconcile.bulk');
        Route::get('/analytics', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'analytics'])->name('analytics');
        Route::get('/analytics/data', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'analyticsData'])->name('analytics.data');
        Route::post('/users/{user}/reconcile', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'reconcileUserWallet'])->name('users.reconcile');
        Route::post('/users/{user}/force-sync', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'forceSyncUserWallet'])->name('users.force-sync');
        Route::post('/discrepancies/{id}/resolve', [\App\Http\Controllers\v1\Admin\RevenueSweepController::class, 'resolveDiscrepancy'])->name('discrepancies.resolve');
    });
});
