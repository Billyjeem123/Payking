@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid min-vh-100 d-flex flex-column justify-content-center py-4">

                    <div class="row justify-content-center">
                        <div class="col-md-8 col-lg-5">

                            <!-- Header -->
                            <div class="text-center mb-4">
                                <h1 class="page-title text-dark h2 fw-bold mb-1">Crypto-to-Cash Rate Settings</h1>
                                <p class="text-muted">Configure the global percentage markup applied to all crypto-to-cash conversions.</p>
                            </div>

                            <!-- Flash Message Alerts -->
                            @if(session('success'))
                                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                                    <i class="uil-check-circle me-1"></i> {{ session('success') }}
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            @endif

                            @if(session('error'))
                                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-3" role="alert">
                                    <i class="uil-exclamation-octagon me-1"></i> {{ session('error') }}
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                            @endif

                            <!-- Active Provider Card -->
                            @php
                                $activeCryptoProvider = app(\App\Services\CryptoVendingService::class)->preferredCryptoProvider();
                            @endphp
                            <div class="card border-0 shadow-sm mb-4">
                                <div class="card-body p-4">
                                    <h5 class="card-title text-dark font-weight-bold mb-3 text-center">
                                        <i class="uil-exchange text-primary me-1"></i> Active Crypto-to-Cash Provider
                                    </h5>

                                    <form action="{{ route('crypto.settings.provider.save') }}" method="POST">
                                        @csrf

                                        <div class="mb-3">
                                            <label for="crypto_to_cash_provider" class="form-label fw-bold text-dark">
                                                Crypto-to-Cash Provider
                                            </label>
                                            <select name="crypto_to_cash_provider" id="crypto_to_cash_provider" class="form-select form-select-lg" required>
                                                <option value="sugo_africa" {{ $activeCryptoProvider === 'sugo_africa' ? 'selected' : '' }}>
                                                    Sogo Africa (Default)
                                                </option>
                                                <option value="breet" {{ $activeCryptoProvider === 'breet' ? 'selected' : '' }}>
                                                    Breet
                                                </option>
                                            </select>
                                            <small class="text-muted mt-2 d-block">
                                                Switches the active provider for new crypto-to-cash requests. Incoming webhooks from both providers continue to be processed automatically.
                                            </small>
                                        </div>

                                        <div class="d-grid gap-2 mt-4">
                                            <button type="submit" class="btn btn-primary btn-lg">
                                                <i class="uil-save me-1"></i> Save Provider
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- Percentage Settings Card -->
                            <div class="card border-0 shadow-sm">
                                <div class="card-body p-4">
                                    <h5 class="card-title text-dark font-weight-bold mb-3 text-center">
                                        <i class="uil-percentage text-primary me-1"></i> Conversion Rate Markup
                                    </h5>

                                    <form action="{{ route('crypto.settings.percentage.save') }}" method="POST">
                                        @csrf

                                        <div class="mb-3">
                                            <label for="crypto_to_cash_percentage" class="form-label fw-bold text-dark">
                                                Crypto-to-Cash Markup Percentage (%)
                                            </label>
                                            <div class="input-group input-group-lg">
                                                <input type="number"
                                                       step="0.01"
                                                       min="0"
                                                       max="100"
                                                       name="crypto_to_cash_percentage"
                                                       id="crypto_to_cash_percentage"
                                                       class="form-control"
                                                       value="{{ \App\Models\Settings::get('crypto_to_cash_percentage', '0.00') }}"
                                                       placeholder="e.g. 1.50"
                                                       required>
                                                <span class="input-group-text fw-bold bg-light">%</span>
                                            </div>
                                            <small class="text-muted mt-2 d-block">
                                                This fee percentage is automatically factored into user exchange quotes when converting crypto to NGN.
                                            </small>
                                        </div>

                                        <div class="d-grid gap-2 mt-4">
                                            <button type="submit" class="btn btn-primary btn-lg">
                                                <i class="uil-save me-1"></i> Save Setting
                                            </button>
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
@endsection
