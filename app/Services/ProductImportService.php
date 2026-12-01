<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductImport;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sections 26-29: CSV import with column mapping, validation, batched
 * processing, and per-row error reporting. This service does the actual
 * row-by-row work; ProcessProductImportChunk (a queued job) calls it in
 * batches of ~100 rows so a 5,000-row CSV never runs in a single request
 * on shared hosting.
 */
class ProductImportService
{
    public array $systemFields = [
        'id' => 'Product ID (existing product ID, e.g. from an export)',
        'name' => 'Product Name',
        'sku' => 'SKU',
        'model_number' => 'Model Number',
        'short_description' => 'Short Description',
        'description' => 'Description',
        'seo_title' => 'SEO Title',
        'seo_description' => 'SEO Description',
        'brand' => 'Brand (must already exist)',
        'category' => 'Category (must already exist)',
        'price' => 'Price',
        'price_type' => 'Price Type (fixed/sale/on_request)',
        'stock' => 'Stock Quantity',
        'images' => 'Image URLs (comma-separated)',
    ];

    /** What an existing product can be recognised by. */
    public const MATCH_FIELDS = [
        'sku' => 'SKU',
        'id' => 'Product ID',
        'name' => 'Product Name',
        'model_number' => 'Model Number',
        'none' => "Don't match - always add as new",
    ];

    /** Other column names recognised automatically on the mapping screen. */
    protected array $aliases = [
        'id' => ['id', 'product id'],
        'name' => ['name', 'product name', 'title'],
        'sku' => ['sku'],
        'model_number' => ['model number', 'model', 'mpn', 'part number'],
        'short_description' => ['short description', 'short discription'],
        'description' => ['description', 'discription', 'full description'],
        'seo_title' => ['seo title', 'meta title'],
        'seo_description' => ['seo description', 'meta description'],
        'brand' => ['brand', 'brands'],
        'category' => ['category', 'categories'],
        'price' => ['price', 'regular price'],
        'price_type' => ['price type'],
        'stock' => ['stock', 'stock quantity', 'quantity'],
        'images' => ['images', 'image', 'image urls', 'image url'],
    ];

    public function __construct(protected ImageService $images)
    {
    }

    /**
     * Picks a CSV column for each product field by name (case-insensitive, "_" and
     * "-" count as spaces). Each field and each column is used once.
     *
     * @return array<string,string>  field => header
     */
    public function autoMapping(array $headers): array
    {
        $map = [];

        foreach ($headers as $header) {
            $h = Str::lower(trim(str_replace(['_', '-'], ' ', ltrim((string) $header, "\xEF\xBB\xBF"))));

            foreach ($this->aliases as $field => $names) {
                if (! isset($map[$field]) && in_array($h, $names, true)) {
                    $map[$field] = $header;
                    break;
                }
            }
        }

        return $map;
    }

    /** Cleans the "if the product already exists" choices made on the mapping screen. */
    public function normaliseOptions(?array $options): array
    {
        $options ??= [];

        return [
            'match_by' => array_key_exists($options['match_by'] ?? '', self::MATCH_FIELDS) ? $options['match_by'] : 'sku',
            'on_match' => in_array($options['on_match'] ?? '', ['update', 'rewrite'], true) ? $options['on_match'] : 'update',
            'add_new' => (bool) ($options['add_new'] ?? true),
        ];
    }

    protected function findExisting(array $row, string $matchBy): ?Product
    {
        $value = trim((string) ($row[$matchBy] ?? ''));

        if ($value === '' || $matchBy === 'none') {
            return null;
        }

        return match ($matchBy) {
            'id' => ctype_digit($value) ? Product::find((int) $value) : null,
            'name' => Product::whereRaw('LOWER(name) = ?', [Str::lower($value)])->orderBy('id')->first(),
            'sku', 'model_number' => Product::where($matchBy, $value)->orderBy('id')->first(),
            default => null,
        };
    }

    public function handleUpload(\Illuminate\Http\UploadedFile $file): array
    {
        $path = $file->store('imports', 'local');
        $fullPath = Storage::disk('local')->path($path);

        $handle = fopen($fullPath, 'r');
        $headers = array_map([$this, 'toUtf8'], fgetcsv($handle));

        $sampleRows = [];
        for ($i = 0; $i < 3; $i++) {
            $row = fgetcsv($handle);
            if ($row === false) {
                break;
            }
            $sampleRows[] = array_map([$this, 'toUtf8'], $row);
        }

        fclose($handle);

        return [
            'path' => $path,
            'headers' => $headers,
            'sampleRows' => $sampleRows,
        ];
    }

