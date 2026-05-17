<?php

declare(strict_types=1);

namespace Medstudier\SkydriveAdapter;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SkydriveClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiKey,
        private readonly int $timeout = 30,
        private readonly string $auth = 'header',
    ) {}

    /**
     * @return list<string>
     */
    public function listBuckets(): array
    {
        $response = $this->api()->get('/api/buckets');

        $this->ensureSuccess($response);

        /** @var array{buckets: list<string>} $data */
        $data = $response->json();

        return $data['buckets'];
    }

    public function createBucket(string $name): void
    {
        $response = $this->api()->post('/api/buckets', [
            'name' => $name,
        ]);

        $this->ensureSuccess($response, [201]);
    }

    public function deleteBucket(string $name, bool $force = false): void
    {
        $response = $this->api()->delete("/api/buckets/{$name}", [
            'force' => $force ? '1' : '0',
        ]);

        $this->ensureSuccess($response, [204]);
    }

    /**
     * @return list<array{path: string, size: int, updated_at: string}>
     */
    public function listFiles(string $bucket, ?string $prefix = null): array
    {
        $query = [];

        if ($prefix !== null && $prefix !== '') {
            $query['prefix'] = $prefix;
        }

        $response = $this->api()->get("/api/buckets/{$bucket}/files", $query);

        $this->ensureSuccess($response);

        /** @var array{files: list<array{path: string, size: int, updated_at: string}>} $data */
        $data = $response->json();

        return $data['files'];
    }

    /**
     * @param  string|resource  $contents
     */
    public function uploadFile(string $bucket, string $path, mixed $contents, ?string $filename = null): void
    {
        $filename ??= basename($path);

        $response = $this->api()
            ->attach('file', $contents, $filename)
            ->post("/api/buckets/{$bucket}/files", [
                'path' => $path,
            ]);

        $this->ensureSuccess($response, [201]);
    }

    public function deleteFile(string $bucket, string $path): void
    {
        $encodedPath = $this->encodePath($path);

        $response = $this->api()->delete("/api/buckets/{$bucket}/files/{$encodedPath}");

        $this->ensureSuccess($response, [204]);
    }

    public function publicUrl(string $bucket, string $path): string
    {
        $path = ltrim($path, '/');

        return rtrim($this->baseUrl, '/').'/storage/'.$bucket.($path !== '' ? '/'.$path : '');
    }

    public function fileExists(string $bucket, string $path): bool
    {
        $response = Http::timeout($this->timeout)
            ->withOptions(['http_errors' => false])
            ->head($this->publicUrl($bucket, $path));

        return $response->successful();
    }

    public function read(string $bucket, string $path): string
    {
        $response = Http::timeout($this->timeout)
            ->withOptions(['http_errors' => false])
            ->get($this->publicUrl($bucket, $path));

        if (! $response->successful()) {
            throw new RuntimeException("Unable to read file [{$path}]: HTTP {$response->status()}");
        }

        return $response->body();
    }

    /**
     * @return resource
     */
    public function readStream(string $bucket, string $path)
    {
        $response = Http::timeout($this->timeout)
            ->withOptions(['http_errors' => false, 'stream' => true])
            ->get($this->publicUrl($bucket, $path));

        if (! $response->successful()) {
            throw new RuntimeException("Unable to read stream [{$path}]: HTTP {$response->status()}");
        }

        $stream = $response->toPsrResponse()->getBody()->detach();

        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to open read stream for [{$path}].");
        }

        return $stream;
    }

    private function api(): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->timeout($this->timeout)
            ->acceptJson();

        if ($this->auth === 'bearer') {
            $request = $request->withToken($this->apiKey);
        } else {
            $request = $request->withHeaders(['X-API-Key' => $this->apiKey]);
        }

        return $request;
    }

    /**
     * @param  list<int>  $acceptableStatuses
     */
    private function ensureSuccess(Response $response, array $acceptableStatuses = [200]): void
    {
        if (in_array($response->status(), $acceptableStatuses, true)) {
            return;
        }

        $message = $response->json('message') ?? $response->body();

        throw new RuntimeException(
            'Skydrive API request failed: HTTP '.$response->status().' — '.$message
        );
    }

    private function encodePath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
    }
}
