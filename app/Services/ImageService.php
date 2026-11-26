<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Converts every uploaded image to WebP and stores it at three sizes
 * (section 55): 300px thumbnail, 800px medium, 1200px large. Product
 * cards use the 300px variant, the product page uses 800/1200px.
 */
class ImageService
{
    protected array $sizes = [
        'thumb' => 300,
        'medium' => 800,
        'large' => 1200,
    ];

    /**
     * @return array{path: string, sizes: array<string, string>}
     */
    public function store(UploadedFile $file, string $directory = 'products'): array
    {
        return $this->processAndStore(Image::read($file), $directory);
    }

    /**
     * Section 28: CSV image URL handling. Explicitly fetches the URL via
     * Laravel's HTTP client first, rather than relying on Intervention's
     * internal URL support (which depends on allow_url_fopen and can
     * fail silently in some hosting environments). This way, a bad URL
     * throws a clear, catchable exception every time — never a silent
     * no-op.
     */
    public function downloadFromUrl(string $url, string $directory = 'products'): array
    {
        $this->assertPublicUrl($url);

        $response = Http::connectTimeout(5)->timeout(12)
            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; ProductImporter/1.0)'])
            ->withOptions([
                'allow_redirects' => [
                    'max' => 3,
                    'protocols' => ['http', 'https'],
                    'on_redirect' => fn ($request, $response, $uri) => $this->assertPublicUrl((string) $uri),
                ],
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new \RuntimeException("Could not download image (HTTP {$response->status()}): {$url}");
        }

        $contentType = $response->header('Content-Type');
        if ($contentType && ! str_starts_with($contentType, 'image/')) {
            throw new \RuntimeException("URL did not return an image (got {$contentType}): {$url}");
        }

        $body = $response->body();

        if (empty($body)) {
            throw new \RuntimeException("Downloaded file was empty: {$url}");
        }

        $this->assertSafeImageSize($body, $url);

        $image = Image::read($body);
        unset($body);

        return $this->processAndStore($image, $directory);
    }

    /**
     * Resizing a huge photo can use hundreds of MB and kill the PHP process on
     * shared hosting, so images above 16 megapixels are skipped with a warning.
     */
    protected function assertSafeImageSize(string $body, string $url): void
    {
        $info = @getimagesizefromstring($body);

        if ($info === false) {
            throw new \RuntimeException("File is not a readable image: {$url}");
        }

        $megapixels = ($info[0] * $info[1]) / 1000000;

        if ($megapixels > 16) {
            throw new \RuntimeException(sprintf('Image too large (%dx%d, %.0f megapixels), skipped: %s', $info[0], $info[1], $megapixels, $url));
        }
    }

    /**
     * Refuse URLs that point at this server or a private network
     * (localhost, 10.x, 192.168.x, 169.254.x cloud metadata, ...).
     */
    protected function assertPublicUrl(string $url): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim($parts['host'] ?? '', '[]');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new \RuntimeException("Only http/https image URLs are allowed: {$url}");
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if (! $ips) {
            throw new \RuntimeException("Could not resolve image host: {$host}");
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new \RuntimeException("Image URL points to a private address and was blocked: {$url}");
            }
        }
    }

    protected function processAndStore($image, string $directory): array
    {
        $filename = Str::uuid().'.webp';
        $basePath = trim($directory, '/');

        $sizePaths = [];

        foreach ($this->sizes as $label => $width) {
            $resized = (clone $image)->scaleDown(width: $width);
            $encoded = $resized->toWebp(quality: 82);

            $path = "{$basePath}/{$label}/{$filename}";
            Storage::disk('public')->put($path, (string) $encoded);

            $sizePaths[$label] = $path;
        }

        return [
            'path' => $sizePaths['medium'],
            'sizes' => $sizePaths,
        ];
    }

    public function delete(string $path): void
    {
        foreach ($this->sizes as $label => $width) {
            $variant = preg_replace('#/(thumb|medium|large)/#', "/{$label}/", $path);
            Storage::disk('public')->delete($variant);
        }
    }
}