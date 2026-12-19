@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-4 mt-2">
                        <div class="col-md-12 d-flex justify-content-between align-items-center">
                            <div>
                                <h2 class="page-title text-dark">Manage Investment Plans</h2>
                                <p class="text-muted mb-0">Configure investment packages, ROI rates, and limits for users</p>
                            </div>
                            <div>
                                <a href="{{ route('admin.investment-plans.create') }}" class="btn btn-primary">
                                    <i class="uil-plus me-1"></i> Create New Plan
                                </a>
                            </div>
                        </div>
                    </div>

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    <div class="row">
                        <div class="col-12">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="card-title text-dark mb-0">Active & Configured Packages</h4>
                                </div>
                                <div class="card-body p-0">
                                    <table class="table table-striped table-hover mb-0 align-middle">
                                        <thead class="table-light">
                                        <tr>
                                            <th>#</th>
                                            <th>Plan Name</th>
                                            <th>ROI Percentage</th>
                                            <th>Min Amount</th>
                                            <th>Max Amount</th>
                                            <th>Duration</th>
                                            <th>Status</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @forelse($plans as $index => $plan)
                                            <tr>
                                                <td>{{ $index + 1 }}</td>
                                                <td>
                                                    <strong>{{ $plan->name }}</strong>
                                                    @if($plan->description)
                                                        <br><small class="text-muted">{{ Str::limit($plan->description, 40) }}</small>
                                                    @endif
                                                </td>
                                                <td><span class="badge bg-success font-14">{{ $plan->roi_percentage }}% ROI</span></td>
                                                <td>₦{{ number_format($plan->min_amount, 2) }}</td>
                                                <td>₦{{ number_format($plan->max_amount, 2) }}</td>
                                                <td>{{ $plan->min_duration_days }} – {{ $plan->max_duration_days }} Days</td>
                                                <td>
                                                    @if($plan->status === 'active')
                                                        <span class="badge bg-success">Active</span>
                                                    @else
                                                        <span class="badge bg-secondary">Inactive</span>
                                                    @endif
                                                </td>
                                                <td class="text-end">
                                                    <a href="{{ route('admin.investment-plans.edit', $plan->id) }}" class="btn btn-sm btn-outline-primary me-1">
                                                        Edit
                                                    </a>
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="8" class="text-center text-muted py-4">
                                                    No investment plans created yet. Click "Create New Plan" to get started.
                                                </td>
                                            </tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
@endsection
