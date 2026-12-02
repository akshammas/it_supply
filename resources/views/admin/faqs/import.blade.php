@extends('admin.layouts.admin')
@section('title', 'Import FAQs')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="mb-0">Import FAQs from CSV</h3>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.faqs.export') }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export all FAQs (CSV)</a>
            <a href="{{ route('admin.faqs.index') }}" class="btn btn-outline-secondary">Back to FAQs</a>
        </div>
    </div>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.faqs.import.preview') }}" enctype="multipart/form-data">
                @csrf
                <label class="form-label">CSV File</label>
                <input type="file" name="csv_file" class="form-control mb-3" accept=".csv,.txt" required>
                <button class="btn btn-primary">Upload &amp; Preview</button>
                <a href="{{ route('admin.faqs.import.sample') }}" class="btn btn-outline-secondary">Download sample CSV</a>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">CSV Format Notes</div>
        <div class="card-body small text-muted">
            <ul class="mb-0">
                <li>First row must be column headers. You match your CSV's columns to the FAQ fields on the next screen (names such as <em>Question, Answer, Categories, Brands, Sort order, Status</em> are matched automatically).</li>
                <li><strong>Question</strong> (max 255 characters) and <strong>Answer</strong> (max 5000 characters) are required for new FAQs.</li>
                <li><strong>Categories</strong> and <strong>Brands</strong>: the names (or slugs) of existing categories and brands, separated by commas, for example <code>Servers, Storage</code> or <code>HP, Dell, Lenovo</code>. For a sub-category you can write <code>Servers &gt; Rack Servers</code>. A name that itself contains a comma still works when that category or brand exists. Names that don't exist are skipped with a note, they are not created.</li>
                <li>A FAQ is only shown on the site on the categories and brands it is ticked for. FAQs imported with no category or brand are saved but <strong>not shown anywhere</strong> until you tick pages for them (the summary tells you how many).</li>
                <li>A row whose question matches an existing FAQ <strong>updates</strong> it, so importing the same file twice never duplicates. A filled Categories or Brands cell replaces the ticked pages; an empty cell leaves them as they are.</li>
                <li><strong>Status</strong>: active / inactive, 1 / 0 or yes / no. New FAQs are active when left blank. <strong>Sort order</strong>: a whole number, lower numbers appear first.</li>
                <li>No limit on rows: the import runs in steps with a progress bar. Comma, semicolon and tab separated files all work. Exports can be imported again.</li>
            </ul>
        </div>
    </div>
@endsection