<?php

declare(strict_types=1);

namespace Medstudier\SkydriveAdapter;

use Illuminate\Filesystem\FilesystemAdapter as LaravelFilesystemAdapter;
use League\Flysystem\Config;
use RuntimeException;

class SkydriveFilesystemAdapter extends LaravelFilesystemAdapter
{
    public function url($path): string
    {
        $adapter = $this->adapter;

        if ($adapter instanceof SkydriveAdapter) {
            return $adapter->publicUrl($path, new Config);
        }

        throw new RuntimeException('Skydrive disk adapter is not configured correctly.');
    }
}
