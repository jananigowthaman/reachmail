@extends('layouts.app')

@section('title', 'Import Contacts Wizard')

@section('content')
<div class="rm-header">
    <div>
        <h1 class="rm-page-title">Contact Import Wizard</h1>
        <p class="rm-page-subtitle">Upload your CSV or Excel spreadsheets, map columns, and safely import contacts.</p>
    </div>
    <a href="{{ route('contacts.index') }}" class="rm-btn rm-btn-secondary">
        <i class="bi bi-arrow-left"></i> Back to Contacts
    </a>
</div>

@php
    $step = session('step', 1);
    $headers = session('import_headers', []);
    $previewRows = session('import_preview_rows', []);
    $totalRows = session('import_total_rows', 0);
    $fileName = session('import_original_filename', '');
@endphp

@if($step == 1)
    <!-- Step 1: Upload File -->
    <div class="row justify-content-center">
        <div class="col-12 col-lg-8">
            <div class="rm-card text-center p-5">
                <form method="POST" action="{{ route('contacts.import.upload') }}" enctype="multipart/form-data" id="import-upload-form">
                    @csrf
                    <div class="mb-4">
                        <div class="rm-empty-icon mx-auto" style="width: 72px; height: 72px; font-size: 2rem;">
                            <i class="bi bi-cloud-arrow-up"></i>
                        </div>
                        <h4 class="fw-bold mb-2">Upload CSV or XLSX File</h4>
                        <p class="text-muted small max-w-md mx-auto">Select an exported spreadsheet with company names, emails, and job designations. Maximum file size is 10MB.</p>
                    </div>

                    <div class="mb-4 max-w-md mx-auto">
                        <input type="file" name="spreadsheet" id="spreadsheet-input" class="form-control rm-input p-3" required accept=".csv, .xlsx, .xls, text/csv">
                    </div>

                    <!-- Live Upload Progress Card (Reveals during upload) -->
                    <div id="upload-progress-container" class="d-none mb-4 max-w-md mx-auto text-start p-3 border rounded-3 bg-light shadow-sm">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-semibold small text-dark text-truncate me-2" id="upload-filename">contacts.csv</span>
                            <span class="small fw-bold text-primary flex-shrink-0" id="upload-percent-text">0%</span>
                        </div>
                        <div class="progress mb-2" style="height: 8px; border-radius: 999px;">
                            <div id="upload-card-progress-bar" class="progress-bar progress-bar-striped progress-bar-animated bg-primary" role="progressbar" style="width: 0%;"></div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center text-muted" style="font-size: 0.75rem;">
                            <span id="upload-status-text">Uploading file...</span>
                            <span id="upload-bytes-text">0 KB / 0 KB</span>
                        </div>
                    </div>

                    <div class="d-flex justify-content-center align-items-center gap-2 flex-wrap">
                        <button type="submit" id="upload-submit-btn" class="rm-btn rm-btn-primary px-4 py-2">
                            Upload and Inspect Columns <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                        <a href="{{ route('contacts.sampleCsv') }}" class="rm-btn rm-btn-secondary px-3 py-2 text-decoration-none">
                            <i class="bi bi-download me-1"></i> Download Sample CSV
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
@else
    <!-- Step 2: Preview & Column Mapping -->
    <div class="row g-4">
        <div class="col-12">
            <div class="rm-card">
                <div class="rm-card-header">
                    <div>
                        <h3 class="rm-card-title">File Preview: {{ $fileName }}</h3>
                        <p class="text-muted small mb-0">{{ $totalRows }} total records detected.</p>
                    </div>
                </div>

                <!-- Preview Table -->
                <div class="table-responsive mb-4 border rounded">
                    <table class="table table-sm table-striped mb-0" style="font-size: 0.82rem;">
                        <thead class="table-light">
                            <tr>
                                @foreach($headers as $h)
                                    <th>{{ $h }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($previewRows as $row)
                                <tr>
                                    @foreach($headers as $idx => $h)
                                        <td>{{ $row[$idx] ?? '—' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <form method="POST" action="{{ route('contacts.import.process') }}">
                    @csrf
                    <h4 class="fs-6 fw-bold mb-3 border-bottom pb-2">Column Mapping</h4>
                    <div class="row g-3 mb-4">
                        @foreach($headers as $idx => $header)
                            @php
                                $hLower = strtolower(trim($header));
                                $autoMap = '';
                                if (str_contains($hLower, 'email')) $autoMap = 'email';
                                elseif (str_contains($hLower, 'name') || str_contains($hLower, 'person')) $autoMap = 'full_name';
                                elseif (str_contains($hLower, 'company') || str_contains($hLower, 'organization')) $autoMap = 'company_name';
                                elseif (str_contains($hLower, 'designation') || str_contains($hLower, 'role') || str_contains($hLower, 'title')) $autoMap = 'job_title';
                                elseif (str_contains($hLower, 'website') || str_contains($hLower, 'url')) $autoMap = 'company_website';
                                elseif (str_contains($hLower, 'city') || str_contains($hLower, 'location')) $autoMap = 'city';
                            @endphp
                            <div class="col-12 col-md-6 col-lg-4">
                                <label class="rm-label text-truncate d-block" title="{{ $header }}">
                                    Column: <strong>"{{ $header }}"</strong>
                                </label>
                                <select name="mapping[{{ $idx }}]" class="rm-select">
                                    <option value="">-- Ignore column --</option>
                                    <option value="email" {{ $autoMap === 'email' ? 'selected' : '' }}>Email Address (Required)</option>
                                    <option value="full_name" {{ $autoMap === 'full_name' ? 'selected' : '' }}>Full Name</option>
                                    <option value="first_name">First Name</option>
                                    <option value="last_name">Last Name</option>
                                    <option value="company_name" {{ $autoMap === 'company_name' ? 'selected' : '' }}>Company Name</option>
                                    <option value="job_title" {{ $autoMap === 'job_title' ? 'selected' : '' }}>Job Title / Designation</option>
                                    <option value="company_website" {{ $autoMap === 'company_website' ? 'selected' : '' }}>Company Website</option>
                                    <option value="city" {{ $autoMap === 'city' ? 'selected' : '' }}>City / Location</option>
                                </select>
                            </div>
                        @endforeach
                    </div>

                    <h4 class="fs-6 fw-bold mb-3 border-bottom pb-2">Import Settings</h4>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-4">
                            <label class="rm-label">Target Category</label>
                            <select name="target_category_id" class="rm-select">
                                <option value="">None (Don't assign)</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category->id }}">{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="rm-label">Duplicate Handling</label>
                            <select name="duplicate_mode" class="rm-select">
                                <option value="skip">Skip duplicates (Keep existing records)</option>
                                <option value="update">Update existing records with new data</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-4">
                            <label class="rm-label">Default Contact Status</label>
                            <select name="default_status" class="rm-select">
                                <option value="Ready to Contact">Ready to Contact</option>
                                <option value="New">New</option>
                            </select>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between pt-3 border-top">
                        <a href="{{ route('contacts.import', ['reset' => 1]) }}" class="rm-btn rm-btn-secondary">
                            <i class="bi bi-arrow-counterclockwise me-1"></i> Start Over (Upload New File)
                        </a>
                        <button type="submit" class="rm-btn rm-btn-primary px-4">
                            Run Safe Import <i class="bi bi-check2-circle ms-1"></i>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const uploadForm = document.getElementById('import-upload-form');
        if (!uploadForm) return;

        uploadForm.addEventListener('submit', function(e) {
            const fileInput = document.getElementById('spreadsheet-input');
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
                return;
            }

            e.preventDefault();

            const file = fileInput.files[0];
            const formData = new FormData(uploadForm);
            const xhr = new XMLHttpRequest();

            // Live upload progress elements
            const progressContainer = document.getElementById('upload-progress-container');
            const cardProgressBar = document.getElementById('upload-card-progress-bar');
            const cardPercentText = document.getElementById('upload-percent-text');
            const cardFilename = document.getElementById('upload-filename');
            const cardStatusText = document.getElementById('upload-status-text');
            const cardBytesText = document.getElementById('upload-bytes-text');
            const submitBtn = document.getElementById('upload-submit-btn');

            // Format helper
            function formatBytes(bytes) {
                if (!bytes || bytes === 0) return '0 B';
                const k = 1024;
                const sizes = ['B', 'KB', 'MB', 'GB'];
                const i = Math.floor(Math.log(bytes) / Math.log(k));
                return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
            }

            // Display progress components and button loading state
            if (progressContainer) progressContainer.classList.remove('d-none');
            if (cardFilename) cardFilename.textContent = file.name;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Uploading...';
            }

            // Upload progress event
            xhr.upload.addEventListener('progress', function(event) {
                if (event.lengthComputable) {
                    const percent = Math.round((event.loaded / event.total) * 100);

                    // Update top connecting line
                    if (topProgressBar) topProgressBar.style.width = percent + '%';
                    if (topProgressPct) topProgressPct.textContent = percent + '%';
                    if (topProgressLbl) {
                        topProgressLbl.textContent = percent < 100 ? 'Uploading file...' : 'Inspecting spreadsheet...';
                    }

                    // Update card progress bar & details
                    if (cardProgressBar) cardProgressBar.style.width = percent + '%';
                    if (cardPercentText) cardPercentText.textContent = percent + '%';
                    if (cardBytesText) cardBytesText.textContent = `${formatBytes(event.loaded)} / ${formatBytes(event.total)}`;
                    if (cardStatusText) {
                        cardStatusText.textContent = percent < 100 ? 'Uploading file...' : 'Processing spreadsheet...';
                    }
                }
            });

            // Upload completion event
            xhr.addEventListener('load', function() {
                if (xhr.status >= 200 && xhr.status < 300) {
                    if (topProgressBar) topProgressBar.style.width = '100%';
                    if (topProgressPct) topProgressPct.textContent = '100%';
                    if (topProgressLbl) topProgressLbl.textContent = 'Complete! Loading Step 2...';
                    if (cardProgressBar) cardProgressBar.style.width = '100%';
                    if (cardPercentText) cardPercentText.textContent = '100%';
                    if (cardStatusText) cardStatusText.textContent = 'Complete! Loading preview...';

                    let redirectUrl = window.location.href;
                    try {
                        const res = JSON.parse(xhr.responseText);
                        if (res.redirect) redirectUrl = res.redirect;
                    } catch (err) {}

                    window.location.href = redirectUrl;
                } else {
                    let errorMsg = 'An error occurred during upload. Please try again.';
                    try {
                        const res = JSON.parse(xhr.responseText);
                        if (res.message) errorMsg = res.message;
                        if (res.errors && res.errors.spreadsheet) errorMsg = res.errors.spreadsheet[0];
                    } catch (e) {}

                    alert(errorMsg);
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.innerHTML = 'Upload and Inspect Columns <i class="bi bi-arrow-right ms-1"></i>';
                    }
                    if (topProgressLbl) topProgressLbl.textContent = 'Upload failed';
                }
            });

            xhr.addEventListener('error', function() {
                alert('Upload failed due to network error. Please try again.');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = 'Upload and Inspect Columns <i class="bi bi-arrow-right ms-1"></i>';
                }
                if (topProgressLbl) topProgressLbl.textContent = 'Upload error';
            });

            xhr.open('POST', uploadForm.action, true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.send(formData);
        });
    });
</script>
@endpush
@endsection
