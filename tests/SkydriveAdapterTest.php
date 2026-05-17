<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Medstudier\SkydriveAdapter\SkydriveAdapter;
use Medstudier\SkydriveAdapter\SkydriveClient;

beforeEach(function (): void {
    Http::fake([
        'https://skydrive.test/api/buckets' => Http::response(['buckets' => ['demo']]),
        'https://skydrive.test/api/buckets/demo/files*' => function ($request) {
            if ($request->method() === 'GET') {
                return Http::response([
                    'files' => [
                        [
                            'path' => 'readme.txt',
                            'size' => 5,
                            'updated_at' => '2026-01-01T00:00:00+00:00',
                        ],
                        [
                            'path' => 'images/avatar.png',
                            'size' => 100,
                            'updated_at' => '2026-01-01T00:00:00+00:00',
                        ],
                    ],
                ]);
            }

            if ($request->method() === 'POST') {
                return Http::response(['path' => $request->data()['path'] ?? 'file'], 201);
            }

            if ($request->method() === 'DELETE') {
                return Http::response(null, 204);
            }

            return Http::response(['message' => 'Not found'], 404);
        },
        'https://skydrive.test/storage/demo/readme.txt' => Http::response('hello', 200, [
            'Content-Type' => 'text/plain',
        ]),
        'https://skydrive.test/storage/demo/missing.txt' => Http::response('', 404),
    ]);
});

function adapter(): SkydriveAdapter
{
    $client = new SkydriveClient('https://skydrive.test', 'test-key');

    return new SkydriveAdapter($client, 'demo');
}

test('storage disk is registered', function (): void {
    expect(Storage::disk('skydrive'))->not->toBeNull();
});

test('file exists uses public head request', function (): void {
    expect(adapter()->fileExists('readme.txt'))->toBeTrue();
    expect(adapter()->fileExists('missing.txt'))->toBeFalse();
});

test('read returns file contents from public url', function (): void {
    expect(adapter()->read('readme.txt'))->toBe('hello');
});

test('list contents shallow returns files and directory placeholders', function (): void {
    $listing = iterator_to_array(adapter()->listContents('', false));

    $paths = array_map(fn ($item) => $item->path(), $listing);

    expect($paths)->toContain('readme.txt', 'images');
});

test('list contents with prefix filters to directory', function (): void {
    $listing = iterator_to_array(adapter()->listContents('images', false));

    $paths = array_map(fn ($item) => $item->path(), $listing);

    expect($paths)->toContain('images/avatar.png');
});

test('public url points at storage path', function (): void {
    expect(adapter()->publicUrl('readme.txt', new League\Flysystem\Config))
        ->toBe('https://skydrive.test/storage/demo/readme.txt');
});

test('write uploads via api', function (): void {
    adapter()->write('new.txt', 'data', new League\Flysystem\Config);

    Http::assertSent(function ($request) {
        return $request->url() === 'https://skydrive.test/api/buckets/demo/files'
            && $request->hasHeader('X-API-Key', 'test-key');
    });
});

test('delete calls api', function (): void {
    adapter()->delete('readme.txt');

    Http::assertSent(function ($request) {
        return $request->method() === 'DELETE'
            && str_contains($request->url(), '/api/buckets/demo/files/readme.txt');
    });
});

test('laravel storage url uses public path', function (): void {
    expect(Storage::disk('skydrive')->url('readme.txt'))
        ->toBe('https://skydrive.test/storage/demo/readme.txt');
});
