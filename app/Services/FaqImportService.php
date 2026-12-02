<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Faq;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * CSV import for FAQs.
 *
 * Upload -> map the CSV columns to FAQ fields -> import. The import runs in
 * small steps (importChunk, 100 rows each) that the mapping page calls one after
 * another and shows a progress bar for. No queue or cron needed.
 *
 * - A row whose question matches an existing FAQ (case-insensitive) UPDATES it,
 *   otherwise a new FAQ is created. Importing the same file twice never duplicates.
 * - Categories / Brands cells list names (or slugs) separated by commas, for example
 *   "HP, Dell, Lenovo". A name that itself contains a comma still works when it exists
 *   (the longest matching name wins). | ; and new lines also work as separators.
 *   A filled cell replaces the FAQ's ticked pages, an empty cell leaves them.
 * - Empty cells never erase existing data.
 */
class FaqImportService
{
    public const CHUNK_ROWS = 100;

    public array $systemFields = [
        'question' => 'Question (required)',
        'answer' => 'Answer (required)',
        'categories' => 'Categories (names or slugs, separated by commas)',
        'brands' => 'Brands (names or slugs, separated by commas)',
        'sort_order' => 'Sort Order',
        'status' => 'Status (active/inactive, 1/0, yes/no)',
    ];

    protected array $aliases = [
        'question' => ['q', 'faq', 'title', 'questions'],
        'answer' => ['a', 'reply', 'response', 'answers', 'description'],
        'categories' => ['category', 'category names', 'show on categories'],
        'brands' => ['brand', 'brand names', 'show on brands'],
        'sort_order' => ['order', 'position', 'sort'],
        'status' => ['active', 'enabled', 'published'],
    ];

    /** @var array<string, int[]>|null */
    protected ?array $categoryLookup = null;

    /** @var array<string, int[]>|null */
    protected ?array $brandLookup = null;

    public function guessField(string $header): ?string
    {
        $h = Str::lower(trim(str_replace(['_', '-'], ' ', $header)));

        foreach (array_keys($this->systemFields) as $field) {
            if ($h === str_replace('_', ' ', $field) || in_array($h, $this->aliases[$field] ?? [], true)) {
                return $field;
            }
        }

        return null;
    }

    protected function fuzzyField(string $header): ?string
    {
        $h = Str::lower(trim(preg_replace('/[^a-z0-9]+/i', ' ', $header)));
        $has = fn (string ...$words) => (bool) array_filter($words, fn ($w) => str_contains($h, $w));

        return match (true) {
            $has('quest') => 'question',
            $has('answer', 'reply', 'response') => 'answer',
            $has('categor') => 'categories',
            $has('brand') => 'brands',
            $has('sort', 'order', 'position') => 'sort_order',
            $has('status', 'active', 'enabled') => 'status',
            default => null,
        };
    }