    public function countRows(string $path): int
    {
        $fullPath = Storage::disk('local')->path($path);
        $handle = fopen($fullPath, 'r');
        fgetcsv($handle);

        $count = 0;
        while (fgetcsv($handle) !== false) {
            $count++;
        }

        fclose($handle);

        return $count;
    }

    public function readChunk(string $path, array $headers, array $mapping, int $offset, int $limit): array
    {
        $fullPath = Storage::disk('local')->path($path);
        $handle = fopen($fullPath, 'r');
        fgetcsv($handle);

        for ($i = 0; $i < $offset; $i++) {
            if (fgetcsv($handle) === false) {
                fclose($handle);
                return [];
            }
        }

        $rows = [];
        for ($i = 0; $i < $limit; $i++) {
            $raw = fgetcsv($handle);
            if ($raw === false) {
                break;
            }

            $row = [];
            foreach ($mapping as $systemField => $csvColumn) {
                if ($csvColumn === null || $csvColumn === '' || str_starts_with((string) $systemField, '_')) {
                    continue;   // "_options" holds the import settings, not a column
                }
                $columnIndex = array_search($csvColumn, $headers, true);
                $value = $columnIndex !== false ? trim((string) ($raw[$columnIndex] ?? '')) : null;
                $row[$systemField] = $this->toUtf8($value);
            }

            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    protected function toUtf8(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');

        if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        return mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }

    /**
     * Processes one row. Returns:
     *   ['result' => 'imported'|'updated', 'warnings' => string[]]
     * on success (the row's core data was valid — warnings list any
     * individual image URLs that failed but didn't block the product
     * itself), or throws for a genuine row failure (missing name,
     * invalid price).
     *
     * Brand/Category are auto-created when they don't already exist,
     * rather than failing the row — see the note above processRow's
     * brand/category lookups.
     *
     * Image failures are DELIBERATELY non-fatal to the row: a CSV with
     * 10 image URLs per product where 1 is broken should still import
     * the product with its other 9 images, not fail the whole row.
     */
    public function processRow(array $row, array $options = []): array
    {
        $options = $this->normaliseOptions($options);
        $rewrite = $options['on_match'] === 'rewrite';

        if (empty($row['name'])) {
            throw new \RuntimeException('Missing product name');
        }

        // Is this product already in the database? (by SKU, ID, name or model number)
        $existing = $this->findExisting($row, $options['match_by']);

        if (! $existing && ! $options['add_new']) {
            $label = self::MATCH_FIELDS[$options['match_by']] ?? $options['match_by'];

            return ['result' => 'skipped', 'warnings' => ["Skipped: no existing product with this {$label} (adding new products is switched off)."]];
        }

        // Brand/category are auto-created if they don't already exist,
        // matched case-insensitively so "Dell" and "dell" in different
        // rows resolve to the same record rather than creating duplicates.
        $brandId = null;
        if (! empty($row['brand'])) {
            $brand = Brand::whereRaw('LOWER(name) = ?', [Str::lower($row['brand'])])->first();

            if (! $brand) {
                $brand = Brand::create([
                    'name' => $row['brand'],
                    'slug' => $this->uniqueSlug(Brand::class, $row['brand']),
                    'status' => true,
                ]);
            }

            $brandId = $brand->id;
        }

        $categoryId = null;
        if (! empty($row['category'])) {
            $category = Category::whereRaw('LOWER(name) = ?', [Str::lower($row['category'])])->first();

            if (! $category) {
                $category = Category::create([
                    'name' => $row['category'],
                    'slug' => $this->uniqueSlug(Category::class, $row['category']),
                    'status' => true,
                ]);
            }

            $categoryId = $category->id;
        }

        if (! empty($row['price']) && ! is_numeric($row['price'])) {
            throw new \RuntimeException("Invalid price: {$row['price']}");
        }

        // Each image URL is independent — one bad link among many doesn't
        // sink the whole row. Failures are collected as warnings, not
        // thrown, so the product still saves with whatever DID download.
        $downloadedImages = [];
        $warnings = [];

        // Update keeps a product's current images (so importing the same file again does not
        // pile up copies); Rewrite and new products download the images from the row.
        $wantImages = ! $existing || $rewrite || $existing->images()->doesntExist();

        if (! empty($row['images']) && $wantImages) {
            $imageDeadline = microtime(true) + 40;   // slow image links must not block one product forever

            foreach (array_filter(array_map('trim', explode(',', $row['images']))) as $url) {
                if (microtime(true) > $imageDeadline) {
                    $warnings[] = "Image skipped (time limit for this product reached): {$url}";
                    continue;
                }

                try {
                    $downloadedImages[] = $this->images->downloadFromUrl($url, 'products/import');
                } catch (Throwable $e) {
                    $warnings[] = "Image skipped ({$url}): {$e->getMessage()}";
                }
            }
        }

        $sku = $row['sku'] ?? null;

        if ($sku !== null && $sku !== '') {
            $taken = Product::where('sku', $sku)->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->first();

            if ($taken) {
                throw new \RuntimeException("SKU {$sku} is already used by another product (ID {$taken->id}).");
            }
        }

        $data = array_filter([
            'name' => $row['name'],
            'slug' => Str::slug($row['name']).($existing ? '' : '-'.Str::lower(Str::random(4))),
            'sku' => $sku,
            'model_number' => $row['model_number'] ?? null,
            'short_description' => $row['short_description'] ?? null,
            'description' => $row['description'] ?? null,
            // DB columns are varchar(255); trim so one long cell can't fail the row.
            'meta_title' => isset($row['seo_title']) ? mb_substr($row['seo_title'], 0, 255) : null,
            'meta_description' => isset($row['seo_description']) ? mb_substr($row['seo_description'], 0, 255) : null,
            'brand_id' => $brandId,
            'category_id' => $categoryId,
            'price' => $row['price'] ?? null,
            // Defaults only for NEW products: an update must not reset an existing price type or stock.
            'price_type' => $row['price_type'] ?? ($existing ? null : 'on_request'),
            'stock' => $row['stock'] ?? ($existing ? null : 0),
        ], fn ($v) => $v !== null && $v !== '');

        // Rewrite: a mapped column that is empty in the CSV clears the product's current value.
        if ($existing && $rewrite) {
            $blank = fn (string $key) => array_key_exists($key, $row) && ($row[$key] === null || $row[$key] === '');

            foreach (['model_number', 'short_description', 'description', 'price', 'sku'] as $field) {
                if ($blank($field)) {
                    $data[$field] = null;
                }
            }
            foreach (['seo_title' => 'meta_title', 'seo_description' => 'meta_description'] as $key => $column) {
                if ($blank($key)) {
                    $data[$column] = null;
                }
            }
            if ($blank('brand')) {
                $data['brand_id'] = null;
            }
            if ($blank('category')) {
                $data['category_id'] = null;
            }
            if ($blank('stock')) {
                $data['stock'] = 0;
            }
        }

        if ($existing) {
            unset($data['slug']);
            $existing->update($data);
            $product = $existing;
            $result = 'updated';
        } else {
            $data['status'] = true;
            $data['stock_status'] = 'in_stock';
            $data['condition'] = 'new';
            $product = Product::create($data);
            $result = 'imported';
        }

        // Rewrite: the images downloaded from the CSV replace the old ones (only when at least one
        // downloaded, so a broken link never leaves a product without pictures).
        if ($existing && $rewrite && $downloadedImages) {
            foreach ($product->images as $old) {
                $this->images->delete($old->image);
                $old->delete();
            }
        }

        $existingImageCount = $product->images()->count();

        foreach ($downloadedImages as $index => $image) {
            ProductImage::create([
                'product_id' => $product->id,
                'image' => $image['path'],
                'alt_text' => $product->name,
                'sort_order' => $existingImageCount + $index,
                'is_primary' => $existingImageCount === 0 && $index === 0,
            ]);
        }

        return ['result' => $result, 'warnings' => $warnings];
    }

    /**
     * Generates a unique slug for an auto-created Brand/Category, so two
     * different rows with names that slugify to the same thing (e.g.
     * "HP" and "H.P.") don't collide on the unique slug constraint.
     */
    protected function uniqueSlug(string $modelClass, string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $i = 1;

        while ($modelClass::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    public function writeErrorCsv(ProductImport $import): string
    {
        $path = "imports/errors/{$import->id}.csv";
        $handle = fopen('php://temp', 'w');
        fputcsv($handle, ['Row', 'Error']);

        foreach ($import->errors ?? [] as $error) {
            fputcsv($handle, [$error['row'], $error['message']]);
        }

        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        Storage::disk('local')->put($path, $content);

        return $path;
    }
}