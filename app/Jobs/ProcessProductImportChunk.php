<?php

namespace App\Jobs;

use App\Models\ProductImport;
use App\Services\ProductImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Processes a product CSV in small, time-limited steps so it works on shared
 * hosting (no always-running worker, killed long processes, small time limits):
 *
 *  - A job works for about $timeBudget seconds, saves its progress after EVERY
 *    row, then queues the next job from the exact next row.
 *  - If a job's process is killed (timeout, out of memory), the queue notices
 *    after retry_after seconds and calls failed(). failed() skips the row that
 *    was being processed, records it in the error list and carries on, instead
 *    of leaving the import stuck on "processing" forever.
 *
 * On Hostinger the queue is drained by the cron job (see routes/console.php).
 * Set DB_QUEUE_RETRY_AFTER=300 in .env so a slow but alive job is never taken
 * over by a second worker.
 */
class ProcessProductImportChunk implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $chunkSize = 100;   // most rows read per job
    protected int $timeBudget = 40;   // seconds of row work per job, then the next job continues
    protected int $maxCrashes = 5;    // crashed jobs tolerated per import before it is marked failed

    public int $tries = 1;
    public int $timeout = 120;        // must stay below DB_QUEUE_RETRY_AFTER

    public function __construct(protected int $importId, protected int $offset)
    {
    }

    public function handle(ProductImportService $service): void
    {
        @set_time_limit(0);
        @ini_set('memory_limit', '512M');   // resizing big product photos needs headroom

        $started = microtime(true);
        $import = ProductImport::find($this->importId);

        if (! $import || in_array($import->status, ['completed', 'failed'], true)) {
            return;
        }

        $import->update(['status' => 'processing']);

        $handle = fopen(Storage::disk('local')->path($import->file_path), 'r');
        $headers = fgetcsv($handle);
        fclose($handle);

        $rows = $service->readChunk($import->file_path, $headers, $import->column_mapping, $this->offset, $this->chunkSize);

        $options = $import->column_mapping['_options'] ?? [];   // how to treat products that already exist

        $errors = $import->errors ?? [];
        $imported = $import->imported_count;
        $updated = $import->updated_count;
        $failed = $import->failed_count;
        $done = 0;

        foreach ($rows as $i => $row) {
            $rowNumber = $this->offset + $i + 2;   // spreadsheet row number (row 1 = headers)

            try {
                $outcome = $service->processRow($row, $options);

                if ($outcome['result'] === 'imported') {
                    $imported++;
                } elseif ($outcome['result'] === 'updated') {
                    $updated++;
                }   // 'skipped' rows are only listed in the notes

                foreach ($outcome['warnings'] as $warning) {
                    $errors[] = ['row' => $rowNumber, 'message' => $this->sanitizeMessage($warning)];
                }
            } catch (Throwable $e) {
                $failed++;
                $errors[] = ['row' => $rowNumber, 'message' => $this->sanitizeMessage($e->getMessage())];
            }

            $done++;

            // Saved after every row: a crash can lose at most the row in progress.
            $import->update([
                'processed_rows' => $this->offset + $done,
                'imported_count' => $imported,
                'updated_count' => $updated,
                'failed_count' => $failed,
                'errors' => $errors,
            ]);

            if (microtime(true) - $started > $this->timeBudget) {
                break;
            }
        }

        $next = $this->offset + $done;

        if ($done === 0 || $next >= $import->total_rows) {
            $this->finish($import->fresh(), $service);
        } else {
            self::dispatch($this->importId, $next);
        }
    }

    /**
     * Called by the queue when this job fails or its process was killed.
     * The row that was in progress is skipped and the import continues.
     */
    public function failed(Throwable $e): void
    {
        $import = ProductImport::find($this->importId);

        if (! $import || in_array($import->status, ['completed', 'failed'], true)) {
            return;
        }

        $errors = $import->errors ?? [];
        $row = $import->processed_rows;   // 0-based index of the row that was being processed

        $key = "product-import-{$this->importId}-crashes";
        Cache::add($key, 0, now()->addDay());
        $crashes = (int) Cache::increment($key);

        if ($crashes > $this->maxCrashes) {
            $errors[] = ['row' => $row + 2, 'message' => 'Import stopped: the process kept crashing here. Check for very large images or slow image links in the CSV.'];
            $import->update(['status' => 'failed', 'errors' => $errors]);

            return;
        }

        $errors[] = ['row' => $row + 2, 'message' => 'Skipped: the import process stopped while handling this row (usually a very large image or a timeout).'];

        $import->update([
            'processed_rows' => $row + 1,
            'failed_count' => $import->failed_count + 1,
            'errors' => $errors,
            'status' => 'processing',
        ]);

        if ($row + 1 >= $import->total_rows) {
            $this->finish($import->fresh(), app(ProductImportService::class));
        } else {
            self::dispatch($this->importId, $row + 1);
        }
    }

    protected function finish(ProductImport $import, ProductImportService $service): void
    {
        $import->update(['status' => 'completed']);

        if (! empty($import->errors)) {
            $service->writeErrorCsv($import->fresh());
        }
    }

    protected function sanitizeMessage(string $message): string
    {
        if (mb_check_encoding($message, 'UTF-8')) {
            return $message;
        }

        $converted = @mb_convert_encoding($message, 'UTF-8', 'Windows-1252');

        return $converted !== false ? $converted : mb_convert_encoding($message, 'UTF-8', 'UTF-8');
    }
}