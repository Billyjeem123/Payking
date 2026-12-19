@extends('dashboard.layout.sms')

@section('content')

    <div class="wrapper">

        <div class="content-page">
            <div class="content">

                <!-- Start Content-->
                <div class="container-fluid">

                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box">
                                <h1 class="page-title text-dark">Manage Default Providers</h1>
                            </div>
                        </div>
                    </div>

                    <div class="row">

                        <!-- 1. Payment Gateway Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Payment Gateway</h4>
                                    @php $activePaymentProvider = \App\Models\Settings::get('preferred_provider', 'paystack'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activePaymentProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="preferred_provider" class="form-label">Default Payment Provider</label>
                                            <select name="preferred_provider" class="form-control">
                                                <option value="paystack" {{ \App\Models\Settings::get('preferred_provider') === 'paystack' ? 'selected' : '' }}>Paystack</option>
                                                <option value="nomba" {{ \App\Models\Settings::get('preferred_provider') === 'nomba' ? 'selected' : '' }}>Nomba</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Payment Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Bill Payment Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Bill Payment</h4>
                                    @php $activeBillProvider = \App\Models\Settings::get('bill_provider', 'vtpass'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activeBillProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="bill_provider" class="form-label">Default Bill Provider</label>
                                            <select name="bill_provider" class="form-control">
                                                <option value="vtpass" {{ \App\Models\Settings::get('bill_provider', 'vtpass') === 'vtpass' ? 'selected' : '' }}>VTPass</option>
                                                <option value="sugo_africa" {{ \App\Models\Settings::get('bill_provider') === 'sugo_africa' ? 'selected' : '' }}>Sogo Africa</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Bill Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Crypto Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Crypto Services</h4>
                                    @php $activeCryptoProvider = \App\Models\Settings::get('crypto_provider', 'quidax'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activeCryptoProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="crypto_provider" class="form-label">Default Crypto Provider</label>
                                            <select name="crypto_provider" class="form-control">
                                                <option value="quidax" {{ \App\Models\Settings::get('crypto_provider', 'quidax') === 'quidax' ? 'selected' : '' }}>Quidax</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Crypto Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- 4. Giftcard Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Buy Gift Card Services</h4>
                                    @php $activeBuyGiftcardProvider = \App\Models\Settings::get('buy_giftcard_provider', 'reloadly'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activeBuyGiftcardProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="buy_giftcard_provider" class="form-label">Default Giftcard Provider</label>
                                            <select name="buy_giftcard_provider" class="form-control">
                                                <option value="reloadly" {{ \App\Models\Settings::get('buy_giftcard_provider') === 'reloadly' ? 'selected' : '' }}>Reloadly</option>
                                                <option value="sugo_africa" {{ \App\Models\Settings::get('buy_giftcard_provider') === 'sugo_africa' ? 'selected' : '' }}>Sugo Africa</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Giftcard Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>



                        <!-- International Airtime Services -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">International Airtime Services</h4>
                                    @php $activeAirtimeProvider = \App\Models\Settings::get('international_airtime_provider', 'reloadly'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activeAirtimeProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="international_airtime_provider" class="form-label">Default International Airtime Provider</label>
                                            <select name="international_airtime_provider" class="form-control">
                                                <option value="reloadly" {{ \App\Models\Settings::get('international_airtime_provider', 'reloadly') === 'reloadly' ? 'selected' : '' }}>Reloadly</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save International Airtime Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- 5. Betting Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Betting Wallet</h4>
                                    @php $activeBettingProvider = \App\Models\Settings::get('betting_provider', 'ncwallet'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activeBettingProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="betting_provider" class="form-label">Default Betting Provider</label>
                                            <select name="betting_provider" class="form-control">
                                                <option value="sugo_africa" {{ \App\Models\Settings::get('betting_provider') === 'sugo_africa' ? 'selected' : '' }}>Sugo Africa</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Betting Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>



                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Sell Gift Card Provider</h4>
                                    @php $activeSellGiftcardProvider = \App\Models\Settings::get('sell_giftcard_provider', 'sugo_africa'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activeSellGiftcardProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="sell_giftcard_provider" class="form-label">Default Sell Gift Card Provider</label>
                                            <select name="sell_giftcard_provider" id="sell_giftcard_provider" class="form-control">
                                                <option value="sugo_africa" {{ \App\Models\Settings::get('sell_giftcard_provider', 'sugo_africa') === 'sugo_africa' ? 'selected' : '' }}>
                                                    Sugo Africa
                                                </option>
                                                <option value="manual" {{ \App\Models\Settings::get('sell_giftcard_provider') === 'manual' ? 'selected' : '' }}>
                                                    Manual Process
                                                </option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Gift Card Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">KYC Verification</h4>
                                    @php $activeKycProvider = \App\Models\Settings::get('kyc_provider', 'dojah'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ ucfirst($activeKycProvider) }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    @if(session('success'))
                                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                                            {{ session('success') }}
                                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                        </div>
                                    @elseif(session('error'))
                                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                            {{ session('error') }}
                                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                                        </div>
                                    @endif
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="kyc_provider" class="form-label">Default KYC Provider</label>
                                            <select name="kyc_provider" id="kyc_provider" class="form-control">
                                                <option value="dojah" {{ $activeKycProvider === 'dojah' ? 'selected' : '' }}>
                                                    Dojah
                                                </option>
                                                <option value="smileid" {{ $activeKycProvider === 'smileid' ? 'selected' : '' }}>
                                                    SmileID
                                                </option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save KYC Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                    </div> <!-- end row -->

                </div>
                <!-- container -->

            </div>
        </div>

    </div>

@endsection
