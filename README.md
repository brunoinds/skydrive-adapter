# Skydrive Adapter

Laravel Flysystem v3 driver for [Skydrive](https://github.com/medstudier/skydrive) — use remote bucket storage as `Storage::disk()` in any Laravel application.

## Install

```bash
composer require medstudier/skydrive-adapter
php artisan vendor:publish --tag=skydrive-config
```

## Configure

`.env`:

```env
SKYDRIVE_BASE_URL=https://skydrive.medstudier.com
SKYDRIVE_API_KEY=your-api-key
SKYDRIVE_BUCKET=test
```

`config/filesystems.php`:

```php
'disks' => [
    'skydrive' => [
        'driver' => 'skydrive',
        'base_url' => env('SKYDRIVE_BASE_URL'),
        'api_key' => env('SKYDRIVE_API_KEY'),
        'bucket' => env('SKYDRIVE_BUCKET'),
        'prefix' => env('SKYDRIVE_PREFIX', ''),
        'throw' => true,
    ],
],
```

## Usage

```php
use Illuminate\Support\Facades\Storage;

Storage::disk('skydrive')->put('reports/2026.pdf', $bytes);
Storage::disk('skydrive')->get('test.txt');
Storage::disk('skydrive')->url('test.txt');
// https://skydrive.medstudier.com/storage/test/test.txt

Storage::disk('skydrive')->exists('test.txt');
Storage::disk('skydrive')->delete('test.txt');
Storage::disk('skydrive')->files('images');
```

### Bucket management

```php
use Medstudier\SkydriveAdapter\SkydriveClient;

$client = new SkydriveClient(
    baseUrl: config('skydrive.base_url'),
    apiKey: config('skydrive.api_key'),
);

$client->createBucket('uploads');
$client->listBuckets();
$client->deleteBucket('uploads', force: true);
```

## Development

```bash
composer install
composer test
```

## Packagist

Publish this repository to Packagist as `medstudier/skydrive-adapter`, then require it from any Laravel project.

## License

MIT
