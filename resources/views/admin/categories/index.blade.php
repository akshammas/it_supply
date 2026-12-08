@extends('admin.layouts.admin')
@section('title', 'Categories')

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="mb-0">Categories</h3>
        <a href="{{ route('admin.categories.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add Category</a>
    </div>

    @if(session('status'))<div class="alert alert-success">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <form method="GET" class="card shadow-sm mb-3">
        <div class="card-body row g-2">
            <div class="col-md-5"><input type="text" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search category name, slug or parent..."></div>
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
            <div class="col-md-2">@if(request()->filled('search') || request()->filled('sort'))<a href="{{ route('admin.categories.index') }}" class="btn btn-outline-secondary w-100">Clear</a>@endif</div>
        </div>
    </form>

    <div class="card shadow-sm">
        <table class="table table-hover mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th>Name</th>
                    <th>Parent</th>
                    <th>Products</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($categories as $category)
                    <tr>
                        <td>{{ $category->name }}</td>
                        <td>{{ $category->parent?->name ?? '—' }}</td>
                        <td>{{ $category->products_count }}</td>
                        <td>
                            <span class="badge {{ $category->status ? 'bg-success' : 'bg-secondary' }}">
                                {{ $category->status ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('admin.categories.edit', $category) }}" class="btn btn-sm btn-outline-secondary">Edit</a>
                            <form action="{{ route('admin.categories.destroy', $category) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete this category?')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                @if($categories->isEmpty())
                    <tr><td colspan="5" class="text-center text-muted py-4">No categories found @if(request()->filled('search')) for "{{ request('search') }}" @endif</td></tr>
                @endif
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $categories->links() }}</div>
@endsection