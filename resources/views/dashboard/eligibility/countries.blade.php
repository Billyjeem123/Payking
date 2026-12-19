
@extends('dashboard.layout.sms')

@section('content')

    <style>
        .countries-page {
            --country-primary: #ff7200;
            --country-primary-light: #fff1e6;
            --country-border: #e9ecef;
        }

        .countries-page .country-card {
            border: 1px solid var(--country-border);
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0, 0, 0, .025);
        }

        .countries-page .country-primary-btn {
            background: var(--country-primary);
            border-color: var(--country-primary);
            color: #fff;
            border-radius: 7px;
            font-weight: 500;
            padding: 9px 18px;
        }

        .countries-page .country-primary-btn:hover {
            background: #e66700;
            border-color: #e66700;
            color: #fff;
        }

        .countries-page .stat-icon {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
        }

        .countries-page .stat-icon-orange {
            background: #fff1e6;
            color: #ff7200;
        }

        .countries-page .stat-icon-green {
            background: #e8f8ef;
            color: #198754;
        }

        .countries-page .stat-icon-red {
            background: #fcebed;
            color: #dc3545;
        }

        .countries-page .stat-value {
            font-size: 28px;
            font-weight: 700;
            color: #253044;
            margin-bottom: 0;
        }

        .countries-page .country-flag {
            width: 48px;
            height: 33px;
            object-fit: contain;
            border: 1px solid #e9ecef;
            border-radius: 5px;
            background: #f8f9fa;
        }

        .countries-page .flag-fallback {
            width: 48px;
            height: 33px;
            border-radius: 5px;
            background: #f4f5f7;
            color: #98a2b3;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 21px;
        }

        .countries-page .country-code {
            display: inline-block;
            background: #f4f5f7;
            color: #475467;
            padding: 5px 11px;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
            letter-spacing: .5px;
        }

        .countries-page .country-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border-radius: 20px;
            padding: 5px 12px;
            font-size: 12px;
            font-weight: 600;
        }

        .countries-page .status-active {
            background: #e8f8ef;
            color: #198754;
        }

        .countries-page .status-inactive {
            background: #fcebed;
            color: #dc3545;
        }

        .countries-page .status-dot {
            width: 7px;
            height: 7px;
            background: currentColor;
            border-radius: 50%;
        }

        .countries-page .action-btn {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            background: #fff;
            font-size: 17px;
            transition: .2s ease;
        }

        .countries-page .edit-country-btn {
            border: 1px solid #ffdabd;
            color: #ff7200;
        }

        .countries-page .edit-country-btn:hover {
            background: #ff7200;
            color: #fff;
            border-color: #ff7200;
        }

        .countries-page .delete-country-btn {
            border: 1px solid #f5c9ce;
            color: #dc3545;
        }

        .countries-page .delete-country-btn:hover {
            background: #dc3545;
            color: #fff;
            border-color: #dc3545;
        }

        .countries-page .countries-table thead th {
            background: #f8f9fc;
            color: #667085;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: .4px;
            padding: 15px 18px;
            border-bottom: 1px solid #e9ecef;
            white-space: nowrap;
        }

        .countries-page .countries-table tbody td {
            padding: 16px 18px;
            vertical-align: middle;
            border-color: #f0f1f3;
        }

        .countries-page .search-wrapper {
            position: relative;
        }

        .countries-page .search-wrapper i {
            position: absolute;
            top: 50%;
            left: 12px;
            transform: translateY(-50%);
            color: #98a2b3;
            font-size: 18px;
        }

        .countries-page .search-wrapper input {
            padding-left: 38px;
        }

        .countries-page .flag-upload-area {
            border: 2px dashed #dce1e7;
            border-radius: 10px;
            padding: 25px 15px;
            background: #fafbfc;
            text-align: center;
            cursor: pointer;
            transition: .2s ease;
        }

        .countries-page .flag-upload-area:hover {
            border-color: #ff7200;
            background: #fffaf5;
        }

        .countries-page .flag-preview-image {
            max-width: 180px;
            max-height: 110px;
            object-fit: contain;
            border-radius: 6px;
            border: 1px solid #e9ecef;
        }

        .countries-page .modal-content {
            border: 0;
            border-radius: 14px;
            overflow: hidden;
        }

        .countries-page .modal-header,
        .countries-page .modal-footer {
            padding: 18px 24px;
        }

        .countries-page .modal-body {
            padding: 24px;
        }

        .countries-page .form-control,
        .countries-page .form-select {
            border-radius: 7px;
            min-height: 42px;
        }

        .countries-page .form-control:focus,
        .countries-page .form-select:focus {
            border-color: #ff7200;
            box-shadow: 0 0 0 3px rgba(255, 114, 0, .1);
        }

        .countries-page .page-item.active .page-link {
            background: #ff7200;
            border-color: #ff7200;
            color: #fff;
        }

        .countries-page .page-link {
            color: #475467;
        }

        .countries-page .dataTables_info {
            color: #667085;
            font-size: 13px;
        }

        @media (max-width: 767px) {
            .countries-page .countries-table tbody td,
            .countries-page .countries-table thead th {
                padding: 12px;
            }

            .countries-page .modal-body {
                padding: 18px;
            }
        }
    </style>

    <div class="wrapper">
        <div class="content-page sms-page countries-page">
            <div class="content">
                <div class="container-fluid">

                    {{-- Page Header --}}
                    <div class="row align-items-center mb-4 pt-3">

                        <div class="col-lg-7">

                            <nav aria-label="breadcrumb">
                                <ol class="breadcrumb mb-2">
                                    <li class="breadcrumb-item">
                                        <a href="{{ route('admin.eligibility.index') }}"
                                           class="text-muted">
                                            Eligibility Checker
                                        </a>
                                    </li>

                                    <li class="breadcrumb-item active">
                                        Countries
                                    </li>
                                </ol>
                            </nav>

                            <h1 class="page-title text-dark fw-bold mb-1">
                                {{ $page_title ?? 'Country Management' }}
                            </h1>

                            <p class="text-muted mb-0">
                                Manage supported countries and their availability
                                for eligibility assessments.
                            </p>

                        </div>

                        <div class="col-lg-5 mt-3 mt-lg-0">

                            <div class="d-flex flex-wrap gap-2 justify-content-lg-end">

                                <a href="{{ route('admin.eligibility.settings') }}"
                                   class="btn btn-outline-secondary">
                                    <i class="uil-cog me-1"></i>
                                    Settings
                                </a>

                                <button type="button"
                                        id="addCountryBtn"
                                        class="btn country-primary-btn">
                                    <i class="uil-plus me-1"></i>
                                    Add Country
                                </button>

                            </div>

                        </div>

                    </div>

                    {{-- Success Notification --}}
                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show"
                             role="alert">

                            <i class="uil-check-circle me-1"></i>
                            {{ session('success') }}

                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="alert"
                                    aria-label="Close">
                            </button>

                        </div>
                    @endif

                    {{-- Error Notification --}}
                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show"
                             role="alert">

                            <i class="uil-exclamation-circle me-1"></i>
                            {{ session('error') }}

                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="alert"
                                    aria-label="Close">
                            </button>

                        </div>
                    @endif

                    {{-- Validation Errors --}}
                    @if($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show"
                             role="alert">

                            <strong>
                                <i class="uil-exclamation-triangle me-1"></i>
                                Please correct the following errors:
                            </strong>

                            <ul class="mb-0 mt-2">
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>

                            <button type="button"
                                    class="btn-close"
                                    data-bs-dismiss="alert"
                                    aria-label="Close">
                            </button>

                        </div>
                    @endif

                    {{-- Statistics --}}
                    <div class="row mb-2">

                        {{-- Total Countries --}}
                        <div class="col-md-4">
                            <div class="card country-card">
                                <div class="card-body">

                                    <div class="d-flex align-items-center justify-content-between">

                                        <div>
                                            <p class="text-muted mb-2">
                                                Total Countries
                                            </p>

                                            <h2 class="stat-value">
                                                {{ number_format($stats['total']) }}
                                            </h2>

                                            <small class="text-muted">
                                                Registered countries
                                            </small>
                                        </div>

                                        <div class="stat-icon stat-icon-orange">
                                            <i class="uil-globe"></i>
                                        </div>

                                    </div>

                                </div>
                            </div>
                        </div>

                        {{-- Active Countries --}}
                        <div class="col-md-4">
                            <div class="card country-card">
                                <div class="card-body">

                                    <div class="d-flex align-items-center justify-content-between">

                                        <div>
                                            <p class="text-muted mb-2">
                                                Active Countries
                                            </p>

                                            <h2 class="stat-value text-success">
                                                {{ number_format($stats['active']) }}
                                            </h2>

                                            <small class="text-muted">
                                                Available for assessments
                                            </small>
                                        </div>

                                        <div class="stat-icon stat-icon-green">
                                            <i class="uil-check-circle"></i>
                                        </div>

                                    </div>

                                </div>
                            </div>
                        </div>

                        {{-- Inactive Countries --}}
                        <div class="col-md-4">
                            <div class="card country-card">
                                <div class="card-body">

                                    <div class="d-flex align-items-center justify-content-between">

                                        <div>
                                            <p class="text-muted mb-2">
                                                Inactive Countries
                                            </p>

                                            <h2 class="stat-value text-danger">
                                                {{ number_format($stats['inactive']) }}
                                            </h2>

                                            <small class="text-muted">
                                                Currently unavailable
                                            </small>
                                        </div>

                                        <div class="stat-icon stat-icon-red">
                                            <i class="uil-ban"></i>
                                        </div>

                                    </div>

                                </div>
                            </div>
                        </div>

                    </div>

                    {{-- Countries Table --}}
                    <div class="card country-card">

                        <div class="card-body pb-3">

                            <div class="row align-items-center mb-4">

                                <div class="col-lg-6">

                                    <h4 class="fw-bold text-dark mb-1">
                                        Registered Countries
                                    </h4>

                                    <p class="text-muted mb-0">
                                        View and manage all configured countries.
                                    </p>

                                </div>

                                <div class="col-lg-6 mt-3 mt-lg-0">

                                    <div class="row g-2">

                                        {{-- Search --}}
                                        <div class="col-sm-7">

                                            <div class="search-wrapper">
                                                <i class="uil-search"></i>

                                                <input type="search"
                                                       id="countrySearch"
                                                       class="form-control"
                                                       aria-label="Search countries"
                                                       placeholder="Search countries...">
                                            </div>

                                        </div>

                                        {{-- Status Filter --}}
                                        <div class="col-sm-5">

                                            <select id="countryStatusFilter"
                                                    class="form-select"
                                                    aria-label="Filter countries by status">

                                                <option value="">
                                                    All Statuses
                                                </option>

                                                <option value="Active">
                                                    Active
                                                </option>

                                                <option value="Inactive">
                                                    Inactive
                                                </option>

                                            </select>

                                        </div>

                                    </div>

                                </div>

                            </div>

                            <div class="table-responsive">

                                <table id="countries-datatable"
                                       class="table table-hover countries-table align-middle w-100">

                                    <thead>
                                    <tr>
                                        <th>Country</th>
                                        <th>Country Code</th>
                                        <th>Status</th>
                                        <th>Date Created</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                    </thead>

                                    <tbody>

                                    @foreach($countries as $country)

                                        <tr>

                                            {{-- Country Name and Flag --}}
                                            <td>

                                                <div class="d-flex align-items-center gap-3">

                                                    @if($country->flag_icon_url)

                                                        <img src="{{ $country->flag_icon_url }}"
                                                             alt="{{ $country->name }} flag"
                                                             class="country-flag"
                                                             loading="lazy">

                                                    @else

                                                        <div class="flag-fallback">
                                                            <i class="uil-globe"></i>
                                                        </div>

                                                    @endif

                                                    <div>

                                                        <h6 class="mb-0 fw-semibold text-dark">
                                                            {{ $country->name }}
                                                        </h6>

                                                        <small class="text-muted">
                                                            Country #{{ $country->id }}
                                                        </small>

                                                    </div>

                                                </div>

                                            </td>

                                            {{-- Country Code --}}
                                            <td>
                                                    <span class="country-code">
                                                        {{ $country->code }}
                                                    </span>
                                            </td>

                                            {{-- Status --}}
                                            <td data-search="{{ $country->is_active ? 'Active' : 'Inactive' }}">

                                                @if($country->is_active)

                                                    <span class="country-status status-active">
                                                            <span class="status-dot"></span>
                                                            Active
                                                        </span>

                                                @else

                                                    <span class="country-status status-inactive">
                                                            <span class="status-dot"></span>
                                                            Inactive
                                                        </span>

                                                @endif

                                            </td>

                                            {{-- Created Date --}}
                                            <td data-order="{{ $country->created_at?->timestamp ?? 0 }}">

                                                    <span class="text-muted">
                                                        {{ $country->created_at?->format('d M, Y') ?? '-' }}
                                                    </span>

                                            </td>

                                            {{-- Actions --}}
                                            <td class="text-end">

                                                <div class="d-flex justify-content-end gap-2">

                                                    {{-- Edit --}}
                                                    <button type="button"
                                                            class="action-btn edit-country-btn"
                                                            title="Edit {{ $country->name }}"
                                                            aria-label="Edit {{ $country->name }}"
                                                            data-id="{{ $country->id }}"
                                                            data-name="{{ $country->name }}"
                                                            data-code="{{ $country->code }}"
                                                            data-flag="{{ $country->flag_icon_url }}"
                                                            data-status="{{ $country->is_active ? 1 : 0 }}"
                                                            data-url="{{ route('admin.eligibility.countries.update', $country->id) }}">

                                                        <i class="uil-edit"></i>

                                                    </button>

                                                    {{-- Delete --}}
                                                    <button type="button"
                                                            class="action-btn delete-country-btn"
                                                            title="Delete {{ $country->name }}"
                                                            aria-label="Delete {{ $country->name }}"
                                                            data-name="{{ $country->name }}"
                                                            data-url="{{ route('admin.eligibility.countries.delete', $country->id) }}">

                                                        <i class="uil-trash-alt"></i>

                                                    </button>

                                                </div>

                                            </td>

                                        </tr>

                                    @endforeach

                                    </tbody>

                                </table>

                            </div>

                        </div>

                    </div>

                    {{-- Reusable Create / Edit Country Modal --}}
                    <div class="modal fade"
                         id="countryFormModal"
                         tabindex="-1"
                         aria-labelledby="countryModalTitle"
                         aria-hidden="true">

                        <div class="modal-dialog modal-dialog-centered">

                            <div class="modal-content shadow">

                                <form method="POST"
                                      id="countryForm"
                                      action="{{ route('admin.eligibility.countries.store') }}"
                                      enctype="multipart/form-data">

                                    @csrf

                                    <input type="hidden"
                                           name="_method"
                                           id="countryFormMethod"
                                           value="PUT"
                                           disabled>

                                    <input type="hidden"
                                           name="form_type"
                                           id="countryFormType"
                                           value="create">

                                    <input type="hidden"
                                           name="country_id"
                                           id="countryId">

                                    {{-- Modal Header --}}
                                    <div class="modal-header">

                                        <div class="d-flex align-items-center gap-3">

                                            <div class="stat-icon stat-icon-orange">
                                                <i class="uil-globe"></i>
                                            </div>

                                            <div>

                                                <h4 class="modal-title fw-bold text-dark mb-1"
                                                    id="countryModalTitle">
                                                    Add New Country
                                                </h4>

                                                <small class="text-muted"
                                                       id="countryModalDescription">
                                                    Configure a new supported country.
                                                </small>

                                            </div>

                                        </div>

                                        <button type="button"
                                                class="btn-close"
                                                data-bs-dismiss="modal"
                                                aria-label="Close">
                                        </button>

                                    </div>

                                    {{-- Modal Body --}}
                                    <div class="modal-body">

                                        {{-- Country Name --}}
                                        <div class="mb-3">

                                            <label for="country_name"
                                                   class="form-label fw-semibold">

                                                Country Name
                                                <span class="text-danger">*</span>

                                            </label>

                                            <input type="text"
                                                   name="name"
                                                   id="country_name"
                                                   class="form-control"
                                                   placeholder="e.g. United Kingdom"
                                                   maxlength="191"
                                                   required>

                                            <div class="invalid-feedback"
                                                 id="nameError">
                                            </div>

                                        </div>

                                        {{-- Country Code --}}
                                        <div class="mb-3">

                                            <label for="country_code"
                                                   class="form-label fw-semibold">

                                                Country Code
                                                <span class="text-danger">*</span>

                                            </label>

                                            <input type="text"
                                                   name="code"
                                                   id="country_code"
                                                   class="form-control text-uppercase"
                                                   placeholder="e.g. GB"
                                                   minlength="2"
                                                   maxlength="2"
                                                   pattern="[A-Za-z]{2}"
                                                   required>

                                            <small class="text-muted">
                                                Two-letter ISO country code.
                                                Examples: NG, GB, US, CA.
                                            </small>

                                            <div class="invalid-feedback"
                                                 id="codeError">
                                            </div>

                                        </div>

                                        {{-- Country Flag --}}
                                        <div class="mb-3">

                                            <label for="country_flag"
                                                   class="form-label fw-semibold">

                                                Country Flag

                                                <span class="text-muted fw-normal">
                                                    (Optional)
                                                </span>

                                            </label>

                                            <label for="country_flag"
                                                   class="flag-upload-area d-block mb-2">

                                                <div id="flagPlaceholder">

                                                    <i class="uil-cloud-upload text-muted"
                                                       style="font-size: 38px;">
                                                    </i>

                                                    <p class="fw-semibold text-dark mb-1">
                                                        Click to upload a flag
                                                    </p>

                                                    <small class="text-muted">
                                                        PNG, JPG or WEBP
                                                    </small>

                                                </div>

                                                <div id="flagPreviewContainer"
                                                     class="d-none">

                                                    <img id="flagPreview"
                                                         class="flag-preview-image"
                                                         alt="Country flag preview">

                                                    <p class="text-muted small mb-0 mt-2">
                                                        Click to replace flag
                                                    </p>

                                                </div>

                                            </label>

                                            <input type="file"
                                                   name="flag"
                                                   id="country_flag"
                                                   class="form-control"
                                                   accept="image/png,image/jpeg,image/webp">

                                            <small class="text-muted d-block mt-1"
                                                   id="flagUploadHint">
                                                Maximum file size: 2MB.
                                            </small>

                                            <div class="invalid-feedback"
                                                 id="flagError">
                                            </div>

                                        </div>

                                        {{-- Country Status --}}
                                        <div class="mb-1">

                                            <label for="country_status"
                                                   class="form-label fw-semibold">

                                                Country Status
                                                <span class="text-danger">*</span>

                                            </label>

                                            <select name="is_active"
                                                    id="country_status"
                                                    class="form-select"
                                                    required>

                                                <option value="1">
                                                    Active
                                                </option>

                                                <option value="0">
                                                    Inactive
                                                </option>

                                            </select>

                                            <small class="text-muted d-block mt-1">
                                                Active countries can be made available
                                                for eligibility assessments.
                                            </small>

                                            <div class="invalid-feedback"
                                                 id="statusError">
                                            </div>

                                        </div>

                                    </div>

                                    {{-- Modal Footer --}}
                                    <div class="modal-footer bg-light">

                                        <button type="button"
                                                class="btn btn-light border"
                                                data-bs-dismiss="modal">
                                            Cancel
                                        </button>

                                        <button type="submit"
                                                id="saveCountryBtn"
                                                class="btn country-primary-btn">

                                            <i class="uil-plus me-1"></i>
                                            Create Country

                                        </button>

                                    </div>

                                </form>

                            </div>

                        </div>

                    </div>

                    {{-- Delete Confirmation Modal --}}
                    <div class="modal fade"
                         id="deleteCountryModal"
                         tabindex="-1"
                         aria-labelledby="deleteCountryModalTitle"
                         aria-hidden="true">

                        <div class="modal-dialog modal-dialog-centered">

                            <div class="modal-content shadow">

                                <form method="POST"
                                      id="deleteCountryForm">

                                    @csrf
                                    @method('DELETE')

                                    <div class="modal-header border-0 pb-0">

                                        <button type="button"
                                                class="btn-close"
                                                data-bs-dismiss="modal"
                                                aria-label="Close">
                                        </button>

                                    </div>

                                    <div class="modal-body text-center pt-2">

                                        <div class="d-inline-flex align-items-center justify-content-center rounded-circle mb-3"
                                             style="width: 76px; height: 76px; background: #fcebed;">

                                            <i class="uil-trash-alt text-danger"
                                               style="font-size: 35px;">
                                            </i>

                                        </div>

                                        <h4 class="fw-bold text-dark mb-2"
                                            id="deleteCountryModalTitle">
                                            Delete Country?
                                        </h4>

                                        <p class="text-muted mb-3">

                                            Are you sure you want to delete

                                            <strong id="deleteCountryName"
                                                    class="text-dark">
                                            </strong>?

                                        </p>

                                        <div class="alert alert-warning text-start mb-0">

                                            <i class="uil-exclamation-triangle me-1"></i>

                                            This action cannot be undone.
                                            Consider deactivating the country
                                            if it is still in use.

                                        </div>

                                    </div>

                                    <div class="modal-footer justify-content-center border-0">

                                        <button type="button"
                                                class="btn btn-light border"
                                                data-bs-dismiss="modal">
                                            Cancel
                                        </button>

                                        <button type="submit"
                                                id="deleteCountryBtn"
                                                class="btn btn-danger">

                                            <i class="uil-trash-alt me-1"></i>
                                            Delete Country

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

@endsection

@push('scripts')

    <script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>

    <script>
        $(document).ready(function () {

            const storeUrl = @json(route('admin.eligibility.countries.store'));

            const countryModal = bootstrap.Modal.getOrCreateInstance(
                document.getElementById('countryFormModal')
            );

            const deleteModal = bootstrap.Modal.getOrCreateInstance(
                document.getElementById('deleteCountryModal')
            );

            const countryForm = $('#countryForm');
            const saveButton = $('#saveCountryBtn');
            const flagInput = $('#country_flag');

            let existingFlagUrl = '';
            let previewUrl = null;
            let currentMode = 'create';

            // -----------------------------------------
            // Initialize DataTable
            // -----------------------------------------

            const table = $('#countries-datatable').DataTable({
                processing: false,
                serverSide: false,
                pageLength: 25,
                autoWidth: false,
                order: [[0, 'asc']],

                dom: 'rt<"row align-items-center mt-3"<"col-md-6"i><"col-md-6"p>>',

                columnDefs: [
                    {
                        targets: 4,
                        orderable: false,
                        searchable: false
                    }
                ],

                language: {
                    emptyTable: 'No countries have been registered yet.',
                    zeroRecords: 'No matching countries found.',
                    info: 'Showing _START_ to _END_ of _TOTAL_ countries',
                    infoEmpty: 'Showing 0 countries',
                    infoFiltered: '(filtered from _MAX_ countries)',
                    paginate: {
                        previous: 'Previous',
                        next: 'Next'
                    }
                }
            });

            // -----------------------------------------
            // Custom Search
            // -----------------------------------------

            $('#countrySearch').on('input', function () {
                table.search(this.value).draw();
            });

            // -----------------------------------------
            // Status Filter
            // -----------------------------------------

            $('#countryStatusFilter').on('change', function () {

                const status = this.value;

                table.column(2)
                    .search(
                        status ? '^' + status + '$' : '',
                        true,
                        false
                    )
                    .draw();

            });

            // -----------------------------------------
            // Flag Preview Helpers
            // -----------------------------------------

            function releasePreviewUrl() {

                if (previewUrl) {
                    URL.revokeObjectURL(previewUrl);
                    previewUrl = null;
                }

            }

            function displayFlag(url) {

                if (url) {

                    $('#flagPreview').attr('src', url);

                    $('#flagPreviewContainer')
                        .removeClass('d-none');

                    $('#flagPlaceholder')
                        .addClass('d-none');

                } else {

                    $('#flagPreview').removeAttr('src');

                    $('#flagPreviewContainer')
                        .addClass('d-none');

                    $('#flagPlaceholder')
                        .removeClass('d-none');

                }

            }

            // -----------------------------------------
            // Clear Validation Errors
            // -----------------------------------------

            function clearValidationErrors() {

                countryForm.find('.is-invalid')
                    .removeClass('is-invalid');

                countryForm.find('.invalid-feedback')
                    .text('');

                flagInput[0].setCustomValidity('');

            }

            // -----------------------------------------
            // Reset Country Form
            // -----------------------------------------

            function resetCountryForm() {

                countryForm[0].reset();

                releasePreviewUrl();
                clearValidationErrors();

                existingFlagUrl = '';

                displayFlag('');

                $('#countryId').val('');
                $('#country_status').val('1');

                saveButton.prop('disabled', false);

            }

            // -----------------------------------------
            // Configure Create Mode
            // -----------------------------------------

            function openCreateModal() {

                resetCountryForm();

                currentMode = 'create';

                countryForm.attr('action', storeUrl);

                $('#countryFormMethod')
                    .prop('disabled', true);

                $('#countryFormType').val('create');

                $('#countryModalTitle')
                    .text('Add New Country');

                $('#countryModalDescription')
                    .text('Configure a new supported country.');

                $('#flagUploadHint')
                    .text('Maximum file size: 2MB.');

                saveButton.html(
                    '<i class="uil-plus me-1"></i> Create Country'
                );

                countryModal.show();

            }

            $('#addCountryBtn').on('click', function () {
                openCreateModal();
            });

            // -----------------------------------------
            // Configure Edit Mode
            // -----------------------------------------

            function openEditModal(country) {

                resetCountryForm();

                currentMode = 'edit';

                countryForm.attr('action', country.url);

                $('#countryFormMethod')
                    .val('PUT')
                    .prop('disabled', false);

                $('#countryFormType').val('edit');

                $('#countryId').val(country.id);

                $('#country_name').val(country.name);

                $('#country_code').val(country.code);

                $('#country_status').val(country.status);

                existingFlagUrl = country.flag || '';

                displayFlag(existingFlagUrl);

                $('#countryModalTitle')
                    .text('Edit Country');

                $('#countryModalDescription')
                    .text('Update country information and availability.');

                $('#flagUploadHint').text(
                    'Leave empty to retain the existing flag. Maximum size: 2MB.'
                );

                saveButton.html(
                    '<i class="uil-save me-1"></i> Save Changes'
                );

                countryModal.show();

            }

            // Delegated event works after DataTable redraw
            $(document).on('click', '.edit-country-btn', function () {

                const button = $(this);

                openEditModal({
                    id: button.attr('data-id'),
                    name: button.attr('data-name'),
                    code: button.attr('data-code'),
                    flag: button.attr('data-flag'),
                    status: button.attr('data-status'),
                    url: button.attr('data-url')
                });

            });

            // -----------------------------------------
            // Uppercase Country Code
            // -----------------------------------------

            $('#country_code').on('input', function () {

                this.value = this.value
                    .toUpperCase()
                    .replace(/[^A-Z]/g, '')
                    .slice(0, 2);

            });

            // -----------------------------------------
            // Validate and Preview Flag
            // -----------------------------------------

            flagInput.on('change', function () {

                const file = this.files[0];

                this.setCustomValidity('');

                flagInput.removeClass('is-invalid');

                $('#flagError').text('');

                releasePreviewUrl();

                displayFlag(existingFlagUrl);

                if (!file) {
                    return;
                }

                const allowedTypes = [
                    'image/jpeg',
                    'image/png',
                    'image/webp'
                ];

                if (!allowedTypes.includes(file.type)) {

                    const message = 'Please select a valid PNG, JPG or WEBP image.';

                    this.setCustomValidity(message);

                    flagInput.addClass('is-invalid');

                    $('#flagError').text(message);

                    this.reportValidity();

                    return;

                }

                if (file.size > 2 * 1024 * 1024) {

                    const message = 'The flag image must not exceed 2MB.';

                    this.setCustomValidity(message);

                    flagInput.addClass('is-invalid');

                    $('#flagError').text(message);

                    this.reportValidity();

                    return;

                }

                previewUrl = URL.createObjectURL(file);

                displayFlag(previewUrl);

            });

            // -----------------------------------------
            // Create / Edit Submission
            // -----------------------------------------

            countryForm.on('submit', function (event) {

                if (saveButton.prop('disabled')) {

                    event.preventDefault();

                    return;

                }

                saveButton.prop('disabled', true);

                const loadingText = currentMode === 'edit'
                    ? 'Saving Changes...'
                    : 'Creating Country...';

                saveButton.html(`
                    <span class="spinner-border spinner-border-sm me-1"
                          role="status"
                          aria-hidden="true"></span>
                    ${loadingText}
                `);

            });

            // -----------------------------------------
            // Release Flag Preview on Modal Close
            // -----------------------------------------

            $('#countryFormModal').on('hidden.bs.modal', function () {

                releasePreviewUrl();

                displayFlag(existingFlagUrl);

            });

            // -----------------------------------------
            // Delete Confirmation
            // -----------------------------------------

            $(document).on('click', '.delete-country-btn', function () {

                const button = $(this);

                $('#deleteCountryName')
                    .text(button.attr('data-name'));

                $('#deleteCountryForm')
                    .attr('action', button.attr('data-url'));

                $('#deleteCountryBtn')
                    .prop('disabled', false)
                    .html(
                        '<i class="uil-trash-alt me-1"></i> Delete Country'
                    );

                deleteModal.show();

            });

            // -----------------------------------------
            // Delete Submission
            // -----------------------------------------

            $('#deleteCountryForm').on('submit', function (event) {

                const button = $('#deleteCountryBtn');

                if (button.prop('disabled')) {

                    event.preventDefault();

                    return;

                }

                button.prop('disabled', true);

                button.html(`
                    <span class="spinner-border spinner-border-sm me-1"
                          role="status"
                          aria-hidden="true"></span>
                    Deleting Country...
                `);

            });

            // -----------------------------------------
            // Restore Form After Server Validation
            // -----------------------------------------

            @if($errors->any() || session('error'))

            const oldForm = {{ \Illuminate\Support\Js::from([
                    'type' => old('form_type'),
                    'id' => old('country_id'),
                    'name' => old('name'),
                    'code' => old('code'),
                    'status' => old('is_active', '1'),
                ]) }};

            const countryRecords = {{ \Illuminate\Support\Js::from(
                    $countries->map(function ($country) {
                        return [
                            'id' => $country->id,
                            'name' => $country->name,
                            'code' => $country->code,
                            'flag' => $country->flag_icon_url,
                            'status' => $country->is_active ? '1' : '0',
                            'url' => route(
                                'admin.eligibility.countries.update',
                                $country->id
                            ),
                        ];
                    })->values()
                ) }};

            const validationErrors = {{ \Illuminate\Support\Js::from([
                    'name' => $errors->first('name'),
                    'code' => $errors->first('code'),
                    'flag' => $errors->first('flag'),
                    'status' => $errors->first('is_active'),
                ]) }};

            let restored = false;

            if (oldForm.type === 'edit') {

                const country = countryRecords.find(function (item) {
                    return String(item.id) === String(oldForm.id);
                });

                if (country) {

                    openEditModal(country);

                    restored = true;

                }

            } else if (oldForm.type === 'create') {

                openCreateModal();

                restored = true;

            }

            if (restored) {

                $('#country_name').val(oldForm.name ?? '');

                $('#country_code').val(oldForm.code ?? '');

                $('#country_status').val(oldForm.status);

                const errorFields = {
                    name: ['#country_name', '#nameError'],
                    code: ['#country_code', '#codeError'],
                    flag: ['#country_flag', '#flagError'],
                    status: ['#country_status', '#statusError']
                };

                Object.keys(errorFields).forEach(function (key) {

                    if (validationErrors[key]) {

                        const field = errorFields[key];

                        $(field[0]).addClass('is-invalid');

                        $(field[1]).text(validationErrors[key]);

                    }

                });

            }

            @endif

        });
    </script>

@endpush
