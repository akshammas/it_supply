@extends('admin.layouts.admin')
@section('title', 'Map Brand Columns')

@section('content')
    <h3 class="mb-4">Map CSV Columns</h3>

    <div id="map-step">
        <p class="text-muted">Your file has <strong>{{ $total }}</strong> {{ \Illuminate\Support\Str::plural('row', $total) }}. Match each brand field to the corresponding column in your CSV. Leave a field on "Skip" to ignore it. Only <strong>Brand Name</strong> is required.</p>

        @php $ignored = collect($headers)->reject(fn ($h) => in_array($h, $auto, true))->filter()->values(); @endphp
        @if($ignored->isNotEmpty())
            <div class="alert alert-warning small">
                These CSV columns were not matched to a field and will be <strong>ignored</strong> unless you pick them below:
                <strong>{{ $ignored->implode(', ') }}</strong>
            </div>
        @endif

        <form id="brand-import-form" onsubmit="return false;">
            <div class="card shadow-sm mb-3">
                <div class="card-body row g-3">
                    @foreach($systemFields as $field => $label)
                        <div class="col-md-6">
                            <label class="form-label">{{ $label }}</label>
                            <select name="{{ $field }}" class="form-select" data-field="{{ $field }}">
                                <option value="">— Skip —</option>
                                @foreach($headers as $header)
                                    <option value="{{ $header }}" @selected(($auto[$field] ?? null) === $header)>{{ $header }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="replace_logos">
                            <label class="form-check-label" for="replace_logos">Replace logos of brands that already have one (otherwise their current logo is kept)</label>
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
                                <tr>@foreach($row as $cell)<td class="small">{{ \Illuminate\Support\Str::limit($cell, 40) }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <button type="button" id="start-import" class="btn btn-primary btn-lg">Start Import</button>
            <a href="{{ route('admin.brands.import.create') }}" class="btn btn-outline-secondary">Cancel</a>
        </form>
    </div>

    <div id="run-step" class="d-none">
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between mb-2">
                    <span class="fw-semibold" id="run-status">Importing...</span>
                    <span id="run-count"></span>
                </div>
                <div class="progress" style="height:20px;">
                    <div id="run-bar" class="progress-bar progress-bar-striped progress-bar-animated" style="width:0%">0%</div>
                </div>
                <p class="text-muted small mt-2 mb-0" id="run-hint">Keep this page open until it finishes. Logos are downloaded as the import goes, so it can take a few minutes.</p>
            </div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-4"><div class="card text-center shadow-sm"><div class="card-body"><div class="fs-3 fw-bold text-success" id="n-created">0</div><div class="text-muted small">Created (new)</div></div></div></div>
            <div class="col-md-4"><div class="card text-center shadow-sm"><div class="card-body"><div class="fs-3 fw-bold text-primary" id="n-updated">0</div><div class="text-muted small">Updated (existing)</div></div></div></div>
            <div class="col-md-4"><div class="card text-center shadow-sm border-danger"><div class="card-body"><div class="fs-3 fw-bold text-danger" id="n-failed">0</div><div class="text-muted small">Failed</div></div></div></div>
        </div>

        <div class="card shadow-sm mb-3 d-none" id="saved-card">
            <div class="card-header bg-white fw-semibold">Data saved</div>
            <div class="card-body small" id="saved-body"></div>
        </div>

        <div class="card shadow-sm mb-3 d-none" id="notes-card">
            <div class="card-header bg-white fw-semibold">Notes and errors <span class="text-muted fw-normal small" id="notes-count"></span></div>
            <table class="table table-sm mb-0">
                <thead class="table-light"><tr><th style="width:80px">Row</th><th>Message</th></tr></thead>
                <tbody id="notes-body"></tbody>
            </table>
        </div>

        <div id="finish-links" class="d-none">
            <a href="{{ route('admin.brands.index') }}" class="btn btn-primary">View Brands</a>
            <a href="{{ route('admin.brands.import.create') }}" class="btn btn-outline-secondary">Import another file</a>
        </div>
    </div>

    <script>
        (function () {
            var runUrl = @json(route('admin.brands.import.run'));
            var path = @json($path);
            var total = @json($total);
            var token = document.querySelector('meta[name="csrf-token"]');

            var $ = function (id) { return document.getElementById(id); };
            var totals = { created: 0, updated: 0, failed: 0 };
            var saved = {};
            var savedLabels = { logo: 'Logos', website: 'Websites', description: 'Descriptions', seo_content: 'Page content', meta_title: 'SEO titles', meta_description: 'SEO descriptions', status: 'Status', sort_order: 'Sort order' };
            var noteCount = 0, shownNotes = 0, MAX_SHOWN = 300;

            function mapping() {
                var m = {};
                document.querySelectorAll('select[data-field]').forEach(function (s) {
                    if (s.value) m[s.getAttribute('data-field')] = s.value;
                });
                return m;
            }

            function addNotes(list) {
                (list || []).forEach(function (n) {
                    noteCount++;
                    if (shownNotes >= MAX_SHOWN) return;
                    shownNotes++;
                    var tr = document.createElement('tr');
                    var a = document.createElement('td'); a.textContent = n.row;
                    var b = document.createElement('td'); b.textContent = n.message;
                    tr.appendChild(a); tr.appendChild(b);
                    $('notes-body').appendChild(tr);
                });
                if (noteCount) {
                    $('notes-card').classList.remove('d-none');
                    $('notes-count').textContent = '(' + noteCount + (noteCount > shownNotes ? ', first ' + shownNotes + ' shown' : '') + ')';
                }
            }

            function showSaved() {
                var parts = Object.keys(savedLabels).map(function (k) {
                    return '<span class="me-3 d-inline-block"><strong>' + (saved[k] || 0) + '</strong> ' + savedLabels[k] + '</span>';
                });
                $('saved-body').innerHTML = parts.join('');
                $('saved-card').classList.remove('d-none');
            }

            function update(next) {
                var pct = total > 0 ? Math.min(100, Math.round(next / total * 100)) : 100;
                $('run-bar').style.width = pct + '%';
                $('run-bar').textContent = pct + '%';
                $('run-count').textContent = Math.min(next, total) + ' / ' + total + ' rows';
                $('n-created').textContent = totals.created;
                $('n-updated').textContent = totals.updated;
                $('n-failed').textContent = totals.failed;
            }

            function stop(message, continueFrom) {
                $('run-status').textContent = message;
                $('run-bar').classList.remove('progress-bar-animated', 'progress-bar-striped');
                $('run-bar').classList.add('bg-danger');
                $('run-hint').textContent = continueFrom !== null
                    ? 'You can safely upload the same file again; brands already imported are updated, not duplicated.'
                    : '';
                $('finish-links').classList.remove('d-none');
            }

            function step(offset, replace, attempt) {
                fetch(runUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
                    },
                    body: JSON.stringify({ path: path, mapping: mapping(), offset: offset, replace_logos: replace }),
                }).then(function (res) {
                    return res.json().catch(function () { return {}; }).then(function (data) {
                        if (!res.ok) { var e = new Error(data.message || ('Server error ' + res.status)); e.status = res.status; throw e; }
                        return data;
                    });
                }).then(function (d) {
                    totals.created += d.created; totals.updated += d.updated; totals.failed += d.failed;
                    Object.keys(d.saved || {}).forEach(function (k) { saved[k] = (saved[k] || 0) + d.saved[k]; });
                    addNotes(d.errors);
                    update(d.next);
                    showSaved();

                    if (d.done) {
                        $('run-status').textContent = 'Import finished';
                        $('run-bar').classList.remove('progress-bar-animated', 'progress-bar-striped');
                        $('run-bar').classList.add('bg-success');
                        $('run-bar').style.width = '100%'; $('run-bar').textContent = '100%';
                        $('run-hint').textContent = '';
                        $('finish-links').classList.remove('d-none');
                    } else {
                        step(d.next, replace, 0);
                    }
                }).catch(function (err) {
                    if (err.status === 419 || err.status === 401 || err.status === 403 || err.status === 422) {
                        stop(err.status === 419 ? 'Your session expired. Reload the page, log in and upload the file again.' : err.message, offset);
                    } else if (attempt < 3) {
                        $('run-status').textContent = 'Server busy, retrying...';
                        setTimeout(function () { step(offset, replace, attempt + 1); }, 4000);
                    } else {
                        stop('The server stopped answering at row ' + (offset + 1) + '.', offset);
                    }
                });
            }

            $('start-import').addEventListener('click', function () {
                if (!mapping().name) { alert('Choose the CSV column for "Brand Name" first.'); return; }
                $('map-step').classList.add('d-none');
                $('run-step').classList.remove('d-none');
                update(0);
                step(0, $('replace_logos').checked, 0);
            });
        })();
    </script>
@endsection