<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\BrandImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class BrandImportController extends Controller
{
    public function __construct(protected BrandImportService $service)
    {
    }

    /** Upload screen. */
    public function create(): View
    {
        return view('admin.brands.import');
    }

    /** Step 1: upload the CSV and show the column mapping screen. */
    public function preview(Request $request): View
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:20480'],
        ]);

        $upload = $this->service->handleUpload($request->file('csv_file'));

        return view('admin.brands.import-map', [
            'path' => $upload['path'],
            'headers' => $upload['headers'],
            'sampleRows' => $upload['sampleRows'],
            'total' => $upload['total'],
            'systemFields' => $this->service->systemFields,
            'auto' => $this->service->autoMapping($upload['headers']),
        ]);
    }

    /** Step 2 (called again and again by the mapping page): imports the next few rows. */
    public function run(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string'],
            'mapping' => ['required', 'array'],
            'mapping.name' => ['required', 'string'],
            // Every mapped field must be listed: validate() only returns keys that have a rule,
            // so without this line only "name" would reach the import and all other columns would be dropped.
            'mapping.*' => ['nullable', 'string', 'max:255'],
            'offset' => ['required', 'integer', 'min:0'],
            'replace_logos' => ['nullable', 'boolean'],
            'match_by' => ['nullable', 'in:auto,name,slug,none'],
            'on_match' => ['nullable', 'in:update,rewrite'],
            'add_new' => ['nullable', 'boolean'],
        ]);

        // Only files this feature stored itself.
        abort_unless(str_starts_with($data['path'], 'imports/brands/') && ! str_contains($data['path'], '..'), 403);

        if (! Storage::disk('local')->exists($data['path'])) {
            return response()->json(['message' => 'The uploaded file is gone (it may already be imported). Upload it again.'], 422);
        }

        return response()->json($this->service->importChunk(
            $data['path'],
            $data['mapping'],
            (int) $data['offset'],
            (bool) ($data['replace_logos'] ?? false),
            [
                'match_by' => $data['match_by'] ?? 'auto',
                'on_match' => $data['on_match'] ?? 'update',
                'add_new' => $data['add_new'] ?? true,
            ],
        ));
    }

    /** Downloads all brands as CSV, in the same layout the import understands. */
    public function export()
    {
        $filename = 'brands-'.now()->format('Y-m-d-His').'.csv';

        $columns = ['Name', 'Image', 'Description', 'Page content', 'Slug', 'Meta title', 'Meta description', 'Official Website', 'Status', 'Sort order'];

        return response()->streamDownload(function () use ($columns) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // lets Excel read non-English characters correctly
            fputcsv($out, $columns);

            Brand::orderBy('sort_order')->orderBy('id')->chunk(200, function ($brands) use ($out) {
                foreach ($brands as $brand) {
                    fputcsv($out, [
                        $brand->name,
                        $brand->logo ? url(Storage::url($brand->logo)) : '',
                        $brand->description,
                        $brand->seo_content,
                        $brand->slug,
                        $brand->meta_title,
                        $brand->meta_description,
                        $brand->website,
                        $brand->status ? 'active' : 'inactive',
                        $brand->sort_order,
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
            fputcsv($out, ['Name', 'Image', 'Description', 'Page content', 'Slug', 'Meta title', 'Meta description', 'Official Website']);
            fputcsv($out, ['AKG', 'https://example.com/akg-logo.png', 'Short intro about AKG.', "# AKG Supplier in Dubai, UAE\n\n## Introduction\nText about the brand...\n\n- First point\n- Second point", 'akg', 'AKG IT Products Supplier in Dubai | Your Company', 'Enquire about AKG products in Dubai and the UAE.', 'https://www.akg.com/']);
            fclose($out);
        }, 'brands-sample.csv', ['Content-Type' => 'text/csv']);
    }
}