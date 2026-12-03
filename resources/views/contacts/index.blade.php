@extends('layouts.app')

@section('title', 'Contacts Directory')

@section('content')
<div class="rm-header">
    <div>
        <h1 class="rm-page-title">Contacts</h1>
        <p class="rm-page-subtitle">Manage HR contacts, recruiters, and companies for outreach.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="{{ route('contacts.export') }}" class="rm-btn rm-btn-secondary">
            <i class="bi bi-download"></i> Export CSV
        </a>
        <a href="{{ route('contacts.import', ['reset' => 1]) }}" class="rm-btn rm-btn-secondary">
            <i class="bi bi-file-earmark-spreadsheet"></i> Import CSV/XLSX
        </a>
        <a href="{{ route('contacts.create') }}" class="rm-btn rm-btn-primary">
            <i class="bi bi-person-plus"></i> Add Contact
        </a>
    </div>
</div>

<!-- Search & Auto-Filters Bar -->
<div class="rm-card mb-4 p-3">
    <form method="GET" action="{{ route('contacts.index') }}" id="contacts-filter-form" class="row g-3 align-items-center">
        <div class="col-12 col-md-5">
            <div class="rm-search-box">
                <i class="bi bi-search rm-search-icon"></i>
                <input type="text" name="search" id="contacts_search_input" class="rm-input" placeholder="Search by name, email, company..." value="{{ request('search') }}" autocomplete="off">
            </div>
        </div>
        <div class="col-6 col-md-3">
            <select name="category_id" id="category_filter" class="rm-select">
                <option value="">All Categories</option>
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}" {{ request('category_id') == $cat->id ? 'selected' : '' }}>
                        {{ $cat->name }} ({{ $cat->contacts_count }})
                    </option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <select name="status" id="status_filter" class="rm-select">
                <option value="">All Statuses</option>
                <option value="New" {{ request('status') == 'New' ? 'selected' : '' }}>New</option>
                <option value="Ready to Contact" {{ request('status') == 'Ready to Contact' ? 'selected' : '' }}>Ready to Contact</option>
                <option value="Contacted" {{ request('status') == 'Contacted' ? 'selected' : '' }}>Contacted</option>
                <option value="Replied" {{ request('status') == 'Replied' ? 'selected' : '' }}>Replied</option>
                <option value="Follow-up Due" {{ request('status') == 'Follow-up Due' ? 'selected' : '' }}>Follow-up Due</option>
                <option value="Do Not Contact" {{ request('status') == 'Do Not Contact' ? 'selected' : '' }}>Do Not Contact</option>
            </select>
        </div>
        @if(request()->anyFilled(['search', 'category_id', 'status']))
            <div class="col-12 col-md-1 d-flex justify-content-end">
                <a href="{{ route('contacts.index') }}" class="rm-btn rm-btn-ghost py-1 px-3" title="Clear Filters">
                    <i class="bi bi-x-circle me-1"></i> Clear
                </a>
            </div>
        @endif
    </form>
</div>

