@extends('admin.layouts.admin')
@section('title', 'Import Brands')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="mb-0">Import Brands from CSV</h3>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.brands.export') }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export all brands (CSV)</a>
            <a href="{{ route('admin.brands.index') }}" class="btn btn-outline-secondary">Back to Brands</a>
        </div>
    </div>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card shadow-sm mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.brands.import.preview') }}" enctype="multipart/form-data">
                @csrf
                <label class="form-label">CSV File</label>
                <input type="file" name="csv_file" class="form-control mb-3" accept=".csv,.txt" required>
                <button class="btn btn-primary">Upload &amp; Preview</button>
                <a href="{{ route('admin.brands.import.sample') }}" class="btn btn-outline-secondary">Download sample CSV</a>
            </form>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold">CSV Format Notes</div>
        <div class="card-body small text-muted">
            <ul class="mb-0">
                <li>First row must be column headers. You match your CSV's columns to the brand fields on the next screen (common names such as <em>Name, Image, Description, Page content, Slug, Meta title, Meta description, Official Website</em> are matched automatically).</li>
                <li>Only <strong>Name</strong> is required. Every other column is optional.</li>
                <li>With a <strong>Slug</strong> column, a row updates the brand that has that slug (or creates it). Without one, it matches the brand by name. Empty cells never erase existing data.</li>
                <li><strong>Image</strong>: a direct image link (JPG, PNG, GIF or WebP). A broken link only skips the logo, the brand is still saved. A brand that already has a logo keeps it unless you tick "Replace logos".</li>
                <li><strong>Page content</strong> can be plain text, Markdown-style (<code># Heading</code>, <code>## Sub-heading</code>, <code>- bullet</code>) or HTML.</li>
                <li>No limit on rows: the import runs in small steps with a progress bar. Comma, semicolon and tab separated files all work. Exports can be imported again.</li>
            </ul>
        </div>
    </div>
@endsection