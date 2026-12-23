@php
    use Illuminate\Support\Facades\Auth;

    $admin = Auth::guard('admin')->user();
    $isSuperAdmin = $admin && (
        (method_exists($admin, 'hasRole') && $admin->hasRole('super-admin')) ||
        ($admin->role ?? null) === 'super-admin'
    );

    $adminPermissions = [];
    if ($admin) {
        $rawPerms = $admin->getAttributes()['permissions'] ?? null;
        if (is_string($rawPerms)) {
            $adminPermissions = json_decode($rawPerms, true) ?: [];
        } elseif (is_array($rawPerms)) {
            $adminPermissions = $rawPerms;
        }
    }

    $can = fn(string $perm): bool => $isSuperAdmin || in_array($perm, $adminPermissions, true);
    $canAny = fn(array $perms): bool => $isSuperAdmin || count(array_intersect($perms, $adminPermissions)) > 0;

    // Shared active styles
    $activeLinkStyle   = 'background: #ff7200 !important; color: #ffffff !important; border-radius: 5px;';
    $activeParentStyle = 'background: transparent !important; color: #ff7200 !important; font-weight: 600;';
    $activeIconStyle   = 'color: #ff7200 !important;';
    $activeWhiteIcon   = 'color: #ffffff !important;';
@endphp