<!-- Bulk Actions Toolbar Form -->
<form method="POST" action="{{ route('contacts.bulkAction') }}" id="bulk-action-form">
    @csrf
    <div class="d-flex align-items-center justify-content-between mb-3 px-1">
        <div class="d-flex align-items-center gap-2">
            <select name="bulk_action" id="bulk_action_select" class="rm-select" style="width: auto; min-width: 170px;">
                <option value="">Bulk Actions</option>
                <option value="mark_dnc">Mark as Do Not Contact</option>
                <option value="assign_category">Assign to Category...</option>
                <option value="delete">Delete Selected</option>
            </select>
            <select name="bulk_category_id" id="bulk_category_select" class="rm-select d-none" style="width: auto; min-width: 170px;">
                @foreach($categories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </select>
            <button type="submit" class="rm-btn rm-btn-secondary px-4">Apply</button>
        </div>
        <span class="text-muted small">Showing {{ $contacts->firstItem() ?? 0 }}-{{ $contacts->lastItem() ?? 0 }} of {{ $contacts->total() }} contacts</span>
    </div>
</form>

<div class="rm-table-wrapper">
        @if($contacts->isEmpty())
            <div class="rm-empty-state">
                <div class="rm-empty-icon">
                    <i class="bi bi-people"></i>
                </div>
                <h4 class="rm-empty-title">No contacts found</h4>
                <p class="rm-empty-text">Import contacts via CSV/Excel or add a new HR professional manually to get started.</p>
                <div class="d-flex gap-2">
                    <a href="{{ route('contacts.create') }}" class="rm-btn rm-btn-primary">
                        <i class="bi bi-person-plus"></i> Add Contact
                    </a>
                    <a href="{{ route('contacts.import') }}" class="rm-btn rm-btn-secondary">
                        <i class="bi bi-file-earmark-spreadsheet"></i> Import CSV
                    </a>
                </div>
            </div>
        @else
            <div class="table-responsive">
                <table class="rm-table">
                    <thead>
                        <tr>
                            <th width="40"><input type="checkbox" id="select-all-contacts" class="form-check-input"></th>
                            <th>Contact / Company</th>
                            <th>Email Address</th>
                            <th>Categories</th>
                            <th>Status</th>
                            <th>Last Contacted</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($contacts as $contact)
                            <tr>
                                <td>
                                    <input type="checkbox" name="selected_contacts[]" value="{{ $contact->id }}" form="bulk-action-form" class="form-check-input contact-checkbox">
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">
                                        <a href="{{ route('contacts.show', $contact) }}" class="text-dark text-decoration-none">
                                            {{ $contact->display_name }}
                                        </a>
                                    </div>
                                    <div class="text-muted small">
                                        {{ $contact->job_title ?? 'Role not specified' }} • {{ $contact->company_name ?? 'Individual' }}
                                    </div>
                                </td>
                                <td>
                                    <span class="text-dark">{{ $contact->email }}</span>
                                    @if($contact->do_not_contact)
                                        <span class="badge bg-danger-subtle text-danger ms-1 small">DNC</span>
                                    @endif
                                </td>
                                <td>
                                    @forelse($contact->categories as $c)
                                        <span class="badge bg-light text-dark border me-1">{{ $c->name }}</span>
                                    @empty
                                        <span class="text-muted small">—</span>
                                    @endforelse
                                </td>
                                <td>
                                    @if($contact->status === 'Ready to Contact')
                                        <span class="rm-badge" style="background-color: #dbeafe; color: #1e40af;">
                                            <span class="rm-badge-dot"></span> Ready
                                        </span>
                                    @elseif($contact->status === 'Contacted')
                                        <span class="rm-badge" style="background-color: #f1f5f9; color: #475569;">
                                            <span class="rm-badge-dot"></span> Contacted
                                        </span>
                                    @elseif($contact->status === 'Replied')
                                        <span class="rm-badge" style="background-color: #dcfce7; color: #166534;">
                                            <span class="rm-badge-dot"></span> Replied
                                        </span>
                                    @elseif($contact->status === 'Do Not Contact')
                                        <span class="rm-badge" style="background-color: #fee2e2; color: #991b1b;">
                                            <span class="rm-badge-dot"></span> DNC
                                        </span>
                                    @else
                                        <span class="rm-badge" style="background-color: #f1f5f9; color: #64748b;">
                                            {{ $contact->status }}
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <span class="text-muted small">
                                        {{ $contact->last_contacted_at ? $contact->last_contacted_at->format('M d, Y') : 'Never' }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('contacts.edit', $contact) }}" class="rm-btn rm-btn-ghost py-1 px-2 text-decoration-none" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <form method="POST" action="{{ route('contacts.destroy', $contact) }}" onsubmit="return confirm('Remove contact {{ $contact->display_name }}?');" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rm-btn rm-btn-ghost py-1 px-2 text-danger" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($contacts->hasPages())
                <!-- Pagination -->
                <div class="px-4 py-3 border-top bg-white rounded-bottom-4">
                    {{ $contacts->links() }}
                </div>
            @endif
        @endif
    </div>

