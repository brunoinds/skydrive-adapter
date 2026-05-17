<?php

declare(strict_types=1);

namespace Medstudier\SkydriveAdapter;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;

class SkydriveServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/skydrive.php' => config_path('skydrive.php'),
        ], 'skydrive-config');

        Storage::extend('skydrive', function ($app, array $config) {
            $client = new SkydriveClient(
                baseUrl: $config['base_url'] ?? config('skydrive.base_url'),
                apiKey: $config['api_key'] ?? config('skydrive.api_key'),
                timeout: (int) ($config['timeout'] ?? config('skydrive.timeout', 30)),
                auth: $config['auth'] ?? config('skydrive.auth', 'header'),
            );

            $adapter = new SkydriveAdapter(
                client: $client,
                bucket: $config['bucket'],
                prefix: $config['prefix'] ?? '',
            );

            $flysystem = new Filesystem($adapter, $config);

            return new SkydriveFilesystemAdapter($flysystem, $adapter, $config);
        });
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/skydrive.php', 'skydrive');
    }
}
