@extends('dashboard.layout.sms')

@section('content')

    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">User Permission Management</h1>
                                <p class="text-muted">Manage admin users and their permissions</p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex justify-content-end">
                                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                                    <i class="fas fa-plus me-2"></i>Add User
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Stats Cards -->
                    <div class="row mb-4">
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-primary text-white mb-4 stats-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <div class="text-xs font-weight-bold text-uppercase mb-1">Total Users</div>
                                            <div class="h5 mb-0">{{ $totalUsers ?? 0 }}</div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-users fa-2x text-white-50"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-success text-white mb-4 stats-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <div class="text-xs font-weight-bold text-uppercase mb-1">Active Users</div>
                                            <div class="h5 mb-0">{{ $activeUsers ?? 0 }}</div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-user-check fa-2x text-white-50"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-warning text-white mb-4 stats-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <div class="text-xs font-weight-bold text-uppercase mb-1">Pending Users</div>
                                            <div class="h5 mb-0">{{ $pendingUsers ?? 0 }}</div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-user-clock fa-2x text-white-50"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-xl-3 col-md-6">
                            <div class="card bg-info text-white mb-4 stats-card">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between">
                                        <div>
                                            <div class="text-xs font-weight-bold text-uppercase mb-1">Total Roles</div>
                                            <div class="h5 mb-0">{{ $totalRoles ?? 0 }}</div>
                                        </div>
                                        <div class="col-auto">
                                            <i class="fas fa-shield-alt fa-2x text-white-50"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Users Table -->
                    <div class="card shadow mb-4">
                        <div class="card-header py-3 d-flex justify-content-between align-items-center">
                            <h6 class="m-0 font-weight-bold text-primary">Admin Users</h6>
                            <div class="d-flex align-items-center">
                                <input type="text" class="form-control form-control-sm me-2" placeholder="Search users..." id="searchUsers" style="width: 200px;">
                                <select class="form-select form-select-sm" id="roleFilter" style="width: 150px;">
                                    <option value="">All Roles</option>
                                    @foreach($roles as $role)
                                        <option value="{{ $role->name }}">{{ ucfirst($role->name) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="sms-responsive">
                                <table id="sms-datatable" class="table table-hover dt-responsive nowrap w-100 table-centered mb-0">
                                    <thead class="table-light">
                                    <tr>
                                        <th class="text-start">User</th>
                                        <th class="text-start">Role</th>
                                        <th class="text-start">Status</th>
                                        <th class="text-start">View Activity Logs</th>
                                        <th class="text-start">Actions</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($admins as $admin)
                                        <tr>
                                            <td class="text-start">
                                                <div class="d-flex align-items-center">
                                                    <div class="avatar-sm me-3">
                                                        <div class="avatar-title bg-primary rounded-circle">
                                                            {{ strtoupper(substr($admin->first_name, 0, 1)) }}
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold">{{ $admin->first_name }}</div>
                                                        <div class="text-muted small">{{ $admin->email }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="text-start">
                                                <span class="badge bg-primary">{{ ucfirst($admin->role ?? 'Admin') }}</span>
                                            </td>
                                            <td class="text-start">
                                                <span class="badge bg-{{ $admin->status === 'active' ? 'success' : 'warning' }}">
                                                    {{ ucfirst($admin->status ?? 'active') }}
                                                </span>
                                            </td>

                                            <td class="text-start">
                                                <a href="{{ route('admins.activity.logs', $admin->id) }}"
                                                   class="btn btn-sm btn-outline-primary">
                                                    View Log
                                                </a>
                                            </td>

                                            <td class="text-start">
                                                <div class="btn-group" role="group">

                                                    <button class="btn btn-sm btn-outline-info"
                                                            onclick="viewPermissions({{ $admin->id }}, '{{ $admin->first_name }}')"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#viewPermissionModal">
                                                        View Permissions
                                                    </button>

                                                    <button class="btn btn-sm btn-outline-primary"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#assignPermissionModal"
                                                            onclick="editUser({{ $admin->id }}, '{{ $admin->first_name }}', '{{ $admin->email }}', '{{ $admin->role }}', '{{ $admin->permissions }}')">
                                                        Assign
                                                    </button>

                                                    <form action="{{ route('admins.delete', $admin->id) }}" method="POST" style="display:inline-block;" onsubmit="return confirm('Are you sure you want to delete this user?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                                            Delete
                                                        </button>
                                                    </form>

                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Add User Modal -->
                    <div class="modal fade" id="addUserModal" tabindex="-1" aria-labelledby="addUserModalLabel" aria-hidden="true">
                        <div class="modal-dialog">
                            <div class="modal-content">
                                <div class="modal-header bg-primary text-white">
                                    <h5 class="modal-title" id="addUserModalLabel">Add New Admin User</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <form action="{{ route('admin.users.store') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Name <span class="text-danger">*</span></label>
                                            <input type="text" name="first_name" class="form-control" placeholder="Enter full name" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Email <span class="text-danger">*</span></label>
                                            <input type="email" name="email" class="form-control" placeholder="Enter email address" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Password <span class="text-danger">*</span></label>
                                            <input type="password" name="password" class="form-control" placeholder="Enter password" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-bold">Role <span class="text-danger">*</span></label>
                                            <select name="role" class="form-select" required>
                                                <option value="">Select Role</option>
                                                @foreach($roles as $role)
                                                    <option value="{{ $role->name }}">{{ ucfirst($role->name) }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-primary flex-fill">
                                                <i class="fas fa-save me-2"></i>Create User
                                            </button>
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Assign Permission Modal -->
                    <div class="modal fade" id="assignPermissionModal" tabindex="-1" aria-labelledby="assignPermissionModalLabel" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-scrollable">
                            <div class="modal-content">
                                <div class="modal-header bg-success text-white">
                                    <h5 class="modal-title" id="assignPermissionModalLabel">
                                        <i class="fas fa-shield-alt me-2"></i>Manage User Permissions
                                    </h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <form id="permissionForm" action="{{ route('admin.users.permissions.update') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="user_id" id="editUserId">

                                        <div class="row mb-3">
                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">User</label>
                                                <input type="text" id="editUserName" class="form-control" readonly>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">Email</label>
                                                <input type="email" id="editUserEmail" class="form-control" readonly>
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label fw-bold">Role</label>
                                                <select name="role" id="editUserRole" class="form-select">
                                                    @foreach($roles as $role)
                                                        <option value="{{ $role->name }}">{{ ucfirst($role->name) }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <label class="form-label fw-bold mb-0">Permissions (Grouped by Feature)</label>
                                                <div class="btn-group btn-group-sm">
                                                    <button type="button" class="btn btn-outline-success" onclick="toggleAllPermissions(true)">Select All</button>
                                                    <button type="button" class="btn btn-outline-secondary" onclick="toggleAllPermissions(false)">Clear All</button>
                                                </div>
                                            </div>

                                            <div class="row">

                                                <!-- COLUMN 1 -->
                                                <div class="col-md-6">

                                                    <!-- 1. User Management & Access Control -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-success mb-2">
                                                            <i class="uil-users-alt me-1"></i>User Management & Access Control
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view all users">
                                                            <label class="form-check-label fw-semibold">View All Users</label>
                                                            <small class="text-muted d-block">Allows viewing all, active, and suspended user accounts.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view user activity logs">
                                                            <label class="form-check-label fw-semibold">View User Activity Logs</label>
                                                            <small class="text-muted d-block">Allows viewing user login history and account activity trails.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage account deletions">
                                                            <label class="form-check-label fw-semibold">Manage Account Deletions</label>
                                                            <small class="text-muted d-block">Allows reviewing and approving customer account deletion requests.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage user roles">
                                                            <label class="form-check-label fw-semibold">Manage User Roles</label>
                                                            <small class="text-muted d-block">Allows creating, editing, and assigning admin roles.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage permissions">
                                                            <label class="form-check-label fw-semibold">Manage Permissions</label>
                                                            <small class="text-muted d-block">Allows granting or revoking granular permissions for admin users.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 2. KYC & Identity Verification -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-primary mb-2">
                                                            <i class="uil-user-check me-1"></i>KYC Verification
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view kyc">
                                                            <label class="form-check-label fw-semibold">View KYC</label>
                                                            <small class="text-muted d-block">Allows viewing Tier 1 (BVN), Tier 2 (ID), and Tier 3 (Address) submissions.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage kyc">
                                                            <label class="form-check-label fw-semibold">Manage KYC</label>
                                                            <small class="text-muted d-block">Allows approving, rejecting, or updating user KYC verification levels.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage kyc settings">
                                                            <label class="form-check-label fw-semibold">Manage KYC Settings</label>
                                                            <small class="text-muted d-block">Allows configuring KYC rules, verification providers, and tier requirements.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 3. Gift Cards (Catalog, Buy & Sell) -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-danger mb-2">
                                                            <i class="uil-gift me-1"></i>Gift Cards (Catalog, Buy & Sell)
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage giftcards">
                                                            <label class="form-check-label fw-semibold">Manage Gift Card Catalog</label>
                                                            <small class="text-muted d-block">Allows adding and editing available gift card brands and rates.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view giftcard purchases">
                                                            <label class="form-check-label fw-semibold">View Gift Card Purchases</label>
                                                            <small class="text-muted d-block">Allows viewing customer buy-gift-card orders and delivery status.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage sell giftcards">
                                                            <label class="form-check-label fw-semibold">Manage Sell Gift Cards</label>
                                                            <small class="text-muted d-block">Allows managing gift card types/categories and approving/rejecting trades.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 4. Crypto Operations -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-warning mb-2">
                                                            <i class="uil-bitcoin me-1"></i>Crypto Operations
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view crypto transactions">
                                                            <label class="form-check-label fw-semibold">View Crypto Transactions</label>
                                                            <small class="text-muted d-block">Allows viewing conversions, unallocated deposits, inflows/outflows, trades, and swaps.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage crypto setup">
                                                            <label class="form-check-label fw-semibold">Manage Crypto Setup</label>
                                                            <small class="text-muted d-block">Allows configuring Crypto-to-Cash settlement rules and deposit addresses.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage crypto providers">
                                                            <label class="form-check-label fw-semibold">Manage Crypto Providers</label>
                                                            <small class="text-muted d-block">Allows setting crypto exchange rates, fees, and liquidity providers.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 5. Help Center & Support -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-info mb-2">
                                                            <i class="uil-book-open me-1"></i>Help Center & Knowledge Base
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage help center">
                                                            <label class="form-check-label fw-semibold">Manage Help Articles</label>
                                                            <small class="text-muted d-block">Allows creating, editing, publishing, and featuring Help Center articles.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage help categories">
                                                            <label class="form-check-label fw-semibold">Manage Support Categories</label>
                                                            <small class="text-muted d-block">Allows creating and organizing Help Center support categories.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 6. Communications & Engagement -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-secondary mb-2">
                                                            <i class="uil-megaphone me-1"></i>Communications & Engagement
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="send announcements">
                                                            <label class="form-check-label fw-semibold">Send Announcements</label>
                                                            <small class="text-muted d-block">Allows broadcasting push messages and configuring in-app popups.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage banners">
                                                            <label class="form-check-label fw-semibold">Manage Banners</label>
                                                            <small class="text-muted d-block">Allows uploading, editing, and scheduling app promotional banners.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view notifications">
                                                            <label class="form-check-label fw-semibold">View Notifications</label>
                                                            <small class="text-muted d-block">Allows viewing user and system notification logs.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view rewards">
                                                            <label class="form-check-label fw-semibold">View Rewards & Referrals</label>
                                                            <small class="text-muted d-block">Allows viewing referral dashboards and user reward payout records.</small>
                                                        </div>
                                                    </div>

                                                </div>

                                                <!-- COLUMN 2 -->
                                                <div class="col-md-6">

                                                    <!-- 7. Core Financials, Wallets & Revenue -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-success mb-2">
                                                            <i class="uil-wallet me-1"></i>Core Financials, Wallets & Revenue
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view all transactions">
                                                            <label class="form-check-label fw-semibold">View All Transactions</label>
                                                            <small class="text-muted d-block">Allows viewing all, successful, and failed NGN transactions.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view pending transactions">
                                                            <label class="form-check-label fw-semibold">View Pending Transactions</label>
                                                            <small class="text-muted d-block">Allows viewing stuck or pending transactions awaiting settlement.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view wallet overview">
                                                            <label class="form-check-label fw-semibold">View Wallet Overview</label>
                                                            <small class="text-muted d-block">Allows viewing total wallet balances and user wallet reports.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="fund user wallet">
                                                            <label class="form-check-label fw-semibold">Manual Wallet Funding</label>
                                                            <small class="text-muted d-block">Allows manually crediting or debiting user wallets.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view revenues">
                                                            <label class="form-check-label fw-semibold">View Revenue Reports</label>
                                                            <small class="text-muted d-block">Allows viewing bill payment and transaction fee revenue reports.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 8. Virtual & Naira Cards -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-primary mb-2">
                                                            <i class="uil-credit-card me-1"></i>Virtual & Naira Cards
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage virtual cards">
                                                            <label class="form-check-label fw-semibold">Manage Virtual Cards</label>
                                                            <small class="text-muted d-block">Allows configuring USD card settings, viewing card logs, and handling deletions.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage naira cards">
                                                            <label class="form-check-label fw-semibold">Manage Naira Cards</label>
                                                            <small class="text-muted d-block">Allows managing local Naira card issuance and card records.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 9. Investments & Portfolios -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-dark mb-2">
                                                            <i class="uil-chart-growth me-1"></i>Investments & Portfolios
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view all investments">
                                                            <label class="form-check-label fw-semibold">View All Investments</label>
                                                            <small class="text-muted d-block">Allows viewing overview, active, due, matured, cancelled, and user portfolios.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view pending investments">
                                                            <label class="form-check-label fw-semibold">View Pending Investments</label>
                                                            <small class="text-muted d-block">Allows reviewing and approving pending investment subscriptions.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage investment plans">
                                                            <label class="form-check-label fw-semibold">Manage Investment Plans</label>
                                                            <small class="text-muted d-block">Allows creating and editing investment plans, ROI percentages, and durations.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="fund investment profit">
                                                            <label class="form-check-label fw-semibold">Fund User Profit</label>
                                                            <small class="text-muted d-block">Allows manually crediting investment returns/profits to users.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 10. Visa, Passport & Eligibility Services -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-info mb-2">
                                                            <i class="uil-plane-fly me-1"></i>Visa, Passport & Eligibility Services
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage visa applications">
                                                            <label class="form-check-label fw-semibold">Manage Visa Applications</label>
                                                            <small class="text-muted d-block">Allows reviewing, updating status, and approving customer visa applications.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage visa settings">
                                                            <label class="form-check-label fw-semibold">Manage Visa Settings</label>
                                                            <small class="text-muted d-block">Allows configuring visa types, supported countries, and processing fees.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage passport applications">
                                                            <label class="form-check-label fw-semibold">Manage Passport Applications</label>
                                                            <small class="text-muted d-block">Allows processing pending, ongoing, and action-required passport applications.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage passport settings">
                                                            <label class="form-check-label fw-semibold">Manage Passport Settings</label>
                                                            <small class="text-muted d-block">Allows configuring passport types, rates, and processing workflow stages.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view passport profitability">
                                                            <label class="form-check-label fw-semibold">View Passport Profitability</label>
                                                            <small class="text-muted d-block">Allows viewing passport service revenue and profit margin reports.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage eligibility">
                                                            <label class="form-check-label fw-semibold">Manage Eligibility Records</label>
                                                            <small class="text-muted d-block">Allows reviewing customer travel eligibility assessments and results.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage eligibility settings">
                                                            <label class="form-check-label fw-semibold">Manage Eligibility Settings</label>
                                                            <small class="text-muted d-block">Allows configuring eligibility check questions, scoring rules, and fees.</small>
                                                        </div>
                                                    </div>

                                                    <!-- 11. Action Requests, Security & System Controls -->
                                                    <div class="border rounded p-3 mb-3">
                                                        <h6 class="text-danger mb-2">
                                                            <i class="uil-cog me-1"></i>Action Requests, Security & System Controls
                                                        </h6>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage action requests">
                                                            <label class="form-check-label fw-semibold">Manage Action Submissions</label>
                                                            <small class="text-muted d-block">Allows viewing and processing submitted customer action requests.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="build action requests">
                                                            <label class="form-check-label fw-semibold">Action Request Builder</label>
                                                            <small class="text-muted d-block">Allows building custom dynamic forms and fields for user action requests.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view fraudulent transaction reports">
                                                            <label class="form-check-label fw-semibold">Fraud Monitoring</label>
                                                            <small class="text-muted d-block">Allows viewing flagged fraudulent transactions and security alerts.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="view webhook events">
                                                            <label class="form-check-label fw-semibold">View Webhook Events</label>
                                                            <small class="text-muted d-block">Allows inspecting incoming Payment and SUGO webhook payloads.</small>
                                                        </div>

                                                        <div class="form-check mb-2">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage service providers">
                                                            <label class="form-check-label fw-semibold">Manage Service Providers</label>
                                                            <small class="text-muted d-block">Allows enabling, disabling, and configuring third-party API providers.</small>
                                                        </div>

                                                        <div class="form-check mb-1">
                                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="manage settings">
                                                            <label class="form-check-label fw-semibold">Manage System Settings</label>
                                                            <small class="text-muted d-block">Allows updating global app settings, fees, FX rates, gateways, and tier limits.</small>
                                                        </div>
                                                    </div>

                                                </div>

                                            </div>
                                        </div>

                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-success flex-fill">
                                                <i class="fas fa-save me-2"></i>Update Permissions
                                            </button>
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- View Permissions Modal -->
                    <div class="modal fade" id="viewPermissionModal" tabindex="-1">
                        <div class="modal-dialog modal-lg modal-dialog-centered">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">
                                        Permissions for <span id="permissionUserName"></span>
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>

                                <div class="modal-body">
                                    <div id="permissionList" class="d-flex flex-wrap gap-2">
                                        <span class="text-muted">Loading permissions...</span>
                                    </div>
                                </div>

                                <div class="modal-footer">
                                    <button class="btn btn-secondary" data-bs-dismiss="modal">
                                        Close
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <script>
        function editUser(id, first_name, email, role, permissions) {
            document.getElementById('editUserId').value = id;
            document.getElementById('editUserName').value = first_name;
            document.getElementById('editUserEmail').value = email;
            document.getElementById('editUserRole').value = role;

            // Clear all checkboxes first
            const checkboxes = document.querySelectorAll('input[name="permissions[]"]');
            checkboxes.forEach(checkbox => checkbox.checked = false);

            // Parse and check relevant permissions
            if (permissions && permissions !== 'null') {
                try {
                    const userPermissions = JSON.parse(permissions);
                    userPermissions.forEach(permission => {
                        const checkbox = document.querySelector(`input[value="${permission}"]`);
                        if (checkbox) checkbox.checked = true;
                    });
                } catch (e) {
                    console.error('Error parsing permissions:', e);
                }
            }
        }

        function toggleAllPermissions(checked) {
            document.querySelectorAll('input[name="permissions[]"]').forEach(cb => cb.checked = checked);
        }

        function deleteUser(id, name) {
            if (confirm(`Are you sure you want to delete user "${name}"?`)) {
                // Create form and submit
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = `admin/delete-users${id}`;

                const csrfToken = document.querySelector('meta[name="csrf-token"]');
                if (csrfToken) {
                    const csrfInput = document.createElement('input');
                    csrfInput.type = 'hidden';
                    csrfInput.name = '_token';
                    csrfInput.value = csrfToken.getAttribute('content');
                    form.appendChild(csrfInput);
                }

                const methodInput = document.createElement('input');
                methodInput.type = 'hidden';
                methodInput.name = '_method';
                methodInput.value = 'DELETE';
                form.appendChild(methodInput);

                document.body.appendChild(form);
                form.submit();
            }
        }

        // Search functionality
        document.getElementById('searchUsers').addEventListener('keyup', function() {
            const searchTerm = this.value.toLowerCase();
            const rows = document.querySelectorAll('#sms-datatable tbody tr');

            rows.forEach(row => {
                const name = row.cells[0].textContent.toLowerCase();
                const email = row.cells[0].textContent.toLowerCase();

                if (name.includes(searchTerm) || email.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });

        // Role filter functionality
        document.getElementById('roleFilter').addEventListener('change', function() {
            const selectedRole = this.value.toLowerCase();
            const rows = document.querySelectorAll('#sms-datatable tbody tr');

            rows.forEach(row => {
                const role = row.cells[1].textContent.toLowerCase();

                if (selectedRole === '' || role.includes(selectedRole)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    </script>

    <style>
        .stats-card {
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .avatar-sm {
            width: 2.5rem;
            height: 2.5rem;
        }
        .avatar-title {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            font-weight: 600;
        }
        .text-xs {
            font-size: 0.75rem;
        }
        .card {
            box-shadow: 0 0.15rem 1.75rem 0 rgba(58, 59, 69, 0.15);
        }
        .table th {
            border-top: none;
        }
        .btn-group .btn {
            border-radius: 0.375rem;
            margin-right: 0.25rem;
        }
        .badge {
            font-size: 0.75rem;
        }
    </style>

    <script>
        function viewPermissions(userId, userName) {
            $('#permissionUserName').text(userName);
            $('#permissionList').html('<span class="text-muted">Loading...</span>');

            $.get(`/admin/${userId}/permissions`, function (response) {
                let html = '';

                if (response.permissions.length === 0) {
                    html = '<span class="text-muted">No permissions assigned</span>';
                } else {
                    response.permissions.forEach(permission => {
                        html += `<span class="badge bg-primary">${permission}</span>`;
                    });
                }

                $('#permissionList').html(html);
            });
        }
    </script>

@endsection
