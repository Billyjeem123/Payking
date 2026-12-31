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

                    <div class="row">

                        <!-- 1. Payment Gateway Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Payment Gateway</h4>
                                    @php $activePaymentProvider = \App\Models\Settings::get('preferred_provider', 'nomba'); @endphp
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
                                                <option value="nomba" {{ $activePaymentProvider === 'nomba' ? 'selected' : '' }}>Nomba</option>
                                                <option value="safehaven" {{ $activePaymentProvider === 'safehaven' ? 'selected' : '' }}>Safe Haven</option>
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
                                                <option value="vtpass" {{ $activeBillProvider === 'vtpass' ? 'selected' : '' }}>VTPass</option>
                                                <option value="sugo_africa" {{ $activeBillProvider === 'sugo_africa' ? 'selected' : '' }}>Sugo Africa</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Bill Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Sell Gift Card Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Sell Gift Card Provider</h4>
                                    @php $activeSellGiftcardProvider = \App\Models\Settings::get('sell_giftcard_provider', 'manual'); @endphp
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
                                                <option value="breet" {{ $activeSellGiftcardProvider === 'breet' ? 'selected' : '' }}>Breet</option>
                                                <option value="manual" {{ $activeSellGiftcardProvider === 'manual' ? 'selected' : '' }}>Manual Process</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Gift Card Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- 4. KYC Verification Provider -->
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
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="kyc_provider" class="form-label">Default KYC Provider</label>
                                            <select name="kyc_provider" id="kyc_provider" class="form-control">
                                                <option value="dojah" {{ $activeKycProvider === 'dojah' ? 'selected' : '' }}>Dojah</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save KYC Provider</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- 5. Image Storage Provider -->
                        <div class="col-md-6 col-lg-4 mb-3">
                            <div class="card h-100">
                                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                    <h4 class="card-title text-dark mb-0">Image Storage</h4>
                                    @php $activeImageProvider = \App\Models\Settings::get('image_storage_provider', 'cloudinary'); @endphp
                                    <span class="badge bg-info">
                                        Active: {{ $activeImageProvider === 'local' ? 'Local Server' : 'Cloudinary' }}
                                    </span>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <form action="{{ route('user.save-provider') }}" method="POST">
                                        @csrf
                                        <div class="mb-3">
                                            <label for="image_storage_provider" class="form-label">Default Image Upload Storage</label>
                                            <select name="image_storage_provider" id="image_storage_provider" class="form-control">
                                                <option value="cloudinary" {{ $activeImageProvider === 'cloudinary' ? 'selected' : '' }}>Cloudinary (Cloud)</option>
                                                <option value="local" {{ $activeImageProvider === 'local' ? 'selected' : '' }}>Local Server Storage</option>
                                            </select>
                                            <small class="text-muted d-block mt-1">
                                                When Local Server Storage is selected, uploaded images are stored directly on this server under <code>storage/app/public</code>.
                                            </small>
                                        </div>
                                        <button type="submit" class="btn btn-primary w-100">Save Image Storage</button>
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
