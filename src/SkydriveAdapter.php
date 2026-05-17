<?php

declare(strict_types=1);

namespace Medstudier\SkydriveAdapter;

use Generator;
use League\Flysystem\Config;
use League\Flysystem\DirectoryAttributes;
use League\Flysystem\FileAttributes;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\PathPrefixer;
use League\Flysystem\StorageAttributes;
use League\Flysystem\UnableToCheckDirectoryExistence;
use League\Flysystem\UnableToCheckFileExistence;
use League\Flysystem\UnableToCopyFile;
use League\Flysystem\UnableToCreateDirectory;
use League\Flysystem\UnableToDeleteDirectory;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToMoveFile;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Flysystem\UnableToSetVisibility;
use League\Flysystem\UnableToWriteFile;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use League\Flysystem\Visibility;
use League\MimeTypeDetection\FinfoMimeTypeDetector;
use League\MimeTypeDetection\MimeTypeDetector;
use Throwable;

class SkydriveAdapter implements FilesystemAdapter, PublicUrlGenerator
{
    private PathPrefixer $prefixer;

    private MimeTypeDetector $mimeTypeDetector;

    public function __construct(
        private readonly SkydriveClient $client,
        private readonly string $bucket,
        string $prefix = '',
    ) {
        $this->prefixer = new PathPrefixer($prefix, '/');
        $this->mimeTypeDetector = new FinfoMimeTypeDetector;
    }

    public function fileExists(string $path): bool
    {
        try {
            return $this->client->fileExists($this->bucket, $this->prefixer->prefixPath($path));
        } catch (Throwable $exception) {
            throw UnableToCheckFileExistence::forLocation($path, $exception);
        }
    }

    public function directoryExists(string $path): bool
    {
        try {
            $path = $this->normalizeDirectoryPath($path);

            if ($path === '') {
                return in_array($this->bucket, $this->client->listBuckets(), true);
            }

            foreach ($this->client->listFiles($this->bucket, $path) as $file) {
                if ($this->pathMatchesPrefix($file['path'], $path)) {
                    return true;
                }
            }

            return false;
        } catch (Throwable $exception) {
            throw UnableToCheckDirectoryExistence::forLocation($path, $exception);
        }
    }

