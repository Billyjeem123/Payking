@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid">

                    <div class="row mb-3 mt-2">
                        <div class="col-md-12">
                            <a href="{{ route('admin.investment-plans.index') }}" class="btn btn-secondary btn-sm mb-2">&larr; Back to Plans</a>
                            <h2 class="page-title text-dark">Edit Investment Plan: {{ $plan->name }}</h2>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-8">
                            <div class="card shadow-sm">
                                <div class="card-header bg-light">
                                    <h4 class="card-title text-dark mb-0">Update Plan Parameters</h4>
                                </div>
                                <div class="card-body">
                                    <form action="{{ route('admin.investment-plans.update', $plan->id) }}" method="POST">
                                        @csrf
                                        @method('PUT')

                                        <div class="mb-3">
                                            <label for="name" class="form-label">Plan Name <span class="text-danger">*</span></label>
                                            <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $plan->name) }}" required>
                                            @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>

                                        <div class="mb-3">
                                            <label for="description" class="form-label">Description</label>
                                            <textarea name="description" id="description" class="form-control @error('description') is-invalid @enderror" rows="3">{{ old('description', $plan->description) }}</textarea>
                                            @error('description')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>

                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="min_amount" class="form-label">Minimum Investment Amount (₦) <span class="text-danger">*</span></label>
                                                <input type="number" step="0.01" name="min_amount" id="min_amount" class="form-control @error('min_amount') is-invalid @enderror" value="{{ old('min_amount', $plan->min_amount) }}" required>
                                                @error('min_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>

                                            <div class="col-md-6 mb-3">
                                                <label for="max_amount" class="form-label">Maximum Investment Amount (₦) <span class="text-danger">*</span></label>
                                                <input type="number" step="0.01" name="max_amount" id="max_amount" class="form-control @error('max_amount') is-invalid @enderror" value="{{ old('max_amount', $plan->max_amount) }}" required>
                                                @error('max_amount')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>
                                        </div>

                                        <div class="row">
                                            <div class="col-md-4 mb-3">
                                                <label for="roi_percentage" class="form-label">ROI Percentage (%) <span class="text-danger">*</span></label>
                                                <input type="number" step="0.01" name="roi_percentage" id="roi_percentage" class="form-control @error('roi_percentage') is-invalid @enderror" value="{{ old('roi_percentage', $plan->roi_percentage) }}" required>
                                                @error('roi_percentage')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>

                                            <div class="col-md-4 mb-3">
                                                <label for="min_duration_days" class="form-label">Min Duration (Days) <span class="text-danger">*</span></label>
                                                <input type="number" name="min_duration_days" id="min_duration_days" class="form-control @error('min_duration_days') is-invalid @enderror" value="{{ old('min_duration_days', $plan->min_duration_days) }}" required>
                                                @error('min_duration_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>

                                            <div class="col-md-4 mb-3">
                                                <label for="max_duration_days" class="form-label">Max Duration (Days) <span class="text-danger">*</span></label>
                                                <input type="number" name="max_duration_days" id="max_duration_days" class="form-control @error('max_duration_days') is-invalid @enderror" value="{{ old('max_duration_days', $plan->max_duration_days) }}" required>
                                                @error('max_duration_days')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label for="status" class="form-label">Status <span class="text-danger">*</span></label>
                                            <select name="status" id="status" class="form-control @error('status') is-invalid @enderror" required>
                                                <option value="active" {{ old('status', $plan->status) === 'active' ? 'selected' : '' }}>Active (Visible to Users)</option>
                                                <option value="inactive" {{ old('status', $plan->status) === 'inactive' ? 'selected' : '' }}>Inactive (Hidden from Users)</option>
                                            </select>
                                            @error('status')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                        </div>

                                        <div class="d-flex justify-content-end gap-2 mt-4">
                                            <a href="{{ route('admin.investment-plans.index') }}" class="btn btn-light">Cancel</a>
                                            <button type="submit" class="btn btn-primary">Update Investment Plan</button>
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