<div class="leftside-menu">

    <!-- Branding Logos -->
    <a href="{{ route('admin.home') }}" class="logo logo-light">
        <span class="logo-lg"><img src="https://assets.reon.cash/images/1798014061_UXlAtbUQWJ.png" alt="logo"></span>
        <span class="logo-sm"><img src="/favicon.png" alt="small logo"></span>
    </a>

    <a href="{{ route('admin.home') }}" class="logo logo-dark">
        <span class="logo-lg"><img src="https://assets.reon.cash/images/1798014061_UXlAtbUQWJ.png" alt="dark logo"></span>
        <span class="logo-sm"><img src="/assets/front-end/assets/images/favicon.png" alt="small logo"></span>
    </a>

    <div class="button-sm-hover" data-bs-toggle="tooltip" data-bs-placement="right" title="Show Full Sidebar">
        <i class="ri-checkbox-blank-circle-line align-middle"></i>
    </div>
    <div class="button-close-fullsidebar">
        <i class="ri-close-fill align-middle"></i>
    </div>

    <div class="h-100" id="leftside-menu-container" data-simplebar>
        <ul class="side-nav">

            <!-- ============================================================
                 1. OVERVIEW
            ============================================================= -->
            <li class="side-nav-title">Overview</li>

            <li class="side-nav-item {{ request()->routeIs('admin.home') ? 'menuitem-active' : '' }}">
                <a href="{{ route('admin.home') }}"
                   class="side-nav-link"
                   style="{{ request()->routeIs('admin.home') ? $activeLinkStyle : '' }}">
                    <i class="uil-home-alt" style="{{ request()->routeIs('admin.home') ? $activeWhiteIcon : '' }}"></i>
                    <span> Dashboard </span>
                </a>
            </li>

            <!-- ============================================================
                 2. USERS & COMPLIANCE
            ============================================================= -->
            @if($canAny(['view all users', 'view user activity logs', 'manage account deletions', 'view kyc', 'manage kyc', 'manage kyc settings']))
                <li class="side-nav-title mt-2">Users & Compliance</li>
            @endif

            @if($canAny(['view all users', 'view user activity logs', 'manage account deletions']))
                @php $isUserActive = request()->routeIs('admin.management', 'active.users', 'suspended.users', 'deleted.users', 'users.activity', 'admin.account-deletion.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarUsers"
                       class="side-nav-link {{ $isUserActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isUserActive ? 'true' : 'false' }}"
                       style="{{ $isUserActive ? $activeParentStyle : '' }}">
                        <i class="uil-users-alt" style="{{ $isUserActive ? $activeIconStyle : '' }}"></i>
                        <span> User Management </span>
                        <span class="menu-arrow" style="{{ $isUserActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isUserActive ? 'show' : '' }}" id="sidebarUsers">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('view all users'))
                                <li><a href="{{ route('admin.management') }}" style="{{ request()->routeIs('admin.management') ? $activeLinkStyle : '' }}">All Users</a></li>
                                <li><a href="{{ route('active.users') }}" style="{{ request()->routeIs('active.users') ? $activeLinkStyle : '' }}">Active Users</a></li>
                                <li><a href="{{ route('suspended.users') }}" style="{{ request()->routeIs('suspended.users') ? $activeLinkStyle : '' }}">Suspended Users</a></li>
                                <li><a href="{{ route('deleted.users') }}" style="{{ request()->routeIs('deleted.users') ? $activeLinkStyle : '' }}">Deleted Users</a></li>
                            @endif
                            @if($can('view user activity logs'))
                                <li><a href="{{ route('users.activity') }}" style="{{ request()->routeIs('users.activity') ? $activeLinkStyle : '' }}">Activity Logs</a></li>
                            @endif
                            @if($can('manage account deletions'))
                                <li><a href="{{ route('admin.account-deletion.index') }}" style="{{ request()->routeIs('admin.account-deletion.*') ? $activeLinkStyle : '' }}">Deletion Requests</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            @if($canAny(['view kyc', 'manage kyc', 'manage kyc settings']))
                @php $isKycActive = request()->routeIs(['users.kyc', 'admin.kyc.*', 'users.tier_*', 'kyc.configure']); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarKYC"
                       class="side-nav-link {{ $isKycActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isKycActive ? 'true' : 'false' }}"
                       style="{{ $isKycActive ? $activeParentStyle : '' }}">
                        <i class="uil-user-check" style="{{ $isKycActive ? $activeIconStyle : '' }}"></i>
                        <span> KYC Verification </span>
                        <span class="menu-arrow" style="{{ $isKycActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isKycActive ? 'show' : '' }}" id="sidebarKYC">
                        <ul class="side-nav-second-level pt-1">
                            @if($canAny(['view kyc', 'manage kyc']))
                                <li><a href="{{ route('users.kyc') }}" style="{{ request()->routeIs('users.kyc') ? $activeLinkStyle : '' }}">Manage Verification</a></li>
                                <li><a href="{{ route('admin.kyc.tier1') }}" style="{{ request()->routeIs('admin.kyc.tier1') ? $activeLinkStyle : '' }}">Tier 1 (BVN)</a></li>
                                <li><a href="{{ route('admin.kyc.tier2') }}" style="{{ request()->routeIs('admin.kyc.tier2') ? $activeLinkStyle : '' }}">Tier 2 (Govt ID)</a></li>
                                <li><a href="{{ route('admin.kyc.tier3') }}" style="{{ request()->routeIs('admin.kyc.tier3') ? $activeLinkStyle : '' }}">Tier 3 (Address)</a></li>
                            @endif
                            @if($can('manage kyc settings'))
                                <li><a href="{{ route('kyc.configure') }}" style="{{ request()->routeIs('kyc.configure') ? $activeLinkStyle : '' }}">KYC Rules Configuration</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 3. FINANCE & WALLETS
            ============================================================= -->
            @if($canAny(['view all transactions', 'view pending transactions', 'view wallet overview', 'fund user wallet', 'view revenues']))
                <li class="side-nav-title mt-2">Finance & Wallets</li>
            @endif

            @if($canAny(['view all transactions', 'view pending transactions']))
                @php $isTxActive = request()->routeIs('all.transactions', 'pending.transactions', 'failed.transactions', 'successful.transactions'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarTransactions"
                       class="side-nav-link {{ $isTxActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isTxActive ? 'true' : 'false' }}"
                       style="{{ $isTxActive ? $activeParentStyle : '' }}">
                        <i class="uil-exchange-alt" style="{{ $isTxActive ? $activeIconStyle : '' }}"></i>
                        <span> NGN Transactions </span>
                        <span class="menu-arrow" style="{{ $isTxActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isTxActive ? 'show' : '' }}" id="sidebarTransactions">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('view all transactions'))
                                <li><a href="{{ route('all.transactions') }}" style="{{ request()->routeIs('all.transactions') ? $activeLinkStyle : '' }}">All Transactions</a></li>
                            @endif
                            @if($can('view pending transactions'))
                                <li><a href="{{ route('pending.transactions') }}" style="{{ request()->routeIs('pending.transactions') ? $activeLinkStyle : '' }}">Pending</a></li>
                            @endif
                            @if($can('view all transactions'))
                                <li><a href="{{ route('successful.transactions') }}" style="{{ request()->routeIs('successful.transactions') ? $activeLinkStyle : '' }}">Successful</a></li>
                                <li><a href="{{ route('failed.transactions') }}" style="{{ request()->routeIs('failed.transactions') ? $activeLinkStyle : '' }}">Failed</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            @if($canAny(['view wallet overview', 'fund user wallet']))
                @php $isWalletActive = request()->routeIs('wallet-report', 'wallet-funding'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarWallet"
                       class="side-nav-link {{ $isWalletActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isWalletActive ? 'true' : 'false' }}"
                       style="{{ $isWalletActive ? $activeParentStyle : '' }}">
                        <i class="uil-wallet" style="{{ $isWalletActive ? $activeIconStyle : '' }}"></i>
                        <span> Wallet Management </span>
                        <span class="menu-arrow" style="{{ $isWalletActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isWalletActive ? 'show' : '' }}" id="sidebarWallet">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('view wallet overview'))
                                <li><a href="{{ route('wallet-report') }}" style="{{ request()->routeIs('wallet-report') ? $activeLinkStyle : '' }}">Wallet Overview</a></li>
                            @endif
                            @if($can('fund user wallet'))
                                <li><a href="{{ route('wallet-funding') }}" style="{{ request()->routeIs('wallet-funding') ? $activeLinkStyle : '' }}">Manual Funding</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            @if($can('view revenues'))
                @php $isRevenueActive = request()->routeIs('bill.payment.revenue', 'payment.revenue', 'revenue.sweeps.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarRevenue"
                       class="side-nav-link {{ $isRevenueActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isRevenueActive ? 'true' : 'false' }}"
                       style="{{ $isRevenueActive ? $activeParentStyle : '' }}">
                        <i class="uil-chart" style="{{ $isRevenueActive ? $activeIconStyle : '' }}"></i>
                        <span> Revenue Reports </span>
                        <span class="menu-arrow" style="{{ $isRevenueActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isRevenueActive ? 'show' : '' }}" id="sidebarRevenue">
                        <ul class="side-nav-second-level pt-1">
                            <li><a href="{{ route('bill.payment.revenue') }}" style="{{ request()->routeIs('bill.payment.revenue') ? $activeLinkStyle : '' }}">Bill Payments Revenue</a></li>
                            <li><a href="{{ route('payment.revenue') }}" style="{{ request()->routeIs('payment.revenue') ? $activeLinkStyle : '' }}">Transactions Revenue</a></li>
                            <li><a href="{{ route('revenue.sweeps.index') }}" style="{{ request()->routeIs('revenue.sweeps.index') ? $activeLinkStyle : '' }}">Revenue Sweeps &amp; Audit</a></li>
                            <li><a href="{{ route('revenue.sweeps.analytics') }}" style="{{ request()->routeIs('revenue.sweeps.analytics') ? $activeLinkStyle : '' }}">Sweep Analytics</a></li>
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 4. FINANCIAL PRODUCTS
            ============================================================= -->
            @if($canAny([
                'manage sell giftcards',
                'manage crypto setup', 'view crypto transactions'
            ]))
                <li class="side-nav-title mt-2">Financial Products</li>
            @endif

            <!-- Gift Card Sales -->
            @if($can('manage sell giftcards'))
                @php
                    $isGiftcardsUnified = request()->routeIs('gift-cards', 'gift-cards.*');
                @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarGiftcards"
                       class="side-nav-link {{ $isGiftcardsUnified ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isGiftcardsUnified ? 'true' : 'false' }}"
                       style="{{ $isGiftcardsUnified ? $activeParentStyle : '' }}">
                        <i class="uil-gift" style="{{ $isGiftcardsUnified ? $activeIconStyle : '' }}"></i>
                        <span> Gift Card Sales </span>
                        <span class="menu-arrow" style="{{ $isGiftcardsUnified ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isGiftcardsUnified ? 'show' : '' }}" id="sidebarGiftcards">
                        <ul class="side-nav-second-level pt-1">
                            <li><a href="{{ route('gift-cards') }}" style="{{ request()->routeIs('gift-cards', 'gift-cards.show') ? $activeLinkStyle : '' }}">Sell Records</a></li>
                            <li><a href="{{ route('gift-cards.listing') }}" style="{{ request()->routeIs('gift-cards.listing*') ? $activeLinkStyle : '' }}">Gift Card Types</a></li>
                            <li><a href="{{ route('gift-cards.categories') }}" style="{{ request()->routeIs('gift-cards.categories*') ? $activeLinkStyle : '' }}">Categories</a></li>
                        </ul>
                    </div>
                </li>
            @endif

            <!-- Crypto to Cash (Breet / Sogo) -->
            @if($canAny(['manage crypto setup', 'view crypto transactions']))
                @php
                    $isCryptoToCashActive = request()->routeIs(
                        'crypto.cash.setup',
                        'crypto.transactions.all',
                        'crypto.transactions.flagged',
                        'crypto.cash.revenue',
                        'crypto.unallocated.*',
                        'crypto.deposit.addresses*'
                    );
                @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarCryptoToCash"
                       class="side-nav-link {{ $isCryptoToCashActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isCryptoToCashActive ? 'true' : 'false' }}"
                       style="{{ $isCryptoToCashActive ? $activeParentStyle : '' }}">
                        <i class="uil-money-withdrawal" style="{{ $isCryptoToCashActive ? $activeIconStyle : '' }}"></i>
                        <span> Crypto to Cash </span>
                        <span class="menu-arrow" style="{{ $isCryptoToCashActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isCryptoToCashActive ? 'show' : '' }}" id="sidebarCryptoToCash">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage crypto setup'))
                                <li><a href="{{ route('crypto.cash.setup') }}" style="{{ request()->routeIs('crypto.cash.setup') ? $activeLinkStyle : '' }}">Configure</a></li>
                            @endif
                            @if($can('view crypto transactions'))
                                <li><a href="{{ route('crypto.transactions.all') }}" style="{{ request()->routeIs('crypto.transactions.all') ? $activeLinkStyle : '' }}">Conversions</a></li>
                                <li><a href="{{ route('crypto.transactions.flagged') }}" style="{{ request()->routeIs('crypto.transactions.flagged') ? $activeLinkStyle : '' }}">Flagged Deposits</a></li>
                                <li><a href="{{ route('crypto.cash.revenue') }}" style="{{ request()->routeIs('crypto.cash.revenue') ? $activeLinkStyle : '' }}">Revenue</a></li>
                                <li><a href="{{ route('crypto.unallocated.index') }}" style="{{ request()->routeIs('crypto.unallocated.*') ? $activeLinkStyle : '' }}">Unallocated Deposits</a></li>
                                <li><a href="{{ route('crypto.deposit.addresses') }}" style="{{ request()->routeIs('crypto.deposit.addresses*') ? $activeLinkStyle : '' }}">Deposit Addresses</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 5. SUPPORT & ENGAGEMENT
            ============================================================= -->
            @if($canAny(['send announcements', 'manage banners', 'view notifications']))
                <li class="side-nav-title mt-2">Support & Engagement</li>
            @endif

            <!-- Communications -->
            @if($canAny(['send announcements', 'manage banners', 'view notifications']))
                @php $isMarketingActive = request()->routeIs('broadcast-message', 'announcement', 'banners.index', 'user.notification', 'admin.push.settings'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarMarketing"
                       class="side-nav-link {{ $isMarketingActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isMarketingActive ? 'true' : 'false' }}"
                       style="{{ $isMarketingActive ? $activeParentStyle : '' }}">
                        <i class="uil-megaphone" style="{{ $isMarketingActive ? $activeIconStyle : '' }}"></i>
                        <span> Communications </span>
                        <span class="menu-arrow" style="{{ $isMarketingActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isMarketingActive ? 'show' : '' }}" id="sidebarMarketing">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('send announcements'))
                                <li><a href="{{ route('broadcast-message') }}" style="{{ request()->routeIs('broadcast-message') ? $activeLinkStyle : '' }}">Announcements</a></li>
                                <li><a href="{{ route('admin.push.settings') }}" style="{{ request()->routeIs('admin.push.settings') ? $activeLinkStyle : '' }}">Push Settings</a></li>
                                <li><a href="{{ route('announcement') }}" style="{{ request()->routeIs('announcement') ? $activeLinkStyle : '' }}">In-App Popups</a></li>
                            @endif
                            @if($can('manage banners'))
                                <li><a href="{{ route('banners.index') }}" style="{{ request()->routeIs('banners.index') ? $activeLinkStyle : '' }}">Banners</a></li>
                            @endif
                            @if($can('view notifications'))
                                <li><a href="{{ route('user.notification') }}" style="{{ request()->routeIs('user.notification') ? $activeLinkStyle : '' }}">Notifications</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 6. SYSTEM & SECURITY
            ============================================================= -->
            @if($canAny(['manage user roles', 'manage permissions', 'manage service providers', 'view webhook events', 'manage settings']))
                <li class="side-nav-title mt-2">System & Security</li>
            @endif

            <!-- Roles & Permissions -->
            @if($canAny(['manage user roles', 'manage permissions']))
                @php $isRolesActive = request()->routeIs('users.role', 'users.permission'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarRoles"
                       class="side-nav-link {{ $isRolesActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isRolesActive ? 'true' : 'false' }}"
                       style="{{ $isRolesActive ? $activeParentStyle : '' }}">
                        <i class="uil-shield-slash" style="{{ $isRolesActive ? $activeIconStyle : '' }}"></i>
                        <span> Roles & Permissions </span>
                        <span class="menu-arrow" style="{{ $isRolesActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isRolesActive ? 'show' : '' }}" id="sidebarRoles">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage user roles'))
                                <li><a href="{{ route('users.role') }}" style="{{ request()->routeIs('users.role') ? $activeLinkStyle : '' }}">User Roles</a></li>
                            @endif
                            @if($can('manage permissions'))
                                <li><a href="{{ route('users.permission') }}" style="{{ request()->routeIs('users.permission') ? $activeLinkStyle : '' }}">Permissions</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- Manage Providers -->
            @if($can('manage service providers'))
                @php $isProviderActive = request()->routeIs('providers.*'); @endphp
                <li class="side-nav-item">
                    <a href="{{ route('providers.index') }}"
                       class="side-nav-link"
                       style="{{ $isProviderActive ? $activeLinkStyle : '' }}">
                        <i class="uil-sliders-v-alt" style="{{ $isProviderActive ? $activeWhiteIcon : '' }}"></i>
                        <span> Manage Providers </span>
                    </a>
                </li>
            @endif

            <!-- Webhook Events -->
            @if($can('view webhook events'))
                @php $isWebhooksActive = request()->routeIs('payment.index', 'sugo.index'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarWebhooks"
                       class="side-nav-link {{ $isWebhooksActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isWebhooksActive ? 'true' : 'false' }}"
                       style="{{ $isWebhooksActive ? $activeParentStyle : '' }}">
                        <i class="uil-rss" style="{{ $isWebhooksActive ? $activeIconStyle : '' }}"></i>
                        <span> Webhook Events </span>
                        <span class="menu-arrow" style="{{ $isWebhooksActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isWebhooksActive ? 'show' : '' }}" id="sidebarWebhooks">
                        <ul class="side-nav-second-level pt-1">
                            <li><a href="{{ route('payment.index') }}" style="{{ request()->routeIs('payment.index') ? $activeLinkStyle : '' }}">Payment Webhooks</a></li>
                            <li><a href="{{ route('sugo.index') }}" style="{{ request()->routeIs('sugo.index') ? $activeLinkStyle : '' }}">SUGO Webhooks</a></li>
                        </ul>
                    </div>
                </li>
            @endif

            <!-- System Settings -->
            @if($can('manage settings'))
                @php
                    $isSettingsActive = request()->routeIs(
                        'user.settings', 'transaction.fee', 'dollar_rate',
                        'configure-payment', 'set_preferred_provider', 'set_payment_services',
                        'tier_settings'
                    );
                @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarSettings"
                       class="side-nav-link {{ $isSettingsActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isSettingsActive ? 'true' : 'false' }}"
                       style="{{ $isSettingsActive ? $activeParentStyle : '' }}">
                        <i class="uil-cog" style="{{ $isSettingsActive ? $activeIconStyle : '' }}"></i>
                        <span> System Settings </span>
                        <span class="menu-arrow" style="{{ $isSettingsActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isSettingsActive ? 'show' : '' }}" id="sidebarSettings">
                        <ul class="side-nav-second-level pt-1">
                            <li><a href="{{ route('user.settings') }}" style="{{ request()->routeIs('user.settings') ? $activeLinkStyle : '' }}">General Settings</a></li>
                            <li><a href="{{ route('transaction.fee') }}" style="{{ request()->routeIs('transaction.fee') ? $activeLinkStyle : '' }}">Transaction Fees</a></li>
                            <li><a href="{{ route('dollar_rate') }}" style="{{ request()->routeIs('dollar_rate') ? $activeLinkStyle : '' }}">Currency Rates</a></li>
                            <li><a href="{{ route('set_preferred_provider') }}" style="{{ request()->routeIs('set_preferred_provider') ? $activeLinkStyle : '' }}">Preferred Provider</a></li>
                            <li><a href="{{ route('set_payment_services') }}" style="{{ request()->routeIs('set_payment_services') ? $activeLinkStyle : '' }}">Payment Services</a></li>
                            <li><a href="{{ route('tier_settings') }}" style="{{ request()->routeIs('tier_settings') ? $activeLinkStyle : '' }}">Tier Limits</a></li>
                        </ul>
                    </div>
                </li>
            @endif

        </ul>
        <div class="clearfix"></div>
    </div>
</div>
