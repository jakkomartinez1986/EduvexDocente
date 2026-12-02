<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Local\LocalFilesystemAdapter;
use Throwable;

/**
 * Resuelve archivos públicos (logos, fotos) sobre un disco configurable.
 *
 * En local se usa el disco "public"; en Laravel Cloud se puede apuntar
 * FILESYSTEM_MEDIA_DISK al bucket público inyectado por la plataforma.
 */
final class MediaStorage
{
    public static function diskName(): string
    {
        return (string) config('filesystems.media_disk', 'public');
    }

    public static function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk(self::diskName());

        return $disk;
    }

    public static function url(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $path = self::normalize($path);

        if (self::isBundledAsset($path)) {
            return asset($path);
        }

        $disk = self::disk();

        try {
            if (self::isLocalDisk($disk) || self::hasPublicVisibility()) {
                return $disk->url($path);
            }

            return $disk->temporaryUrl($path, now()->addHour());
        } catch (Throwable) {
            try {
                return $disk->url($path);
            } catch (Throwable) {
                return null;
            }
        }
    }

    public static function dataUri(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $path = self::normalize($path);
        $contents = null;

        try {
            if (self::isBundledAsset($path)) {
                $file = public_path($path);

                if (is_file($file)) {
                    $contents = file_get_contents($file);
                }
            } else {
                $disk = self::disk();

                if ($disk->exists($path)) {
                    $contents = $disk->get($path);
                }
            }
        } catch (Throwable) {
            return null;
        }

        if (! is_string($contents) || $contents === '') {
            return null;
        }

        return 'data:'.self::mimeType($path, $contents).';base64,'.base64_encode($contents);
    }

    public static function delete(?string $path): void
    {
        if ($path === null || trim($path) === '') {
            return;
        }

        $path = self::normalize($path);

        if (self::isBundledAsset($path)) {
            return;
        }

        try {
            self::disk()->delete($path);
        } catch (Throwable) {
            // La eliminación del registro no debe fallar por un borrado de archivo.
        }
    }

    private static function normalize(string $path): string
    {
        return ltrim($path, '/');
    }

    private static function isBundledAsset(string $path): bool
    {
        return str_starts_with($path, 'app-resources/');
    }

    private static function isLocalDisk(FilesystemAdapter $disk): bool
    {
        return $disk->getAdapter() instanceof LocalFilesystemAdapter;
    }

    private static function hasPublicVisibility(): bool
    {
        return config('filesystems.disks.'.self::diskName().'.visibility') === 'public';
    }

    private static function mimeType(string $path, string $contents): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $mimes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
        ];

        return $mimes[$extension] ?? ((new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) ?: 'application/octet-stream');
    }
}
