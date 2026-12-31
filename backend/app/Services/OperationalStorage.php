<?php

namespace App\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class OperationalStorage
{
    private const REMOTE_APP_PREFIX = 'storage-app/';

    public static function privateDiskName(): string
    {
        $configured = trim((string) config('filesystems.operational_disk', config('filesystems.default', 'local')));

        return $configured !== '' ? $configured : 'local';
    }

    public static function privateDisk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(self::privateDiskName());

        return $disk;
    }

    public static function isRemoteEnabled(): bool
    {
        $diskName = self::privateDiskName();
        if ($diskName === 'local' || $diskName === 'public') {
            return false;
        }

        $driver = (string) config("filesystems.disks.{$diskName}.driver", 'local');
        if ($driver === 's3') {
            // In unit tests using Storage::fake('s3'), the fake disk replaces the adapter with a local driver or works directly.
            $key = (string) config("filesystems.disks.{$diskName}.key", '');
            $bucket = (string) config("filesystems.disks.{$diskName}.bucket", '');
            if ($key === '' || $bucket === '') {
                // Still allow Storage::fake($diskName) during automated tests where root is set on the fake disk
                return Storage::disk($diskName)->getConfig()['root'] ?? null ? true : false;
            }
        }

        return true;
    }

    public static function storageRoot(): string
    {
        return rtrim((string) config('spj.storage_root', storage_path('app')), '/\\');
    }

    public static function normalizeRelativePath(string $relativePath): ?string
    {
        $clean = ltrim(str_replace('\\', '/', trim($relativePath)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return null;
        }

        return $clean;
    }

    public static function remoteKey(string $relativePath): ?string
    {
        $clean = self::normalizeRelativePath($relativePath);

        return $clean !== null ? self::REMOTE_APP_PREFIX.$clean : null;
    }

    /**
     * Mirror a local file under storage/app/<relativePath> to the remote operational disk (e.g. Supabase S3).
     */
    public static function syncToRemote(string $relativePath): void
    {
        if (! self::isRemoteEnabled()) {
            return;
        }

        $clean = self::normalizeRelativePath($relativePath);
        $remoteKey = $clean ? self::remoteKey($clean) : null;
        if ($clean === null || $remoteKey === null) {
            return;
        }

        $localPath = self::storageRoot().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (! is_file($localPath)) {
            return;
        }

        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            return;
        }

        try {
            self::privateDisk()->writeStream($remoteKey, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Ensure storage/app/<relativePath> exists locally, hydrating it from remote S3 storage if missing after a container restart.
     */
    public static function ensureLocal(string $relativePath): ?string
    {
        $clean = self::normalizeRelativePath($relativePath);
        if ($clean === null) {
            return null;
        }

        $localPath = self::storageRoot().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $clean);
        if (is_file($localPath)) {
            return $localPath;
        }

        if (! self::isRemoteEnabled()) {
            return null;
        }

        $remoteKey = self::remoteKey($clean);
        if ($remoteKey === null) {
            return null;
        }

        try {
            $disk = self::privateDisk();
            if (! $disk->exists($remoteKey)) {
                return null;
            }

            $readStream = $disk->readStream($remoteKey);
            if (! is_resource($readStream)) {
                return null;
            }

            File::ensureDirectoryExists(dirname($localPath));
            $tmpPath = $localPath.'.'.Str::uuid().'.s3tmp';
            $writeStream = fopen($tmpPath, 'wb');
            if ($writeStream === false) {
                fclose($readStream);

                return null;
            }

            try {
                stream_copy_to_stream($readStream, $writeStream);
            } finally {
                fclose($readStream);
                fclose($writeStream);
            }

            File::move($tmpPath, $localPath);

            return is_file($localPath) ? $localPath : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Delete a file under storage/app/<relativePath> both locally and on remote S3 storage.
     */
    public static function deleteEverywhere(string $relativePath): void
    {
        $clean = self::normalizeRelativePath($relativePath);
        if ($clean === null) {
            return;
        }

        $root = realpath(self::storageRoot());
        if ($root !== false) {
            $candidate = $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $clean);
            if (is_file($candidate)) {
                $realFile = realpath($candidate);
                if ($realFile !== false && str_starts_with($realFile, $root.DIRECTORY_SEPARATOR)) {
                    @unlink($realFile);
                }
            }
        }

        if (self::isRemoteEnabled()) {
            $remoteKey = self::remoteKey($clean);
            if ($remoteKey !== null) {
                try {
                    self::privateDisk()->delete($remoteKey);
                } catch (Throwable) {
                    // Best-effort remote cleanup
                }
            }
        }
    }
}