@if(session('import_summary'))
    <!-- Import Summary Modal Popup -->
    <div class="modal fade" id="importSummaryModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
            <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                <div class="modal-header border-0 pb-0 pt-4 px-4 justify-content-center text-center position-relative">
                    <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="Close"></button>
                    <div class="d-flex flex-column align-items-center">
                        <div class="rounded-circle d-flex align-items-center justify-content-center mb-3 shadow-sm" style="width: 60px; height: 60px; background: #ecfdf5; color: #059669; font-size: 2rem;">
                            <i class="bi bi-check-lg"></i>
                        </div>
                        <h4 class="modal-title fw-bold text-dark" style="font-size: 1.25rem;">Contacts Imported!</h4>
                        <p class="text-muted small mb-0">Your contact file has been processed successfully.</p>
                    </div>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <div class="p-3 rounded-3 text-center" style="background: #f0fdf4; border: 1px solid #bbf7d0;">
                                <div class="fs-4 fw-bold text-success">{{ session('import_summary.imported', 0) }}</div>
                                <div class="text-muted small fw-medium" style="font-size: 0.78rem;">New Contacts</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 text-center" style="background: #eff6ff; border: 1px solid #bfdbfe;">
                                <div class="fs-4 fw-bold text-primary">{{ session('import_summary.updated', 0) }}</div>
                                <div class="text-muted small fw-medium" style="font-size: 0.78rem;">Updated Records</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 text-center" style="background: #fffbeb; border: 1px solid #fef3c7;">
                                <div class="fs-4 fw-bold text-warning">{{ session('import_summary.skipped', 0) }}</div>
                                <div class="text-muted small fw-medium" style="font-size: 0.78rem;">Skipped Duplicates</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 rounded-3 text-center" style="background: #fef2f2; border: 1px solid #fecaca;">
                                <div class="fs-4 fw-bold text-danger">{{ session('import_summary.invalid', 0) }}</div>
                                <div class="text-muted small fw-medium" style="font-size: 0.78rem;">Invalid Rows</div>
                            </div>
                        </div>
                    </div>
                    @if(session('import_summary.filename'))
                        <div class="text-center mt-3">
                            <span class="badge bg-light text-muted border px-2 py-1 small">
                                <i class="bi bi-file-earmark-spreadsheet me-1"></i> {{ session('import_summary.filename') }}
                            </span>
                        </div>
                    @endif
                </div>
                <div class="modal-footer border-0 pt-0 pb-4 px-4 justify-content-center">
                    <button type="button" class="rm-btn rm-btn-primary w-100 py-2 justify-content-center" data-bs-dismiss="modal">
                        View Contacts <i class="bi bi-arrow-right ms-1"></i>
                    </button>
                </div>
            </div>
        </div>
    </div>
@endif

@push('scripts')
<script>
    // Auto-filter on dropdown selection & debounced search
    const filterForm = document.getElementById('contacts-filter-form');
    const categoryFilter = document.getElementById('category_filter');
    const statusFilter = document.getElementById('status_filter');
    const searchInput = document.getElementById('contacts_search_input');

    if (categoryFilter) {
        categoryFilter.addEventListener('change', () => filterForm.submit());
    }

    if (statusFilter) {
        statusFilter.addEventListener('change', () => filterForm.submit());
    }

    if (searchInput) {
        let timer = null;
        searchInput.addEventListener('input', () => {
            clearTimeout(timer);
            timer = setTimeout(() => {
                filterForm.submit();
            }, 550);
        });
    }

    document.getElementById('select-all-contacts')?.addEventListener('change', function(e) {
        document.querySelectorAll('.contact-checkbox').forEach(cb => cb.checked = e.target.checked);
    });

    document.getElementById('bulk_action_select')?.addEventListener('change', function(e) {
        const catSelect = document.getElementById('bulk_category_select');
        if (e.target.value === 'assign_category') {
            catSelect.classList.remove('d-none');
        } else {
            catSelect.classList.add('d-none');
        }
    });

    // Handle bulk action submission with validation and confirmation
    const bulkForm = document.getElementById('bulk-action-form');
    if (bulkForm) {
        bulkForm.addEventListener('submit', function(e) {
            const actionSelect = document.getElementById('bulk_action_select');
            const selectedAction = actionSelect ? actionSelect.value : '';

            if (!selectedAction) {
                e.preventDefault();
                alert('Please select an action from the Bulk Actions dropdown.');
                return false;
            }

            const checkedBoxes = Array.from(document.querySelectorAll('.contact-checkbox:checked'));
            if (checkedBoxes.length === 0) {
                e.preventDefault();
                alert('Please select at least one contact to apply the bulk action.');
                return false;
            }

            // Ensure checked contacts are submitted regardless of DOM layout
            bulkForm.querySelectorAll('input[data-injected="true"]').forEach(el => el.remove());
            checkedBoxes.forEach(cb => {
                if (cb.form !== bulkForm) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'selected_contacts[]';
                    hidden.value = cb.value;
                    hidden.setAttribute('data-injected', 'true');
                    bulkForm.appendChild(hidden);
                }
            });

            if (selectedAction === 'delete') {
                if (!confirm(`Are you sure you want to delete the ${checkedBoxes.length} selected contact(s)? This action cannot be undone.`)) {
                    e.preventDefault();
                    return false;
                }
            }
        });
    }

    // Auto-show import summary modal popup if present
    const importModalEl = document.getElementById('importSummaryModal');
    if (importModalEl) {
        const importModal = new bootstrap.Modal(importModalEl);
        importModal.show();
    }
</script>
@endpush
@endsection
