@extends('admin.layouts.master')

@section('title', 'Buy GiftCard Analytics')

@section('content')
    <div class="container-fluid pt-3">
        <div class="row">
            <div class="col-12">
                <div class="page-title-box">
                    <h4 class="page-title">Buy GiftCard Analytics & Profit Overview</h4>
                </div>
            </div>
        </div>

        <!-- KPIs -->
        <div class="row">
            <div class="col-md-3">
                <div class="card widget-flat text-bg-success">
                    <div class="card-body">
                        <h5 class="fw-normal mt-0">Total Net Profit</h5>
                        <h3 class="mt-2 mb-1">₦{{ number_format($totalProfit, 2) }}</h3>
                        <p class="mb-0 text-white-50"><small>All-time earned markup</small></p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card widget-flat text-bg-primary">
                    <div class="card-body">
                        <h5 class="fw-normal mt-0">This Month's Profit</h5>
                        <h3 class="mt-2 mb-1">₦{{ number_format($monthlyProfit, 2) }}</h3>
                        <p class="mb-0 text-white-50"><small>Current calendar month</small></p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card widget-flat text-bg-info">
                    <div class="card-body">
                        <h5 class="fw-normal mt-0">Gross Sales Volume</h5>
                        <h3 class="mt-2 mb-1">₦{{ number_format($totalSalesVolumeNgn, 2) }}</h3>
                        <p class="mb-0 text-white-50"><small>Total user charged volume</small></p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card widget-flat text-bg-dark">
                    <div class="card-body">
                        <h5 class="fw-normal mt-0">Cards Sold</h5>
                        <h3 class="mt-2 mb-1">{{ number_format($totalCardsSold) }}</h3>
                        <p class="mb-0 text-white-50"><small>Successfully delivered cards</small></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Monthly Profit Table & Recent Records -->
        <div class="row mt-3">
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-body">
                        <h4 class="header-title mb-3">Profit Trend (Last 6 Months)</h4>
                        <div class="table-responsive">
                            <table class="table table-hover table-centered mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th>Month</th>
                                    <th>Gross Volume</th>
                                    <th>Profit Earned</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($monthlyTrends as $trend)
                                    <tr>
                                        <td><strong>{{ \Carbon\Carbon::parse($trend->month . '-01')->format('F Y') }}</strong></td>
                                        <td>₦{{ number_format($trend->total_revenue, 2) }}</td>
                                        <td class="text-success fw-bold">₦{{ number_format($trend->total_profit, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="text-center">No data recorded yet.</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4 class="header-title">Recent Purchases</h4>
                            <a href="{{ route('admin.buy-gift-cards.records') }}" class="btn btn-sm btn-outline-primary">View All Records</a>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th>User</th>
                                    <th>Product</th>
                                    <th>Profit</th>
                                    <th>Status</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($recentPurchases as $p)
                                    <tr>
                                        <td>{{ $p->user->first_name ?? 'User' }} {{ $p->user->last_name ?? '' }}</td>
                                        <td>{{ $p->product_name }} (${{ $p->face_value }})</td>
                                        <td class="text-success fw-bold">₦{{ number_format($p->profit_ngn, 2) }}</td>
                                        <td>
                                            <span class="badge bg-{{ $p->status === 'completed' ? 'success' : ($p->status === 'refunded' ? 'danger' : 'warning') }}">
                                                {{ strtoupper($p->status) }}
                                            </span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center">No transactions yet.</td>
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
@endsection
