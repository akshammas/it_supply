<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Services\FaqImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class FaqImportController extends Controller
{
    public function __construct(protected FaqImportService $service)
    {
    }

    /** Upload screen. */
    public function create(): View
    {
        return view('admin.faqs.import');
    }

    /** Step 1: upload the CSV and show the column mapping screen. */
    public function preview(Request $request): View
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:20480'],
        ]);

        $upload = $this->service->handleUpload($request->file('csv_file'));

        return view('admin.faqs.import-map', [
            'path' => $upload['path'],
            'headers' => $upload['headers'],
            'sampleRows' => $upload['sampleRows'],
            'total' => $upload['total'],
            'systemFields' => $this->service->systemFields,
            'auto' => $this->service->autoMapping($upload['headers']),
        ]);
    }

    /** Step 2 (called again and again by the mapping page): imports the next rows. */
    public function run(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string'],
            'mapping' => ['required', 'array'],
            'mapping.question' => ['required', 'string'],
            // validate() only returns keys that have a rule, so every mapped field must be listed.
            'mapping.*' => ['nullable', 'string', 'max:255'],
            'offset' => ['required', 'integer', 'min:0'],
        ]);

        // Only files this feature stored itself.
        abort_unless(str_starts_with($data['path'], 'imports/faqs/') && ! str_contains($data['path'], '..'), 403);

        if (! Storage::disk('local')->exists($data['path'])) {
            return response()->json(['message' => 'The uploaded file is gone (it may already be imported). Upload it again.'], 422);
        }

        return response()->json($this->service->importChunk($data['path'], $data['mapping'], (int) $data['offset']));
    }

    /** Downloads all FAQs as CSV, in the layout the import understands. */
    public function export()
    {
        $filename = 'faqs-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // lets Excel read non-English characters correctly
            fputcsv($out, ['Question', 'Answer', 'Categories', 'Brands', 'Sort order', 'Status']);

            Faq::with(['categories.parent', 'brands'])->orderBy('sort_order')->orderBy('id')->chunk(200, function ($faqs) use ($out) {
                foreach ($faqs as $faq) {
                    fputcsv($out, [
                        $faq->question,
                        $faq->answer,
                        $faq->categories->map(fn ($c) => $c->parent ? $c->parent->name.' > '.$c->name : $c->name)->implode(', '),   // "Parent > Child" so a re-import finds the exact category
                        $faq->brands->pluck('name')->implode(', '),
                        $faq->sort_order,
                        $faq->status ? 'active' : 'inactive',
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** A small example CSV the admin can fill in. */
    public function sample()
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Question', 'Answer', 'Categories', 'Brands', 'Sort order', 'Status']);
            fputcsv($out, ['Do you supply genuine HP servers in Dubai?', 'Yes. We supply genuine HP servers with full warranty and UAE delivery.', 'Servers, Storage', 'HP', '1', 'active']);
            fputcsv($out, ['Do you deliver across the UAE?', 'Yes, we deliver to all emirates, usually within 1-3 working days.', 'Servers', 'HP, Dell', '2', 'active']);
            fclose($out);
        }, 'faqs-sample.csv', ['Content-Type' => 'text/csv']);
    }
}