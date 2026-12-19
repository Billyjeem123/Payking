@extends('admin.layouts.master')

@section('title', 'Buy GiftCard Purchase Records')

@push('styles')
    <!-- DataTables CSS -->
    <link href="{{ asset('assets/css/vendor/dataTables.bootstrap5.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/vendor/responsive.bootstrap5.css') }}" rel="stylesheet" type="text/css" />
    <link href="{{ asset('assets/css/vendor/buttons.bootstrap5.css') }}" rel="stylesheet" type="text/css" />
@endpush

@section('content')
    <div class="container-fluid pt-3">
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h4 class="page-title">Buy GiftCard Purchase Records</h4>
                            <a href="{{ route('admin.buy-gift-cards.index') }}" class="btn btn-outline-primary btn-sm">
                                <i class="uil-chart-line"></i> View Overview & Analytics
                            </a>
                        </div>

                        <!-- DataTable HTML Container -->
                        <div class="table-responsive">
                            {!! $dataTable->table(['class' => 'table table-striped table-bordered dt-responsive nowrap w-100']) !!}
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <!-- DataTables & Yajra JS -->
    <script src="{{ asset('assets/js/vendor/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('assets/js/vendor/dataTables.bootstrap5.js') }}"></script>
    <script src="{{ asset('assets/js/vendor/dataTables.responsive.min.js') }}"></script>
    <script src="{{ asset('assets/js/vendor/dataTables.buttons.min.js') }}"></script>
    <script src="{{ asset('assets/js/vendor/buttons.bootstrap5.min.js') }}"></script>

    <!-- Render Yajra DataTable Script -->
    {!! $dataTable->scripts() !!}
@endpush
