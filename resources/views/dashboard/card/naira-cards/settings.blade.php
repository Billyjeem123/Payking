@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3">
                        <div class="col-12">
                            <div class="page-title-box d-flex justify-content-between align-items-center">
                                <div>
                                    <h4 class="page-title mb-1">Naira Cards — Fees &amp; Platform Configuration</h4>
                                    <p class="text-muted mb-0">Manage issuance fees, platform spend markup, Strowallet provider channel, and state delivery fees.</p>
                                </div>
                                <a href="{{ route('naira-cards.index') }}" class="btn btn-outline-secondary btn-sm">
                                    <i class="ri-arrow-left-line me-1"></i> All Naira Cards
                                </a>
                            </div>
                        </div>
                    </div>

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif
                    @if($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <ul class="mb-0 ps-3">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    <div class="row">
                        <!-- Issuance & Platform Spend Fees -->
                        <div class="col-lg-7">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h5 class="card-title mb-0"><i class="ri-settings-3-line me-1"></i> Issuance &amp; Platform Fee Settings</h5>
                                </div>
                                <div class="card-body">
                                    <form action="{{ route('naira-cards.settings.update') }}" method="POST">
                                        @csrf

                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Physical Naira Card Issuance Fee (₦)</label>
                                                <input type="number" step="0.01" min="0" name="physical_card_fee"
                                                       class="form-control"
                                                       value="{{ old('physical_card_fee', $physicalCardFee->fee ?? $physicalCardFee->min ?? 0) }}"
                                                       required>
                                                <small class="text-muted">One-time fee debited when a user requests a physical Verve/AfriGo card (excluding state delivery).</small>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Virtual Naira Card Issuance Fee (₦)</label>
                                                <input type="number" step="0.01" min="0" name="virtual_card_fee"
                                                       class="form-control"
                                                       value="{{ old('virtual_card_fee', $virtualCardFee->fee ?? $virtualCardFee->min ?? 0) }}"
                                                       required>
                                                <small class="text-muted">One-time fee debited when a user creates a virtual Naira card.</small>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Platform Spend Fee (Markup)</label>
                                                <input type="number" step="0.01" min="0" name="platform_fee"
                                                       class="form-control"
                                                       value="{{ old('platform_fee', $platformFee) }}"
                                                       required>
                                                <small class="text-muted">Optional platform fee added on top of Strowallet fees for Naira card spend transactions (set 0 to disable).</small>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Platform Spend Fee Type</label>
                                                <select name="platform_fee_type" class="form-select" required>
                                                    <option value="flat" {{ old('platform_fee_type', $platformFeeType) === 'flat' ? 'selected' : '' }}>Flat Amount (₦)</option>
                                                    <option value="percentage" {{ old('platform_fee_type', $platformFeeType) === 'percentage' ? 'selected' : '' }}>Percentage (%)</option>
                                                </select>
                                                <small class="text-muted">Choose whether the platform spend fee is a fixed NGN amount or a % of the transaction.</small>
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Strowallet Naira Card Provider</label>
                                                <select name="naira_card_provider" class="form-select" required>
                                                    <option value="black" {{ old('naira_card_provider', $nairaCardProvider) === 'black' ? 'selected' : '' }}>Black</option>
                                                    <option value="white" {{ old('naira_card_provider', $nairaCardProvider) === 'white' ? 'selected' : '' }}>White (Requires CVV on PIN Reset)</option>
                                                </select>
                                                <small class="text-muted">Required Strowallet channel passed on customer creation, card issuance, and PIN reset.</small>
                                            </div>
                                        </div>

                                        <div class="mt-4 text-end">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="ri-save-line me-1"></i> Save Configuration
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- State Delivery Fees -->
                        <div class="col-lg-5">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h5 class="card-title mb-0"><i class="ri-truck-line me-1"></i> Physical Card Delivery Fees</h5>
                                </div>
                                <div class="card-body">
                                    <form action="{{ route('naira-cards.delivery-fees.store') }}" method="POST" class="row g-2 mb-3">
                                        @csrf
                                        <div class="col-6">
                                            <input type="text" name="state" class="form-control form-control-sm" placeholder="State (e.g. Lagos)" required>
                                        </div>
                                        <div class="col-4">
                                            <input type="number" step="0.01" min="0" name="amount" class="form-control form-control-sm" placeholder="Fee (₦)" required>
                                        </div>
                                        <div class="col-2 d-grid">
                                            <button type="submit" class="btn btn-success btn-sm">Save</button>
                                        </div>
                                    </form>

                                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                                        <table class="table table-sm table-hover align-middle mb-0">
                                            <thead class="table-light">
                                            <tr>
                                                <th>State</th>
                                                <th>Delivery Fee</th>
                                                <th class="text-end">Action</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @forelse($deliveryFees as $df)
                                                <tr>
                                                    <td class="fw-semibold">{{ $df->state }}</td>
                                                    <td>₦{{ number_format((float) $df->amount, 2) }}</td>
                                                    <td class="text-end">
                                                        <form action="{{ route('naira-cards.delivery-fees.destroy', $df->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Remove delivery fee for {{ $df->state }}?')">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2">
                                                                <i class="ri-delete-bin-line"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="3" class="text-center text-muted py-3">No state delivery fees configured yet.</td>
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
    </div>
@endsection
