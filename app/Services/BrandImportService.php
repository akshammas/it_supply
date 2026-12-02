<?php

namespace App\Services;

use App\Models\Brand;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * CSV import for brands.
 *
 * Upload -> map the CSV columns to brand fields -> import. The import is done
 * in small steps (importChunk, ~20 rows each) that the mapping page calls one
 * after another and shows a progress bar for, so 500+ brands with logos work on
 * shared hosting without a queue or cron. Logos of one step download in parallel.
 *
 * - With a slug column: a row updates the brand that has that slug, or creates a
 *   new one. Without a slug: it matches the brand name (case-insensitive).
 * - Empty cells never erase existing data.
 * - A brand that already has a logo keeps it unless "replace logos" is ticked.
 */
class BrandImportService
{
    public const CHUNK_ROWS = 20;

    public array $systemFields = [
        'name' => 'Brand Name (required)',
        'slug' => 'Slug',
        'logo' => 'Logo / Image (direct image URL)',
        'website' => 'Official Website',
        'description' => 'Description',
        'seo_content' => 'Page Content (shown below the products)',
        'meta_title' => 'SEO Title (meta title)',
        'meta_description' => 'SEO Description (meta description)',
        'status' => 'Status (active/inactive, 1/0, yes/no)',
        'sort_order' => 'Sort Order',
    ];

    /** Other column names recognised automatically on the mapping screen. */
    protected array $aliases = [
        'name' => ['brand', 'brand name', 'brands', 'title'],
        'logo' => ['logo url', 'image', 'images', 'image url', 'image link', 'logos', 'brand logo', 'brand image'],
        'website' => ['url', 'website url', 'site', 'official website', 'official site'],
        'description' => ['short description', 'about'],
        'seo_content' => ['page content', 'content', 'long description'],
        'meta_title' => ['seo title'],
        'meta_description' => ['seo description'],
        'status' => ['active', 'enabled', 'published'],
        'sort_order' => ['order', 'position', 'sort'],
    ];

    /** Exact name / alias match only. */
    public function guessField(string $header): ?string
    {
        // Headers are often misspelt ("Discription"), so normalise that first.
        $h = Str::lower(trim(str_replace(['_', '-'], ' ', $header)));
        $h = str_replace('discription', 'description', $h);

        foreach (array_keys($this->systemFields) as $field) {
            if ($h === str_replace('_', ' ', $field) || in_array($h, $this->aliases[$field] ?? [], true)) {
                return $field;
            }
        }

        return null;
    }

    /** Looser match on keywords ("Brand Images", "Logo link", "Meta Desc", "Site URL"...). */
    protected function fuzzyField(string $header): ?string
    {
        $h = Str::lower(trim(preg_replace('/[^a-z0-9]+/i', ' ', $header)));
        $h = str_replace('discription', 'description', $h);
        $has = fn (string ...$words) => (bool) array_filter($words, fn ($w) => str_contains($h, $w));

        return match (true) {
            $has('logo', 'image', 'photo', 'picture', 'thumbnail') => 'logo',
            $has('website', 'url', 'link', 'domain') => 'website',
            $has('meta', 'seo') && $has('title') => 'meta_title',
            $has('meta', 'seo') && $has('desc') => 'meta_description',
            $has('content', 'body') => 'seo_content',
            $has('desc') => 'description',
            $has('slug') => 'slug',
            $has('status', 'active', 'enabled') => 'status',
            $has('sort', 'order', 'position') => 'sort_order',
            $has('name', 'brand') => 'name',
            default => null,
        };
    }

    /**
     * Picks a CSV column for every brand field: exact names first, then keyword
     * matches. Each field and each column is used once.
     *
     * @return array<string,string>  field => header
     */
    public function autoMapping(array $headers): array
    {
        $map = [];
        $used = [];

        foreach ([false, true] as $fuzzy) {
            foreach ($headers as $header) {
                if (isset($used[$header]) || $header === '') {
                    continue;
                }
                $field = $fuzzy ? $this->fuzzyField($header) : $this->guessField($header);
                if ($field && ! isset($map[$field])) {
                    $map[$field] = $header;
                    $used[$header] = true;
                }
            }
        }

        return $map;
    }

    /** Stores the upload and returns its headers, a few sample rows and the row count. */
    public function handleUpload(UploadedFile $file): array
    {
        $path = $file->store('imports/brands', 'local');
        $full = Storage::disk('local')->path($path);

        $handle = fopen($full, 'r');
        $delimiter = $this->detectDelimiter($handle);
        $headers = $this->headerRow($handle, $delimiter);

        $samples = [];
        $total = 0;
        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            if (! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            $total++;
            if (count($samples) < 3) {
                $samples[] = $this->cleanRow($row);
            }
        }
        fclose($handle);

        return ['path' => $path, 'headers' => $headers, 'sampleRows' => $samples, 'total' => $total];
    }

