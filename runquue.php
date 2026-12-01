<?php
/*
 * TEMPORARY helper for Hostinger without cron: processes the waiting queue jobs
 * (for example a product import that is stuck on "pending").
 *
 * 1. Change the key below to any long random text.
 * 2. Upload this file to public_html/.
 * 3. Open  https://itsupplierindubai.com/runqueue.php?key=YOUR-KEY  in the browser.
 *    Each visit works for up to about 50 seconds. Refresh until "jobs waiting: 0".
 * 4. DELETE this file from public_html when you are done.
 */
$key = 'MY';

if (! hash_equals($key, (string) ($_GET['key'] ?? ''))) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain');
@set_time_limit(0);
ignore_user_abort(true);

$app = realpath(__DIR__.'/../it_supply');
if (! $app) {
    exit("it_supply folder NOT FOUND next to public_html\n");
}

require $app.'/vendor/autoload.php';
$laravel = require $app.'/bootstrap/app.php';
$laravel->usePublicPath(__DIR__);

$kernel = $laravel->make(Illuminate\Contracts\Console\Kernel::class);
$kernel->bootstrap();

$code = $kernel->call('queue:work', ['--stop-when-empty' => true, '--max-time' => 50, '--tries' => 1]);
echo trim($kernel->output())."\n\n";

$db = Illuminate\Support\Facades\DB::class;
echo 'queue exit code: '.$code."\n";
echo 'jobs waiting: '.$db::table('jobs')->count()."\n";
echo 'failed jobs: '.$db::table('failed_jobs')->count()."\n";

$imp = $db::table('product_imports')->orderByDesc('id')->first();
if ($imp) {
    echo "latest import #{$imp->id}: {$imp->status} | rows {$imp->processed_rows}/{$imp->total_rows} | new {$imp->imported_count}, updated {$imp->updated_count}, failed {$imp->failed_count}\n";
}

$failed = $db::table('failed_jobs')->orderByDesc('id')->first();
if ($failed) {
    echo "\nlast failed job:\n".substr($failed->exception, 0, 600)."\n";
}