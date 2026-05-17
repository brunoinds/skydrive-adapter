<?php

declare(strict_types=1);

namespace Medstudier\SkydriveAdapter\Tests;

use Medstudier\SkydriveAdapter\SkydriveServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function getPackageProviders($app): array
    {
        return [
            SkydriveServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('skydrive.base_url', 'https://skydrive.test');
        $app['config']->set('skydrive.api_key', 'test-key');
        $app['config']->set('filesystems.disks.skydrive', [
            'driver' => 'skydrive',
            'base_url' => 'https://skydrive.test',
            'api_key' => 'test-key',
            'bucket' => 'demo',
            'throw' => true,
        ]);
    }
}
