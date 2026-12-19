@extends('dashboard.layout.sms')

@section('content')

    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-2">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">Investment Payout Control Panel</h1>
                                <p class="text-muted">Process manual ROI and maturity payouts directly to user wallets</p>
                            </div>
                        </div>
                    </div>

                    <!-- Alerts -->
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif
                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    <!-- Stats -->
                    <div class="row mb-4">
                        <!-- Today's Payouts -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                        Today's Processed Payouts
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        ₦{{ number_format($stats['total_payout_today'], 2) }}
                                    </div>
                                    <small class="text-muted">Total capital + ROI paid out to users today</small>
                                </div>
                            </div>
                        </div>

                        <!-- Total Payouts (All Time) -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-info">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                        Total Paid Out (Cumulative)
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        ₦{{ number_format($stats['total_payout_all_time'], 2) }}
                                    </div>
                                    <small class="text-muted">All-time processed investment maturity payouts</small>
                                </div>
                            </div>
                        </div>

                        <!-- Due for Payout Count -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                        Investments Due Now
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        {{ $stats['pending_due_count'] }}
                                    </div>
                                    <small class="text-muted">Active investments that have passed maturity date</small>
                                </div>
                            </div>
                        </div>

                        <!-- Total Active Subscriptions -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                        Active Running Subscriptions
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        {{ $stats['active_investments_count'] }}
                                    </div>
                                    <small class="text-muted">Currently active investment subscriptions</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Main Payout Execution Form -->
                    <div class="row">
                        <div class="col-lg-8">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="card-title mb-0"><i class="uil-wallet me-1"></i> Process Investment Payout</h4>
                                </div>
                                <div class="card-body">
                                    <form id="payoutForm" method="POST" action="{{ route('admin.investments.process-payout') }}">
                                        @csrf
                                        <input type="hidden" name="user_id" id="user_id_hidden">

                                        <!-- User Selection -->
                                        <div class="row mb-3">
                                            <div class="col-md-12">
                                                <label for="userSelect" class="form-label fw-bold">Select Account Holder</label>
                                                <select class="form-select select2-customer" id="userSelect" name="user_id" style="width: 100%" required>
                                                    <option value="">Choose user...</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Selected User Info -->
                                        <div class="row mb-3" id="selectedUserInfo" style="display: none;">
                                            <div class="col-12">
                                                <div class="alert alert-info py-2">
                                                    <div class="row text-xs">
                                                        <div class="col-md-4"><strong>Name:</strong> <span id="selectedUserName"></span></div>
                                                        <div class="col-md-4"><strong>Email:</strong> <span id="selectedUserEmail"></span></div>
                                                        <div class="col-md-4"><strong>Phone:</strong> <span id="selectedUserPhone">N/A</span></div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Investment Subscription Selector -->
                                        <div class="row mb-3">
                                            <div class="col-md-12">
                                                <label for="investmentSelect" class="form-label fw-bold">Select Investment to Pay Out <span class="text-danger">*</span></label>
                                                <select class="form-select" id="investmentSelect" name="investment_id" disabled required>
                                                    <option value="">Select User First</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Dynamic Selected Investment Breakdown Card -->
                                        <div class="card bg-light border mb-3" id="investmentBreakdownCard" style="display: none;">
                                            <div class="card-body">
                                                <h6 class="fw-bold text-dark mb-2">Selected Investment Breakdown</h6>
                                                <div class="row text-xs">
                                                    <div class="col-md-3"><strong>Plan:</strong> <p id="breakdownPlan" class="mb-0 text-primary fw-bold">—</p></div>
                                                    <div class="col-md-3"><strong>Capital Invested:</strong> <p id="breakdownCapital" class="mb-0 fw-bold">—</p></div>
                                                    <div class="col-md-3"><strong>ROI Rate:</strong> <p id="breakdownRoi" class="mb-0 text-success fw-bold">—</p></div>
                                                    <div class="col-md-3"><strong>Total Payout:</strong> <p id="breakdownTotalReturn" class="mb-0 text-danger fs-6 fw-bold">—</p></div>
                                                </div>
                                                <div class="row text-xs mt-2 pt-2 border-top">
                                                    <div class="col-md-6"><strong>Maturity Date:</strong> <span id="breakdownMaturity">—</span></div>
                                                    <div class="col-md-6"><strong>Current Status:</strong> <span id="breakdownStatus" class="badge bg-secondary">—</span></div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Admin Notes -->
                                        <div class="mb-3">
                                            <label for="adminNotes" class="form-label fw-bold">Payout Memo / Public Description</label>
                                            <textarea class="form-control" name="description" id="adminNotes" rows="2" placeholder="e.g. Maturity payout for Starter Plan investment"></textarea>
                                        </div>

                                        <!-- Notification Option -->
                                        <div class="row mb-4">
                                            <div class="col-12">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="send_notification" id="sendNotification" value="1" checked>
                                                    <label class="form-check-label text-dark fw-semibold" for="sendNotification">
                                                        Send email and in-app notification to user upon payout
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Action Buttons -->
                                        <div class="row">
                                            <div class="col-12">
                                                <button type="submit" class="btn btn-success btn-lg me-2 fw-bold" onclick="return confirm('Process this payout directly into the user\'s NGN wallet?')">
                                                    <i class="uil-money-withdraw me-1"></i> Process Maturity Payout
                                                </button>
                                                <button type="button" class="btn btn-secondary btn-lg me-2" onclick="clearForm()">
                                                    <i class="uil-refresh"></i> Clear Selection
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- User Wallet Information Sidebar -->
                        <div class="col-lg-4">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="card-title mb-0">Current User Wallet Balance</h4>
                                </div>
                                <div class="card-body">
                                    <div id="walletInfo" style="display: none;">
                                        <div class="mb-3">
                                            <label class="form-label text-xs">Wallet ID</label>
                                            <p class="form-control-plaintext fw-bold" id="walletId">#—</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label text-xs">Current Balance</label>
                                            <p class="form-control-plaintext text-success fs-4 fw-bold" id="currentBalance">₦0.00</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label text-xs">Available Balance</label>
                                            <p class="form-control-plaintext text-primary fw-bold" id="availableBalance">₦0.00</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label text-xs">Status</label>
                                            <p class="form-control-plaintext"><span class="badge bg-secondary" id="walletStatus">N/A</span></p>
                                        </div>
                                    </div>

                                    <div id="noWalletInfo">
                                        <p class="text-muted text-center py-4">Select a user to view wallet details and active investment subscriptions.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <style>
        .stats-card { transition: transform 0.2s; }
        .stats-card:hover { transform: translateY(-2px); }
        .border-left-success { border-left: 4px solid #28a745 !important; }
        .border-left-info { border-left: 4px solid #17a2b8 !important; }
        .border-left-warning { border-left: 4px solid #ffc107 !important; }
        .border-left-danger { border-left: 4px solid #dc3545 !important; }
        .text-xs { font-size: 0.75rem; }
        .text-gray-800 { color: #5a5c69 !important; }
    </style>

    @push('scripts')
        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script>
            $(document).ready(function() {
                const users = @json($stats['users']);
                const userSelect = $('#userSelect');
                const investmentSelect = $('#investmentSelect');

                // 1. Populate Users Dropdown
                users.forEach(user => {
                    const activeCount = user.investments ? user.investments.length : 0;
                    const option = new Option(`${user.first_name || user.name} (${user.email}) - [${activeCount} Active/Due Investment(s)]`, user.id, false, false);
                    userSelect.append(option);
                });

                $('.select2-customer').select2({
                    placeholder: "Choose user...",
                    allowClear: true,
                    theme: 'bootstrap-5'
                });

                // 2. Handle User Selection Change
                userSelect.on('change', function () {
                    const selectedUserId = $(this).val();
                    $('#user_id_hidden').val(selectedUserId);
                    investmentSelect.empty().prop('disabled', true);
                    $('#investmentBreakdownCard').hide();

                    if (selectedUserId) {
                        $('#selectedUserInfo').show();
                        $('#walletInfo').show();
                        $('#noWalletInfo').hide();

                        const selectedUser = users.find(u => u.id == selectedUserId);
                        updateWalletAndUserDisplay(selectedUser);
                        populateInvestmentsDropdown(selectedUser);
                    } else {
                        $('#selectedUserInfo').hide();
                        $('#walletInfo').hide();
                        $('#noWalletInfo').show();
                        investmentSelect.append(new Option('Select User First', ''));
                    }
                });

                // 3. Handle Investment Selection Change
                investmentSelect.on('change', function() {
                    const selectedInvestmentId = $(this).val();
                    const selectedUserId = userSelect.val();
                    const selectedUser = users.find(u => u.id == selectedUserId);

                    if (selectedInvestmentId && selectedUser && selectedUser.investments) {
                        const investment = selectedUser.investments.find(i => i.id == selectedInvestmentId);
                        if (investment) {
                            $('#breakdownPlan').text(investment.plan ? investment.plan.name : 'N/A');
                            $('#breakdownCapital').text('₦' + Number(investment.amount || 0).toLocaleString());
                            $('#breakdownRoi').text(investment.roi_percentage + '%');
                            $('#breakdownTotalReturn').text('₦' + Number(investment.expected_total_return || 0).toLocaleString());
                            $('#breakdownMaturity').text(investment.maturity_date ? new Date(investment.maturity_date).toLocaleString() : 'N/A');
                            $('#breakdownStatus').text((investment.status || 'N/A').toUpperCase());

                            $('#investmentBreakdownCard').show();
                        }
                    } else {
                        $('#investmentBreakdownCard').hide();
                    }
                });

                function updateWalletAndUserDisplay(user) {
                    if (user) {
                        const wallet = user.wallet || {};
                        $('#selectedUserName').text(user.first_name || user.name || 'N/A');
                        $('#selectedUserEmail').text(user.email || 'N/A');
                        $('#selectedUserPhone').text(user.phone || user.phone_number || 'N/A');

                        $('#walletId').text(wallet.id ? '#' + wallet.id : '—');
                        $('#currentBalance').text('₦' + Number(wallet.amount || wallet.balance || 0).toLocaleString());
                        $('#availableBalance').text('₦' + Number((wallet.amount || wallet.balance || 0) - (wallet.locked_amount || 0)).toLocaleString());
                        $('#walletStatus').text(wallet.status || 'Active').attr('class', 'badge bg-success');
                    }
                }

                function populateInvestmentsDropdown(user) {
                    investmentSelect.empty();
                    if (user && user.investments && user.investments.length > 0) {
                        investmentSelect.prop('disabled', false);
                        investmentSelect.append(new Option('-- Select Investment Subscription --', ''));

                        user.investments.forEach(inv => {
                            const planName = inv.plan ? inv.plan.name : 'Plan';
                            const optionText = `${planName} - Capital: ₦${Number(inv.amount).toLocaleString()} | Payout: ₦${Number(inv.expected_total_return).toLocaleString()} [Ref: ${inv.reference}]`;
                            investmentSelect.append(new Option(optionText, inv.id));
                        });
                    } else {
                        investmentSelect.prop('disabled', true);
                        investmentSelect.append(new Option('No Active/Due Investments Found for this User', ''));
                    }
                }
            });

            function clearForm() {
                $('#userSelect').val('').trigger('change');
                $('#adminNotes').val('');
                $('#investmentBreakdownCard').hide();
            }
        </script>
    @endpush
@endsection
