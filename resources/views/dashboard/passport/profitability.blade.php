@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <!-- Header -->
                    <div class="row mb-3 align-items-center">
                        <div class="col-md-6">
                            <h1 class="page-title text-dark">{{ $page_title ?? 'Passport Profitability Analytics' }}</h1>
                        </div>
                    </div>

                    <!-- KPI Metric Summary Cards -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-white p-3">
                                <span class="text-muted fw-bold small">TOTAL REVENUE COLLECTED</span>
                                <h3 class="text-dark fw-bold m-0 mt-1">₦1,500,000</h3>
                                <small class="text-success mt-1"><i class="uil-arrow-up"></i> Gross Customer Billing</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-white p-3">
                                <span class="text-muted fw-bold small">GOVERNMENT PASSPORT FEES</span>
                                <h3 class="text-secondary fw-bold m-0 mt-1">₦775,000</h3>
                                <small class="text-muted mt-1">Direct Statutory Costs</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-white p-3 border-start border-4 border-success">
                                <span class="text-muted fw-bold small">NET AGENCY PROFIT</span>
                                <h3 class="text-success fw-bold m-0 mt-1">₦725,000</h3>
                                <small class="text-success mt-1"><i class="uil-check-circle"></i> Service Markup Earnings</small>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card border-0 shadow-sm bg-white p-3">
                                <span class="text-muted fw-bold small">AVERAGE PROFIT MARGIN</span>
                                <h3 class="text-primary fw-bold m-0 mt-1">48.3%</h3>
                                <small class="text-primary mt-1">Average Revenue Retention</small>
                            </div>
                        </div>
                    </div>

                    <!-- Profitability Datatable -->
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="card-title text-dark m-0"><i class="uil-bill text-primary me-1"></i> Passport Renewal & Application Profit Breakdown</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table id="profitability-datatable" class="table table-hover dt-responsive nowrap w-100">
                                    <thead>
                                    <tr>
                                        <th>Reference / Date</th>
                                        <th>Applicant Name</th>
                                        <th>Passport Service / Tier</th>
                                        <th>Government Cost</th>
                                        <th>Net Agency Profit</th>
                                        <th>Total Billed</th>
                                        <th>Margin Rate</th>
                                    </tr>
                                    </thead>
                                    <tbody></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function () {
            $('#profitability-datatable').DataTable({
                processing: true,
                serverSide: false,
                ajax: "{{ route('admin.passport.profitability.data') }}",
                columns: [
                    { data: 'reference', name: 'reference' },
                    { data: 'user_name', name: 'user_name' },
                    { data: 'tier_name', name: 'tier_name' },
                    { data: 'government_fee', name: 'government_fee' },
                    { data: 'processing_fee', name: 'processing_fee' },
                    { data: 'total_charged', name: 'total_charged' },
                    { data: 'profit_margin', name: 'profit_margin' },
                ],
                pageLength: 25,
                scrollX: true,
            });
        });
    </script>
@endpush