    /**
     * Picks a CSV column for every FAQ field: exact names first, then keywords.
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
        $path = $file->store('imports/faqs', 'local');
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
     * @return array{created:int, updated:int, failed:int, errors:array<int,array{row:int,message:string}>, saved:array<string,int>, hidden:int, next:int, done:bool}
     */
    public function importChunk(string $path, array $mapping, int $offset): array
    {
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

        for ($i = 0; $i < $offset; $i++) {
            if (fgetcsv($handle, 0, $delimiter) === false) {
                break;
            }
        }

        $result = ['created' => 0, 'updated' => 0, 'failed' => 0, 'errors' => [], 'saved' => [], 'hidden' => 0, 'next' => $offset, 'done' => false];

        $read = 0;
        $items = [];
        while ($read < self::CHUNK_ROWS && ($raw = fgetcsv($handle, 0, $delimiter)) !== false) {
            $read++;

            if (! array_filter($raw, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }

            $row = [];
            foreach ($columns as $field => $index) {
                $row[$field] = trim($this->toUtf8((string) ($raw[$index] ?? '')));
            }

            $items[] = ['number' => $offset + $read + 1, 'row' => $row];   // spreadsheet row number (row 1 = headers)
        }

        $result['done'] = fgetcsv($handle, 0, $delimiter) === false;
        $result['next'] = $offset + $read;
        fclose($handle);

        foreach ($items as $item) {
            try {
                $outcome = $this->processRow($item['row']);
                $result[$outcome['result']]++;
                $result['hidden'] += $outcome['hidden'] ? 1 : 0;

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

    protected function processRow(array $row): array
    {
        $question = $row['question'] ?? '';
        $answer = $row['answer'] ?? '';
        $warnings = [];

        if ($question === '') {
            throw new \RuntimeException('Missing question');
        }
        if (mb_strlen($question) > 255) {
            throw new \RuntimeException('Question is longer than 255 characters ('.mb_strlen($question).')');
        }
        if (mb_strlen($answer) > 5000) {
            throw new \RuntimeException('Answer is longer than 5000 characters ('.mb_strlen($answer).')');
        }

        $existing = Faq::whereRaw('LOWER(question) = ?', [Str::lower($question)])->first();

        if (! $existing && $answer === '') {
            throw new \RuntimeException('Missing answer');
        }

        $data = ['question' => $question];

        if ($answer !== '') {
            $data['answer'] = $answer;
        }

        if (($row['sort_order'] ?? '') !== '') {
            if (ctype_digit($row['sort_order'])) {
                $data['sort_order'] = (int) $row['sort_order'];
            } else {
                $warnings[] = "Sort order \"{$row['sort_order']}\" is not a whole number, left unchanged.";
            }
        }

        if (($row['status'] ?? '') !== '') {
            $status = $this->parseStatus($row['status']);
            if ($status === null) {
                $warnings[] = "Status \"{$row['status']}\" not understood, left unchanged (use active/inactive, 1/0 or yes/no).";
            } else {
                $data['status'] = $status;
            }
        }

        if (! $existing) {
            $data['sort_order'] ??= 0;
            $data['status'] ??= true;
        }

        $categoryIds = $this->resolveNames($row['categories'] ?? '', 'category', $warnings);
        $brandIds = $this->resolveNames($row['brands'] ?? '', 'brand', $warnings);

        $faq = $existing ?? new Faq();
        $faq->forceFill($data)->save();

        $saved = array_keys(array_intersect_key($data, array_flip(['answer', 'sort_order', 'status'])));

        if ($categoryIds !== null) {
            $faq->categories()->sync($categoryIds);
            $saved[] = 'categories';
        }
        if ($brandIds !== null) {
            $faq->brands()->sync($brandIds);
            $saved[] = 'brands';
        }

        // A FAQ ticked on no category and no brand is never shown on the site.
        $hidden = $faq->categories()->doesntExist() && $faq->brands()->doesntExist();

        return [
            'result' => $existing ? 'updated' : 'created',
            'warnings' => $warnings,
            'saved' => $saved,
            'hidden' => $hidden,
        ];
    }

    /**
     * Turns "HP, Dell, Lenovo" into IDs. Returns null when the cell is empty
     * (nothing to change), or an array (possibly empty) when it was filled.
     *
     * The cell is split on commas (and | ; or new lines). A name that contains a
     * comma itself ("Laptops, Notebooks") is still found: at each position the
     * longest run of pieces that matches an existing name is taken first.
     */
    protected function resolveNames(string $cell, string $type, array &$warnings): ?array
    {
        if (trim($cell) === '') {
            return null;
        }

        $lookup = $type === 'category' ? $this->categoryLookup() : $this->brandLookup();
        $ids = [];

        foreach ($this->splitList($cell) as $segment) {
            $pieces = array_values(array_filter(array_map('trim', explode(',', $segment)), fn ($p) => $p !== ''));
            $count = count($pieces);

            for ($i = 0; $i < $count;) {
                $matched = false;

                for ($j = $count; $j > $i; $j--) {
                    $candidate = implode(', ', array_slice($pieces, $i, $j - $i));
                    $found = $lookup[$this->normaliseName($candidate)] ?? null;

                    if ($found !== null) {
                        if (count($found) > 1) {
                            $warnings[] = ucfirst($type)." \"{$candidate}\" matches ".count($found).' entries, all were ticked. Use "Parent > Child" or the slug to be exact.';
                        }

                        $ids = array_merge($ids, $found);
                        $i = $j;
                        $matched = true;
                        break;
                    }
                }

                if (! $matched) {
                    $warnings[] = ucfirst($type)." \"{$pieces[$i]}\" not found, skipped. Create it first, or fix the spelling.";
                    $i++;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    protected function splitList(string $cell): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[|;\r\n]+/', $cell) ?: [])));
    }

    protected function normaliseName(string $name): string
    {
        $name = Str::lower(trim($name));
        $name = preg_replace('/\s*(>|›|»|\/)\s*/u', ' > ', $name);
        $name = preg_replace('/\s*,\s*/u', ', ', $name);

        return preg_replace('/\s+/u', ' ', $name);
    }

    /** name / slug / "parent > name" => category ids. */
    protected function categoryLookup(): array
    {
        if ($this->categoryLookup !== null) {
            return $this->categoryLookup;
        }

        $lookup = [];
        $add = function (string $key, int $id) use (&$lookup) {
            $key = $this->normaliseName($key);
            if ($key !== '' && ! in_array($id, $lookup[$key] ?? [], true)) {
                $lookup[$key][] = $id;
            }
        };

        foreach (Category::with('parent')->get() as $category) {
            $add($category->name, $category->id);
            $add($category->slug, $category->id);
            if ($category->parent) {
                $add($category->parent->name.' > '.$category->name, $category->id);
            }
        }

        return $this->categoryLookup = $lookup;
    }

    /** name / slug => brand ids. */
    protected function brandLookup(): array
    {
        if ($this->brandLookup !== null) {
            return $this->brandLookup;
        }

        $lookup = [];
        foreach (Brand::get(['id', 'name', 'slug']) as $brand) {
            foreach ([$brand->name, $brand->slug] as $key) {
                $key = $this->normaliseName((string) $key);
                if ($key !== '' && ! in_array($brand->id, $lookup[$key] ?? [], true)) {
                    $lookup[$key][] = $brand->id;
                }
            }
        }

        return $this->brandLookup = $lookup;
    }

    protected function parseStatus(string $value): ?bool
    {
        return match (Str::lower(trim($value))) {
            '1', 'true', 'yes', 'y', 'active', 'enabled', 'on', 'published' => true,
            '0', 'false', 'no', 'n', 'inactive', 'disabled', 'off', 'draft' => false,
            default => null,
        };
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