@extends('dashboard.layout.sms')

@section('content')
    @php
        $activeCount = $activeAgents->count();
        $onlineCount = $onlineAgents->count();
        $offlineCount = $agents->where('status', 'offline')->count();
    @endphp

    <div class="wrapper">
        <div class="content-page">
            <div class="content">
                <div class="container-fluid pt-3 pb-4">

                    <!-- Page Header -->
                    <div class="row mb-3 align-items-center g-2">
                        <div class="col-12 col-md-8">
                            <h4 class="page-title text-dark fw-bold mb-1">Help Center — Manage Support Team</h4>
                            <p class="text-muted mb-0 small">
                                Add WhatsApp support agents, switch online/offline availability, and activate or deactivate agents exposed to the mobile app.
                            </p>
                        </div>
                        <div class="col-12 col-md-4 text-md-end">
                            <span class="badge bg-soft-success text-success px-3 py-2 rounded-pill">
                                <i class="uil-whatsapp me-1"></i> {{ $activeCount }} Active Channel {{ Str::plural('Agent', $activeCount) }}
                            </span>
                        </div>
                    </div>

                    <!-- Mini KPI Strip -->
                    <div class="row g-2 g-md-3 mb-4">
                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm h-100 support-kpi-card">
                                <div class="card-body py-3">
                                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.7rem;">Total Agents</div>
                                    <div class="h4 fw-bold text-dark mb-0 mt-1">{{ $agents->count() }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm h-100 support-kpi-card border-success">
                                <div class="card-body py-3">
                                    <div class="text-success text-uppercase fw-semibold" style="font-size: 0.7rem;">Online Now</div>
                                    <div class="h4 fw-bold text-success mb-0 mt-1">{{ $onlineCount }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm h-100 support-kpi-card border-orange">
                                <div class="card-body py-3">
                                    <div class="text-uppercase fw-semibold" style="font-size: 0.7rem; color: #ff7200;">Active in App</div>
                                    <div class="h4 fw-bold mb-0 mt-1" style="color: #ff7200;">{{ $activeCount }}</div>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="card border-0 shadow-sm h-100 support-kpi-card border-secondary">
                                <div class="card-body py-3">
                                    <div class="text-muted text-uppercase fw-semibold" style="font-size: 0.7rem;">Offline</div>
                                    <div class="h4 fw-bold text-secondary mb-0 mt-1">{{ $offlineCount }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Alerts -->
                    @if (session('success'))
                        <div class="alert alert-success alert-dismissible fade show shadow-sm border-0" role="alert">
                            <i class="uil-check-circle me-1"></i> {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0" role="alert">
                            <div class="fw-semibold mb-1"><i class="uil-exclamation-triangle me-1"></i> Please fix the following errors:</div>
                            <ul class="mb-0 small ps-3">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    @endif

                    <div class="row g-4">
                        <!-- Add Support Agent Form -->
                        <div class="col-12 col-xl-5">
                            <div class="card border-0 shadow-sm rounded-3">
                                <div class="card-header bg-white border-bottom py-3">
                                    <h5 class="card-title mb-0 fw-bold text-dark">
                                        <i class="uil-user-plus me-1" style="color: #ff7200;"></i> Add WhatsApp Support Agent
                                    </h5>
                                </div>
                                <div class="card-body p-3 p-md-4">
                                    <form action="{{ route('admin.help-center.support-team.store') }}" method="POST" enctype="multipart/form-data">
                                        @csrf

                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Agent Name <span class="text-danger">*</span></label>
                                            <input type="text" name="name" class="form-control" value="{{ old('name') }}" placeholder="e.g., Sandra" required>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">WhatsApp Number (with country code) <span class="text-danger">*</span></label>
                                            <input type="text" name="whatsapp_number" class="form-control font-monospace" value="{{ old('whatsapp_number') }}" placeholder="e.g., 2348012345678" required>
                                            <small class="text-muted">Include country code without + or spaces for WhatsApp chat links.</small>
                                        </div>

                                        <div class="row g-2 mb-3">
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label fw-semibold">Presence Status <span class="text-danger">*</span></label>
                                                <select name="status" class="form-select" required>
                                                    <option value="online" {{ old('status', 'online') === 'online' ? 'selected' : '' }}>Online</option>
                                                    <option value="offline" {{ old('status') === 'offline' ? 'selected' : '' }}>Offline</option>
                                                </select>
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label fw-semibold">Availability Text</label>
                                                <input type="text" name="availability_label" class="form-control" value="{{ old('availability_label', 'Available now') }}" placeholder="Available now">
                                            </div>

                                            <div class="col-12">
                                                <label class="form-label fw-semibold">Role</label>
                                                <input type="text" name="role" class="form-control" value="{{ old('role') }}" placeholder="Role">
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Agent Avatar</label>
                                            <input type="file" name="avatar" class="form-control" accept="image/*">
                                            <small class="text-muted">JPG, PNG, or WebP up to 2MB.</small>
                                        </div>

                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Pre-filled WhatsApp Greeting</label>
                                            <input type="text" name="default_message" class="form-control" value="{{ old('default_message') }}" placeholder="Hi, I need support assistance...">
                                        </div>

                                        <div class="row g-2 mb-3">
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label fw-semibold">Fallback Call Number</label>
                                                <input type="text" name="phone_number" class="form-control" value="{{ old('phone_number') }}" placeholder="+234...">
                                            </div>
                                            <div class="col-12 col-sm-6">
                                                <label class="form-label fw-semibold">Fallback Email</label>
                                                <input type="email" name="support_email" class="form-control" value="{{ old('support_email') }}" placeholder="support@example.com">
                                            </div>
                                        </div>

                                        <div class="p-3 bg-light rounded-3 mb-3">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="createIsActive" {{ old('is_active', '1') ? 'checked' : '' }}>
                                                <label class="form-check-label fw-semibold text-dark" for="createIsActive">
                                                    Active in Support Channel
                                                </label>
                                                <div class="small text-muted">Inactive agents remain saved here but are hidden from the mobile app.</div>
                                            </div>
                                        </div>

                                        <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold" style="background-color: #ff7200; border-color: #ff7200;">
                                            <i class="uil-plus me-1"></i> Save Support Agent
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Support Team List & Active Channel Preview -->
                        <div class="col-12 col-xl-7">
                            <div class="card border-0 shadow-sm rounded-3 mb-4">
                                <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                    <h5 class="card-title mb-0 fw-bold text-dark">Support Agents ({{ $agents->count() }})</h5>
                                    <span class="badge bg-success rounded-pill px-3 py-2">{{ $onlineCount }} Online</span>
                                </div>

                                <!-- Desktop Table View -->
                                <div class="card-body p-0 d-none d-md-block">
                                    <div class="table-responsive">
                                        <table class="table table-hover align-middle mb-0">
                                            <thead class="table-light">
                                            <tr>
                                                <th>Agent</th>
                                                <th>WhatsApp</th>
                                                <th>Presence</th>
                                                <th>Channel</th>
                                                <th class="text-end">Actions</th>
                                            </tr>
                                            </thead>
                                            <tbody>
                                            @forelse ($agents as $agent)
                                                <tr class="{{ !$agent->is_active ? 'bg-light opacity-75' : '' }}">
                                                    <td>
                                                        <div class="d-flex align-items-center gap-2">
                                                            @if ($agent->avatar_url)
                                                                <img src="{{ $agent->avatar_url }}" alt="{{ $agent->name }}" class="rounded-circle border" width="40" height="40" style="object-fit: cover;">
                                                            @else
                                                                <div class="rounded-circle bg-dark text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 40px; height: 40px;">
                                                                    {{ strtoupper(substr($agent->name, 0, 1)) }}
                                                                </div>
                                                            @endif
                                                            <div>
                                                                <div class="fw-bold text-dark">{{ $agent->name }}</div>
                                                                <small class="text-muted">{{ $agent->availability_label }}</small>
                                                            </div>
                                                        </div>
                                                    </td>
                                                    <td>
                                                        <span class="font-monospace small text-dark">{{ $agent->whatsapp_number }}</span>
                                                    </td>
                                                    <td>
                                                        <form action="{{ route('admin.help-center.support-team.toggle-status', $agent->id) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit" class="btn btn-sm rounded-pill px-3 {{ $agent->status === 'online' ? 'btn-success' : 'btn-outline-secondary' }}">
                                                                <i class="uil-circle me-1"></i> {{ ucfirst($agent->status) }}
                                                            </button>
                                                        </form>
                                                    </td>
                                                    <td>
                                                        <form action="{{ route('admin.help-center.support-team.toggle-active', $agent->id) }}" method="POST" class="d-inline">
                                                            @csrf
                                                            @method('PATCH')
                                                            <button type="submit" class="btn btn-sm rounded-pill px-3 {{ $agent->is_active ? 'btn-primary' : 'btn-outline-danger' }}">
                                                                {{ $agent->is_active ? 'Active' : 'Inactive' }}
                                                            </button>
                                                        </form>
                                                    </td>
                                                    <td class="text-end">
                                                        <div class="d-inline-flex gap-1">
                                                            <button type="button"
                                                                    class="btn btn-sm btn-outline-primary edit-agent-btn"
                                                                    data-id="{{ $agent->id }}"
                                                                    data-name="{{ e($agent->name) }}"
                                                                    data-whatsapp="{{ e($agent->whatsapp_number) }}"
                                                                    data-status="{{ $agent->status }}"
                                                                    data-availability="{{ e($agent->availability_label) }}"
                                                                    data-greeting="{{ e($agent->default_message) }}"
                                                                    data-phone="{{ e($agent->phone_number) }}"
                                                                    data-email="{{ e($agent->support_email) }}"
                                                                    data-role="{{ e($agent->role) }}"
                                                                    data-active="{{ $agent->is_active ? '1' : '0' }}"
                                                                    title="Edit">
                                                                <i class="uil-edit"></i>
                                                            </button>
                                                            <form action="{{ route('admin.help-center.support-team.destroy', $agent->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete {{ $agent->name }}?');">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete">
                                                                    <i class="uil-trash-alt"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="5" class="text-center py-5 text-muted">No support agents configured yet.</td>
                                                </tr>
                                            @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                <!-- Mobile Card List View -->
                                <div class="card-body p-3 d-md-none">
                                    @forelse ($agents as $agent)
                                        <div class="border rounded-3 p-3 mb-3 {{ !$agent->is_active ? 'bg-light opacity-75' : 'bg-white' }}">
                                            <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                                <div class="d-flex align-items-center gap-2 min-w-0">
                                                    @if ($agent->avatar_url)
                                                        <img src="{{ $agent->avatar_url }}" alt="{{ $agent->name }}" class="rounded-circle border flex-shrink-0" width="44" height="44" style="object-fit: cover;">
                                                    @else
                                                        <div class="rounded-circle bg-dark text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 44px; height: 44px;">
                                                            {{ strtoupper(substr($agent->name, 0, 1)) }}
                                                        </div>
                                                    @endif
                                                    <div class="text-truncate">
                                                        <div class="fw-bold text-dark text-truncate">{{ $agent->name }}</div>
                                                        <div class="font-monospace small text-muted text-truncate">{{ $agent->whatsapp_number }}</div>
                                                    </div>
                                                </div>
                                                <span class="badge rounded-pill {{ $agent->status === 'online' ? 'bg-success' : 'bg-secondary' }}">
                                                    {{ ucfirst($agent->status) }}
                                                </span>
                                            </div>

                                            <div class="small text-muted mb-3">{{ $agent->availability_label }}</div>

                                            <div class="d-flex flex-wrap gap-2">
                                                <form action="{{ route('admin.help-center.support-team.toggle-status', $agent->id) }}" method="POST" class="flex-fill">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm w-100 {{ $agent->status === 'online' ? 'btn-outline-secondary' : 'btn-success' }}">
                                                        Set {{ $agent->status === 'online' ? 'Offline' : 'Online' }}
                                                    </button>
                                                </form>

                                                <form action="{{ route('admin.help-center.support-team.toggle-active', $agent->id) }}" method="POST" class="flex-fill">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm w-100 {{ $agent->is_active ? 'btn-outline-danger' : 'btn-primary' }}">
                                                        {{ $agent->is_active ? 'Deactivate' : 'Activate' }}
                                                    </button>
                                                </form>

                                                <button type="button"
                                                        class="btn btn-sm btn-outline-primary edit-agent-btn"
                                                        data-id="{{ $agent->id }}"
                                                        data-name="{{ e($agent->name) }}"
                                                        data-whatsapp="{{ e($agent->whatsapp_number) }}"
                                                        data-status="{{ $agent->status }}"
                                                        data-availability="{{ e($agent->availability_label) }}"
                                                        data-greeting="{{ e($agent->default_message) }}"
                                                        data-phone="{{ e($agent->phone_number) }}"
                                                        data-email="{{ e($agent->support_email) }}"
                                                        data-role="{{ e($agent->role) }}"
                                                        data-active="{{ $agent->is_active ? '1' : '0' }}">
                                                    <i class="uil-edit"></i>
                                                </button>

                                                <form action="{{ route('admin.help-center.support-team.destroy', $agent->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete {{ $agent->name }}?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        <i class="uil-trash-alt"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    @empty
                                        <div class="text-center py-4 text-muted">No support agents configured yet.</div>
                                    @endforelse
                                </div>
                            </div>

                            <!-- Active WhatsApp Channel Preview -->
                            <div class="card border-0 shadow-sm rounded-3 bg-dark text-white">
                                <div class="card-body p-3 p-md-4">
                                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-1 mb-3">
                                        <h6 class="text-uppercase text-success fw-bold mb-0">
                                            <i class="uil-whatsapp me-1"></i> Active WhatsApp Channel Preview
                                        </h6>
                                        <small class="text-white-50">Response within 1 – 2 hours</small>
                                    </div>

                                    @if ($activeAgents->isNotEmpty())
                                        <div class="d-flex flex-column gap-2">
                                            @foreach ($activeAgents as $index => $activeAgent)
                                                <div class="d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2 p-3 rounded-3 {{ $index === 0 ? 'border border-success' : 'border border-secondary' }}" style="background: rgba(255,255,255,0.05);">
                                                    <div class="d-flex align-items-center gap-3 min-w-0">
                                                        @if ($activeAgent->avatar_url)
                                                            <img src="{{ $activeAgent->avatar_url }}" alt="{{ $activeAgent->name }}" class="rounded-circle flex-shrink-0" width="42" height="42" style="object-fit: cover;">
                                                        @else
                                                            <div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 42px; height: 42px;">
                                                                {{ strtoupper(substr($activeAgent->name, 0, 1)) }}
                                                            </div>
                                                        @endif
                                                        <div class="min-w-0">
                                                            <div class="fw-bold text-white text-truncate">{{ $activeAgent->name }}</div>
                                                            <small class="{{ $activeAgent->status === 'online' ? 'text-success' : 'text-white-50' }} d-block text-truncate">
                                                                ● {{ ucfirst($activeAgent->status) }} • {{ $activeAgent->availability_label }}
                                                            </small>
                                                        </div>
                                                    </div>
                                                    <a href="{{ $activeAgent->buildWhatsappUrl() }}" target="_blank" class="btn btn-sm btn-success fw-semibold flex-shrink-0">
                                                        Chat with {{ $activeAgent->name }}
                                                    </a>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <p class="text-white-50 mb-0 small">Activate at least one support agent to populate the live WhatsApp selector.</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <!-- Edit Support Agent Modal -->
    <div class="modal fade" id="editSupportAgentModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form id="editSupportAgentForm" method="POST" enctype="multipart/form-data" class="modal-content border-0 shadow">
                @csrf
                @method('PUT')

                <div class="modal-header bg-light">
                    <h5 class="modal-title fw-bold text-dark">Edit Support Agent</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body p-3 p-md-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Agent Name <span class="text-danger">*</span></label>
                        <input type="text" id="editAgentName" name="name" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">WhatsApp Number <span class="text-danger">*</span></label>
                        <input type="text" id="editAgentWhatsapp" name="whatsapp_number" class="form-control font-monospace" required>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label fw-semibold">Presence Status <span class="text-danger">*</span></label>
                            <select id="editAgentStatus" name="status" class="form-select" required>
                                <option value="online">Online</option>
                                <option value="offline">Offline</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label fw-semibold">Availability Text</label>
                            <input type="text" id="editAgentAvailability" name="availability_label" class="form-control">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Replace Avatar (Optional)</label>
                        <input type="file" name="avatar" class="form-control" accept="image/*">
                    </div>


                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role</label>
                        <input type="text" id="editAgentRole" name="role" class="form-control">
                    </div>




                    <div class="mb-3">
                        <label class="form-label fw-semibold">Pre-filled WhatsApp Greeting</label>
                        <input type="text" id="editAgentGreeting" name="default_message" class="form-control">
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-12 col-sm-6">
                            <label class="form-label fw-semibold">Fallback Call Number</label>
                            <input type="text" id="editAgentPhone" name="phone_number" class="form-control">
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label fw-semibold">Fallback Email</label>
                            <input type="email" id="editAgentEmail" name="support_email" class="form-control">
                        </div>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editAgentActive">
                        <label class="form-check-label fw-semibold" for="editAgentActive">Active in Support Channel</label>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm px-3" style="background-color: #ff7200; border-color: #ff7200;">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        .support-kpi-card {
            border-left: 4px solid #6c757d !important;
            border-radius: 10px;
        }
        .support-kpi-card.border-success {
            border-left-color: #10b981 !important;
        }
        .support-kpi-card.border-orange {
            border-left-color: #ff7200 !important;
        }
        .support-kpi-card.border-secondary {
            border-left-color: #94a3b8 !important;
        }
    </style>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const updateUrlTemplate = "{{ route('admin.help-center.support-team.update', ':id') }}";
            const modalEl = document.getElementById('editSupportAgentModal');
            const formEl = document.getElementById('editSupportAgentForm');

            document.querySelectorAll('.edit-agent-btn').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const id = this.dataset.id;
                    formEl.action = updateUrlTemplate.replace(':id', id);

                    document.getElementById('editAgentName').value = this.dataset.name || '';
                    document.getElementById('editAgentRole').value = this.dataset.role || '';
                    document.getElementById('editAgentWhatsapp').value = this.dataset.whatsapp || '';
                    document.getElementById('editAgentStatus').value = this.dataset.status || 'online';
                    document.getElementById('editAgentAvailability').value = this.dataset.availability || '';
                    document.getElementById('editAgentGreeting').value = this.dataset.greeting || '';
                    document.getElementById('editAgentPhone').value = this.dataset.phone || '';
                    document.getElementById('editAgentEmail').value = this.dataset.email || '';
                    document.getElementById('editAgentActive').checked = this.dataset.active === '1';

                    new bootstrap.Modal(modalEl).show();
                });
            });
        });
    </script>
@endpush
