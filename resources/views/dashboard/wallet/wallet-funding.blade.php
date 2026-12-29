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
                                <h1 class="page-title text-dark">Wallet Funding</h1>
                                <p class="text-muted">Fund user wallets instantly and securely</p>
                            </div>
                        </div>

                    </div>

                    <!-- Stats -->
                    <div class="row mb-4">
                        <!-- Today's Internal Deposit -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-success">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-success text-uppercase mb-1">
                                        Today's Internal Deposit
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        ₦{{ number_format($stats['wallet_funding_today'], 2) }}
                                    </div>
                                    <small class="text-muted">Funds added by users today within the platform (via wallet)</small>
                                </div>
                            </div>
                        </div>

                        <!-- Total Internal Deposit -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-info">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-info text-uppercase mb-1">
                                        Total Internal Funding
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        ₦{{ number_format($stats['wallet_funding_total'], 2) }}
                                    </div>
                                    <small class="text-muted">Cumulative deposit made by users using the in-app wallet system</small>
                                </div>
                            </div>
                        </div>

                        <!-- Total External Funding -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-warning">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">
                                        External Funding (All Time)
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        ₦{{ number_format($stats['external_funding_total'], 2) }}
                                    </div>
                                    <small class="text-muted">Funds transferred externally (e.g., direct bank transfers into platform)</small>
                                </div>
                            </div>
                        </div>

                        <!-- Today's External Deposit -->
                        <div class="col-md-3">
                            <div class="card stats-card border-left-danger">
                                <div class="card-body">
                                    <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">
                                        Today's External Funding
                                    </div>
                                    <div class="h5 mb-0 font-weight-bold text-gray-800">
                                        ₦{{ number_format($stats['external_funding_today'], 2) }}
                                    </div>
                                    <small class="text-muted">External payments received into the platform today</small>
                                </div>
                            </div>
                        </div>
                    </div>



                    <!-- Feedback Alerts -->
                    @if (session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if (session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <ul class="mb-0">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    <!-- Main Funding Form -->
                    <div class="row">
                        <div class="col-lg-8">
                            <div class="card">
                                <div class="card-header">
                                    <h4 class="card-title">Fund Wallet</h4>
                                </div>
                                <div class="card-body">
                                    <form id="walletFundingForm" method="POST" action="{{ route('admin.wallet.fund') }}">
                                        @csrf
                                        <!-- User Selection -->
                                        <div class="row mb-3">
                                            <div class="col-md-12">
                                                <label for="userSelect" class="form-label">Select User</label>
                                                <select class="form-select select2-customer" id="userSelect" name="user_id" style="width: 100%" required>
                                                    <option value="">Choose user...</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Selected User Info -->
                                        <div class="row mb-3" id="selectedUserInfo" style="display: none;">
                                            <div class="col-12">
                                                <div class="alert alert-info">
                                                    <h6 class="alert-heading">Selected User</h6>
                                                    <div class="row">
                                                        <div class="col-md-4">
                                                            <strong>Name:</strong> <span id="selectedUserName"></span>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <strong>Email:</strong> <span id="selectedUserEmail"></span>
                                                        </div>
                                                        <div class="col-md-4">
                                                            <strong>Phone:</strong> <span id="selectedUserPhone">N/A</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Funding Details -->
                                        <div class="row mb-3">
                                            <!-- Amount -->
                                            <div class="col-md-4">
                                                <label for="fundingAmount" class="form-label">Funding Amount (₦)</label>
                                                <input type="number" class="form-control" id="fundingAmount" name="amount" value="{{ old('amount') }}" placeholder="0.00" step="0.01" min="1" required>
                                            </div>

                                            <!-- Type: Credit or Debit -->
                                            <div class="col-md-4">
                                                <label for="transactionType" class="form-label">Type</label>
                                                <select class="form-select" id="transactionType" name="transaction_type" required>
                                                    <option value="">Select Type</option>
                                                    <option value="credit" {{ old('transaction_type') === 'credit' ? 'selected' : '' }}>Credit</option>
                                                    <option value="debit" {{ old('transaction_type') === 'debit' ? 'selected' : '' }}>Debit</option>
                                                </select>
                                            </div>

                                            <!-- Funding/Action Type -->
                                            <div class="col-md-4">
                                                <label for="fundingType" class="form-label">Action</label>
                                                <select class="form-select" id="fundingType" name="funding_type" disabled required>
                                                    <option value="">Select Type First</option>
                                                </select>
                                            </div>
                                        </div>

                                        <!-- Admin Notes -->
                                        <div class="mb-3">
                                            <label for="adminNotes" class="form-label">Description</label>
                                            <textarea class="form-control" name="description" id="adminNotes" rows="3" placeholder="Enter funding description...">{{ old('description') }}</textarea>
                                        </div>

                                        <!-- Funding Options -->
                                        <div class="row mb-4">
                                            <div class="col-12">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="send_notification" id="sendNotification" value="1" checked>
                                                    <label class="form-check-label" for="sendNotification">
                                                        Send email notification to user
                                                    </label>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Action Buttons -->
                                        <div class="row">
                                            <div class="col-12">
                                                <button type="submit" class="btn btn-success btn-lg me-2">
                                                    <i class="uil-money-insert"></i> Fund Wallet
                                                </button>
                                                <button type="button" class="btn btn-secondary btn-lg me-2" onclick="clearForm()">
                                                    <i class="uil-refresh"></i> Clear Form
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Wallet Information Sidebar -->
                        <div class="col-lg-4">
                            <div class="card">
                                <div class="card-header">
                                    <h4 class="card-title">Current Wallet Info</h4>
                                </div>
                                <div class="card-body">

                                    <!-- Wallet Data (hidden by default) -->
                                    <div id="walletInfo" style="display: none;">
                                        <div class="mb-3">
                                            <label class="form-label">Wallet ID</label>
                                            <p class="form-control-plaintext" id="walletId">#—</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Current Balance</label>
                                            <p class="form-control-plaintext text-success" id="currentBalance">₦0.00</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Locked Amount</label>
                                            <p class="form-control-plaintext text-warning" id="lockedAmount">₦0.00</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Available Balance</label>
                                            <p class="form-control-plaintext text-primary" id="availableBalance">₦0.00</p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Status</label>
                                            <p class="form-control-plaintext">
                                                <span class="badge bg-secondary" id="walletStatus">N/A</span>
                                            </p>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Last Updated</label>
                                            <p class="form-control-plaintext text-muted" id="lastUpdated">—</p>
                                        </div>
                                    </div>

                                    <!-- Fallback for no selection -->
                                    <div id="noWalletInfo">
                                        <p class="text-muted">Select a user to view wallet information</p>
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
        .stats-card {
            transition: transform 0.2s;
        }
        .stats-card:hover {
            transform: translateY(-2px);
        }
        .border-left-success {
            border-left: 4px solid #28a745 !important;
        }
        .border-left-info {
            border-left: 4px solid #17a2b8 !important;
        }
        .border-left-warning {
            border-left: 4px solid #ffc107 !important;
        }
        .border-left-danger {
            border-left: 4px solid #dc3545 !important;
        }
        .text-xs {
            font-size: 0.75rem;
        }
        .text-gray-800 {
            color: #5a5c69 !important;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            border: 1px solid #dee2e6;
        }
        .card-header {
            background-color: #f8f9fa;
            border-bottom: 1px solid #dee2e6;
        }
    </style>

    @push('scripts')
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
        <script>
            $(document).ready(function() {
                const users = @json($stats['users']);
                const oldUserId = @json(old('user_id'));
                const oldFundingType = @json(old('funding_type'));

                const userSelect = $('#userSelect');
                users.forEach(user => {
                    const fullName = [user.first_name, user.last_name].filter(Boolean).join(' ') || 'User';
                    const isSelected = oldUserId && String(oldUserId) === String(user.id);
                    const option = new Option(`${fullName} - ${user.email}`, user.id, isSelected, isSelected);
                    userSelect.append(option);
                });

                $('.select2-customer').select2({
                    placeholder: "Choose user...",
                    allowClear: true
                });

                function formatNaira(value) {
                    return '₦' + Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                }

                function getStatusBadgeClass(status) {
                    switch ((status || '').toLowerCase()) {
                        case 'active': return 'bg-success';
                        case 'locked': return 'bg-warning';
                        case 'suspended': return 'bg-danger';
                        default: return 'bg-secondary';
                    }
                }

                function updateWalletInfo(userId) {
                    const selectedUser = users.find(u => String(u.id) === String(userId));

                    if (selectedUser) {
                        const wallet = selectedUser.wallet || {};
                        const fullName = [selectedUser.first_name, selectedUser.last_name].filter(Boolean).join(' ') || '—';

                        document.getElementById('selectedUserName').textContent = fullName;
                        document.getElementById('selectedUserEmail').textContent = selectedUser.email || '—';
                        document.getElementById('selectedUserPhone').textContent = selectedUser.phone || 'N/A';

                        document.getElementById('walletId').textContent = wallet.id ? '#' + wallet.id : '—';
                        document.getElementById('currentBalance').textContent = formatNaira(wallet.amount);
                        document.getElementById('lockedAmount').textContent = formatNaira(wallet.locked_amount);

                        const available = Number(wallet.amount || 0) - Number(wallet.locked_amount || 0);
                        document.getElementById('availableBalance').textContent = formatNaira(available);

                        document.getElementById('walletStatus').textContent = wallet.status || 'Not Created';
                        document.getElementById('walletStatus').className = 'badge ' + getStatusBadgeClass(wallet.status);
                        document.getElementById('lastUpdated').textContent = wallet.updated_at
                            ? new Date(wallet.updated_at).toLocaleString()
                            : '—';
                    }
                }

                $('#userSelect').on('change', function () {
                    const selectedValue = $(this).val();

                    if (selectedValue) {
                        $('#selectedUserInfo').show();
                        $('#walletInfo').show();
                        $('#noWalletInfo').hide();
                        updateWalletInfo(selectedValue);
                    } else {
                        $('#selectedUserInfo').hide();
                        $('#walletInfo').hide();
                        $('#noWalletInfo').show();
                    }
                });

                const fundingType = document.getElementById('fundingType');
                const transactionType = document.getElementById('transactionType');

                const creditOptions = [
                    { value: 'top_up', text: 'Top-up' },
                ];

                const debitOptions = [
                    { value: 'admin_reversal', text: 'Remove Transaction (Error Reversal)' },
                ];

                function syncFundingTypeOptions(selectedType, preferredValue) {
                    fundingType.innerHTML = '';

                    if (selectedType === 'credit') {
                        fundingType.disabled = false;
                        creditOptions.forEach(opt => {
                            const isSelected = preferredValue ? preferredValue === opt.value : true;
                            fundingType.appendChild(new Option(opt.text, opt.value, isSelected, isSelected));
                        });
                    } else if (selectedType === 'debit') {
                        fundingType.disabled = false;
                        debitOptions.forEach(opt => {
                            const isSelected = preferredValue ? preferredValue === opt.value : true;
                            fundingType.appendChild(new Option(opt.text, opt.value, isSelected, isSelected));
                        });
                    } else {
                        fundingType.disabled = true;
                        fundingType.appendChild(new Option('Select Type First', ''));
                    }
                }

                transactionType.addEventListener('change', function () {
                    syncFundingTypeOptions(this.value, null);
                });

                if (oldUserId) {
                    $('#userSelect').trigger('change');
                }
                if (transactionType.value) {
                    syncFundingTypeOptions(transactionType.value, oldFundingType);
                }

                window.clearForm = function () {
                    const form = document.getElementById('walletFundingForm');
                    if (form) {
                        form.reset();
                    }
                    $('#userSelect').val(null).trigger('change');
                    transactionType.value = '';
                    syncFundingTypeOptions('', null);
                };
            });
        </script>
    @endpush
@endsection