    /**
     * Imports up to CHUNK_ROWS rows starting at CSV record $offset.
     *
     * @return array{created:int, updated:int, failed:int, errors:array<int,array{row:int,message:string}>, next:int, done:bool}
     */
    public function importChunk(string $path, array $mapping, int $offset, bool $replaceLogos = false, array $options = []): array
    {
        $options = $this->normaliseOptions($options);
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');

        $full = Storage::disk('local')->path($path);
        $handle = fopen($full, 'r');
        $delimiter = $this->detectDelimiter($handle);
        $headers = $this->headerRow($handle, $delimiter);

        $columns = [];
        foreach ($mapping as $field => $header) {
            if ($header === null || $header === '' || ! isset($this->systemFields[$field])) {
                continue;
            }
            $index = array_search($header, $headers, true);
            if ($index !== false) {
                $columns[$field] = $index;
            }
        }

        // Skip the records that earlier steps already handled.
        for ($i = 0; $i < $offset; $i++) {
            if (fgetcsv($handle, 0, $delimiter) === false) {
                break;
            }
        }

        $result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => [], 'saved' => [], 'next' => $offset, 'done' => false];

        // 1) Read this step's rows.
        $items = [];
        $read = 0;
        while ($read < self::CHUNK_ROWS && ($raw = fgetcsv($handle, 0, $delimiter)) !== false) {
            $read++;
            $rowNumber = $offset + $read + 1;   // spreadsheet row number (row 1 = headers)

            if (! array_filter($raw, fn ($v) => trim((string) $v) !== '')) {
                continue;   // empty line
            }

            $row = [];
            foreach ($columns as $field => $index) {
                $row[$field] = trim($this->toUtf8((string) ($raw[$index] ?? '')));
            }

            $items[] = ['number' => $rowNumber, 'row' => $row];
        }

        $result['done'] = fgetcsv($handle, 0, $delimiter) === false;   // nothing left after this step
        $result['next'] = $offset + $read;
        fclose($handle);

        // 2) Find which rows need a logo and download them all at the same time.
        foreach ($items as &$item) {
            $item['existing'] = $this->findExisting($item['row'], $options['match_by']);
            // Cells sometimes hold several links; the first one is used.
            if (($item['row']['logo'] ?? '') !== '' && preg_match('#https?://[^\s,|"\']+#i', $item['row']['logo'], $m)) {
                $item['row']['logo'] = $m[0];
            }
            $url = $item['row']['logo'] ?? '';
            // Rewrite always replaces the logo when the file has a new one.
            $replace = $replaceLogos || $options['on_match'] === 'rewrite';
            $skipRow = ! $item['existing'] && ! $options['add_new'];
            $item['needsLogo'] = ! $skipRow && $url !== '' && (! $item['existing'] || ! $item['existing']->logo || $replace);
        }
        unset($item);

        $logos = $this->downloadLogos(array_values(array_unique(array_filter(array_map(
            fn ($it) => $it['needsLogo'] ? $it['row']['logo'] : null,
            $items
        )))));

        // 3) Save the brands.
        foreach ($items as $item) {
            try {
                if (! $item['existing'] && ! $options['add_new']) {
                    $result['skipped']++;
                    $result['errors'][] = ['row' => $item['number'], 'message' => 'Skipped: "'.($item['row']['name'] ?? '').'" is not in your brands yet (adding new brands is turned off).'];
                    continue;
                }

                $logo = $item['needsLogo'] ? ($logos[$item['row']['logo']] ?? ['error' => 'no response']) : null;
                $outcome = $this->processRow($item['row'], $item['existing'], $logo, $options['on_match'] === 'rewrite');
                $result[$outcome['result']]++;
                foreach ($outcome['saved'] as $field) {
                    $result['saved'][$field] = ($result['saved'][$field] ?? 0) + 1;
                }

                foreach ($outcome['warnings'] as $warning) {
                    $result['errors'][] = ['row' => $item['number'], 'message' => $warning];
                }
            } catch (Throwable $e) {
                $result['failed']++;
                $result['errors'][] = ['row' => $item['number'], 'message' => $e->getMessage()];
            }
        }

        if ($result['done']) {
            Storage::disk('local')->delete($path);
        }