    public function write(string $path, string $contents, Config $config): void
    {
        try {
            $this->client->uploadFile(
                $this->bucket,
                $this->prefixer->prefixPath($path),
                $contents,
            );
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function writeStream(string $path, $contents, Config $config): void
    {
        try {
            $this->client->uploadFile(
                $this->bucket,
                $this->prefixer->prefixPath($path),
                $contents,
                basename($path),
            );
        } catch (Throwable $exception) {
            throw UnableToWriteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function read(string $path): string
    {
        try {
            return $this->client->read($this->bucket, $this->prefixer->prefixPath($path));
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function readStream(string $path)
    {
        try {
            return $this->client->readStream($this->bucket, $this->prefixer->prefixPath($path));
        } catch (Throwable $exception) {
            throw UnableToReadFile::fromLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function delete(string $path): void
    {
        try {
            $this->client->deleteFile($this->bucket, $this->prefixer->prefixPath($path));
        } catch (Throwable $exception) {
            throw UnableToDeleteFile::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function deleteDirectory(string $path): void
    {
        try {
            $directory = $this->normalizeDirectoryPath($path);
            $prefix = $directory === '' ? null : $directory;

            foreach ($this->client->listFiles($this->bucket, $prefix) as $file) {
                if ($directory === '' || $this->pathMatchesPrefix($file['path'], $directory)) {
                    $this->client->deleteFile($this->bucket, $file['path']);
                }
            }
        } catch (Throwable $exception) {
            throw UnableToDeleteDirectory::atLocation($path, $exception->getMessage(), $exception);
        }
    }

    public function createDirectory(string $path, Config $config): void
    {
        // S3-style: directories are implicit prefixes; nothing to create on the server.
    }

    public function setVisibility(string $path, string $visibility): void
    {
        throw UnableToSetVisibility::atLocation($path, 'Skydrive does not support per-object visibility.');
    }

    public function visibility(string $path): FileAttributes
    {
        return new FileAttributes($path, visibility: Visibility::PUBLIC);
    }

    public function mimeType(string $path): FileAttributes
    {
        try {
            $mimeType = $this->mimeTypeDetector->detectMimeTypeFromPath($path);

            return new FileAttributes($path, mimeType: $mimeType);
        } catch (Throwable $exception) {
            throw UnableToRetrieveMetadata::mimeType($path, $exception->getMessage(), $exception);
        }
    }

    public function lastModified(string $path): FileAttributes
    {
        $attributes = $this->findFileAttributes($path);

        return new FileAttributes(
            $path,
            lastModified: $attributes->lastModified(),
        );
    }

    public function fileSize(string $path): FileAttributes
    {
        $attributes = $this->findFileAttributes($path);

        return new FileAttributes(
            $path,
            fileSize: $attributes->fileSize(),
        );
    }

    public function listContents(string $path, bool $deep): iterable
    {
        $directory = $this->normalizeDirectoryPath($path);
        $prefix = $directory === '' ? null : $directory;

        return $this->listFromApi($directory, $prefix, $deep);
    }

    public function move(string $source, string $destination, Config $config): void
    {
        try {
            $this->copy($source, $destination, $config);
            $this->delete($source);
        } catch (Throwable $exception) {
            throw UnableToMoveFile::fromLocationTo($source, $destination, $exception);
        }
    }

    public function copy(string $source, string $destination, Config $config): void
    {
        try {
            $contents = $this->read($source);
            $this->write($destination, $contents, $config);
        } catch (Throwable $exception) {
            throw UnableToCopyFile::fromLocationTo($source, $destination, $exception);
        }
    }

    public function publicUrl(string $path, Config $config): string
    {
        return $this->client->publicUrl(
            $this->bucket,
            $this->prefixer->prefixPath($path),
        );
    }

    private function listFromApi(string $directory, ?string $prefix, bool $deep): Generator
    {
        $listedDirectories = [];

        foreach ($this->client->listFiles($this->bucket, $prefix) as $file) {
            $relative = $directory === ''
                ? $file['path']
                : $this->stripDirectoryPrefix($file['path'], $directory);

            if ($relative === null) {
                continue;
            }

            if (! $deep && str_contains($relative, '/')) {
                $childDirectory = strstr($relative, '/', true) ?: $relative;

                if (! isset($listedDirectories[$childDirectory])) {
                    $listedDirectories[$childDirectory] = true;
                    $childPath = $directory === '' ? $childDirectory : $directory.'/'.$childDirectory;

                    yield new DirectoryAttributes($this->prefixer->stripPrefix($childPath));
                }

                continue;
            }

            yield new FileAttributes(
                $this->prefixer->stripPrefix($file['path']),
                fileSize: $file['size'],
                lastModified: strtotime($file['updated_at']) ?: null,
                visibility: Visibility::PUBLIC,
            );
        }
    }

    private function findFileAttributes(string $path): FileAttributes
    {
        $prefixedPath = $this->prefixer->prefixPath($path);
        $parentPrefix = dirname($prefixedPath);

        if ($parentPrefix === '.') {
            $parentPrefix = '';
        }

        foreach ($this->client->listFiles($this->bucket, $parentPrefix !== '' ? $parentPrefix : null) as $file) {
            if ($file['path'] === $prefixedPath) {
                return new FileAttributes(
                    $path,
                    fileSize: $file['size'],
                    lastModified: strtotime($file['updated_at']) ?: null,
                    visibility: Visibility::PUBLIC,
                );
            }
        }

        throw UnableToRetrieveMetadata::create(StorageAttributes::TYPE_FILE, $path, 'File not found.');
    }

    private function normalizeDirectoryPath(string $path): string
    {
        return trim($this->prefixer->prefixPath($path), '/');
    }

    private function pathMatchesPrefix(string $path, string $prefix): bool
    {
        $prefix = rtrim($prefix, '/');

        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }

    private function stripDirectoryPrefix(string $path, string $directory): ?string
    {
        $directory = rtrim($directory, '/');

        if ($path === $directory) {
            return null;
        }

        if (! str_starts_with($path, $directory.'/')) {
            return null;
        }

        return substr($path, strlen($directory) + 1);
    }
}
