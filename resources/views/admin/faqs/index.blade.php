@extends('admin.layouts.admin')
@section('title', 'FAQs')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="mb-0">FAQs</h3>
        <div class="d-flex gap-2">
            <form method="GET" action="{{ route('admin.faqs.index') }}" id="filter-form" class="d-flex gap-2">
                <select name="category_id" class="form-select" onchange="this.form.submit()" style="min-width:220px">
                    <option value="">All categories</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}" @selected(request('category_id') == $cat->id)>
                            {{ $cat->parent ? $cat->parent->name.' › ' : '' }}{{ $cat->name }}
                        </option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('admin.faqs.export') }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export CSV</a>
            <a href="{{ route('admin.faqs.import.create') }}" class="btn btn-outline-secondary"><i class="bi bi-upload me-1"></i>Import CSV</a>
            <a href="{{ route('admin.faqs.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add FAQ</a>
        </div>
    </div>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.faqs.bulk') }}" id="bulk-form">
        @csrf
        <div class="card shadow-sm mb-2">
            <div class="card-body d-flex flex-wrap gap-2 align-items-center">
                <select name="action" class="form-select w-auto" required aria-label="Bulk action">
                    <option value="">Bulk action…</option>
                    <option value="activate">Activate</option>
                    <option value="deactivate">Deactivate</option>
                    <option value="delete">Delete</option>
                </select>
                <button class="btn btn-outline-dark" onclick="return confirm('Apply this action to selected FAQs?')">Apply</button>
                <span class="text-muted small ms-auto">Select FAQs below, then choose an action.</span>
            </div>
        </div>
    </form>

    <div class="card shadow-sm">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr><th style="width:30px"><input type="checkbox" aria-label="Select all FAQs" onclick="document.querySelectorAll('.row-check').forEach(c=>c.checked=this.checked)"></th><th>Question</th><th>Shown on</th><th>Order</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                @forelse($faqs as $faq)
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $faq->id }}" class="row-check" form="bulk-form" aria-label="Select {{ $faq->question }}"></td>
                        <td style="max-width:380px">
                            <div class="fw-semibold">{{ $faq->question }}</div>
                            <div class="text-muted small">{{ \Illuminate\Support\Str::limit($faq->answer, 80) }}</div>
                        </td>
                        <td class="small">
                            @if($faq->categories->isEmpty() && $faq->brands->isEmpty())
                                <span class="text-danger">None selected (not shown)</span>
                            @else
                                @if($faq->categories->isNotEmpty())
                                    <div>{{ $faq->categories->take(3)->pluck('name')->implode(', ') }}
                                    @if($faq->categories->count() > 3) <span class="text-muted">+{{ $faq->categories->count() - 3 }} more</span> @endif</div>
                                @endif
                                @if($faq->brands->isNotEmpty())
                                    <div class="text-muted">Brands: {{ $faq->brands->take(3)->pluck('name')->implode(', ') }}
                                    @if($faq->brands->count() > 3) +{{ $faq->brands->count() - 3 }} more @endif</div>
                                @endif
                            @endif
                        </td>
                        <td>{{ $faq->sort_order }}</td>
                        <td><span class="badge {{ $faq->status ? 'bg-success' : 'bg-secondary' }}">{{ $faq->status ? 'Active' : 'Inactive' }}</span></td>
                        <td class="text-end">
                            <a href="{{ route('admin.faqs.edit', $faq) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            <form action="{{ route('admin.faqs.destroy', $faq) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this FAQ?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No FAQs yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-3">
        <div class="d-flex align-items-center gap-2">
            <label for="per_page" class="text-muted small mb-0">Show</label>
            <select name="per_page" id="per_page" class="form-select form-select-sm w-auto" form="filter-form" onchange="this.form.submit()">
                @foreach($perPageOptions as $option)
                    <option value="{{ $option }}" @selected($perPage == $option)>{{ $option }}</option>
                @endforeach
            </select>
            <span class="text-muted small">per page ({{ $faqs->total() }} FAQs)</span>
        </div>
        <div class="flex-grow-1">{{ $faqs->links() }}</div>
    </div>
@endsection