        return $result;
    }

    /**
     * Cleans the "if a brand already exists" choices; anything unknown falls back to the safe default
     * (match by slug when the file has one, otherwise by name; update, never clear data; add new brands).
     */
    public function normaliseOptions(array $options): array
    {
        $matchBy = in_array($options['match_by'] ?? 'auto', ['auto', 'name', 'slug', 'none'], true) ? ($options['match_by'] ?? 'auto') : 'auto';
        $addNew = ! array_key_exists('add_new', $options)
            || filter_var($options['add_new'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) !== false;

        return [
            'match_by' => $matchBy,
            'on_match' => ($options['on_match'] ?? 'update') === 'rewrite' ? 'rewrite' : 'update',
            // Without matching every row is new, so "add new" cannot be off.
            'add_new' => $matchBy === 'none' ? true : $addNew,
        ];
    }

    protected function findExisting(array $row, string $matchBy = 'auto'): ?Brand
    {
        $name = $row['name'] ?? '';
        if ($name === '' || $matchBy === 'none') {
            return null;
        }

        $slug = ! empty($row['slug']) ? Str::slug($row['slug']) : '';

        if ($matchBy === 'slug') {
            // The Slug column, or the slug the name would get when the cell is blank.
            return Brand::where('slug', $slug !== '' ? $slug : Str::slug($name))->first();
        }

        // "auto": a slug identifies a brand exactly; names can legitimately repeat in a file.
        if ($matchBy === 'auto' && $slug !== '') {
            return Brand::where('slug', $slug)->first();
        }

        return Brand::whereRaw('LOWER(name) = ?', [Str::lower($name)])->first();
    }

    protected function processRow(array $row, ?Brand $existing, ?array $logo, bool $rewrite = false): array
    {
        $name = $row['name'] ?? '';
        if ($name === '') {
            throw new \RuntimeException('Missing brand name');
        }

        $warnings = [];
        $data = ['name' => mb_substr($name, 0, 255)];

        foreach (['description', 'seo_content'] as $field) {
            if (($row[$field] ?? '') !== '') {
                $data[$field] = $row[$field];
            }
        }
        foreach (['meta_title', 'meta_description'] as $field) {
            if (($row[$field] ?? '') !== '') {
                $data[$field] = mb_substr($row[$field], 0, 255);
            }
        }

        if (($row['website'] ?? '') !== '') {
            $site = $row['website'];
            $data['website'] = mb_substr(preg_match('#^https?://#i', $site) ? $site : 'https://'.$site, 0, 255);
        }

        if (($row['status'] ?? '') !== '') {
            $status = $this->parseStatus($row['status']);
            if ($status === null) {
                $warnings[] = "Status \"{$row['status']}\" not understood, left unchanged (use active/inactive, 1/0 or yes/no).";
            } else {
                $data['status'] = $status;
            }
        }

        if (($row['sort_order'] ?? '') !== '') {
            if (ctype_digit($row['sort_order'])) {
                $data['sort_order'] = (int) $row['sort_order'];
            } else {
                $warnings[] = "Sort order \"{$row['sort_order']}\" is not a whole number, left unchanged.";
            }
        }

        // Rewrite: a column that is in the mapping but empty in this row clears the saved value
        // (name, slug, logo, status and sort order are never cleared).
        if ($existing && $rewrite) {
            foreach (['description', 'seo_content', 'meta_title', 'meta_description', 'website'] as $field) {
                if (array_key_exists($field, $row) && ($row[$field] ?? '') === '') {
                    $data[$field] = null;
                }
            }
        }

        $slugGiven = ! empty($row['slug']) ? Str::slug($row['slug']) : '';

        if (! $existing) {
            $data['slug'] = $this->uniqueSlug($slugGiven !== '' ? $slugGiven : Str::slug($name));
            $data['status'] ??= true;

            $sameName = Brand::whereRaw('LOWER(name) = ?', [Str::lower($name)])->first();
            if ($sameName) {
                $warnings[] = "Another brand named \"{$sameName->name}\" already exists (slug: {$sameName->slug}). Check for a duplicate.";
            }
        }

        // Logo (optional). A bad or slow link never stops the brand itself being saved.
        $newLogo = null;
        if ($logo !== null) {
            if (isset($logo['path'])) {
                $newLogo = $logo['path'];
                $data['logo'] = $newLogo;
            } else {
                $warnings[] = 'Logo skipped: '.($logo['error'] ?? 'unknown error');
            }
        }

        if ($existing) {
            $oldLogo = $existing->logo;
            $existing->forceFill($data)->save();

            if ($newLogo && $oldLogo && $oldLogo !== $newLogo) {
                Storage::disk('public')->delete($oldLogo);
            }

            return ['result' => 'updated', 'warnings' => $warnings, 'saved' => $this->savedFields($data)];
        }

        (new Brand)->forceFill($data)->save();

        return ['result' => 'created', 'warnings' => $warnings, 'saved' => $this->savedFields($data)];
    }

    /** Which importable fields this row actually saved (shown as totals after the import). */
    protected function savedFields(array $data): array
    {
        return array_values(array_intersect(
            ['logo', 'website', 'description', 'seo_content', 'meta_title', 'meta_description', 'status', 'sort_order'],
            array_keys(array_filter($data, fn ($v) => $v !== null))
        ));
    }

    /**
     * Downloads logo URLs at the same time and saves each valid image.
     *
     * @return array<string, array{path?: string, error?: string}>   keyed by URL
     */
    protected function downloadLogos(array $urls): array
    {
        $out = [];
        $valid = [];

        foreach ($urls as $url) {
            try {
                $this->assertPublicUrl($url);
                $valid[] = $url;
            } catch (Throwable $e) {
                $out[$url] = ['error' => $e->getMessage()];
            }
        }

        if (! $valid) {
            return $out;
        }

        $responses = Http::pool(function (Pool $pool) use ($valid) {
            foreach ($valid as $i => $url) {
                $pool->as('u'.$i)
                    ->connectTimeout(5)->timeout(12)
                    ->withHeaders([
                        // Some sites refuse requests that don't look like a browser.
                        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36',
                        'Accept' => 'image/avif,image/webp,image/png,image/jpeg,image/*;q=0.8,*/*;q=0.5',
                    ])
                    ->withOptions([
                        'allow_redirects' => [
                            'max' => 3,
                            'protocols' => ['http', 'https'],
                            'on_redirect' => fn ($request, $response, $uri) => $this->assertPublicUrl((string) $uri),
                        ],
                    ])
                    ->get($url);
            }
        });

        foreach ($valid as $i => $url) {
            $response = $responses['u'.$i] ?? null;

            try {
                if (! $response instanceof Response) {
                    $reason = $response instanceof Throwable ? $response->getMessage() : 'no response';
                    throw new \RuntimeException("could not download ({$reason})");
                }

                $out[$url] = ['path' => $this->storeLogo($response, $url)];
            } catch (Throwable $e) {
                $out[$url] = ['error' => $e->getMessage()];
            }
        }

        return $out;
    }

    protected function storeLogo(Response $response, string $url): string
    {
        if (! $response->successful()) {
            throw new \RuntimeException("could not download (HTTP {$response->status()}): {$url}");
        }

        $body = $response->body();

        if ($body === '' || strlen($body) > 3 * 1024 * 1024) {
            throw new \RuntimeException("empty or too large (max 3 MB): {$url}");
        }

        $info = @getimagesizefromstring($body);
        $extensions = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

        if ($info === false || ! isset($extensions[$info[2]])) {
            throw new \RuntimeException("not a JPG, PNG, GIF or WebP image: {$url}");
        }

        if (($info[0] * $info[1]) > 16_000_000) {
            throw new \RuntimeException("image is too large: {$url}");
        }

        $path = 'brands/'.Str::uuid().'.'.$extensions[$info[2]];
        Storage::disk('public')->put($path, $body);

        return $path;
    }

    /** Refuse URLs that point at this server or a private network. */
    protected function assertPublicUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim($parts['host'] ?? '', '[]');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new \RuntimeException("only http/https links are allowed: {$url}");
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if (! $ips) {
            throw new \RuntimeException("could not resolve host: {$host}");
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \RuntimeException("link points to a private address and was blocked: {$url}");
            }
        }
    }

    protected function parseStatus(string $value): ?bool
    {
        return match (Str::lower(trim($value))) {
            '1', 'true', 'yes', 'y', 'active', 'enabled', 'on', 'published' => true,
            '0', 'false', 'no', 'n', 'inactive', 'disabled', 'off', 'draft' => false,
            default => null,
        };
    }

    protected function uniqueSlug(string $base): string
    {
        $base = $base !== '' ? $base : 'brand';
        $slug = $base;
        $i = 2;

        while (Brand::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    protected function headerRow($handle, string $delimiter): array
    {
        $headers = $this->cleanRow(fgetcsv($handle, 0, $delimiter) ?: []);
        if ($headers) {
            $headers[0] = trim(ltrim($headers[0], "\xEF\xBB\xBF"));
        }

        return $headers;
    }

    /** Excel in some countries saves CSV with ; or tab instead of a comma. */
    protected function detectDelimiter($handle): string
    {
        $line = (string) fgets($handle);
        rewind($handle);

        $best = ',';
        $max = 0;
        foreach ([',', ';', "\t"] as $d) {
            $count = substr_count($line, $d);
            if ($count > $max) {
                $max = $count;
                $best = $d;
            }
        }

        return $best;
    }

    protected function cleanRow(array $row): array
    {
        return array_map(fn ($v) => trim($this->toUtf8((string) $v)), $row);
    }

    protected function toUtf8(string $value): string
    {
        if ($value === '' || mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1252');

        return $converted !== false && mb_check_encoding($converted, 'UTF-8')
            ? $converted
            : mb_convert_encoding($value, 'UTF-8', 'UTF-8');
    }
}