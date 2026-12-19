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
        <span class="logo-lg"><img src="https://res.cloudinary.com/shwoecbt/image/upload/v1795950822/images/1795950183_duxWi5VRv3.png" alt="logo"></span>
        <span class="logo-sm"><img src="/favicon.png" alt="small logo"></span>
    </a>

    <a href="{{ route('admin.home') }}" class="logo logo-dark">
        <span class="logo-lg"><img src="/assets/front-end/assets/images/logo-dark.png" alt="dark logo"></span>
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
                @php $isRevenueActive = request()->routeIs('bill.payment.revenue', 'payment.revenue'); @endphp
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
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 4. FINANCIAL PRODUCTS
            ============================================================= -->
            @if($canAny([
                'manage giftcards', 'view giftcard purchases', 'manage sell giftcards',
                'manage crypto setup', 'view crypto transactions', 'manage crypto providers',
                'manage virtual cards', 'manage naira cards',
                'view all investments', 'view pending investments', 'manage investment plans', 'fund investment profit'
            ]))
                <li class="side-nav-title mt-2">Financial Products</li>
            @endif

            <!-- Unified Gift Cards -->
            @if($canAny(['manage giftcards', 'view giftcard purchases', 'manage sell giftcards']))
                @php
                    $isGiftcardsUnified = request()->routeIs('admin.giftcards.*', 'admin.buy-gift-cards.*', 'gift-cards', 'gift-cards.*');
                @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarGiftcards"
                       class="side-nav-link {{ $isGiftcardsUnified ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isGiftcardsUnified ? 'true' : 'false' }}"
                       style="{{ $isGiftcardsUnified ? $activeParentStyle : '' }}">
                        <i class="uil-gift" style="{{ $isGiftcardsUnified ? $activeIconStyle : '' }}"></i>
                        <span> Gift Cards </span>
                        <span class="menu-arrow" style="{{ $isGiftcardsUnified ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isGiftcardsUnified ? 'show' : '' }}" id="sidebarGiftcards">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage giftcards'))
                                <li><a href="{{ route('admin.giftcards.index') }}" style="{{ request()->routeIs('admin.giftcards.*') ? $activeLinkStyle : '' }}">Gift Card Catalog</a></li>
                            @endif

                            @if($can('view giftcard purchases'))
                                <li>
                                    <a href="{{ route('admin.buy-gift-cards.index') }}"
                                       style="{{ request()->routeIs('admin.buy-gift-cards.index', 'admin.buy-gift-cards.data') ? $activeLinkStyle : '' }}">
                                        Buy Orders (Purchases)
                                    </a>
                                </li>
                            @endif

                            @if($can('manage sell giftcards'))
                                <li class="side-nav-title px-3 py-1 mt-1 text-uppercase text-muted" style="font-size: 10px; letter-spacing: 0.5px;">
                                    Sell / Exchange
                                </li>
                                <li><a href="{{ route('gift-cards') }}" style="{{ request()->routeIs('gift-cards', 'gift-cards.show') ? $activeLinkStyle : '' }}">Sell Records</a></li>
                                <li><a href="{{ route('gift-cards.listing') }}" style="{{ request()->routeIs('gift-cards.listing*') ? $activeLinkStyle : '' }}">Gift Card Types</a></li>
                                <li><a href="{{ route('gift-cards.categories') }}" style="{{ request()->routeIs('gift-cards.categories*') ? $activeLinkStyle : '' }}">Categories</a></li>
                            @endif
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

            <!-- Quidax Crypto -->
            @if($canAny(['view crypto transactions', 'manage crypto providers']))
                @php
                    $isQuidaxCryptoActive = request()->routeIs(
                        'crypto.users.wallets*',
                        'crypto.payout.transaction',
                        'crypto.revenue',
                        'crypto.swap.dasboard',
                        'crypto.providers.*'
                    );
                @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarQuidaxCrypto"
                       class="side-nav-link {{ $isQuidaxCryptoActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isQuidaxCryptoActive ? 'true' : 'false' }}"
                       style="{{ $isQuidaxCryptoActive ? $activeParentStyle : '' }}">
                        <i class="uil-bitcoin" style="{{ $isQuidaxCryptoActive ? $activeIconStyle : '' }}"></i>
                        <span> Quidax Crypto </span>
                        <span class="menu-arrow" style="{{ $isQuidaxCryptoActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isQuidaxCryptoActive ? 'show' : '' }}" id="sidebarQuidaxCrypto">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('view crypto transactions'))
                                <li><a href="{{ route('crypto.users.wallets') }}" style="{{ request()->routeIs('crypto.users.wallets*') ? $activeLinkStyle : '' }}">Users &amp; Wallets</a></li>
                                <li><a href="{{ route('crypto.payout.transaction') }}" style="{{ request()->routeIs('crypto.payout.transaction') ? $activeLinkStyle : '' }}">Inflows &amp; Outflows</a></li>
                                <li><a href="{{ route('crypto.revenue') }}" style="{{ request()->routeIs('crypto.revenue') ? $activeLinkStyle : '' }}">Buy &amp; Sell Trades</a></li>
                                <li><a href="{{ route('crypto.swap.dasboard') }}" style="{{ request()->routeIs('crypto.swap.dasboard') ? $activeLinkStyle : '' }}">Swap Transactions</a></li>
                            @endif
                            @if($can('manage crypto providers'))
                                <li><a href="{{ route('crypto.providers.add') }}" style="{{ request()->routeIs('crypto.providers.*') ? $activeLinkStyle : '' }}">Crypto Rates &amp; Fees</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- Virtual & Naira Cards -->
            @if($canAny(['manage virtual cards', 'manage naira cards']))
                @php $isCardsActive = request()->routeIs('settings.*', 'all.virtual.users', 'virtual.deletion.request', 'naira-cards.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarCards"
                       class="side-nav-link {{ $isCardsActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isCardsActive ? 'true' : 'false' }}"
                       style="{{ $isCardsActive ? $activeParentStyle : '' }}">
                        <i class="uil-credit-card" style="{{ $isCardsActive ? $activeIconStyle : '' }}"></i>
                        <span> Virtual & Naira Cards </span>
                        <span class="menu-arrow" style="{{ $isCardsActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isCardsActive ? 'show' : '' }}" id="sidebarCards">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage virtual cards'))
                                <li class="side-nav-title px-3 py-1 text-uppercase text-muted" style="font-size: 10px; letter-spacing: 0.5px;">
                                    USD Virtual Cards
                                </li>
                                <li><a href="{{ route('settings.index') }}" style="{{ request()->routeIs('settings.*') ? $activeLinkStyle : '' }}">Virtual Card Config</a></li>
                                <li><a href="{{ route('all.virtual.users') }}" style="{{ request()->routeIs('all.virtual.users') ? $activeLinkStyle : '' }}">Virtual Card Logs</a></li>
                                <li><a href="{{ route('virtual.deletion.request') }}" style="{{ request()->routeIs('virtual.deletion.request') ? $activeLinkStyle : '' }}">Deletion Requests</a></li>
                            @endif
                            @if($can('manage naira cards'))
                                <li class="dropdown-divider my-2 border-secondary opacity-25"></li>
                                <li class="side-nav-title px-3 py-1 text-uppercase text-muted" style="font-size: 10px; letter-spacing: 0.5px;">
                                    Naira Cards
                                </li>
                                <li><a href="{{ route('naira-cards.index') }}" style="{{ request()->routeIs('naira-cards.index', 'naira-cards.show') ? $activeLinkStyle : '' }}">All Naira Cards</a></li>
                                <li><a href="{{ route('naira-cards.transactions') }}" style="{{ request()->routeIs('naira-cards.transactions') ? $activeLinkStyle : '' }}">Card Transactions</a></li>
                                <li><a href="{{ route('naira-cards.settings') }}" style="{{ request()->routeIs('naira-cards.settings*') ? $activeLinkStyle : '' }}">Fees &amp; Platform Config</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- Investment Plans -->
            @if($canAny(['view all investments', 'view pending investments', 'manage investment plans', 'fund investment profit']))
                @php $isInvestmentActive = request()->routeIs('admin.investments.*', 'admin.investment-plans.*', 'all.investments', 'pending.investments', 'active.investments', 'matured.investments', 'due.investments', 'cancelled.investments', 'admin.users.portfolios.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarInvestments"
                       class="side-nav-link {{ $isInvestmentActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isInvestmentActive ? 'true' : 'false' }}"
                       style="{{ $isInvestmentActive ? $activeParentStyle : '' }}">
                        <i class="uil-chart-growth" style="{{ $isInvestmentActive ? $activeIconStyle : '' }}"></i>
                        <span> Investments </span>
                        <span class="menu-arrow" style="{{ $isInvestmentActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isInvestmentActive ? 'show' : '' }}" id="sidebarInvestments">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('view all investments'))
                                <li><a href="{{ route('admin.investments.dashboard') }}" style="{{ request()->routeIs('admin.investments.dashboard') ? $activeLinkStyle : '' }}">Overview</a></li>
                            @endif
                            @if($can('manage investment plans'))
                                <li><a href="{{ route('admin.investment-plans.index') }}" style="{{ request()->routeIs('admin.investment-plans.*') ? $activeLinkStyle : '' }}">Investment Plans</a></li>
                            @endif
                            @if($can('view all investments'))
                                <li><a href="{{ route('all.investments') }}" style="{{ request()->routeIs('all.investments') ? $activeLinkStyle : '' }}">All Investments</a></li>
                            @endif
                            @if($can('view pending investments'))
                                <li><a href="{{ route('pending.investments') }}" style="{{ request()->routeIs('pending.investments') ? $activeLinkStyle : '' }}">Pending Approvals</a></li>
                            @endif
                            @if($can('view all investments'))
                                <li><a href="{{ route('active.investments') }}" style="{{ request()->routeIs('active.investments') ? $activeLinkStyle : '' }}">Active Portfolios</a></li>
                                <li><a href="{{ route('due.investments') }}" style="{{ request()->routeIs('due.investments') ? $activeLinkStyle : '' }}">Due Investments</a></li>
                                <li><a href="{{ route('matured.investments') }}" style="{{ request()->routeIs('matured.investments') ? $activeLinkStyle : '' }}">Matured / Completed</a></li>
                                <li><a href="{{ route('cancelled.investments') }}" style="{{ request()->routeIs('cancelled.investments') ? $activeLinkStyle : '' }}">Cancelled</a></li>
                                <li><a href="{{ route('admin.users.portfolios.index') }}" style="{{ request()->routeIs('admin.users.portfolios.*') ? $activeLinkStyle : '' }}">User Portfolios</a></li>
                            @endif
                            @if($can('fund investment profit'))
                                <li><a href="{{ route('admin.investments.fund-profit-form') }}" style="{{ request()->routeIs('admin.investments.fund-profit-form') ? $activeLinkStyle : '' }}">Fund User Profit</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 5. TRAVEL & IMMIGRATION
            ============================================================= -->
            @if($canAny([
                'manage visa applications', 'manage visa settings',
                'manage passport applications', 'manage passport settings', 'view passport profitability',
                'manage eligibility', 'manage eligibility settings'
            ]))
                <li class="side-nav-title mt-2">Travel & Immigration</li>
            @endif

            <!-- Visa Services -->
            @if($canAny(['manage visa applications', 'manage visa settings']))
                @php $isVisaActive = request()->routeIs('admin.visa.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarVisa"
                       class="side-nav-link {{ $isVisaActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isVisaActive ? 'true' : 'false' }}"
                       style="{{ $isVisaActive ? $activeParentStyle : '' }}">
                        <i class="uil-plane-fly" style="{{ $isVisaActive ? $activeIconStyle : '' }}"></i>
                        <span> Visa Services </span>
                        <span class="menu-arrow" style="{{ $isVisaActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isVisaActive ? 'show' : '' }}" id="sidebarVisa">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage visa applications'))
                                <li><a href="{{ route('admin.visa.all') }}" style="{{ request()->routeIs('admin.visa.all') ? $activeLinkStyle : '' }}">All Applications</a></li>
                                <li><a href="{{ route('admin.visa.pending') }}" style="{{ request()->routeIs('admin.visa.pending') ? $activeLinkStyle : '' }}">Pending Review</a></li>
                                <li><a href="{{ route('admin.visa.action_required') }}" style="{{ request()->routeIs('admin.visa.action_required') ? $activeLinkStyle : '' }}">Action Required</a></li>
                                <li><a href="{{ route('admin.visa.approved') }}" style="{{ request()->routeIs('admin.visa.approved') ? $activeLinkStyle : '' }}">Approved Visas</a></li>
                            @endif
                            @if($can('manage visa settings'))
                                <li><a href="{{ route('admin.visa.types') }}" style="{{ request()->routeIs('admin.visa.types*') ? $activeLinkStyle : '' }}">Visa Types & Pricing</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- Passport Services -->
            @if($canAny(['manage passport applications', 'manage passport settings', 'view passport profitability']))
                @php $isPassportActive = request()->routeIs('admin.passport.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarPassport"
                       class="side-nav-link {{ $isPassportActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isPassportActive ? 'true' : 'false' }}"
                       style="{{ $isPassportActive ? $activeParentStyle : '' }}">
                        <i class="uil-postcard" style="{{ $isPassportActive ? $activeIconStyle : '' }}"></i>
                        <span> Passport Services </span>
                        <span class="menu-arrow" style="{{ $isPassportActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isPassportActive ? 'show' : '' }}" id="sidebarPassport">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage passport applications'))
                                <li><a href="{{ route('admin.passport.all') }}" style="{{ request()->routeIs('admin.passport.all') ? $activeLinkStyle : '' }}">All Applications</a></li>
                                <li><a href="{{ route('admin.passport.pending') }}" style="{{ request()->routeIs('admin.passport.pending') ? $activeLinkStyle : '' }}">Pending Review</a></li>
                                <li><a href="{{ route('admin.passport.ongoing') }}" style="{{ request()->routeIs('admin.passport.ongoing') ? $activeLinkStyle : '' }}">Ongoing / Processing</a></li>
                                <li><a href="{{ route('admin.passport.action_required') }}" style="{{ request()->routeIs('admin.passport.action_required') ? $activeLinkStyle : '' }}">Action Required</a></li>
                                <li><a href="{{ route('admin.passport.approved') }}" style="{{ request()->routeIs('admin.passport.approved') ? $activeLinkStyle : '' }}">Approved Passports</a></li>
                            @endif
                            @if($can('manage passport settings'))
                                <li><a href="{{ route('admin.passport.types') }}" style="{{ request()->routeIs('admin.passport.types*') ? $activeLinkStyle : '' }}">Passport Settings & Rates</a></li>
                                <li><a href="{{ route('admin.passport.stages.index') }}" style="{{ request()->routeIs('admin.passport.stages*') ? $activeLinkStyle : '' }}">Processing Stages</a></li>
                            @endif
                            @if($can('view passport profitability'))
                                <li><a href="{{ route('admin.passport.profitability') }}" style="{{ request()->routeIs('admin.passport.profitability*') ? $activeLinkStyle : '' }}">Profitability & Revenue</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- Eligibility Checker -->
            @if($canAny(['manage eligibility', 'manage eligibility settings']))
                @php
                    $isEligibilityActive         = request()->routeIs('admin.eligibility.*');
                    $isCountriesActive           = request()->routeIs('admin.eligibility.countries', 'admin.eligibility.countries.*');
                    $isManageEligibilityActive   = request()->routeIs('admin.eligibility.index', 'admin.eligibility.show');
                    $isEligibilitySettingsActive = request()->routeIs('admin.eligibility.settings*');
                @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarEligibility"
                       class="side-nav-link {{ $isEligibilityActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isEligibilityActive ? 'true' : 'false' }}"
                       aria-controls="sidebarEligibility"
                       style="{{ $isEligibilityActive ? $activeParentStyle : '' }}">
                        <i class="uil-check-circle" style="{{ $isEligibilityActive ? $activeIconStyle : '' }}"></i>
                        <span> Eligibility Checker </span>
                        <span class="menu-arrow" style="{{ $isEligibilityActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isEligibilityActive ? 'show' : '' }}" id="sidebarEligibility">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage eligibility'))
                                <li><a href="{{ route('admin.eligibility.countries') }}" style="{{ $isCountriesActive ? $activeLinkStyle : '' }}">Manage Countries</a></li>
                                <li><a href="{{ route('admin.eligibility.index') }}" style="{{ $isManageEligibilityActive ? $activeLinkStyle : '' }}">Manage Eligibility</a></li>
                            @endif
                            @if($can('manage eligibility settings'))
                                <li><a href="{{ route('admin.eligibility.settings') }}" style="{{ $isEligibilitySettingsActive ? $activeLinkStyle : '' }}">Eligibility Settings</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 6. SUPPORT & ENGAGEMENT
            ============================================================= -->
            @if($canAny(['manage action requests', 'build action requests', 'manage help center', 'manage help categories', 'send announcements', 'manage banners', 'view notifications', 'view rewards']))
                <li class="side-nav-title mt-2">Support & Engagement</li>
            @endif

            <!-- Global Dynamic Action Requests -->
            @if($canAny(['manage action requests', 'build action requests']))
                @php $isGlobalRequestsActive = request()->routeIs('admin.global-requests.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarActionRequests"
                       class="side-nav-link {{ $isGlobalRequestsActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isGlobalRequestsActive ? 'true' : 'false' }}"
                       style="{{ $isGlobalRequestsActive ? $activeParentStyle : '' }}">
                        <i class="uil-layer-group" style="{{ $isGlobalRequestsActive ? $activeIconStyle : '' }}"></i>
                        <span> Action Requests </span>
                        <span class="menu-arrow" style="{{ $isGlobalRequestsActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isGlobalRequestsActive ? 'show' : '' }}" id="sidebarActionRequests">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage action requests'))
                                <li><a href="{{ route('admin.global-requests.index') }}" style="{{ request()->routeIs('admin.global-requests.index') ? $activeLinkStyle : '' }}">Manage Submissions</a></li>
                            @endif
                            @if($can('build action requests'))
                                <li><a href="{{ route('admin.global-requests.builder') }}" style="{{ request()->routeIs('admin.global-requests.builder') ? $activeLinkStyle : '' }}">Action Request Builder</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
            @endif

            <!-- Help Center -->
            @if($canAny(['manage help center', 'manage help categories']))
                @php $isHelpCenterActive = request()->routeIs('admin.help-center.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarHelpCenter"
                       class="side-nav-link {{ $isHelpCenterActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isHelpCenterActive ? 'true' : 'false' }}"
                       style="{{ $isHelpCenterActive ? $activeParentStyle : '' }}">
                        <i class="uil-book-open" style="{{ $isHelpCenterActive ? $activeIconStyle : '' }}"></i>
                        <span> Help Center </span>
                        <span class="menu-arrow" style="{{ $isHelpCenterActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isHelpCenterActive ? 'show' : '' }}" id="sidebarHelpCenter">
                        <ul class="side-nav-second-level pt-1">
                            @if($can('manage help center'))
                                <li><a href="{{ route('admin.help-center.articles.index') }}" style="{{ request()->routeIs('admin.help-center.articles.*') ? $activeLinkStyle : '' }}">Manage Articles</a></li>
                                <li><a href="{{ route('admin.help-center.support-team.index') }}" style="{{ request()->routeIs('admin.help-center.support-team.*') ? $activeLinkStyle : '' }}">Manage Support</a></li>
                            @endif
                            @if($can('manage help categories'))
                                <li><a href="{{ route('admin.help-center.categories.index') }}" style="{{ request()->routeIs('admin.help-center.categories.*') ? $activeLinkStyle : '' }}">Support Categories</a></li>
                            @endif
                        </ul>
                    </div>
                </li>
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

            <!-- Referrals & Rewards -->
            @if($can('view rewards'))
                @php $isRewardsActive = request()->routeIs('rewards.*'); @endphp
                <li class="side-nav-item">
                    <a data-bs-toggle="collapse" href="#sidebarRewards"
                       class="side-nav-link {{ $isRewardsActive ? '' : 'collapsed' }}"
                       aria-expanded="{{ $isRewardsActive ? 'true' : 'false' }}"
                       style="{{ $isRewardsActive ? $activeParentStyle : '' }}">
                        <i class="uil-award" style="{{ $isRewardsActive ? $activeIconStyle : '' }}"></i>
                        <span> Referrals & Rewards </span>
                        <span class="menu-arrow" style="{{ $isRewardsActive ? $activeIconStyle : '' }}"></span>
                    </a>
                    <div class="collapse {{ $isRewardsActive ? 'show' : '' }}" id="sidebarRewards">
                        <ul class="side-nav-second-level pt-1">
                            <li><a href="{{ route('rewards.index') }}" style="{{ request()->routeIs('rewards.index') ? $activeLinkStyle : '' }}">Dashboard</a></li>
                            <li><a href="{{ route('rewards.transactions') }}" style="{{ request()->routeIs('rewards.transactions') ? $activeLinkStyle : '' }}">Reward Transactions</a></li>
                        </ul>
                    </div>
                </li>
            @endif

            <!-- ============================================================
                 7. SYSTEM & SECURITY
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
                        'user.settings', 'transaction.fee', 'delivery.fee', 'dollar_rate',
                        'configure-payment', 'set_preferred_provider', 'set_payment_services',
                        'tier_settings', 'admin.bridge.settings', 'admin.fx.rates'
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
                            <li><a href="{{ route('admin.bridge.settings') }}" style="{{ request()->routeIs('admin.bridge.settings') ? $activeLinkStyle : '' }}">Bridge Settings</a></li>
                            <li><a href="{{ route('admin.fx.rates') }}" style="{{ request()->routeIs('admin.fx.rates') ? $activeLinkStyle : '' }}">Exchange Rates</a></li>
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
