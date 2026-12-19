@extends('dashboard.layout.sms')

@section('content')
    <div class="wrapper">
        <div class="content-page sms-page">
            <div class="content">
                <div class="container-fluid min-vh-100 d-flex flex-column justify-content-center py-4">
                    <div class="row justify-content-center">
                        <div class="col-md-9 col-lg-6">

                            <div class="text-center mb-4">
                                <h1 class="page-title text-dark h2 fw-bold mb-1">Push Notification Settings</h1>
                                <p class="text-muted">Upload your Firebase Admin SDK <code>firebase.json</code> service account key. Credentials are stored encrypted in the database and synced across all web &amp; queue workers.</p>
                            </div>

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

                            @if($errors->any())
                                <div class="alert alert-danger border-0 shadow-sm mb-3">
                                    <ul class="mb-0 ps-3">
                                        @foreach($errors->all() as $err)
                                            <li>{{ $err }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <!-- Current Status Card -->
                            <div class="card border-0 shadow-sm mb-4">
                                <div class="card-body p-4">
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <h5 class="card-title text-dark fw-bold mb-0">
                                            <i class="uil-bell text-primary me-1"></i> Firebase Connection Status
                                        </h5>
                                        @if($status['configured'])
                                            <span class="badge bg-success px-3 py-2">Configured ({{ strtoupper($status['source']) }})</span>
                                        @else
                                            <span class="badge bg-danger px-3 py-2">Not Configured</span>
                                        @endif
                                    </div>

                                    <div class="row g-2 small text-muted">
                                        <div class="col-sm-6">
                                            <strong>Project ID:</strong><br>
                                            <span class="text-dark">{{ $status['project_id'] ?? '—' }}</span>
                                        </div>
                                        <div class="col-sm-6">
                                            <strong>Registered Devices:</strong><br>
                                            <span class="text-dark">{{ number_format($activeDeviceCount) }}</span>
                                        </div>
                                        <div class="col-12 mt-2">
                                            <strong>Service Account Email:</strong><br>
                                            <span class="text-dark text-break">{{ $status['client_email'] ?? '—' }}</span>
                                        </div>
                                        @if(!empty($status['updated_at']))
                                            <div class="col-12 mt-2">
                                                <strong>Last Uploaded:</strong>
                                                <span class="text-dark">{{ $status['updated_at'] }}</span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Upload Form Card -->
                            <div class="card border-0 shadow-sm mb-4">
                                <div class="card-body p-4">
                                    <h5 class="card-title text-dark fw-bold mb-3">
                                        <i class="uil-cloud-upload text-primary me-1"></i> Upload Firebase Credentials
                                    </h5>

                                    <form action="{{ route('admin.push.settings.save') }}" method="POST" enctype="multipart/form-data">
                                        @csrf

                                        <div class="mb-3">
                                            <label for="firebase_json" class="form-label fw-bold text-dark">
                                                Firebase Service Account JSON (<code>firebase.json</code>)
                                            </label>
                                            <input type="file" name="firebase_json" id="firebase_json" class="form-control" accept=".json,application/json">
                                            <small class="text-muted d-block mt-1">
                                                Download from Firebase Console → Project Settings → Service Accounts → Generate new private key. Stored encrypted via Laravel <code>Crypt</code>; the private key is never displayed again.
                                            </small>
                                        </div>

                                        <div class="mb-4">
                                            <label for="firebase_vapid_key" class="form-label fw-bold text-dark">
                                                Web Push Public VAPID Key <span class="text-muted fw-normal">(Optional)</span>
                                            </label>
                                            <input type="text" name="firebase_vapid_key" id="firebase_vapid_key" class="form-control"
                                                   value="{{ old('firebase_vapid_key', $status['vapid_key'] ?? '') }}"
                                                   placeholder="B...">
                                        </div>

                                        <div class="d-grid">
                                            <button type="submit" class="btn btn-primary btn-lg">
                                                <i class="uil-save me-1"></i> Save &amp; Sync Credentials
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            <!-- Send Test Push Card -->
                            <div class="card border-0 shadow-sm mb-4">
                                <div class="card-body p-4">
                                    <h5 class="card-title text-dark fw-bold mb-3">
                                        <i class="uil-message text-primary me-1"></i> Send Test Push Notification
                                    </h5>

                                    <form action="{{ route('admin.push.settings.test') }}" method="POST">
                                        @csrf

                                        <div class="mb-3">
                                            <label for="test_user_id" class="form-label fw-bold text-dark">User ID</label>
                                            <input type="number" name="user_id" id="test_user_id" class="form-control" required
                                                   value="{{ old('user_id') }}" placeholder="e.g. 3">
                                        </div>

                                        <div class="mb-3">
                                            <label for="test_device_token" class="form-label fw-bold text-dark">
                                                Device Token <span class="text-muted fw-normal">(Optional — updates user's token before sending)</span>
                                            </label>
                                            <input type="text" name="device_token" id="test_device_token" class="form-control"
                                                   value="{{ old('device_token') }}" placeholder="Paste FCM device token...">
                                        </div>

                                        <div class="mb-3">
                                            <label for="test_title" class="form-label fw-bold text-dark">Title</label>
                                            <input type="text" name="title" id="test_title" class="form-control"
                                                   value="{{ old('title', 'Test Push Alert') }}">
                                        </div>

                                        <div class="mb-4">
                                            <label for="test_message" class="form-label fw-bold text-dark">Message</label>
                                            <input type="text" name="message" id="test_message" class="form-control"
                                                   value="{{ old('message', 'Push notifications are live on ReonCash!') }}">
                                        </div>

                                        <div class="d-grid">
                                            <button type="submit" class="btn btn-outline-primary">
                                                <i class="uil-location-arrow me-1"></i> Send Test Push
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>

                            @if($status['source'] === 'database')
                                <div class="card border-0 shadow-sm">
                                    <div class="card-body p-4 d-flex justify-content-between align-items-center">
                                        <div>
                                            <h6 class="text-danger fw-bold mb-1">Remove Stored Credentials</h6>
                                            <small class="text-muted">Deletes the encrypted <code>firebase.json</code> from the database and falls back to env/file if present.</small>
                                        </div>
                                        <form action="{{ route('admin.push.settings.delete') }}" method="POST" onsubmit="return confirm('Remove stored Firebase credentials from the database?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm">Remove</button>
                                        </form>
                                    </div>
                                </div>
                            @endif

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
