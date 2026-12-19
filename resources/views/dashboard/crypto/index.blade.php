@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-4">
                        <div class="col-md-6">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">Crypto Provider Management</h1>
                                <p class="text-muted">Manage transfer fees and live rates for configuration-loaded providers.</p>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-xl-12">
                            <div class="card shadow-sm border-0">
                                <div class="card-body">
                                    <h5 class="header-title mb-4">Crypto Providers & Fee Settings</h5>
                                    <div class="table-responsive">
                                        <table id="crypto-datatable" class="table table-hover table-centered mb-0">
                                            <thead class="table-light">
                                            <tr>
                                                <th class="py-3">Digital Asset</th>
                                                <th class="py-3">Default Network</th>
                                                <th class="py-3">Receiving Wallet</th>
{{--                                                <th class="py-3">Exchange Rate ($1)</th>--}}
                                                <th class="py-3">Buy & Sell Fee</th>
                                                <th class="py-3 text-end">Action</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @foreach(config('crypto.wallets') as $wallet)
                                                @php
                                                    // Map backend database record to the config asset via serviceID
                                                    $dbProvider = $providers->where('service_id', $wallet['serviceID'])->first();
                                                @endphp
                                                <tr>
                                                    <td>
                                                        <div class="d-flex align-items-center">
                                                            <img src="{{ $wallet['img'] }}" class="me-2 rounded-circle border" height="35" width="35" style="object-fit: cover;">
                                                            <div>
                                                                <span class="fw-bold d-block text-dark">{{ $wallet['name'] }}</span>
                                                                <span class="badge badge-soft-primary font-10 text-uppercase">{{ $wallet['serviceID'] }}</span>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="text-muted text-uppercase fw-bold" style="font-size: 11px;">
                                                            {{ is_array($wallet['network']) ? implode(', ', $wallet['network']) : $wallet['network'] }}
                                                        </span>
                                                    </td>
                                                    <td>
                                                        @if($dbProvider && $dbProvider->wallet_address)
                                                            <code class="text-primary font-13">{{ Str::limit($dbProvider->wallet_address, 15) }}</code>
                                                        @else
                                                            <span class="text-danger font-13">Not Configured</span>
                                                        @endif
                                                    </td>
{{--                                                    <td>--}}
{{--                                                        <div class="text-dark fw-bolder">₦{{ number_format($dbProvider->rate ?? 0, 2) }}</div>--}}
{{--                                                        <small class="text-muted">per $1.00 USD</small>--}}
{{--                                                    </td>--}}
                                                    <td>
                                                        <div class="text-dark fw-bolder">
                                                            {{ $dbProvider && $dbProvider->transfer_fee ? number_format($dbProvider->transfer_fee, 2) . '%' : '0.00%' }}
                                                        </div>
                                                        <small class="text-muted">Dynamic Fee</small>
                                                    </td>
                                                    <td class="text-end">
                                                        <button type="button"
                                                                class="btn btn-sm btn-soft-primary edit-provider-btn"
                                                                data-service_id="{{ $wallet['serviceID'] }}"
                                                                data-name="{{ $wallet['name'] }}"
                                                                data-minimum="{{ $dbProvider->minimum_amount ?? '0' }}"
                                                                data-rate="{{ $dbProvider->rate ?? '0' }}" {{-- Safe fallback --}}
                                                                data-wallet="{{ $dbProvider->wallet_address ?? '' }}"
                                                                data-fee="{{ $dbProvider->transfer_fee ?? '0' }}"
                                                                data-withdrawal="{{ $dbProvider->withdrawal_fee ?? '0' }}">
                                                            <i class="uil-edit-alt me-1"></i> Configure
                                                        </button>
                                                    </td>
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="modal fade" id="editProviderModal" tabindex="-1" aria-hidden="true">
                            <div class="modal-dialog modal-xl modal-dialog-centered">
                                <div class="modal-content">

                                    <div class="modal-header">
                                        <h5 class="modal-title">
                                            <i class="uil-setting text-primary me-2"></i>
                                            Configure <span id="modal_provider_name" class="fw-bold"></span>
                                        </h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                    </div>

                                    <form id="editProviderForm" action="{{ route('crypto.providers.update_settings') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="service_id" id="edit_service_id">

                                        <div class="modal-body">
                                            <div class="row g-3">

                                                <!-- Exchange Settings -->
                                                <div class="col-lg-6">
                                                    <div class="border rounded p-3 h-100">
                                                        <h6 class="fw-bold mb-3">
                                                            <i class="uil-exchange text-primary me-1"></i>
                                                            Crypto Exchange Settings
                                                        </h6>

                                                        <div class="row g-3">
                                                            <div class="col-md-6">
                                                                <label class="form-label">Buy / Sell Fee (%)</label>
                                                                <div class="input-group">
                                                                    <input
                                                                        type="number"
                                                                        step="0.01"
                                                                        min="0"
                                                                        name="transfer_fee"
                                                                        id="edit_fee"
                                                                        class="form-control"
                                                                        placeholder="e.g. 1.50"
                                                                        required>
                                                                    <span class="input-group-text">%</span>
                                                                </div>
                                                            </div>

                                                            <div class="col-md-6">
                                                                <label class="form-label">Minimum Trade Amount</label>
                                                                <input
                                                                    type="number"
                                                                    step="0.00000001"
                                                                    name="minimum_amount"
                                                                    id="edit_minimum"
                                                                    class="form-control"
                                                                    placeholder="e.g. 0.001">
                                                            </div>

                                                            <div class="col-12">
                                                                <small class="text-muted d-block">
                                                                    Determines the platform's profit margin for all crypto exchange transactions.
                                                                </small>
                                                                <ul class="text-muted small mb-0 ps-3 mt-2">
                                                                    <li><strong>Crypto Buy (NGN → Crypto):</strong> the customer pays a fixed total amount; this percentage is retained by the platform, and the remaining balance is used to purchase cryptocurrency.</li>
                                                                    <li><strong>Crypto Sell (Crypto → NGN):</strong> after the cryptocurrency is sold at the live market rate, this percentage is deducted from the fiat proceeds before paying the customer.</li>
                                                                </ul>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Wallet + Withdrawal Settings -->
                                                <div class="col-lg-6">
                                                    <div class="d-flex flex-column gap-3 h-100">

                                                        <!-- Wallet Settings -->
                                                        <div class="border rounded p-3">
                                                            <h6 class="fw-bold mb-3">
                                                                <i class="uil-wallet text-success me-1"></i>
                                                                Wallet Settings
                                                            </h6>

                                                            <label class="form-label">Receiving Wallet Address</label>
                                                            <input
                                                                type="text"
                                                                name="wallet_address"
                                                                id="edit_wallet"
                                                                class="form-control"
                                                                placeholder="Wallet Address"
                                                                required>
                                                            <small class="text-muted">
                                                                Platform treasury wallet used for settling Crypto Sell orders on Quidax.
                                                            </small>
                                                        </div>

                                                        <!-- Withdrawal Settings -->
                                                        <div class="border rounded p-3">
                                                            <h6 class="fw-bold mb-3">
                                                                <i class="uil-arrow-up-right text-warning me-1"></i>
                                                                Withdrawal Settings
                                                            </h6>

                                                            <label class="form-label">Withdrawal Fee (%)</label>
                                                            <div class="input-group">
                                                                <input
                                                                    type="number"
                                                                    step="0.01"
                                                                    min="0"
                                                                    name="withdrawal_fee"
                                                                    id="edit_withdrawal_fee"
                                                                    class="form-control"
                                                                    placeholder="e.g. 0.50"
                                                                    required>
                                                                <span class="input-group-text">%</span>
                                                            </div>
                                                            <small class="text-muted">
                                                                Applied whenever a customer withdraws crypto to an external wallet.
                                                                The fee is added to the withdrawal amount before processing.
                                                            </small>
                                                        </div>

                                                    </div>
                                                </div>

                                            </div>
                                        </div>

                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                            <button type="submit" class="btn btn-primary">Save Settings</button>
                                        </div>
                                    </form>

                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <style>
        .card { border: none; box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075); }
        .form-label { font-weight: 600; font-size: 0.85rem; color: #343a40; }
        .table-centered td { vertical-align: middle !important; }
        .page-title { font-weight: 700; }
    </style>

    @push('scripts')
        <script>
            $(document).ready(function() {
                $('.edit-provider-btn').on('click', function() {
                    const serviceId = $(this).data('service_id');
                    const name = $(this).data('name');
                    const wallet = $(this).data('wallet');
                    const minimum = $(this).data('minimum');
                    const fee = $(this).data('fee');
                    const withdrawalFee = $(this).data('withdrawal');

                    $('#modal_provider_name').text(name);
                    $('#edit_service_id').val(serviceId);
                    $('#edit_wallet').val(wallet);
                    $('#edit_minimum').val(minimum);
                    $('#edit_fee').val(fee);
                    $('#edit_withdrawal_fee').val(withdrawalFee);

                    $('#editProviderModal').modal('show');
                });
            });
        </script>
    @endpush
@endsection
