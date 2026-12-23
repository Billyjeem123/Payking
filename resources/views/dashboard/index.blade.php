@extends('dashboard.layout.main')

@section('content')
    <div id="noticeModal" class="modal fade" tabindex="-1" role="dialog" aria-labelledby="noticeModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg rounded-4">
                <div class="modal-body text-center p-4">
                    <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 text-success mb-3" style="width: 72px; height: 72px;">
                        <i class="uil-info-circle" style="font-size: 38px;"></i>
                    </div>
                    <h4 class="text-dark fw-bold mb-2">System Notice</h4>
                    <p class="text-muted mb-4">
                        Welcome to the PayKing fintech command center. Monitor liquidity, track payment rail performance, and manage user operations in real time.
                    </p>
                    <button type="button" class="btn btn-primary px-4 rounded-3" data-bs-dismiss="modal">Got it</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Begin page -->
    <div class="wrapper">
        <div class="content-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Page Header -->
                    <div class="row align-items-center mb-4">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark fw-bold mb-1">PayKing Admin Command Center</h1>
                                <p class="text-muted mb-0 small">Real-time platform liquidity, user growth &amp; settlement operations</p>
                            </div>
                        </div>
                        <div class="col-md-6 text-md-end mt-2 mt-md-0">
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-2 me-2">
                                <span class="live-dot me-1"></span> Live Telemetry
                            </span>
                            <span class="badge bg-light text-dark border px-3 py-2">
                                <i class="uil-clock me-1 text-muted"></i> Updated {{ now()->format('M d, Y H:i') }}
                            </span>
                        </div>
                    </div>

                    <!-- Primary Liquidity & Treasury Hero Row -->
                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <div class="d-flex align-items-center justify-content-between">
                                <h5 class="text-uppercase text-muted fw-bold small letter-spacing-1 mb-0">
                                    <i class="uil-wallet me-1 text-primary"></i> Treasury &amp; Liquidity Summary
                                </h5>
                            </div>
                        </div>

                        <!-- User Wallet Liability -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card hero-balance-card border-0 shadow-sm h-100 text-white">
                                <div class="card-body p-4 d-flex flex-column justify-content-between">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold opacity-75 d-block mb-1">User Wallet Liability</span>
                                            <h3 class="fw-bold mb-0 text-white font-monospace">₦{{ number_format((float) $totalWalletLiability, 2) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-white bg-opacity-15 text-white">
                                            <i class="uil-university"></i>
                                        </div>
                                    </div>
                                    <div class="pt-2 border-top border-white border-opacity-15 small">
                                        <div class="d-flex justify-content-between opacity-75">
                                            <span>Available:</span>
                                            <span class="font-monospace fw-semibold">₦{{ number_format((float) $availableWalletLiability, 2) }}</span>
                                        </div>
                                        <div class="d-flex justify-content-between opacity-75">
                                            <span>Locked:</span>
                                            <span class="font-monospace fw-semibold">₦{{ number_format((float) $lockedWalletLiability, 2) }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Net Cash Flow -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4 d-flex flex-column justify-content-between">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Net Cash Flow</span>
                                            <h3 class="fw-bold mb-0 text-dark font-monospace">₦{{ number_format((float) $netBalance, 2) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-primary bg-opacity-10 text-primary">
                                            <i class="uil-balance-scale"></i>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between pt-2 border-top">
                                        <span class="text-muted small">Inflow − Outflow (NGN)</span>
                                        <span class="badge bg-primary bg-opacity-10 text-primary">NGN</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Total Cash Inflow -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4 d-flex flex-column justify-content-between">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Total Cash Inflow</span>
                                            <h3 class="fw-bold mb-0 text-dark font-monospace">₦{{ number_format((float) $cashInFlow, 2) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-success bg-opacity-10 text-success">
                                            <i class="uil-arrow-down-left"></i>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between pt-2 border-top">
                                        <span class="text-muted small">Settled NGN wallet credits</span>
                                        <span class="badge bg-success bg-opacity-10 text-success">Credit</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Total Cash Outflow -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4 d-flex flex-column justify-content-between">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Total Cash Outflow</span>
                                            <h3 class="fw-bold mb-0 text-dark font-monospace">₦{{ number_format((float) $totalDebit, 2) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-danger bg-opacity-10 text-danger">
                                            <i class="uil-arrow-up-right"></i>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center justify-content-between pt-2 border-top">
                                        <span class="text-muted small">Transfers, bills &amp; fees</span>
                                        <span class="badge bg-danger bg-opacity-10 text-danger">Debit</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Referral Rewards Paid -->
                        <div class="col-12">
                            <div class="card fintech-card border-0 shadow-sm">
                                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="uil-award text-warning fs-4"></i>
                                        <span class="text-uppercase small fw-semibold text-muted">Referral Rewards Paid</span>
                                    </div>
                                    <span class="fw-bold text-dark font-monospace fs-5">₦{{ number_format((float) $referralSpent, 2) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Product Verticals & Settled Volume Breakdown -->
                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <h5 class="text-uppercase text-muted fw-bold small letter-spacing-1 mb-0">
                                <i class="uil-layers me-1 text-primary"></i> Product Verticals &amp; Settled Volume (NGN)
                            </h5>
                        </div>
                        @foreach($productVerticals as $vertical)
                            <div class="col-xl-3 col-md-4 col-sm-6">
                                <div class="card fintech-card border-0 shadow-sm h-100">
                                    <div class="card-body p-3 d-flex flex-column justify-content-between">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <span class="text-uppercase small fw-semibold text-muted d-block mb-1">{{ $vertical['label'] }}</span>
                                                <h4 class="fw-bold mb-0 text-dark font-monospace">₦{{ number_format((float) $vertical['volume'], 2) }}</h4>
                                            </div>
                                            <div class="kpi-icon-box bg-{{ $vertical['color'] }} bg-opacity-10 text-{{ $vertical['color'] }}">
                                                <i class="{{ $vertical['icon'] }}"></i>
                                            </div>
                                        </div>
                                        <div class="d-flex align-items-center justify-content-between pt-2 border-top small text-muted">
                                            <span>{{ number_format($vertical['total_count']) }} total</span>
                                            <span class="badge bg-{{ $vertical['color'] }} bg-opacity-10 text-{{ $vertical['color'] }}">{{ number_format($vertical['today_count']) }} today</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <!-- User Acquisition & Growth -->
                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <h5 class="text-uppercase text-muted fw-bold small letter-spacing-1 mb-0">
                                <i class="uil-users-alt me-1 text-primary"></i> Customer Growth
                            </h5>
                        </div>

                        <div class="col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Total Registered Users</span>
                                            <h2 class="fw-bold mb-1 text-dark font-monospace">{{ number_format($totalUsers) }}</h2>
                                            <span class="text-muted small">Verified &amp; onboarded platform accounts</span>
                                        </div>
                                        <div class="kpi-icon-box-lg bg-primary bg-opacity-10 text-primary">
                                            <i class="uil-users-alt"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4">
                                    <div class="d-flex align-items-center justify-content-between">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">New Signups Today</span>
                                            <div class="d-flex align-items-baseline gap-2">
                                                <h2 class="fw-bold mb-1 text-dark font-monospace">{{ number_format($usersRegisteredToday) }}</h2>
                                                @if($usersRegisteredToday > 0)
                                                    <span class="badge bg-success bg-opacity-10 text-success">+{{ $usersRegisteredToday }} today</span>
                                                @endif
                                            </div>
                                            <span class="text-muted small">Accounts created in the last 24 hours</span>
                                        </div>
                                        <div class="kpi-icon-box-lg bg-info bg-opacity-10 text-info">
                                            <i class="uil-user-plus"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Daily Payment Rails & Settlement Telemetry -->
                    @php
                        $totalTransfersToday = ($successfulTransfers ?? 0) + ($failedTransfers ?? 0);
                        $transferSuccessRate = $totalTransfersToday > 0
                            ? round(($successfulTransfers / $totalTransfersToday) * 100, 1)
                            : 100;
                    @endphp

                    <div class="row g-3 mb-4">
                        <div class="col-12">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                <h5 class="text-uppercase text-muted fw-bold small letter-spacing-1 mb-0">
                                    <i class="uil-exchange-alt me-1 text-primary"></i> Payment Rails &amp; Settlement Activity (Today)
                                </h5>
                                <span class="badge bg-{{ $transferSuccessRate >= 95 ? 'success' : ($transferSuccessRate >= 80 ? 'warning' : 'danger') }} bg-opacity-10 text-{{ $transferSuccessRate >= 95 ? 'success' : ($transferSuccessRate >= 80 ? 'warning' : 'danger') }} px-3 py-1">
                                    Transfer Success Rate: {{ $transferSuccessRate }}%
                                </span>
                            </div>
                        </div>

                        <!-- Successful Bank Transfers -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Successful Transfers</span>
                                            <h3 class="fw-bold mb-0 text-dark font-monospace">{{ number_format($successfulTransfers) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-success bg-opacity-10 text-success">
                                            <i class="uil-check-circle"></i>
                                        </div>
                                    </div>
                                    <div class="progress mb-2" style="height: 5px;">
                                        <div class="progress-bar bg-success" role="progressbar" style="width: {{ $transferSuccessRate }}%"></div>
                                    </div>
                                    <p class="text-muted small mb-0">Completed NIP outbound payouts</p>
                                </div>
                            </div>
                        </div>

                        <!-- Failed Bank Transfers -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Failed Transfers</span>
                                            <h3 class="fw-bold mb-0 text-dark font-monospace">{{ number_format($failedTransfers) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-danger bg-opacity-10 text-danger">
                                            <i class="uil-times-circle"></i>
                                        </div>
                                    </div>
                                    <p class="text-muted small mb-0 pt-2 border-top">Declined or timed-out bank payouts</p>
                                </div>
                            </div>
                        </div>

                        <!-- Transfer Refunds -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Auto Reversals / Refunds</span>
                                            <h3 class="fw-bold mb-0 text-dark font-monospace">{{ number_format($failedTransferRefunds) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-warning bg-opacity-10 text-warning">
                                            <i class="uil-history-alt"></i>
                                        </div>
                                    </div>
                                    <p class="text-muted small mb-0 pt-2 border-top">Credited back for failed transfers</p>
                                </div>
                            </div>
                        </div>

                        <!-- Successful Bill Transactions -->
                        <div class="col-xl-3 col-md-6">
                            <div class="card fintech-card border-0 shadow-sm h-100">
                                <div class="card-body p-4">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div>
                                            <span class="text-uppercase small fw-semibold text-muted d-block mb-1">Bill Payments</span>
                                            <h3 class="fw-bold mb-0 text-dark font-monospace">{{ number_format($todaySuccessfulBillTransaction) }}</h3>
                                        </div>
                                        <div class="kpi-icon-box bg-primary bg-opacity-10 text-primary">
                                            <i class="uil-receipt"></i>
                                        </div>
                                    </div>
                                    <p class="text-muted small mb-0 pt-2 border-top">Airtime, data, power &amp; cable settled</p>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
                <!-- container -->
            </div>
            <!-- content -->
        </div>
    </div>
    <!-- END wrapper -->

    <style>
        .letter-spacing-1 {
            letter-spacing: 0.06em;
        }
        .fintech-card {
            border-radius: 14px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .fintech-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(15, 23, 42, 0.08) !important;
        }
        .hero-balance-card {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 60%, #0f4c81 100%);
        }
        .kpi-icon-box {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
        }
        .kpi-icon-box-lg {
            width: 54px;
            height: 54px;
            border-radius: 14px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 26px;
            flex-shrink: 0;
        }
        .live-dot {
            display: inline-block;
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background-color: #10b981;
            box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.25);
        }
    </style>
@endsection

@push('scripts')
    <script>
        // Auto-refresh dashboard every 5 minutes
        setInterval(function() {
            location.reload();
        }, 300000);
    </script>
@endpush
