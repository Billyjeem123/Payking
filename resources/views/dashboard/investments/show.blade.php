@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3 mt-2">
                        <div class="col-md-12 d-flex justify-content-between align-items-center">
                            <div>
                                <a href="{{ route('all.investments') }}" class="btn btn-secondary btn-sm mb-2">&larr; Back to Investments</a>
                                <h2 class="page-title text-dark">Investment Ref: {{ $investment->reference }}</h2>
                            </div>
                            <div>
                                @if($investment->status === 'pending')
                                    <span class="badge bg-warning text-dark font-16 p-2">Awaiting Approval</span>
                                @elseif($investment->status === 'active')
                                    <span class="badge bg-info font-16 p-2">Active / Running</span>
                                @elseif($investment->status === 'due')
                                    <span class="badge bg-danger font-16 p-2">Due for Payout</span>
                                @elseif($investment->status === 'matured')
                                    <span class="badge bg-success font-16 p-2">Matured & Paid Out</span>
                                @elseif($investment->status === 'cancelled')
                                    <span class="badge bg-secondary font-16 p-2">Cancelled / Rejected</span>
                                @endif
                            </div>
                        </div>
                    </div>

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

                    <div class="row">
                        <!-- Left Column: Specs & Financial Summary -->
                        <div class="col-md-8">
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-light">
                                    <h5 class="card-title text-dark mb-0">Investment Specifications</h5>
                                </div>
                                <div class="card-body p-0">
                                    <table class="table table-bordered mb-0 align-middle">
                                        <tbody>
                                        <tr>
                                            <th width="35%" class="bg-light">Account Holder</th>
                                            <td>
                                                <strong>{{ $investment->user->name ?? 'N/A' }}</strong><br>
                                                <small class="text-muted">{{ $investment->user->email ?? 'N/A' }}</small>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Investment Plan</th>
                                            <td><span class="badge bg-dark">{{ $investment->plan->name ?? 'N/A' }}</span></td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Capital Invested</th>
                                            <td class="fs-5 fw-bold text-dark">₦{{ number_format($investment->amount, 2) }}</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Snapshot ROI Rate</th>
                                            <td><span class="badge bg-success font-14">{{ $investment->roi_percentage }}% ROI</span></td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Expected Yield Gain</th>
                                            <td class="text-success fw-bold">₦{{ number_format($investment->expected_roi_amount, 2) }}</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Total Return (Capital + ROI)</th>
                                            <td class="fs-5 fw-bold text-primary">₦{{ number_format($investment->expected_total_return, 2) }}</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Duration</th>
                                            <td>{{ $investment->duration_days }} Days</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Submitted Date</th>
                                            <td>{{ $investment->subscribed_at ? $investment->subscribed_at->format('Y-m-d H:i:s') : 'N/A' }}</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Start Date</th>
                                            <td>{{ $investment->start_date ? $investment->start_date->format('Y-m-d H:i:s') : 'Pending Activation' }}</td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Maturity Date</th>
                                            <td>
                                                @if($investment->maturity_date)
                                                    {{ $investment->maturity_date->format('Y-m-d H:i:s') }}
                                                    @if($investment->status === 'due')
                                                        <span class="badge bg-danger ms-1">Maturity Reached</span>
                                                    @endif
                                                @else
                                                    Pending Activation
                                                @endif
                                            </td>
                                        </tr>
                                        <tr>
                                            <th class="bg-light">Completed At</th>
                                            <td>{{ $investment->completed_at ? $investment->completed_at->format('Y-m-d H:i:s') : 'N/A' }}</td>
                                        </tr>
                                        @if($investment->admin_notes)
                                            <tr>
                                                <th class="bg-light">Admin Audit Notes</th>
                                                <td class="text-muted"><em>{{ $investment->admin_notes }}</em></td>
                                            </tr>
                                        @endif
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Manual Control Panel -->
                        <div class="col-md-4">
                            <div class="card shadow-sm border-left-primary mb-4">
                                <div class="card-header bg-light">
                                    <h5 class="card-title text-dark mb-0"><i class="uil-sliders-v me-1"></i> Manual Control Actions</h5>
                                </div>
                                <div class="card-body">

                                    @if($investment->status === 'pending')
                                        <div class="alert alert-warning text-xs mb-3">
                                            <i class="uil-info-circle"></i> Review the user and transaction before activating or rejecting.
                                        </div>

                                        <!-- Approve Action -->
                                        <form action="{{ route('admin.investments.approve', $investment->id) }}" method="POST" class="mb-3">
                                            @csrf
                                            <div class="mb-2">
                                                <label class="form-label text-xs fw-bold">Approval Memo / Note</label>
                                                <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Optional approval memo..."></textarea>
                                            </div>
                                            <button type="submit" class="btn btn-success w-100 fw-bold" onclick="return confirm('Approve and activate this investment timer?')">
                                                <i class="uil-check-circle me-1"></i> Approve & Activate
                                            </button>
                                        </form>

                                        <hr class="my-3">

                                        <!-- Reject Action -->
                                        <form action="{{ route('admin.investments.reject', $investment->id) }}" method="POST">
                                            @csrf
                                            <div class="mb-2">
                                                <label class="form-label text-xs fw-bold">Rejection Reason <span class="text-danger">*</span></label>
                                                <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Provide reason for rejection..." required></textarea>
                                            </div>
                                            <button type="submit" class="btn btn-danger w-100 fw-bold" onclick="return confirm('Reject investment and refund capital back to user balance?')">
                                                <i class="uil-times-circle me-1"></i> Reject & Refund Capital
                                            </button>
                                        </form>

                                    @elseif(in_array($investment->status, ['active', 'due']))
                                        <div class="alert alert-info text-xs mb-3">
                                            <i class="uil-info-circle"></i> Executing payout will credit <strong>₦{{ number_format($investment->expected_total_return, 2) }}</strong> directly to the user's NGN wallet.
                                        </div>

                                        <!-- Process Payout Action -->
                                        <form action="{{ route('admin.investments.payout', $investment->id) }}" method="POST">
                                            @csrf
                                            <div class="mb-3">
                                                <label class="form-label text-xs fw-bold">Payout Audit Memo</label>
                                                <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Optional payout reference note..."></textarea>
                                            </div>
                                            <button type="submit" class="btn btn-primary w-100 fw-bold p-2" onclick="return confirm('Process maturity payout (Capital + ROI) directly to user wallet balance?')">
                                                <i class="uil-wallet me-1"></i> Process Maturity Payout
                                            </button>
                                        </form>

                                    @else
                                        <div class="alert alert-secondary mb-0">
                                            <i class="uil-lock-alt me-1"></i> No further manual actions available for status: <strong>{{ strtoupper($investment->status) }}</strong>.
                                        </div>
                                    @endif

                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
@endsection
