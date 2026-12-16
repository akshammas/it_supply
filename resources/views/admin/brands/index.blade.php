@extends('admin.layouts.admin')
@section('title', 'Brands')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="mb-0">Brands</h3>
        <div class="d-flex gap-2">
            <a href="{{ route('admin.brands.export') }}" class="btn btn-outline-secondary"><i class="bi bi-download me-1"></i>Export CSV</a>
            <a href="{{ route('admin.brands.import.create') }}" class="btn btn-outline-secondary"><i class="bi bi-upload me-1"></i>Import CSV / Excel</a>
            <a href="{{ route('admin.brands.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Brand</a>
        </div>
    </div>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="GET" action="{{ route('admin.brands.index') }}" id="filter-form" class="card shadow-sm mb-3">
        <div class="card-body row g-2">
            <div class="col-md-5"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search brand name or slug..."></div>
            <div class="col-md-3">
                <select name="sort" class="form-select" onchange="this.form.submit()" aria-label="Sort by">
                    <option value="" @selected(request('sort', '') === '')>Sort: default order</option>
                    <option value="newest" @selected(request('sort') === 'newest')>Sort: Newest first</option>
                    <option value="oldest" @selected(request('sort') === 'oldest')>Sort: Oldest first</option>
                    <option value="name_asc" @selected(request('sort') === 'name_asc')>Sort: Name A to Z</option>
                    <option value="name_desc" @selected(request('sort') === 'name_desc')>Sort: Name Z to A</option>
                </select>
            </div>
            <div class="col-md-2"><button class="btn btn-outline-primary w-100">Search</button></div>
            <div class="col-md-2">@if(request()->filled('search') || request()->filled('sort'))<a href="{{ route('admin.brands.index') }}" class="btn btn-outline-secondary w-100">Clear</a>@endif</div>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.brands.bulk') }}" id="bulk-form">
        @csrf
        <div class="card shadow-sm mb-2">
            <div class="card-body d-flex flex-wrap gap-2 align-items-center">
                <select name="action" class="form-select w-auto" required aria-label="Bulk action">
                    <option value="">Bulk action…</option>
                    <option value="activate">Activate</option>
                    <option value="deactivate">Deactivate</option>
                    <option value="delete">Delete</option>
                </select>
                <button class="btn btn-outline-dark" onclick="return confirm('Apply this action to selected brands?')">Apply</button>
                <span class="text-muted small ms-auto">Select brands below, then choose an action.</span>
            </div>
        </div>
    </form>

    <div class="card shadow-sm">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr><th style="width:30px"><input type="checkbox" aria-label="Select all brands" onclick="document.querySelectorAll('.row-check').forEach(c=>c.checked=this.checked)"></th><th>Logo</th><th>Name</th><th>Products</th><th>Status</th><th class="text-end">Actions</th></tr>
            </thead>
            <tbody>
                @foreach($brands as $brand)
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $brand->id }}" class="row-check" form="bulk-form" aria-label="Select {{ $brand->name }}"></td>
                        <td>@if($brand->logo)<img src="{{ Storage::url($brand->logo) }}" style="height:32px"> @else — @endif</td>
                        <td>{{ $brand->name }}</td>
                        <td>{{ $brand->products_count }}</td>
                        <td><span class="badge {{ $brand->status ? 'bg-success' : 'bg-secondary' }}">{{ $brand->status ? 'Active' : 'Inactive' }}</span></td>
                        <td class="text-end">
                            <a href="{{ route('admin.brands.edit', $brand) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            <form action="{{ route('admin.brands.destroy', $brand) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this brand?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                @if($brands->isEmpty())
                    <tr><td colspan="6" class="text-center text-muted py-4">No brands found @if(request()->filled('search')) for "{{ request('search') }}" @endif</td></tr>
                @endif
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
            <span class="text-muted small">per page ({{ $brands->total() }} brands)</span>
        </div>
        <div class="flex-grow-1">{{ $brands->links() }}</div>
    </div>
@endsection