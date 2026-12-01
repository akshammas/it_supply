@extends('admin.layouts.admin')
@section('title', 'Map Columns')

@section('content')
    <h3 class="mb-4">Map CSV Columns</h3>
    <p class="text-muted">Match each system field to the corresponding column in your CSV. Leave a field unmapped to skip it.</p>

    <form method="POST" action="{{ route('admin.imports.store') }}">
        @csrf
        <input type="hidden" name="path" value="{{ $path }}">
        <input type="hidden" name="original_filename" value="{{ $originalFilename }}">

        <div class="card shadow-sm mb-3">
            <div class="card-body row g-3">
                @foreach($systemFields as $field => $label)
                    <div class="col-md-6">
                        <label class="form-label">{{ $label }}</label>
                        <select name="mapping[{{ $field }}]" class="form-select">
                            <option value="">— Skip —</option>
                            @foreach($headers as $header)
                                <option value="{{ $header }}" @selected(($auto[$field] ?? null) === $header)>
                                    {{ $header }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
        </div>

        @php
            // Best guess: SKU if the file has one, else the product ID (exports), else the name.
            $defaultMatch = isset($auto['sku']) ? 'sku' : (isset($auto['id']) ? 'id' : 'name');
        @endphp
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">If a product already exists</div>
            <div class="card-body row g-3">
                <div class="col-md-6">
                    <label class="form-label">Find existing products by</label>
                    <select name="match_by" class="form-select">
                        @foreach($matchFields as $key => $label)
                            <option value="{{ $key }}" @selected(old('match_by', $defaultMatch) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">The column you choose here must be mapped above. A row with an empty value in that column is treated as a new product.</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label d-block">When a match is found</label>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="on_match" id="on_match_update" value="update" checked>
                        <label class="form-check-label" for="on_match_update"><strong>Update</strong> - change only the columns that have a value. Empty cells keep the current data and current images are kept.</label>
                    </div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="radio" name="on_match" id="on_match_rewrite" value="rewrite">
                        <label class="form-check-label" for="on_match_rewrite"><strong>Rewrite</strong> - replace the product with the CSV data. Empty cells clear the current value, and images are replaced when the row has new image links.</label>
                    </div>
                </div>
                <div class="col-12">
                    <input type="hidden" name="add_new" value="0">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="add_new" id="add_new" value="1" checked>
                        <label class="form-check-label" for="add_new">Add products that are not found as new products (untick to only update products that already exist)</label>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Preview (first {{ count($sampleRows) }} rows)</div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>@foreach($headers as $header)<th>{{ $header }}</th>@endforeach</tr>
                    </thead>
                    <tbody>
                        @foreach($sampleRows as $row)
                            <tr>@foreach($row as $cell)<td class="small">{{ Str::limit($cell, 40) }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <button class="btn btn-primary btn-lg">Start Import</button>
        <a href="{{ route('admin.imports.create') }}" class="btn btn-outline-secondary">Cancel</a>
    </form>
@endsection