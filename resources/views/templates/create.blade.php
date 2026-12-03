@extends('layouts.app')

@section('title', 'Create Email Template')

@section('content')
<div class="rm-header">
    <div>
        <h1 class="rm-page-title">New Email Template</h1>
        <p class="rm-page-subtitle">Draft your message with placeholders and preview it live.</p>
    </div>
    <a href="{{ route('templates.index') }}" class="rm-btn rm-btn-secondary">
        <i class="bi bi-arrow-left"></i> Back to Templates
    </a>
</div>

<form method="POST" action="{{ route('templates.store') }}">
    @csrf
    <div class="row g-4">
        <!-- Left Panel: Form & Editor -->
        <div class="col-12 col-lg-7">
            <div class="rm-card">
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-8">
                        <label class="rm-label">Template Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="rm-input" required placeholder="e.g. Senior Laravel Application Outreach">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="rm-label">Category</label>
                        <select name="category" class="rm-select">
                            <option value="Job Application">Job Application</option>
                            <option value="HR Enquiry">HR Enquiry</option>
                            <option value="Recruiter Introduction">Recruiter Introduction</option>
                            <option value="Follow-up">Follow-up</option>
                            <option value="Interview Follow-up">Interview Follow-up</option>
                            <option value="General">General</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="rm-label">Subject Line <span class="text-danger">*</span></label>
                        <input type="text" name="subject" id="template_subject" class="rm-input" required placeholder="Application for @{{job_title}} - @{{my_name}}">
                    </div>
                </div>

                <!-- Personalisation Pill Variables -->
                <div class="mb-3">
                    <label class="rm-label d-block">Insert Personalisation Placeholder</label>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach(['first_name', 'last_name', 'full_name', 'company_name', 'job_title', 'city', 'my_name', 'my_email', 'company_website'] as $v)
                            <button type="button" class="rm-btn rm-btn-secondary py-1 px-3 small tag-pill" data-var="&#123;&#123;{{ $v }}&#125;&#125;">
                                + &#123;&#123;{{ $v }}&#125;&#125;
                            </button>
                        @endforeach
                    </div>
                </div>

                <!-- Email Body HTML Editor with CKEditor 5 -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="rm-label mb-0">Email Body (HTML) <span class="text-danger">*</span></label>
                        <span class="text-muted small" style="font-size: 0.75rem;"><i class="bi bi-pencil-square me-1"></i> Rich Text WYSIWYG Enabled</span>
                    </div>
                    @php
                        $defaultBody = "Dear {{first_name}},\n\nI came across the opportunity at {{company_name}} and am writing to express my strong interest in joining your team as {{job_title}}.\n\nBest regards,\n{{my_name}}";
                    @endphp
                    <textarea name="body_html" id="template_body" class="d-none">{{ old('body_html', $defaultBody) }}</textarea>
                </div>

                <!-- Default Attachment Option -->
                <div class="row g-3">
                    <div class="col-12 col-md-8">
                        <label class="rm-label">Default Attachment</label>
                        <select name="default_attachment_id" class="rm-select">
                            <option value="">No default attachment</option>
                            @foreach($attachments as $att)
                                <option value="{{ $att->id }}" {{ $att->is_default_resume ? 'selected' : '' }}>
                                    {{ $att->display_name }} ({{ $att->formatted_size }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-4 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="is_favorite" value="1" id="favCheck">
                            <label class="form-check-label small" for="favCheck">Mark as favourite</label>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 pt-4 border-top mt-4">
                    <a href="{{ route('templates.index') }}" class="rm-btn rm-btn-secondary">Cancel</a>
                    <button type="submit" class="rm-btn rm-btn-primary">Save Template</button>
                </div>
            </div>
        </div>

        <!-- Right Panel: Live Dynamic Preview -->
        <div class="col-12 col-lg-5">
            <div class="rm-card sticky-top" style="top: 2rem;">
                <div class="rm-card-header pb-2 border-bottom">
                    <h3 class="rm-card-title fs-6">Live Recipient Preview</h3>
                    <span class="badge bg-light text-muted border small">Sample View</span>
                </div>

                <div class="py-2 border-bottom">
                    <div class="small text-muted mb-1">To: <span class="text-dark fw-medium">Sarah Jenkins &lt;s.jenkins@acme.corp&gt;</span></div>
                    <div class="small text-muted">Subject: <span class="text-dark fw-semibold" id="preview_subject">Application for Software Engineer - Alex Rivera</span></div>
                </div>

                <div class="mt-3 p-3 bg-white border rounded-3 shadow-sm" id="preview_content" style="min-height: 250px;">
                    <p class="text-muted fst-italic">Compose your message on the left to see the live rendering here.</p>
                </div>
            </div>
        </div>
    </div>
</form>

@push('scripts')
<script src="https://cdn.ckeditor.com/ckeditor5/41.4.2/super-build/ckeditor.js"></script>
<script>
    const subjectInput = document.getElementById('template_subject');
    const bodyInput = document.getElementById('template_body');
    const previewSubject = document.getElementById('preview_subject');
    const previewContent = document.getElementById('preview_content');

    const sampleData = {
        'first_name': 'Sarah',
        'last_name': 'Jenkins',
        'full_name': 'Sarah Jenkins',
        'company_name': 'Acme Corp',
        'job_title': 'Software Engineer',
        'city': 'Chennai',
        'my_name': 'Alex Rivera',
        'my_email': 'alex@example.com',
        'company_website': 'https://acme.corp'
    };

    let templateEditor = null;

    function updatePreview() {
        let subj = subjectInput ? (subjectInput.value || 'Subject') : 'Subject';
        let body = templateEditor ? templateEditor.getData() : (bodyInput ? bodyInput.value : '');

        if (!body || body.trim() === '') {
            body = '<p class="text-muted fst-italic">Compose your message on the left to see the live rendering here.</p>';
        }

        for (const [k, v] of Object.entries(sampleData)) {
            subj = subj.split('{{' + k + '}}').join(v);
            body = body.split('{{' + k + '}}').join(v);
            subj = subj.split("{{'" + k + "'}}").join(v);
            body = body.split("{{'" + k + "'}}").join(v);
        }

        if (previewSubject) previewSubject.textContent = subj;
        if (previewContent) previewContent.innerHTML = body;
    }

    if (subjectInput) {
        subjectInput.addEventListener('input', updatePreview);
    }

    // Initialize CKEditor 5 SuperBuild
    CKEDITOR.ClassicEditor
        .create(document.querySelector('#template_body'), {
            licenseKey: 'GPL',
            toolbar: {
                items: [
                    'heading', '|',
                    'bold', 'italic', 'underline', 'strikethrough', '|',
                    'bulletedList', 'numberedList', 'todoList', '|',
                    'alignment', 'outdent', 'indent', '|',
                    'fontSize', 'fontColor', 'fontBackgroundColor', '|',
                    'link', 'insertTable', 'blockQuote', 'horizontalLine', '|',
                    'undo', 'redo', 'sourceEditing'
                ],
                shouldNotGroupWhenFull: true
            },
            removePlugins: [
                'ExportPdf', 'ExportPdfUI', 'ExportWord', 'ExportWordUI',
                'AIAssistant', 'AIAssistantUI',
                'CKBox', 'CKBoxUI', 'CKBoxEditing', 'CKBoxUtils', 'CKBoxUploadAdapter', 'CKBoxImageEdit', 'CKBoxImageEditEditing', 'CKBoxImageEditUI',
                'CKFinder', 'CKFinderUI', 'CKFinderEditing', 'CKFinderUploadAdapter',
                'EasyImage',
                'RealTimeCollaborativeEditing', 'RealTimeCollaborativeComments', 'RealTimeCollaborativeTrackChanges', 'RealTimeCollaborativeRevisionHistory',
                'PresenceList', 'Comments', 'TrackChanges', 'TrackChangesData', 'RevisionHistory', 'RevisionHistoryUI',
                'Pagination', 'PaginationUI', 'PaginationEditing',
                'WProofreader', 'WProofreaderUI', 'WProofreaderEditing',
                'MathType',
                'SlashCommand', 'SlashCommandConfig',
                'Template', 'TemplateUI',
                'DocumentOutline', 'FormatPainter', 'FormatPainterUI',
                'TableOfContents', 'TableOfContentsUI', 'TableOfContentsEditing',
                'PasteFromOfficeEnhanced',
                'CaseChange', 'CaseChangeUI', 'CaseChangeEditing',
                'MultiLevelList', 'MultiLevelListUI',
                'StandardEditingMode', 'StandardEditingModeEditing', 'StandardEditingModeUI',
                'RestrictedEditingMode', 'RestrictedEditingModeEditing', 'RestrictedEditingModeUI'
            ],
            placeholder: 'Compose your email message here...'
        })
        .then(editor => {
            templateEditor = editor;

            if (editor.isReadOnly && editor.readOnlyLocks) {
                Array.from(editor.readOnlyLocks).forEach(lockId => {
                    editor.disableReadOnlyMode(lockId);
                });
            }

            editor.model.document.on('change:data', () => {
                bodyInput.value = editor.getData();
                updatePreview();
            });

            updatePreview();
        })
        .catch(error => {
            console.error('CKEditor initialization error:', error);
            bodyInput.classList.remove('d-none');
            bodyInput.classList.add('rm-textarea');
            bodyInput.rows = 12;
            bodyInput.addEventListener('input', updatePreview);
        });

    // Tag pills insertion
    document.querySelectorAll('.tag-pill').forEach(btn => {
        btn.addEventListener('click', () => {
            const val = btn.getAttribute('data-var');
            if (templateEditor) {
                templateEditor.model.change(writer => {
                    const insertPosition = templateEditor.model.document.selection.getFirstPosition();
                    writer.insertText(val, insertPosition);
                });
                templateEditor.editing.view.focus();
                bodyInput.value = templateEditor.getData();
            } else if (bodyInput) {
                const start = bodyInput.selectionStart || 0;
                const end = bodyInput.selectionEnd || 0;
                bodyInput.value = bodyInput.value.substring(0, start) + val + bodyInput.value.substring(end);
                bodyInput.focus();
            }
            updatePreview();
        });
    });

    // Ensure editor content is committed before form submission
    const form = document.querySelector('form');
    if (form) {
        form.addEventListener('submit', () => {
            if (templateEditor) {
                bodyInput.value = templateEditor.getData();
            }
        });
    }

    updatePreview();
</script>
@endpush
@endsection
